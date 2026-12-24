<?php

namespace Tests\Feature;

use App\Jobs\IndexKnowledgeVersion;
use App\Models\KnowledgeArticle;
use App\Models\KnowledgeArticleVersion;
use App\Models\Role;
use App\Models\User;
use App\Services\JwtTokens;
use App\Services\Rag\OpenAiGateway;
use App\Support\ApiException;
use Database\Seeders\KnowledgeDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;
use ZipArchive;

class KnowledgeDocumentTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/admin/knowledge/documents';

    private User $admin;

    private array $temporaryFiles = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['helpdesk.admin_password' => 'test-password-only', 'rag.mode' => 'search', 'jwt.secret' => str_repeat('a', 32)]);
        $this->seed();
        $this->admin = User::where('username', 'admin')->firstOrFail();
    }

    protected function tearDown(): void
    {
        foreach ($this->temporaryFiles as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        parent::tearDown();
    }

    private function signIn(User $user): void
    {
        $this->withToken(app(JwtTokens::class)->issue($user, null)['accessToken']);
    }

    private function word(string $body, array $extra = [], string $name = 'Huong-dan-Zenith.docx'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'rag-docx-test-');
        $this->temporaryFiles[] = $path;
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>');
        $zip->addFromString('word/document.xml', '<?xml version="1.0"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'.$body.'</w:body></w:document>');
        foreach ($extra as $entry => $content) {
            $zip->addFromString($entry, $content);
        }
        $zip->close();

        return new UploadedFile($path, $name, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', null, true);
    }

    private function body(): string
    {
        return '<w:p><w:r><w:t>Giới thiệu zenithdocxunique.</w:t></w:r></w:p>'
            .'<w:p><w:pPr><w:pStyle w:val="Heading1"/></w:pPr><w:r><w:t>Quy trình Zenith</w:t></w:r></w:p>'
            .'<w:p><w:r><w:t>Để dùng zenithdocxunique, </w:t></w:r><w:r><w:t>gửi mã máy đến bộ phận IT.</w:t></w:r></w:p>'
            .'<w:tbl><w:tr><w:tc><w:p><w:r><w:t>Bước tiếp theo</w:t></w:r></w:p></w:tc><w:tc><w:p><w:r><w:t>Chờ xác nhận</w:t></w:r></w:p></w:tc></w:tr></w:tbl>';
    }

    // TC-DOC-03
    public function test_only_admin_can_upload_preview_edit_list_and_approve(): void
    {
        $this->getJson(self::URL)->assertUnauthorized();
        foreach (['EMPLOYEE', 'TECHNICIAN'] as $role) {
            $user = User::factory()->create();
            $user->roles()->sync([Role::where('name', $role)->firstOrFail()->id]);
            $this->signIn($user);
            $this->getJson(self::URL)->assertForbidden();
            $this->post(self::URL, ['file' => $this->word($this->body()), 'importKey' => (string) Str::uuid()], ['Accept' => 'application/json'])->assertForbidden();
            $this->getJson(self::URL.'/1')->assertForbidden();
            $this->patchJson(self::URL.'/1/draft', [])->assertForbidden();
            $this->postJson(self::URL.'/1/approve', [])->assertForbidden();
        }
        $this->assertDatabaseCount('knowledge_articles', 0);
    }

    // TC-DOC-01 and TC-DOC-02
    public function test_upload_preview_review_approval_and_chatbot_citations(): void
    {
        $this->signIn($this->admin);
        $key = (string) Str::uuid();
        $file = $this->word($this->body(), ['word/footer1.xml' => '<footer/>']);
        $draft = $this->post(self::URL, ['file' => $file, 'importKey' => $key], ['Accept' => 'application/json'])->assertCreated()
            ->assertJsonPath('data.status', 'DRAFT')->assertJsonPath('data.visibility', 'SUPPORT_ONLY')
            ->assertJsonCount(1, 'data.warnings')->json('data');
        $this->assertStringContainsString('Giới thiệu zenithdocxunique.', $draft['content']);
        $this->assertStringContainsString('## Quy trình Zenith', $draft['content']);
        $this->assertStringContainsString('Bước tiếp theo | Chờ xác nhận', $draft['content']);
        $this->assertDatabaseCount('knowledge_chunks', 0);
        $this->post(self::URL, ['file' => $file, 'importKey' => $key], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.articleId', $draft['articleId']);
        $this->assertDatabaseCount('knowledge_articles', 1);
        $this->getJson(self::URL.'?page=0&size=10')->assertOk()->assertJsonPath('page.totalElements', 1)->assertJsonPath('data.0.articleId', $draft['articleId']);
        $this->post(self::URL, ['file' => $this->word('<w:p><w:r><w:t>Different content</w:t></w:r></w:p>'), 'importKey' => $key], ['Accept' => 'application/json'])->assertConflict();
        $this->postJson('/api/v1/assistant/answers', ['question' => 'zenithdocxunique'])->assertJsonPath('data.outcome', 'handoff');
        $edited = $this->patchJson(self::URL.'/'.$draft['articleId'].'/draft', [
            'revision' => $draft['revision'], 'title' => 'Tài liệu Zenith đã duyệt', 'content' => $draft['content'],
            'visibility' => 'ALL_AUTHENTICATED', 'keywords' => ['zenithdocxunique'], 'os' => null,
        ])->assertOk()->json('data');
        $this->postJson(self::URL.'/'.$draft['articleId'].'/approve', ['revision' => $draft['revision']])->assertConflict();
        $ready = $this->postJson(self::URL.'/'.$draft['articleId'].'/approve', ['revision' => $edited['revision']])->assertOk()
            ->assertJsonPath('data.status', 'APPROVED')->assertJsonPath('data.indexStatus', 'READY')->json('data');
        $this->assertEquals($ready['versionId'], $ready['publishedVersionId']);
        $this->patchJson(self::URL.'/'.$draft['articleId'].'/draft', [
            'revision' => $ready['revision'], 'title' => 'Overwrite', 'content' => 'Changed',
            'visibility' => 'ALL_AUTHENTICATED', 'keywords' => [],
        ])->assertConflict();
        $employee = User::factory()->create();
        $this->signIn($employee);
        $this->postJson('/api/v1/assistant/answers', ['question' => 'zenithdocxunique'])->assertOk()->assertJsonPath('data.outcome', 'answered')
            ->assertJsonPath('data.sources.0.articleId', $draft['articleId'])->assertJsonPath('data.sources.0.title', 'Tài liệu Zenith đã duyệt');
        $this->getJson('/api/v1/knowledge/articles/'.$draft['articleId'])->assertOk()->assertJsonPath('data.sections.0.content', 'Giới thiệu zenithdocxunique.');
    }

    public function test_internal_document_stays_private_and_indexing_can_be_retried(): void
    {
        $this->signIn($this->admin);
        $draft = $this->post(self::URL, ['file' => $this->word($this->body()), 'importKey' => (string) Str::uuid()], ['Accept' => 'application/json'])->assertCreated()->json('data');
        config(['rag.mode' => 'openai', 'rag.api_key' => 'test-only']);
        Http::fake(['api.openai.com/*' => Http::response([], 503)]);
        $version = KnowledgeArticleVersion::findOrFail($draft['versionId']);
        $version->update(['status' => 'APPROVED', 'approved_by' => $this->admin->id, 'approved_at' => now()]);
        try {
            (new IndexKnowledgeVersion($version->id))->handle(app(OpenAiGateway::class));
            $this->fail('Expected provider failure.');
        } catch (ApiException) {
            $this->assertNull(KnowledgeArticle::findOrFail($draft['articleId'])->published_version_id);
        }
        config(['rag.mode' => 'search']);
        $fresh = $this->getJson(self::URL.'/'.$draft['articleId'])->assertOk()->assertJsonPath('data.indexStatus', 'FAILED')->json('data');
        $this->postJson(self::URL.'/'.$draft['articleId'].'/approve', ['revision' => $fresh['revision']])->assertOk()->assertJsonPath('data.indexStatus', 'READY');
        $chunks = DB::table('knowledge_chunks')->count();
        $this->postJson(self::URL.'/'.$draft['articleId'].'/approve', ['revision' => $fresh['revision']])->assertOk();
        $this->assertSame($chunks, DB::table('knowledge_chunks')->count());
        $this->signIn(User::factory()->create());
        $this->postJson('/api/v1/assistant/answers', ['question' => 'zenithdocxunique'])->assertOk()->assertJsonPath('data.outcome', 'handoff');
        $this->getJson('/api/v1/knowledge/articles/'.$draft['articleId'])->assertNotFound();
    }

    // TC-RAG-02 and TC-RAG-07
    public function test_uploaded_manual_answers_the_right_section_without_mixing_other_topics(): void
    {
        $this->seed(KnowledgeDemoSeeder::class);
        $this->artisan('rag:index --sync')->assertSuccessful();
        $this->signIn($this->admin);
        $paragraph = fn (string $text, bool $heading = false) => '<w:p>'.($heading ? '<w:pPr><w:pStyle w:val="Heading1"/></w:pPr>' : '')
            .'<w:r><w:t>'.htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8').'</w:t></w:r></w:p>';
        $body = $paragraph('CẨM NANG IT HELPDESK')
            .$paragraph('KB-002 | Không kết nối được Wi-Fi hoặc Wi-Fi chập chờn', true)
            .$paragraph('Từ khóa: wifi, wireless, mất sóng, mạng chậm')
            .$paragraph('Câu hỏi thường gặp: Máy không thấy Wi-Fi công ty hoặc kết nối nhưng không vào mạng?')
            .$paragraph('Các bước: Chọn mạng được IT cấp, kiểm tra sóng và không bỏ qua cảnh báo xác thực.')
            .$paragraph('03 | Truy cập từ xa', true)
            .$paragraph('KB-003 | Kết nối VPN công ty', true)
            .$paragraph('Từ khóa: VPN, remote access, tunnel')
            .$paragraph('Câu hỏi thường gặp: Cách kết nối VPN để truy cập công ty?')
            .$paragraph('Các bước tự xử lý:')
            .$paragraph('1. Kiểm tra Internet. Mở [VPN_CLIENT] và chọn [VPN_PROFILE] do IT cấp.')
            .$paragraph('2. Đăng nhập bằng tài khoản được cấp, xác nhận MFA. Không chia sẻ OTP.')
            .$paragraph('Xác nhận kết quả: VPN báo Connected; ngắt VPN khi hoàn thành.')
            .$paragraph('KB-004 | Kết nối máy chủ test-lab', true)
            .$paragraph('Các bước: Lấy [TEST_LAB_HOST] từ IT và xác nhận quyền test-lab trước khi truy cập.')
            .$paragraph('KB-005 | Kết nối qua Remote Desktop RDP', true)
            .$paragraph('Các bước: Chỉ dùng RDP khi được cấp phép; chạy mstsc để vào test-lab qua VPN.')
            .$paragraph('05 | Máy in và máy scan', true)
            .$paragraph('KB-008 | Thêm máy in hoặc không scan được tài liệu', true)
            .$paragraph('Từ khóa: scanner, scan, máy photocopy')
            .$paragraph('Các bước: Chọn đúng đích scan được cấp phép, đặt giấy rồi scan thử một trang.');
        $draft = $this->post(self::URL, ['file' => $this->word($body, [], 'IT_Helpdesk_Knowledge_Base_RAG.docx'), 'importKey' => (string) Str::uuid()], ['Accept' => 'application/json'])
            ->assertCreated()->json('data');
        $ready = $this->postJson(self::URL.'/'.$draft['articleId'].'/approve', ['revision' => $draft['revision']])->assertOk()->json('data');
        $this->assertSame('SUPPORT_ONLY', $ready['visibility']);
        foreach (['cách kết nối với vpn công ty', 'cach ket noi voi VPN cong ty', 'Cách kết nối VPN trên Windows 11', 'Hướng dẫn KB-003'] as $question) {
            $response = $this->postJson('/api/v1/assistant/answers', ['question' => $question])->assertOk();
            $this->assertSame('answered', $response->json('data.outcome'), $question);
            $answer = $response->assertJsonCount(1, 'data.sources')
                ->assertJsonPath('data.sources.0.articleId', $draft['articleId'])
                ->assertJsonPath('data.sources.0.sectionTitle', 'KB-003 | Kết nối VPN công ty')->json('data');
            $text = implode("\n", array_column($answer['parts'], 'text'));
            $this->assertStringContainsString('[VPN_CLIENT]', $text);
            $this->assertStringNotContainsString('809', $text);
            $this->assertStringNotContainsString('mstsc', $text);
            $this->assertStringNotContainsString('Từ khóa:', $text);
            $this->assertStringNotContainsString('Câu hỏi thường gặp:', $text);
        }
        $this->postJson('/api/v1/assistant/answers', ['question' => 'Không scan được tài liệu thì làm sao?'])->assertOk()
            ->assertJsonPath('data.outcome', 'answered')->assertJsonPath('data.sources.0.sectionTitle', 'KB-008 | Thêm máy in hoặc không scan được tài liệu');
        $this->postJson('/api/v1/assistant/answers', ['question' => 'Máy không thấy Wi-Fi công ty hoặc kết nối nhưng không vào mạng?'])->assertOk()
            ->assertJsonPath('data.outcome', 'answered')->assertJsonPath('data.sources.0.articleId', $draft['articleId'])
            ->assertJsonPath('data.sources.0.sectionTitle', 'KB-002 | Không kết nối được Wi-Fi hoặc Wi-Fi chập chờn');
        $this->postJson('/api/v1/assistant/answers', ['question' => 'cách kết nối Kubernetes NebulaCloud'])->assertOk()
            ->assertJsonPath('data.outcome', 'handoff')->assertJsonCount(0, 'data.sources');
        $employee = User::factory()->create();
        $this->signIn($employee);
        $this->postJson('/api/v1/assistant/answers', ['question' => 'cách kết nối với vpn công ty'])->assertOk()
            ->assertJsonPath('data.outcome', 'handoff')->assertJsonCount(0, 'data.sources');
        $this->getJson('/api/v1/knowledge/articles/'.$draft['articleId'])->assertNotFound();
        // Publication visibility is an admin decision; searching never changes it.
        KnowledgeArticle::whereKey($draft['articleId'])->update(['visibility' => 'ALL_AUTHENTICATED']);
        $this->postJson('/api/v1/assistant/answers', ['question' => 'cách kết nối với vpn công ty'])->assertOk()
            ->assertJsonPath('data.outcome', 'answered')->assertJsonPath('data.sources.0.articleId', $draft['articleId']);
    }

    // TC-DOC-04 and TC-DOC-05
    public function test_invalid_or_unsafe_docx_never_creates_a_draft(): void
    {
        $this->signIn($this->admin);
        $invalid = [
            UploadedFile::fake()->create('fake.docx', 1),
            UploadedFile::fake()->create('large.docx', 10241),
            $this->word($this->body(), [], 'wrong.pdf'),
            $this->word('<w:p><w:r><w:drawing/></w:r></w:p>'),
            $this->word($this->body(), ['word/vbaProject.bin' => 'macro']),
            $this->word($this->body(), ['word/document.xml' => '<!DOCTYPE x [<!ENTITY x SYSTEM "file:///does-not-exist">]><x>&x;</x>']),
            $this->word($this->body(), ['word/document.xml' => str_repeat('a', 8 * 1024 * 1024 + 1)]),
        ];
        foreach ($invalid as $file) {
            $this->post(self::URL, ['file' => $file, 'importKey' => (string) Str::uuid()], ['Accept' => 'application/json'])->assertUnprocessable();
        }
        $this->assertDatabaseCount('knowledge_articles', 0);
    }

    public function test_tc_doc_06_second_admin_cannot_overwrite_a_newer_draft_revision(): void
    {
        $otherAdmin = User::factory()->create();
        $otherAdmin->roles()->sync([Role::where('name', 'ADMIN')->firstOrFail()->id]);
        $this->signIn($this->admin);
        $draft = $this->post(self::URL, [
            'file' => $this->word($this->body()), 'importKey' => (string) Str::uuid(),
        ], ['Accept' => 'application/json'])->assertCreated()->json('data');
        $document = self::URL.'/'.$draft['articleId'];

        $this->signIn($otherAdmin);
        $staleRevision = $this->getJson($document)->assertOk()->json('data.revision');
        $this->assertSame($draft['revision'], $staleRevision);
        $payload = ['revision' => $staleRevision, 'title' => 'QA cập nhật A', 'content' => $draft['content'],
            'visibility' => 'SUPPORT_ONLY', 'keywords' => ['zenithdocxunique']];

        $this->signIn($this->admin);
        $currentRevision = $this->patchJson($document.'/draft', $payload)->assertOk()->json('data.revision');
        $this->assertNotSame($staleRevision, $currentRevision);

        $this->signIn($otherAdmin);
        $this->patchJson($document.'/draft', [...$payload, 'title' => 'QA cập nhật B'])
            ->assertConflict()->assertJsonPath('code', 'DOCUMENT_CHANGED');
        $this->getJson($document)->assertOk()->assertJsonPath('data.revision', $currentRevision)
            ->assertJsonPath('data.title', 'QA cập nhật A');
    }
}
