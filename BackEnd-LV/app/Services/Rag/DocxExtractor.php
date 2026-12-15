<?php

namespace App\Services\Rag;

use App\Support\ApiException;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use ZipArchive;

class DocxExtractor
{
    private const MAIN_TYPE = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml';

    public function extract(string $path): array
    {
        if (! extension_loaded('zip') || ! extension_loaded('dom')) {
            throw new ApiException(503, 'DOCX_NOT_CONFIGURED', 'Máy chủ cần PHP extension zip và dom để đọc Word.');
        }
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            $this->invalid('Không đọc được file Word. Hãy lưu lại tài liệu thành .docx rồi thử lại.');
        }
        try {
            $warnings = [];
            $expanded = 0;
            if ($zip->numFiles > 3000) {
                $this->invalid('File Word có quá nhiều thành phần. Hãy chia nhỏ tài liệu.');
            }
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                if (! $stat) {
                    $this->invalid('Không đọc được danh mục thành phần trong file Word.');
                }
                $expanded += $stat['size'];
                if ($expanded > 64 * 1024 * 1024) {
                    $this->invalid('Nội dung giải nén quá lớn. Hãy chia nhỏ tài liệu.');
                }
                if (str_ends_with(strtolower($stat['name']), 'vbaproject.bin')) {
                    $this->invalid('Hãy dùng tài liệu .docx chứa văn bản thông thường.');
                }
                if (preg_match('#^word/(header|footer|footnotes|endnotes|comments)#i', $stat['name'])) {
                    $warnings['notes'] = 'Đầu trang, chân trang, chú thích và bình luận nằm ngoài phần văn bản trích xuất. Hãy bổ sung thông tin cần thiết vào nội dung xem trước.';
                }
            }
            $types = $this->xml($this->entry($zip, '[Content_Types].xml', 1024 * 1024));
            $typesPath = new DOMXPath($types);
            $main = $typesPath->query('/*[local-name()="Types"]/*[local-name()="Override"][@PartName="/word/document.xml"]')->item(0);
            if (! $main instanceof DOMElement || $main->getAttribute('ContentType') !== self::MAIN_TYPE) {
                $this->invalid('Định dạng bên trong file không phải tài liệu Word .docx được hỗ trợ.');
            }
            $dom = $this->xml($this->entry($zip, 'word/document.xml', 8 * 1024 * 1024));
            $namespace = $dom->documentElement?->namespaceURI;
            if (! in_array($namespace, ['http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'http://purl.oclc.org/ooxml/wordprocessingml/main'], true)) {
                $this->invalid('Không nhận diện được cấu trúc văn bản Word.');
            }
            $xpath = new DOMXPath($dom);
            $xpath->registerNamespace('w', $namespace);
            $body = $xpath->query('/w:document/w:body')->item(0);
            if (! $body) {
                $this->invalid('Tài liệu thiếu nội dung chính.');
            }
            if ($xpath->query('//w:drawing | //w:pict | //w:txbxContent | //w:object')->length) {
                $warnings['images'] = 'Ảnh, sơ đồ, textbox và đối tượng nhúng cần kiểm tra riêng. Chức năng hiện tại trích xuất văn bản chính và bảng.';
            }
            if ($xpath->query('//w:ins | //w:del | //w:vanish')->length) {
                $warnings['changes'] = 'Tài liệu có sửa đổi hoặc chữ ẩn. Bản trích xuất giữ phần được thêm, bỏ phần đã xóa và chữ ẩn trực tiếp trên đoạn chữ. Hãy rà soát trước khi duyệt.';
            }
            $headings = [];
            if ($zip->locateName('word/styles.xml') !== false) {
                $styles = $this->xml($this->entry($zip, 'word/styles.xml', 2 * 1024 * 1024));
                $stylePath = new DOMXPath($styles);
                $stylePath->registerNamespace('w', $namespace);
                foreach ($stylePath->query('//w:style') as $style) {
                    $name = $stylePath->evaluate('string(w:name/@w:val)', $style);
                    if ($stylePath->query('w:pPr/w:outlineLvl', $style)->length || preg_match('/^(heading|tiêu đề)\s*[1-9]$/iu', $name)) {
                        $headings[] = $style->getAttributeNS($namespace, 'styleId');
                    }
                }
            }
            $blocks = $this->blocks($body, $xpath, $namespace, $headings);
            $content = trim(implode("\n\n", $blocks));
            if ($content === '') {
                $this->invalid('Không tìm được văn bản để đưa vào RAG. Nếu tài liệu chỉ có ảnh, hãy nhận dạng chữ và lưu lại trước.');
            }
            if (mb_strlen($content) > config('rag.max_document_characters') || count(RagText::chunks($content)) > 64) {
                $this->invalid('Nội dung quá dài để lập chỉ mục một lần. Hãy chia thành các tài liệu nhỏ hơn.');
            }

            return ['content' => $content, 'warnings' => array_values($warnings)];
        } finally {
            $zip->close();
        }
    }

