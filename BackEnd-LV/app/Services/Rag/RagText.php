<?php

namespace App\Services\Rag;

use Illuminate\Support\Str;

final class RagText
{
    public static function redact(string $text): string
    {
        $text = preg_replace('/\bsk-[a-zA-Z0-9_-]{12,}|\beyJ[a-zA-Z0-9_-]+\.[a-zA-Z0-9_-]+\.[a-zA-Z0-9_-]+/u', '[đã ẩn]', $text);

        return preg_replace('/((?:password|mật khẩu|token|otp)\s*(?:là|is|[:=])\s*)(?:\[đã ẩn\]|\S+)/iu', '$1[đã ẩn]', $text);
    }

    public static function terms(string $text): array
    {
        $text = strtolower(Str::ascii($text));
        $text = preg_replace('/\b(?:tai lieu|huong dan|cong ty)\b/', ' ', $text);
        $text = preg_replace('/\bwi[\s-]+fi\b/', 'wifi', $text);
        $words = preg_split('/[^a-z0-9]+/', $text, -1, PREG_SPLIT_NO_EMPTY);

        return array_values(array_diff(array_unique($words), ['toi', 'minh', 'ban', 'cua', 'cho', 'thi', 'la', 'va', 'co', 'bi', 'duoc', 'khong', 'the', 'nao', 'lam', 'sao', 'tren', 'khi', 'bao', 'dang', 'mot', 'cac', 'voi', 'hay', 'giup', 'o', 'da', 'van', 'nhung', 'loi', 'cach', 'muon', 'can', 'gi', 'xin', 'vui', 'long']));
    }

    public static function answerExcerpt(string $content): string
    {
        $paragraphs = preg_split('/\n\s*\n/', trim($content));
        $paragraphs = array_filter($paragraphs, fn ($paragraph) => ! preg_match('/^(?:Từ khóa|Câu hỏi thường gặp)\s*:/iu', trim($paragraph)));

        return trim(implode("\n\n", $paragraphs)) ?: trim($content);
    }

    public static function chunks(string $content): array
    {
        $sections = preg_split('/^(?=##\s+)/m', trim($content), -1, PREG_SPLIT_NO_EMPTY);
        $chunks = [];
        foreach ($sections as $index => $section) {
            $title = 'Nội dung';
            $body = trim($section);
            if (str_starts_with($body, '## ')) {
                [$title, $body] = array_pad(explode("\n", substr($body, 3), 2), 2, '');
            }
            // Bound context while keeping paragraphs and numbered steps together.
            $paragraphs = preg_split('/\n\s*\n/', trim($body ?: $title));
            $buffer = '';
            foreach ($paragraphs as $paragraph) {
                if (mb_strlen($buffer."\n\n".$paragraph) > 2400 && $buffer !== '') {
                    $chunks[] = ['section_key' => 'section-'.$index, 'section_title' => mb_substr($title, 0, 200), 'content' => $buffer];
                    $buffer = '';
                }
                // Long imported paragraphs are bounded even without blank lines.
                foreach (mb_str_split($paragraph, 2400) as $piece) {
                    if (mb_strlen($buffer."\n\n".$piece) > 2400 && $buffer !== '') {
                        $chunks[] = ['section_key' => 'section-'.$index, 'section_title' => mb_substr($title, 0, 200), 'content' => $buffer];
                        $buffer = '';
                    }
                    $buffer = trim($buffer."\n\n".$piece);
                }
            }
            if ($buffer !== '') {
                $chunks[] = ['section_key' => 'section-'.$index, 'section_title' => mb_substr($title, 0, 200), 'content' => $buffer];
            }
        }

        return $chunks;
    }
}
