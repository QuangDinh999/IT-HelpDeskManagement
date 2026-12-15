<?php

namespace App\Services\Rag;

final class AnswerValidator
{
    public function isValid(array $answer, array $ids): bool
    {
        if (! in_array($answer['outcome'] ?? '', ['answered', 'needs_clarification', 'handoff'], true)
            || ! is_array($answer['parts'] ?? null) || count($answer['parts']) < 1 || count($answer['parts']) > 10) {
            return false;
        }
        foreach ($answer['parts'] as $part) {
            if (! is_array($part) || ! is_string($part['text'] ?? null) || trim($part['text']) === '' || mb_strlen($part['text']) > 5000
                || ! is_array($part['sourceIds'] ?? null) || array_filter($part['sourceIds'], fn ($id) => ! is_string($id) || ! in_array($id, $ids, true))
                || $answer['outcome'] === 'answered' && count($part['sourceIds']) === 0) {
                return false;
            }
        }

        return true;
    }
}
