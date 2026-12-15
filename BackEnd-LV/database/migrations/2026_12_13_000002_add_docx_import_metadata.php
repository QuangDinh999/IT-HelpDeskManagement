<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('knowledge_article_versions', function (Blueprint $table) {
            $table->string('source_filename')->nullable();
            $table->char('source_sha256', 64)->nullable();
            $table->uuid('import_key')->nullable()->unique();
            $table->json('import_warnings')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('knowledge_article_versions', function (Blueprint $table) {
            $table->dropUnique(['import_key']);
            $table->dropColumn(['source_filename', 'source_sha256', 'import_key', 'import_warnings']);
        });
    }
};
