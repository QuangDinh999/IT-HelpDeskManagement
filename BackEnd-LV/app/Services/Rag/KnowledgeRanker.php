<?php

namespace App\Services\Rag;

use Illuminate\Support\Str;

final class KnowledgeRanker
{
    /** @param array<int, object> $rows Candidate chunks from lexical/semantic retrieval. */
    public function rank(array $rows, array $terms): array
    {
        // Connection/help words alone cannot identify a topic. Prefer the actual
        // section heading over a passing mention elsewhere in a long Word file.
        $generic = ['ket', 'noi', 'thong', 'tin', 'su', 'dung', 'truy', 'cap', 'bo', 'sung', 'it', 'ho', 'tro', 'windows', 'macos', 'mac', 'os', 'macbook', 'linux', 'ubuntu'];
        if (! array_diff($terms, $generic)) {
            return [];
        }
        $documents = [];
        foreach ($rows as $row) {
            preg_match('/^Từ khóa:\s*([^\n]+)/mu', $row->content, $keywords);
            preg_match('/^Câu hỏi thường gặp:\s*([^\n]+)/mu', $row->content, $faq);
            $documents[$row->id] = [
                'heading' => RagText::terms($row->section_title),
                'title' => RagText::terms($row->title),
                'body' => RagText::terms($row->content),
                'keywords' => RagText::terms($row->keywords.' '.($keywords[1] ?? '')),
                'faq' => RagText::terms($faq[1] ?? ''),
            ];
        }
        $weights = [];
        foreach ($terms as $term) {
            $frequency = count(array_filter($documents, fn ($fields) => in_array($term, array_merge(...array_values($fields)), true)));
            $weights[$term] = in_array($term, $generic, true) || ctype_digit((string) $term) && strlen((string) $term) < 3
                ? 0.15 : 1 + log((count($rows) + 1) / ($frequency + 1));
        }
        $ranked = [];
        foreach ($rows as $row) {
            if (trim($row->content) === trim($row->section_title)) {
                continue;
            }
            // Do not turn a general VPN question into an error-809 procedure.
            preg_match_all('/\b\d{3,}\b/', $row->title.' '.$row->section_title, $titleCodes);
            if (preg_match('/\b(?:loi|error|vpn)\b.{0,24}\b\d{3,}\b/i', Str::ascii($row->title.' '.$row->section_title))
                && ! array_intersect($titleCodes[0], $terms)) {
                continue;
            }
            $fields = $documents[$row->id];
            $matched = array_intersect($terms, array_merge(...array_values($fields)));
            $coverage = array_sum(array_intersect_key($weights, array_flip($matched))) / array_sum($weights);
            $semantic = isset($row->semantic_distance) ? max(0, 1 - (float) $row->semantic_distance) : 0;
            if ($coverage < 0.6 && $semantic < 0.7) {
                continue;
            }
            $score = $coverage + $semantic * 3;
            foreach (['heading' => 6, 'title' => 3, 'keywords' => 4, 'faq' => 4, 'body' => 1] as $field => $boost) {
                $overlap = array_intersect($terms, $fields[$field]);
                $score += $boost * array_sum(array_intersect_key($weights, array_flip($overlap)));
            }
            $ranked[] = ['row' => $row, 'score' => $score];
        }
        usort($ranked, fn ($a, $b) => ($b['score'] <=> $a['score']) ?: ($a['row']->id <=> $b['row']->id));
        $minimum = ($ranked[0]['score'] ?? 0) * 0.5;
        $ranked = array_values(array_filter($ranked, fn ($item) => $item['score'] >= $minimum));

        return array_map(fn ($item) => $item['row'], array_slice($ranked, 0, 5));
    }
}
