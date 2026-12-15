<?php

namespace App\Services\Rag;

use App\Models\KnowledgeArticle;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class KnowledgeSearch
{
    public function __construct(private KnowledgeRanker $ranker) {}

    public function scope(User $user): Builder
    {
        return KnowledgeArticle::readableBy($user)
            ->join('knowledge_article_versions as v', function ($join) {
                $join->on('knowledge_articles.published_version_id', '=', 'v.id')->on('knowledge_articles.id', '=', 'v.article_id');
            })
            ->join('knowledge_chunks as c', 'c.article_version_id', '=', 'v.id')
            ->where('v.status', 'APPROVED')->where('v.index_status', 'READY')
            ->select(['c.id', 'c.content', 'c.chunk_index', 'c.section_key', 'c.section_title', 'v.title', 'v.keywords', 'v.applies_to', 'v.version_number', 'v.id as version_id', 'knowledge_articles.id as article_id'])
            ->toBase();
    }

    public function find(User $user, string $question, ?array $vector): array
    {
        $terms = array_slice(RagText::terms($question), 0, 40);
        if (! $terms) {
            return [];
        }
        $base = $this->scope($user);
        foreach (['Windows' => '/windows/i', 'macOS' => '/macos|mac os|macbook/i', 'Linux' => '/linux|ubuntu/i'] as $os => $pattern) {
            if (preg_match($pattern, $question)) {
                $base->where(fn ($query) => $query->whereNull('v.applies_to->os')->orWhere('v.applies_to->os', $os));
                break;
            }
        }
        preg_match_all('/\b\d{3,}\b/u', $question, $codes);
        foreach ($codes[0] as $code) {
            $base->where(fn ($query) => $query->where('c.content', 'like', '%'.$code.'%')
                ->orWhere('c.section_title', 'like', '%'.$code.'%')
                ->orWhere('v.title', 'like', '%'.$code.'%')
                ->orWhereRaw('CAST(v.keywords AS TEXT) LIKE ?', ['%'.$code.'%']));
        }
        if (DB::getDriverName() === 'pgsql') {
            $query = implode(' | ', array_map(fn ($term) => $term === 'wifi' ? '(wifi | (wi & fi))' : $term, $terms));
            $lexical = (clone $base)->whereRaw("c.search_vector @@ to_tsquery('simple', ?)", [$query])
                ->orderByRaw("ts_rank_cd(c.search_vector, to_tsquery('simple', ?)) DESC", [$query])->orderBy('c.id')->limit(80)->get()->all();
        } else {
            // SQLite is supported for isolated feature tests. Production uses PostgreSQL FTS.
            $lexical = (clone $base)->get()->filter(fn ($row) => count(array_intersect($terms, RagText::terms($row->title.' '.$row->section_title.' '.$row->keywords.' '.$row->content))) > 0)->values()->all();
        }
        $semantic = [];
        if ($vector !== null && DB::getDriverName() === 'pgsql') {
            $encoded = json_encode($vector, JSON_THROW_ON_ERROR);
            $semantic = (clone $base)->where('c.embedding_model', config('rag.embedding_model'))->whereNotNull('c.embedding')
                ->selectRaw('(c.embedding <=> ?::vector) AS semantic_distance', [$encoded])
                ->whereRaw('(c.embedding <=> ?::vector) < 0.65', [$encoded])
                ->orderByRaw('c.embedding <=> ?::vector', [$encoded])->limit(20)->get()->all();
        }
        $candidates = [];
        foreach ([...$lexical, ...$semantic] as $row) {
            $candidates[$row->id] = $row;
        }

        return $this->ranker->rank(array_values($candidates), $terms);
    }
}
