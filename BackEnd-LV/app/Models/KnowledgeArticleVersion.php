<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

class KnowledgeArticleVersion extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['keywords' => 'array', 'applies_to' => 'array', 'import_warnings' => 'array', 'approved_at' => 'datetime', 'indexed_at' => 'datetime'];
    }

    public function inputHash(): string
    {
        return hash('sha256', json_encode([$this->title, $this->content, $this->keywords, Arr::sortRecursive($this->applies_to)], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }
}
