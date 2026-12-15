<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $postgres = DB::getDriverName() === 'pgsql';
        if ($postgres && ! DB::selectOne("SELECT 1 FROM pg_extension WHERE extname = 'vector'")) {
            throw new RuntimeException('Bật extension vector trong database trước khi chạy migration RAG.');
        }
        Schema::create('knowledge_articles', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->foreignId('category_id')->nullable()->constrained('categories')->restrictOnDelete();
            $table->string('visibility', 30)->default('SUPPORT_ONLY');
            $table->unsignedBigInteger('published_version_id')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('withdrawn_at')->nullable();
            $table->timestampsTz();
        });
        Schema::create('knowledge_article_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('article_id')->constrained('knowledge_articles')->restrictOnDelete();
            $table->integer('version_number');
            $table->string('title', 200);
            $table->text('content');
            $table->json('keywords');
            $table->json('applies_to');
            $table->char('content_hash', 64);
            $table->string('status', 20)->default('DRAFT');
            $table->string('index_status', 20)->default('PENDING');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('approved_at')->nullable();
            $table->timestampTz('indexed_at')->nullable();
            $table->timestampsTz();
            $table->unique(['article_id', 'version_number']);
            $table->unique(['article_id', 'id']);
        });
        Schema::create('knowledge_chunks', function (Blueprint $table) use ($postgres) {
            $table->id();
            $table->foreignId('article_version_id')->constrained('knowledge_article_versions')->cascadeOnDelete();
            $table->integer('chunk_index');
            $table->string('section_key', 150);
            $table->string('section_title', 200);
            $table->text('content');
            $table->string('embedding_model', 100);
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['article_version_id', 'chunk_index']);
            if (! $postgres) {
                $table->text('embedding')->nullable();
                $table->text('search_vector')->nullable();
            }
        });
        Schema::table('knowledge_articles', function (Blueprint $table) {
            $table->foreign(['id', 'published_version_id'])->references(['article_id', 'id'])->on('knowledge_article_versions')->restrictOnDelete();
        });
        if ($postgres) {
            DB::statement('ALTER TABLE knowledge_article_versions ALTER COLUMN keywords TYPE jsonb USING keywords::jsonb, ALTER COLUMN applies_to TYPE jsonb USING applies_to::jsonb');
            DB::statement('ALTER TABLE knowledge_chunks ADD COLUMN embedding vector(1536), ADD COLUMN search_vector tsvector');
            DB::statement('CREATE INDEX knowledge_chunks_search_gin ON knowledge_chunks USING gin(search_vector)');
            DB::statement("ALTER TABLE knowledge_articles ADD CHECK (visibility IN ('ALL_AUTHENTICATED', 'SUPPORT_ONLY'))");
            DB::statement("ALTER TABLE knowledge_article_versions ADD CHECK (version_number > 0), ADD CHECK (status IN ('DRAFT', 'APPROVED')), ADD CHECK (index_status IN ('PENDING','PROCESSING','READY','FAILED')), ADD CHECK (status <> 'APPROVED' OR (approved_by IS NOT NULL AND approved_at IS NOT NULL)), ADD CHECK (index_status <> 'READY' OR indexed_at IS NOT NULL)");
            DB::statement('ALTER TABLE knowledge_chunks ADD CHECK (chunk_index >= 0)');
        }
    }

    public function down(): void
    {
        Schema::table('knowledge_articles', function (Blueprint $table) {
            $table->dropForeign(['id', 'published_version_id']);
        });
        Schema::dropIfExists('knowledge_chunks');
        Schema::dropIfExists('knowledge_article_versions');
        Schema::dropIfExists('knowledge_articles');
    }
};
