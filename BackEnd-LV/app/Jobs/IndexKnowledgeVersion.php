<?php

namespace App\Jobs;

use App\Models\KnowledgeArticle;
use App\Models\KnowledgeArticleVersion;
use App\Services\Rag\OpenAiGateway;
use App\Services\Rag\RagText;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class IndexKnowledgeVersion implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    public function __construct(public int $versionId)
    {
        $this->afterCommit();
    }

    public function backoff(): array
    {
        return [15, 60];
    }

    public function handle(OpenAiGateway $ai): void
    {
        Cache::lock('knowledge-index:'.$this->versionId, 75)->block(5, function () use ($ai) {
            $version = KnowledgeArticleVersion::findOrFail($this->versionId);
            if ($version->status !== 'APPROVED') {
                return;
            }
            $hash = $version->inputHash();
            if (! hash_equals($hash, $version->content_hash)) {
                throw new \RuntimeException('Nội dung đã duyệt thay đổi. Cần tạo và duyệt phiên bản mới.');
            }
            $model = config('rag.mode') === 'openai' ? config('rag.embedding_model') : 'lexical-v1';
            if ($version->index_status === 'READY') {
                return;
            }
            $version->update(['index_status' => 'PROCESSING']);
            try {
                $chunks = RagText::chunks($version->content);
                if (! $chunks || count($chunks) > 64) {
                    throw new \RuntimeException('Bài hướng dẫn cần từ 1 đến 64 đoạn.');
                }
                $inputs = array_map(fn ($chunk) => $version->title."\n".json_encode($version->applies_to, JSON_UNESCAPED_UNICODE)."\n".$chunk['section_title']."\n".$chunk['content'], $chunks);
                $vectors = $model === 'lexical-v1' ? [] : $ai->embeddings($inputs);
                DB::transaction(function () use ($version, $hash, $model, $chunks, $vectors) {
                    // All workers lock article first, then version to keep publication ordering consistent.
                    $article = KnowledgeArticle::lockForUpdate()->findOrFail($version->article_id);
                    $locked = KnowledgeArticleVersion::lockForUpdate()->findOrFail($version->id);
                    if ($locked->status !== 'APPROVED' || ! hash_equals($hash, $locked->inputHash())) {
                        throw new \RuntimeException('Phiên bản thay đổi trong khi lập chỉ mục.');
                    }
                    DB::table('knowledge_chunks')->where('article_version_id', $locked->id)->delete();
                    foreach ($chunks as $index => $chunk) {
                        $id = DB::table('knowledge_chunks')->insertGetId([
                            ...$chunk, 'article_version_id' => $locked->id, 'chunk_index' => $index,
                            'embedding_model' => $model, 'created_at' => now(),
                            'embedding' => isset($vectors[$index]) ? json_encode($vectors[$index], JSON_THROW_ON_ERROR) : null,
                        ]);
                        if (DB::getDriverName() === 'pgsql') {
                            $search = Str::ascii($locked->title.' '.implode(' ', $locked->keywords).' '.$chunk['section_title'].' '.$chunk['content']);
                            DB::update("UPDATE knowledge_chunks SET search_vector = to_tsvector('simple', ?) WHERE id = ?", [$search, $id]);
                        }
                    }
                    $locked->update(['index_status' => 'READY', 'indexed_at' => now()]);
                    $publishedNumber = KnowledgeArticleVersion::whereKey($article->published_version_id)->value('version_number') ?? 0;
                    if (! $article->withdrawn_at && $locked->version_number >= $publishedNumber) {
                        $article->update(['published_version_id' => $locked->id]);
                    }
                });
            } catch (\Throwable $exception) {
                $version->update(['index_status' => 'FAILED', 'indexed_at' => null]);
                throw $exception;
            }
        });
    }
}
