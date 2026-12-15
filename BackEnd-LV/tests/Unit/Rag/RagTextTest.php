<?php

namespace Tests\Unit\Rag;

use App\Services\Rag\RagText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RagTextTest extends TestCase
{
    #[DataProvider('questions')]
    public function test_search_terms_normalize_vietnamese_and_remove_noise(string $question, array $expected): void
    {
        self::assertSame($expected, RagText::terms($question));
    }

    public static function questions(): iterable
    {
        yield 'empty' => ['', []];
        yield 'punctuation' => ['?! ...', []];
        yield 'stop words' => ['Tôi muốn hỏi cách kết nối với VPN công ty', ['hoi', 'ket', 'noi', 'vpn']];
        yield 'document boilerplate and duplicates' => ['Tôi cần tài liệu hướng dẫn VPN công ty, VPN!', ['vpn']];
        yield 'wifi spelling variants' => ['Wi-Fi, WI FI và wifi', ['wifi']];
        yield 'accents and error code' => ['Cách sửa lỗi VPN 809 trên Windows 11?', ['sua', 'vpn', '809', 'windows', '11']];
        yield 'numbers stay exact' => ['OTP 000123, lỗi 809', ['otp', '000123', '809']];
        yield 'only noise' => ['Xin vui lòng giúp tôi với', []];
    }

    #[DataProvider('sensitiveText')]
    public function test_redaction_hides_secrets_and_preserves_the_question(string $input, string $expected): void
    {
        self::assertSame($expected, RagText::redact($input));
        self::assertSame($expected, RagText::redact($expected), 'Redaction must be idempotent.');
    }

    public static function sensitiveText(): iterable
    {
        yield 'vietnamese password' => ['VPN mật khẩu là secret123 không kết nối', 'VPN mật khẩu là [đã ẩn] không kết nối'];
        yield 'english password' => ['PASSWORD=secret123 VPN', 'PASSWORD=[đã ẩn] VPN'];
        yield 'otp and token' => ['otp: 123456 token is abcdef', 'otp: [đã ẩn] token is [đã ẩn]'];
        yield 'api key' => ['Kiểm tra sk-abcdefghijklmnop giúp tôi', 'Kiểm tra [đã ẩn] giúp tôi'];
        yield 'api key with token label' => ['token: sk-abcdefghijklmnop VPN', 'token: [đã ẩn] VPN'];
        yield 'jwt' => ['VPN eyJhbGciOiJIUzI1NiJ9.eyJzdWIiOjF9.signature lỗi', 'VPN [đã ẩn] lỗi'];
        yield 'ordinary troubleshooting' => ['VPN báo lỗi 809 trên Windows 11', 'VPN báo lỗi 809 trên Windows 11'];
    }

    public function test_answer_excerpt_removes_search_metadata_but_keeps_steps(): void
    {
        $content = "Từ khóa: VPN, mạng nội bộ\n\n1. Mở ứng dụng VPN.\n2. Nhập địa chỉ máy chủ.\n\nCâu hỏi thường gặp: Kết nối VPN thế nào?\n\n3. Xác nhận kết nối.";

        self::assertSame("1. Mở ứng dụng VPN.\n2. Nhập địa chỉ máy chủ.\n\n3. Xác nhận kết nối.", RagText::answerExcerpt($content));
        self::assertSame('Nhập Từ khóa: vào ô tìm kiếm.', RagText::answerExcerpt('Nhập Từ khóa: vào ô tìm kiếm.'));
        self::assertSame('', RagText::answerExcerpt('   '));
    }

    public function test_metadata_only_excerpt_falls_back_to_original_content(): void
    {
        self::assertSame('Từ khóa: VPN', RagText::answerExcerpt('  Từ khóa: VPN  '));
    }

    public function test_chunks_keep_intro_and_separate_topic_sections(): void
    {
        $chunks = RagText::chunks("Giới thiệu cẩm nang.\n\n## Kết nối VPN\n1. Mở ứng dụng.\n2. Đăng nhập.\n\n## Máy in\nChọn máy in phòng ban.");

        self::assertSame([
            ['section_key' => 'section-0', 'section_title' => 'Nội dung', 'content' => 'Giới thiệu cẩm nang.'],
            ['section_key' => 'section-1', 'section_title' => 'Kết nối VPN', 'content' => "1. Mở ứng dụng.\n2. Đăng nhập."],
            ['section_key' => 'section-2', 'section_title' => 'Máy in', 'content' => 'Chọn máy in phòng ban.'],
        ], $chunks);
    }

    #[DataProvider('paragraphLengths')]
    public function test_long_unicode_paragraphs_are_bounded_without_losing_content(int $length, int $expectedCount): void
    {
        $paragraph = str_repeat('ế', $length);
        $chunks = RagText::chunks("## Kết nối VPN\n".$paragraph);

        self::assertCount($expectedCount, $chunks);
        self::assertSame($paragraph, implode('', array_column($chunks, 'content')));
        foreach ($chunks as $chunk) {
            self::assertLessThanOrEqual(2400, mb_strlen($chunk['content']));
            self::assertSame('section-0', $chunk['section_key']);
            self::assertSame('Kết nối VPN', $chunk['section_title']);
        }
    }

    public static function paragraphLengths(): iterable
    {
        yield 'just below boundary' => [2399, 1];
        yield 'exact boundary' => [2400, 1];
        yield 'just above boundary' => [2401, 2];
        yield 'multiple chunks' => [7201, 4];
    }

    public function test_chunks_preserve_paragraphs_and_numbered_steps_when_they_fit(): void
    {
        $paragraphs = [str_repeat('a', 1500), str_repeat('b', 1200), "1. Mở VPN.\n2. Nhập tài khoản."];
        $chunks = RagText::chunks("## VPN\n".implode("\n\n", $paragraphs));

        self::assertCount(2, $chunks);
        self::assertSame(implode("\n\n", $paragraphs), implode("\n\n", array_column($chunks, 'content')));
        self::assertStringContainsString($paragraphs[2], $chunks[1]['content']);
    }

    public function test_section_titles_are_bounded_by_characters(): void
    {
        $chunks = RagText::chunks('## '.str_repeat('ế', 201)."\nNội dung hướng dẫn.");

        self::assertSame(str_repeat('ế', 200), $chunks[0]['section_title']);
        self::assertSame('Nội dung hướng dẫn.', $chunks[0]['content']);
    }

    public function test_blank_documents_have_no_chunks(): void
    {
        self::assertSame([], RagText::chunks(''));
        self::assertSame([], RagText::chunks(" \n\t\n "));
    }
}