    private function entry(ZipArchive $zip, string $name, int $limit): string
    {
        $stat = $zip->statName($name);
        if (! $stat || $stat['size'] > $limit) {
            $this->invalid('File Word thiếu thành phần bắt buộc hoặc chứa XML quá lớn.');
        }
        $text = $zip->getFromName($name, $limit + 1);
        if ($text === false || strlen($text) > $limit) {
            $this->invalid('Không đọc được nội dung trong file Word.');
        }

        return $text;
    }

    private function xml(string $xml): DOMDocument
    {
        if (stripos($xml, '<!DOCTYPE') !== false || stripos($xml, '<!ENTITY') !== false) {
            $this->invalid('File Word có khai báo XML không được hỗ trợ.');
        }
        $previous = libxml_use_internal_errors(true);
        try {
            $dom = new DOMDocument;
            if (! $dom->loadXML($xml, LIBXML_NONET) || $dom->doctype) {
                $this->invalid('Cấu trúc XML trong tài liệu không hợp lệ.');
            }

            return $dom;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    private function text(DOMNode $node, DOMXPath $xpath): string
    {
        $pieces = [];
        foreach ($xpath->query('.//w:t[not(ancestor::w:del) and not(ancestor::w:txbxContent) and not(ancestor::w:r[w:rPr/w:vanish[not(@w:val) or (@w:val!="0" and @w:val!="false")]])] | .//w:tab[not(ancestor::w:del) and not(ancestor::w:txbxContent)] | .//w:br[not(ancestor::w:del) and not(ancestor::w:txbxContent)]', $node) as $part) {
            $pieces[] = match ($part->localName) {
                'tab' => "\t",
                'br' => "\n",
                default => $part->textContent,
            };
        }

        return trim(implode('', $pieces));
    }

    private function blocks(DOMNode $parent, DOMXPath $xpath, string $namespace, array $headings): array
    {
        $blocks = [];
        foreach ($parent->childNodes as $node) {
            if ($node->namespaceURI !== $namespace) {
                continue;
            }
            if ($node->localName === 'p') {
                $text = $this->text($node, $xpath);
                if ($text === '') {
                    continue;
                }
                $style = $xpath->evaluate('string(w:pPr/w:pStyle/@w:val)', $node);
                $heading = in_array($style, $headings, true) || preg_match('/^Heading[1-9]$/i', $style) || $xpath->query('w:pPr/w:outlineLvl', $node)->length;
                $prefix = $heading ? '## ' : ($xpath->query('w:pPr/w:numPr', $node)->length ? '- ' : '');
                $blocks[] = $prefix.$text;
            } elseif ($node->localName === 'tbl') {
                $rows = [];
                foreach ($xpath->query('w:tr', $node) as $row) {
                    $cells = [];
                    foreach ($xpath->query('w:tc', $row) as $cell) {
                        $cells[] = implode(' / ', $this->blocks($cell, $xpath, $namespace, $headings));
                    }
                    $rows[] = implode(' | ', $cells);
                }
                $blocks[] = implode("\n", $rows);
            } elseif (in_array($node->localName, ['sdt', 'sdtContent', 'ins', 'customXml'], true)) {
                array_push($blocks, ...$this->blocks($node, $xpath, $namespace, $headings));
            }
        }

        return $blocks;
    }

    private function invalid(string $message): never
    {
        throw new ApiException(422, 'INVALID_DOCX', $message);
    }
}
