<?php

namespace Tests\Unit\Rag;

use App\Services\Rag\AnswerValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AnswerValidatorTest extends TestCase
{
    #[DataProvider('answers')]
    public function test_answer_contract_and_source_references(array $answer, bool $expected, array $sourceIds = ['s1', 's2']): void
    {
        self::assertSame($expected, (new AnswerValidator)->isValid($answer, $sourceIds));
    }

    public static function answers(): iterable
    {
        $part = ['text' => 'Mở ứng dụng VPN.', 'sourceIds' => ['s1']];
        $answer = ['outcome' => 'answered', 'parts' => [$part]];

        yield 'answer with known citation' => [$answer, true];
        yield 'multiple known citations' => [['outcome' => 'answered', 'parts' => [[...$part, 'sourceIds' => ['s1', 's2']]]], true];
        yield 'clarification without citations' => [['outcome' => 'needs_clarification', 'parts' => [[...$part, 'sourceIds' => []]]], true];
        yield 'handoff without sources' => [['outcome' => 'handoff', 'parts' => [[...$part, 'sourceIds' => []]]], true, []];
        yield 'answer must cite a source' => [['outcome' => 'answered', 'parts' => [[...$part, 'sourceIds' => []]]], false];
        yield 'answer cannot cite unknown source' => [['outcome' => 'answered', 'parts' => [[...$part, 'sourceIds' => ['s3']]]], false];
        yield 'one valid citation does not excuse invented citation' => [['outcome' => 'answered', 'parts' => [[...$part, 'sourceIds' => ['s1', 's9']]]], false];
        yield 'citations are checked for clarification too' => [['outcome' => 'needs_clarification', 'parts' => [[...$part, 'sourceIds' => ['s9']]]], false];
        yield 'citations are checked for handoff too' => [['outcome' => 'handoff', 'parts' => [[...$part, 'sourceIds' => ['s9']]]], false];
        yield 'citation IDs must be strings' => [['outcome' => 'answered', 'parts' => [[...$part, 'sourceIds' => [1]]]], false, [1]];
        yield 'citation matching is strict' => [['outcome' => 'answered', 'parts' => [[...$part, 'sourceIds' => ['1']]]], false, [1]];
        yield 'null citation is invalid' => [['outcome' => 'answered', 'parts' => [[...$part, 'sourceIds' => [null]]]], false];
        yield 'missing outcome' => [['parts' => [$part]], false];
        yield 'unknown outcome' => [[...$answer, 'outcome' => 'success'], false];
        yield 'missing parts' => [['outcome' => 'answered'], false];
        yield 'parts must be array' => [[...$answer, 'parts' => 'invalid'], false];
        yield 'at least one part' => [[...$answer, 'parts' => []], false];
        yield 'ten parts allowed' => [[...$answer, 'parts' => array_fill(0, 10, $part)], true];
        yield 'eleven parts rejected' => [[...$answer, 'parts' => array_fill(0, 11, $part)], false];
        yield 'every part is validated' => [[...$answer, 'parts' => [$part, ['text' => 'Unsupported', 'sourceIds' => []]]], false];
        yield 'part must be object-shaped array' => [[...$answer, 'parts' => ['invalid']], false];
        yield 'missing text' => [[...$answer, 'parts' => [['sourceIds' => ['s1']]]], false];
        yield 'non-string text' => [[...$answer, 'parts' => [[...$part, 'text' => 123]]], false];
        yield 'empty text' => [[...$answer, 'parts' => [[...$part, 'text' => '']]], false];
        yield 'blank text' => [[...$answer, 'parts' => [[...$part, 'text' => " \n\t"]]], false];
        yield 'text limit counts unicode characters' => [[...$answer, 'parts' => [[...$part, 'text' => str_repeat('ế', 5000)]]], true];
        yield 'text over limit' => [[...$answer, 'parts' => [[...$part, 'text' => str_repeat('ế', 5001)]]], false];
        yield 'missing source list' => [[...$answer, 'parts' => [['text' => 'Mở VPN.']]], false];
        yield 'source list must be array' => [[...$answer, 'parts' => [[...$part, 'sourceIds' => 's1']]], false];
    }
}
