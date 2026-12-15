<?php

namespace App\Console\Commands;

use App\Jobs\IndexKnowledgeVersion;
use App\Models\KnowledgeArticle;
use App\Models\KnowledgeArticleVersion;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class IndexKnowledge extends Command
{
    protected $signature = 'rag:index {--sync : Lập chỉ mục ngay thay vì đưa vào queue}';

    protected $description = 'Lập chỉ mục các bài tri thức đã duyệt theo cấu hình RAG hiện tại';

    public function handle(): int
    {
        if (! in_array(config('rag.mode'), ['search', 'openai'], true)) {
            $this->error('RAG_MODE phải là search hoặc openai.');

            return self::FAILURE;
        }
        if (config('rag.mode') === 'openai' && ! config('rag.api_key')) {
            $this->error('Cần đặt OPENAI_API_KEY trong .env của backend.');

            return self::FAILURE;
        }
        $model = config('rag.mode') === 'openai' ? config('rag.embedding_model') : 'lexical-v1';
        $ids = [];
        foreach (KnowledgeArticle::whereNull('withdrawn_at')->orderBy('id')->get() as $article) {
            $id = DB::transaction(function () use ($article, $model) {
                KnowledgeArticle::lockForUpdate()->findOrFail($article->id);
                $version = KnowledgeArticleVersion::where('article_id', $article->id)->where('status', 'APPROVED')->orderByDesc('version_number')->first();
                if (! $version) {
                    return null;
                }
                $indexedModels = DB::table('knowledge_chunks')->where('article_version_id', $version->id)->distinct()->pluck('embedding_model')->all();
                if ($version->index_status === 'READY' && $indexedModels === [$model]) {
                    return null;
                }
                if ($version->index_status === 'READY') {
                    $copy = $version->replicate(['indexed_at']);
                    $copy->version_number = KnowledgeArticleVersion::where('article_id', $article->id)->max('version_number') + 1;
                    $copy->index_status = 'PENDING';
                    $copy->save();

                    return $copy->id;
                }

                return $version->id;
            });
            if ($id) {
                $ids[] = $id;
            }
        }
        foreach ($ids as $id) {
            try {
                $this->option('sync') ? IndexKnowledgeVersion::dispatchSync($id) : IndexKnowledgeVersion::dispatch($id);
                $this->line('Đã xử lý phiên bản #'.$id);
            } catch (\Throwable) {
                $this->error('Lập chỉ mục thất bại ở phiên bản #'.$id.'. Kiểm tra cấu hình/dịch vụ AI rồi chạy lại lệnh.');

                return self::FAILURE;
            }
        }
        $this->info(count($ids).' phiên bản đã được gửi xử lý. Chế độ '.$model.'.');

        return self::SUCCESS;
    }
}
