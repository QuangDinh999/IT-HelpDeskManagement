<?php

namespace Tests\Unit\Rag;

use App\Services\Rag\KnowledgeRanker;
use App\Services\Rag\RagText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class KnowledgeRankerTest extends TestCase
{
    public function test_general_vpn_question_uses_connection_guide_and_excludes_error_809(): void
    {
        $guide = $this->row(1, 'Kết nối VPN công ty', 'Mở ứng dụng VPN và nhập địa chỉ máy chủ.');
        $error = $this->row(2, 'Khắc phục lỗi VPN 809', 'Kết nối VPN: kiểm tra tường lửa khi có lỗi 809.');
        $printer = $this->row(3, 'Cài đặt máy in', 'Chọn máy in phòng ban.');

        self::assertSame([$guide], $this->rank([$error, $printer, $guide], 'Cách kết nối với VPN công ty'));
    }

    public function test_explicit_error_code_selects_the_matching_error_guide(): void
    {
        $error809 = $this->row(2, 'Lỗi VPN 809', 'Kiểm tra tường lửa và kết nối VPN khi báo lỗi 809.');
        $error691 = $this->row(3, 'Lỗi VPN 691', 'Kiểm tra tài khoản VPN khi báo lỗi 691.');

        self::assertSame([$error809], $this->rank([$error691, $error809], 'VPN lỗi 809'));
    }

    public function test_topic_heading_beats_a_passing_mention_in_another_section(): void
    {
        $printer = $this->row(1, 'Máy in', 'Nếu làm từ xa hãy kiểm tra VPN trước khi dùng máy in.');
        $vpn = $this->row(2, 'VPN', 'Mở ứng dụng VPN rồi đăng nhập.');

        self::assertSame($vpn, $this->rank([$printer, $vpn], 'VPN')[0]);
    }

    public function test_heading_only_chunks_never_become_an_answer(): void
    {
        $heading = $this->row(1, 'VPN', 'VPN', ['semantic_distance' => 0.01]);

        self::assertSame([], $this->rank([$heading], 'VPN'));
    }

    #[DataProvider('ambiguousQuestions')]
    public function test_no_candidates_for_empty_generic_or_unrelated_questions(string $question): void
    {
        self::assertSame([], $this->rank([$this->row(1, 'VPN', 'Kết nối VPN trên Windows.')], $question));
    }

    public static function ambiguousQuestions(): iterable
    {
        yield 'empty' => [''];
        yield 'generic connection only' => ['Cách kết nối công ty'];
        yield 'os alone is not a topic' => ['Windows'];
        yield 'unrelated topic' => ['Món ăn trưa'];
    }

    public function test_no_rows_is_safe_even_with_meaningful_query_terms(): void
    {
        self::assertSame([], $this->rank([], 'VPN'));
    }

    #[DataProvider('metadataFields')]
    public function test_keywords_and_faq_help_find_a_guide_with_a_different_heading(string $field, string $value): void
    {
        $guide = $this->row(1, 'Truy cập từ xa', 'Mở ứng dụng rồi nhập địa chỉ máy chủ.', [$field => $value]);

        self::assertSame([$guide], $this->rank([$guide], 'VPN'));
    }

    public static function metadataFields(): iterable
    {
        yield 'article keywords' => ['keywords', '["VPN"]'];
        yield 'imported section keywords' => ['content', "Từ khóa: VPN\n\nMở ứng dụng rồi đăng nhập."];
        yield 'imported section faq' => ['content', "Câu hỏi thường gặp: Kết nối VPN công ty thế nào?\n\nMở ứng dụng rồi đăng nhập."];
    }

    public function test_strong_semantic_match_can_retrieve_different_wording_but_weak_match_cannot(): void
    {
        $strong = $this->row(1, 'Truy cập từ xa', 'Mở ứng dụng và nhập máy chủ.', ['semantic_distance' => 0.2]);
        $weak = $this->row(2, 'Máy in', 'Chọn thiết bị trong danh sách.', ['semantic_distance' => 0.6]);

        self::assertSame([$strong], $this->rank([$weak, $strong], 'VPN'));
    }

    public function test_ties_are_deterministic_and_result_count_is_bounded(): void
    {
        $rows = array_map(fn ($id) => $this->row($id, 'VPN', 'Mở ứng dụng VPN.'), [7, 2, 6, 1, 4, 3, 5]);
        $ranked = $this->rank($rows, 'VPN');

        self::assertSame([1, 2, 3, 4, 5], array_column($ranked, 'id'));
        self::assertSame($ranked, $this->rank(array_reverse($rows), 'VPN'));
    }

    public function test_low_quality_passing_matches_do_not_fill_the_context(): void
    {
        $primary = $this->row(1, 'Kết nối VPN', 'Mở ứng dụng VPN để kết nối.');
        $passing = $this->row(2, 'Máy in', 'Chỉ dùng được nếu kết nối VPN hoạt động.');

        self::assertSame([$primary], $this->rank([$passing, $primary], 'Kết nối VPN'));
    }

    private function rank(array $rows, string $question): array
    {
        return (new KnowledgeRanker)->rank($rows, RagText::terms($question));
    }

    private function row(int $id, string $heading, string $content, array $overrides = []): object
    {
        return (object) array_replace([
            'id' => $id,
            'title' => 'Cẩm nang IT',
            'section_title' => $heading,
            'content' => $content,
            'keywords' => '[]',
        ], $overrides);
    }
}
