<?php

namespace App\Http\Controllers;

use App\Jobs\IndexKnowledgeVersion;
use App\Models\KnowledgeArticle;
use App\Models\KnowledgeArticleVersion;
use App\Services\Rag\DocxExtractor;
use App\Services\Rag\RagText;
use App\Support\ApiException;
use App\Support\ApiResponse;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class KnowledgeDocumentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $input = $this->validateInput($request, ['page' => 'sometimes|integer|min:0', 'size' => 'sometimes|integer|min:1|max:100']);
        $page = $input['page'] ?? 0;
        $size = $input['size'] ?? 20;
        $query = KnowledgeArticleVersion::query()->join('knowledge_articles as a', 'a.id', '=', 'knowledge_article_versions.article_id')
            ->whereRaw('version_number = (SELECT MAX(v.version_number) FROM knowledge_article_versions v WHERE v.article_id = a.id)')
            ->select(['a.id as articleId', 'a.visibility', 'a.published_version_id as publishedVersionId', 'a.withdrawn_at as withdrawnAt', 'knowledge_article_versions.title', 'version_number as version', 'status', 'index_status as indexStatus', 'source_filename as sourceFilename'])
            ->orderByDesc('a.id');
        $items = $query->paginate($size, ['*'], 'page', $page + 1);

        return response()->json(['data' => $items->items(), 'page' => [
            'number' => $items->currentPage() - 1, 'size' => $items->perPage(),
            'totalElements' => $items->total(), 'totalPages' => (int) ceil($items->total() / $items->perPage()),
        ], 'timestamp' => now()->toIso8601String()]);
    }

    public function upload(Request $request, DocxExtractor $extractor): JsonResponse
    {
        $input = $this->validateInput($request, [
            'file' => ['required', 'file', 'max:'.config('rag.max_upload_kb'), 'extensions:docx'],
            'importKey' => 'required|uuid',
        ]);
        $file = $request->file('file');
        $checksum = hash_file('sha256', $file->getPathname());
        $existing = KnowledgeArticleVersion::where('import_key', $input['importKey'])->first();
        if ($existing) {
            $this->sameUpload($existing, $request, $checksum);

            return ApiResponse::data($this->view(KnowledgeArticle::findOrFail($existing->article_id), $existing));
        }
        $extracted = $extractor->extract($file->getPathname());
        $name = mb_substr(basename(str_replace('\\', '/', $file->getClientOriginalName())), 0, 255);
        try {
            [$article, $version] = DB::transaction(function () use ($request, $input, $checksum, $name, $extracted) {
                $article = KnowledgeArticle::create(['code' => 'KB-'.Str::uuid(), 'visibility' => 'SUPPORT_ONLY', 'created_by' => $request->user()->id]);
                $version = new KnowledgeArticleVersion([
                    'article_id' => $article->id, 'version_number' => 1,
                    'title' => mb_substr(pathinfo($name, PATHINFO_FILENAME), 0, 200) ?: 'Tài liệu Word',
                    'content' => $extracted['content'], 'keywords' => [], 'applies_to' => [],
                    'status' => 'DRAFT', 'index_status' => 'PENDING', 'created_by' => $request->user()->id,
                    'source_filename' => $name, 'source_sha256' => $checksum, 'import_key' => $input['importKey'],
                    'import_warnings' => $extracted['warnings'],
                ]);
                $version->content_hash = $version->inputHash();
                $version->save();

                return [$article, $version];
            });
        } catch (UniqueConstraintViolationException $exception) {
            $version = KnowledgeArticleVersion::where('import_key', $input['importKey'])->first();
            if (! $version) {
                throw $exception;
            }
            $this->sameUpload($version, $request, $checksum);
            $article = KnowledgeArticle::findOrFail($version->article_id);
        }

        return ApiResponse::data($this->view($article, $version), 201);
    }

    public function show(int $id): JsonResponse
    {
        [$article, $version] = $this->current($id);

        return ApiResponse::data($this->view($article, $version));
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $input = $this->validateInput($request, [
            'revision' => 'required|string|size:64', 'title' => 'required|string|max:200',
            'content' => 'required|string|max:'.config('rag.max_document_characters'),
            'visibility' => ['required', Rule::in(['ALL_AUTHENTICATED', 'SUPPORT_ONLY'])],
            'categoryId' => ['nullable', 'integer', Rule::exists('categories', 'id')->where('is_active', true)],
            'keywords' => 'present|array|max:30', 'keywords.*' => 'required|string|max:64',
            'os' => ['nullable', Rule::in(['Windows', 'macOS', 'Linux'])],
        ]);
        if (count(RagText::chunks($input['content'])) > 64) {
            throw new ApiException(422, 'DOCUMENT_TOO_LONG', 'Nội dung vượt quá 64 đoạn. Hãy chia nhỏ tài liệu.');
        }
        $data = DB::transaction(function () use ($id, $input) {
            [$article, $version] = $this->current($id, true);
            $this->checkRevision($article, $version, $input['revision']);
            if ($version->status !== 'DRAFT' || $article->published_version_id) {
                throw new ApiException(409, 'DOCUMENT_IMMUTABLE', 'Nội dung đã duyệt. Hãy tải lại danh sách để xem trạng thái hiện hành.');
            }
            $article->update(['visibility' => $input['visibility'], 'category_id' => isset($input['categoryId']) ? (int) $input['categoryId'] : null]);
            $version->fill([
                'title' => $input['title'], 'content' => $input['content'], 'keywords' => array_values($input['keywords']),
                'applies_to' => empty($input['os']) ? [] : ['os' => $input['os']],
            ]);
            $version->content_hash = $version->inputHash();
            $version->save();

            return $this->view($article, $version);
        });

        return ApiResponse::data($data);
    }

    public function approve(Request $request, int $id): JsonResponse
    {
        $input = $this->validateInput($request, ['revision' => 'required|string|size:64']);
        if (! in_array(config('rag.mode'), ['search', 'openai'], true) || config('rag.mode') === 'openai' && ! config('rag.api_key')) {
            throw new ApiException(503, 'RAG_NOT_CONFIGURED', 'Kiểm tra RAG_MODE và OPENAI_API_KEY trước khi lập chỉ mục.');
        }
        $versionId = DB::transaction(function () use ($id, $input, $request) {
            [$article, $version] = $this->current($id, true);
            $this->checkRevision($article, $version, $input['revision']);
            if ($article->withdrawn_at) {
                throw new ApiException(409, 'DOCUMENT_WITHDRAWN', 'Tài liệu đã được thu hồi.');
            }
            if ($version->status === 'DRAFT') {
                $version->update(['status' => 'APPROVED', 'approved_by' => $request->user()->id, 'approved_at' => now(), 'index_status' => 'PENDING']);
            }

            return $version->id;
        });
        $version = KnowledgeArticleVersion::findOrFail($versionId);
        if ($version->index_status !== 'READY') {
            try {
                if (config('rag.mode') === 'search') {
                    IndexKnowledgeVersion::dispatchSync($versionId);
                } else {
                    IndexKnowledgeVersion::dispatch($versionId);
                }
            } catch (\Throwable) {
                KnowledgeArticleVersion::whereKey($versionId)->where('index_status', '!=', 'READY')->update(['index_status' => 'FAILED', 'indexed_at' => null]);
                Log::warning('rag.document_index_failed', ['version_id' => $versionId]);
            }
        }
        [$article, $version] = $this->current($id);

        return ApiResponse::data($this->view($article, $version));
    }

    private function current(int $id, bool $lock = false): array
    {
        $articles = KnowledgeArticle::whereKey($id);
        $versions = KnowledgeArticleVersion::where('article_id', $id)->orderByDesc('version_number');
        if ($lock) {
            $articles->lockForUpdate();
            $versions->lockForUpdate();
        }
        $article = $articles->first();
        abort_unless($article, 404);
        $version = $versions->first();
        abort_unless($version, 404);

        return [$article, $version];
    }

    private function view(KnowledgeArticle $article, KnowledgeArticleVersion $version): array
    {
        return [
            'articleId' => $article->id, 'code' => $article->code, 'versionId' => $version->id,
            'version' => $version->version_number, 'title' => $version->title, 'content' => $version->content,
            'visibility' => $article->visibility, 'categoryId' => $article->category_id,
            'keywords' => $version->keywords, 'os' => $version->applies_to['os'] ?? '',
            'status' => $version->status, 'indexStatus' => $version->index_status,
            'publishedVersionId' => $article->published_version_id, 'withdrawnAt' => $article->withdrawn_at,
            'sourceFilename' => $version->source_filename, 'warnings' => $version->import_warnings ?? [],
            'approvedAt' => $version->approved_at?->toIso8601String(),
            'indexedAt' => $version->indexed_at?->toIso8601String(), 'revision' => $this->revision($article, $version),
            'mode' => config('rag.mode'),
        ];
    }

    private function revision(KnowledgeArticle $article, KnowledgeArticleVersion $version): string
    {
        return hash('sha256', json_encode([$version->id, $version->content_hash, $version->status, $article->visibility, $article->category_id], JSON_THROW_ON_ERROR));
    }

    private function checkRevision(KnowledgeArticle $article, KnowledgeArticleVersion $version, string $revision): void
    {
        if (! hash_equals($this->revision($article, $version), $revision)) {
            throw new ApiException(409, 'DOCUMENT_CHANGED', 'Tài liệu đã thay đổi. Tải lại bản xem trước và kiểm tra trước khi duyệt.');
        }
    }

    private function sameUpload(KnowledgeArticleVersion $version, Request $request, string $checksum): void
    {
        if ($version->created_by !== $request->user()->id || ! hash_equals($version->source_sha256 ?? '', $checksum)) {
            throw new ApiException(409, 'IMPORT_KEY_CONFLICT', 'Mã lần tải đã được dùng cho tài liệu khác. Hãy chọn lại file.');
        }
    }

    private function validateInput(Request $request, array $rules): array
    {
        $validator = Validator::make($request->all(), $rules);
        if ($validator->fails()) {
            throw new ApiException(422, 'VALIDATION_ERROR', $validator->errors()->first());
        }

        return $validator->validated();
    }
}
