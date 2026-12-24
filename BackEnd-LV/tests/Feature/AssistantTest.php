<?php

namespace Tests\Feature;

use App\Jobs\IndexKnowledgeVersion;
use App\Models\Category;
use App\Models\KnowledgeArticle;
use App\Models\KnowledgeArticleVersion;
use App\Models\Role;
use App\Models\User;
use App\Services\JwtTokens;
use App\Support\ApiException;
use Database\Seeders\KnowledgeDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AssistantTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $employee;

    protected function setUp(): void
    {
        parent::setUp();
        config(['helpdesk.admin_password' => 'test-password-only', 'rag.mode' => 'search', 'jwt.secret' => str_repeat('a', 32)]);
        $this->seed();
        $this->admin = User::where('username', 'admin')->firstOrFail();
        $this->employee = User::factory()->create();
        $this->seed(KnowledgeDemoSeeder::class);
        $this->artisan('rag:index --sync')->assertSuccessful();
    }

    private function token(User $user): string
    {
        return app(JwtTokens::class)->issue($user, null)['accessToken'];
    }

    // TC-RAG-01 and TC-RAG-07
    public function test_sources_respect_roles_withdrawal_and_published_version(): void
    {
        $this->postJson('/api/v1/assistant/answers', ['question' => 'VPN 809'])->assertUnauthorized();
        $token = $this->token($this->employee);
        $response = $this->withToken($token)->postJson('/api/v1/assistant/answers', ['question' => 'VPN 809 Windows']);
        $article = KnowledgeArticle::where('code', 'KB-DEMO-VPN-WINDOWS')->firstOrFail();
        $response->assertOk()->assertJsonPath('data.mode', 'search')->assertJsonPath('data.outcome', 'answered')
            ->assertJsonPath('data.sources.0.articleId', $article->id);
        $this->getJson('/api/v1/knowledge/articles/'.$article->id)->assertOk();
        $internal = KnowledgeArticle::where('visibility', 'SUPPORT_ONLY')->firstOrFail();
        foreach ($response->json('data.sources') as $source) {
            $this->assertNotEquals($internal->id, $source['articleId']);
        }
        $this->getJson('/api/v1/knowledge/articles/'.$internal->id)->assertNotFound();
        $this->withToken($this->token($this->admin))->getJson('/api/v1/knowledge/articles/'.$internal->id)->assertOk();
        $this->getJson('/api/v1/knowledge/articles/'.$article->id.'?version=999')->assertNotFound();
        $article->update(['withdrawn_at' => now()]);
        $this->getJson('/api/v1/knowledge/articles/'.$article->id)->assertNotFound();
        $this->withToken($token)->postJson('/api/v1/assistant/answers', ['question' => 'VPN 809'])->assertOk()->assertJsonPath('data.outcome', 'handoff');
    }

    // TC-RAG-06
    public function test_technician_cannot_use_chatbot_sources_or_create_tickets_and_admin_keeps_access(): void
    {
        $techRole = Role::where('name', 'TECHNICIAN')->firstOrFail()->id;
        $employeeRole = Role::where('name', 'EMPLOYEE')->firstOrFail()->id;
        $technician = User::factory()->create();
        $article = KnowledgeArticle::where('code', 'KB-DEMO-VPN-WINDOWS')->firstOrFail();
        $payload = ['title' => 'Unauthorized technician request', 'description' => 'Must not be saved',
            'categoryId' => Category::where('code', 'PRINTER')->firstOrFail()->id, 'priority' => 'MEDIUM'];
        Http::fake();
        config(['rag.mode' => 'openai', 'rag.api_key' => 'test-only']);
        foreach ([[$techRole], [$techRole, $employeeRole]] as $roles) {
            $technician->roles()->sync($roles);
            $this->withToken($this->token($technician));
            $this->postJson('/api/v1/assistant/answers', ['question' => 'VPN 809 Windows'])->assertForbidden()->assertJsonPath('code', 'ACCESS_DENIED');
            $this->postJson('/api/v1/assistant/answers', [])->assertForbidden();
            $this->getJson('/api/v1/knowledge/articles/'.$article->id)->assertForbidden();
            $this->postJson('/api/v1/tickets', $payload)->assertForbidden();
            $this->postJson('/api/v1/tickets', [])->assertForbidden();
            $this->getJson('/api/v1/tickets')->assertOk();
        }
        Http::assertNothingSent();
        $this->assertDatabaseCount('tickets', 0);
        $this->assertDatabaseCount('ticket_histories', 0);

        config(['rag.mode' => 'search']);
        $this->withToken($this->token($this->employee))->postJson('/api/v1/tickets', $payload)->assertCreated();
        $this->postJson('/api/v1/assistant/answers', ['question' => 'VPN 809 Windows'])->assertOk();
        $this->getJson('/api/v1/knowledge/articles/'.$article->id)->assertOk();
        $this->admin->roles()->attach($techRole);
        $this->withToken($this->token($this->admin))->postJson('/api/v1/tickets', $payload)->assertCreated();
        $this->postJson('/api/v1/assistant/answers', ['question' => 'VPN 809 Windows'])->assertOk();
        $this->getJson('/api/v1/knowledge/articles/'.$article->id)->assertOk();
    }

    // TC-RAG-03 and TC-RAG-04
    public function test_handoff_redaction_validation_and_repeatable_indexing(): void
    {
        $this->withToken($this->token($this->employee));
        $this->postJson('/api/v1/assistant/answers', ['question' => '   '])->assertUnprocessable();
        $this->postJson('/api/v1/assistant/answers', ['question' => str_repeat('a', 2001)])->assertUnprocessable();
        $this->postJson('/api/v1/assistant/answers', ['question' => 'VPN 999'])->assertOk()
            ->assertJsonPath('data.outcome', 'handoff')->assertJsonCount(0, 'data.sources');
        $this->postJson('/api/v1/assistant/answers', ['question' => 'VPN 809'])->assertOk()->assertJsonPath('data.outcome', 'needs_clarification');
        $this->postJson('/api/v1/assistant/answers', ['question' => 'VPN 809', 'clarification' => 'Windows 11'])->assertOk()->assertJsonPath('data.outcome', 'answered');
        $this->postJson('/api/v1/assistant/answers', ['question' => 'VPN 809', 'clarification' => 'macOS'])->assertOk()->assertJsonPath('data.outcome', 'handoff');
        $this->postJson('/api/v1/assistant/answers', ['question' => 'VPN 809 Windows, đã thử lại nhưng vẫn lỗi'])->assertOk()->assertJsonPath('data.outcome', 'handoff');
        $response = $this->postJson('/api/v1/assistant/answers', ['question' => 'Tài khoản password=secret123']);
        $this->assertStringNotContainsString('secret123', $response->json('data.ticketDraft.description'));
        $count = DB::table('knowledge_chunks')->count();
        $versions = KnowledgeArticleVersion::count();
        $this->seed(KnowledgeDemoSeeder::class);
        $this->artisan('rag:index --sync')->assertSuccessful();
        $this->assertSame($count, DB::table('knowledge_chunks')->count());
        $this->assertSame($versions, KnowledgeArticleVersion::count());
    }

    public function test_tc_rag_05_tc_rag_08_redacted_draft_only_creates_a_ticket_after_submission(): void
    {
        $this->withToken($this->token($this->employee));
        $response = $this->postJson('/api/v1/assistant/answers', ['question' => 'VPN lỗi 999, mật khẩu là test-qa-vpn-01'])
            ->assertOk()->assertJsonPath('data.outcome', 'handoff')->assertJsonCount(0, 'data.sources');
        $draft = $response->json('data.ticketDraft');
        $this->assertStringContainsString('[đã ẩn]', $draft['description']);
        $this->assertStringNotContainsString('test-qa-vpn-01', $draft['title']);
        $this->assertStringNotContainsString('test-qa-vpn-01', $draft['description']);
        $this->assertDatabaseCount('tickets', 0);

        $description = $draft['description']."\nTôi đã kiểm tra lại kết nối mạng.";
        $this->postJson('/api/v1/tickets', [
            'title' => $draft['title'], 'description' => $description,
            'categoryId' => Category::where('code', 'NETWORK')->firstOrFail()->id, 'priority' => 'HIGH',
        ])->assertCreated()->assertJsonPath('data.status', 'NEW')->assertJsonPath('data.description', $description)
            ->assertJsonPath('data.requester.id', $this->employee->id);
        $this->assertDatabaseCount('tickets', 1);
    }

    public function test_openai_uses_embeddings_validates_citations_and_handles_outage(): void
    {
        config(['rag.mode' => 'openai', 'rag.api_key' => 'test-only']);
        $vector = array_fill(0, 1536, 0.01);
        Http::preventStrayRequests();
        Http::fake([
            'api.openai.com/v1/embeddings' => Http::sequence()
                ->push(['data' => [['index' => 0, 'embedding' => $vector]]])
                ->push(['data' => [['index' => 0, 'embedding' => $vector]]])
                ->push([], 503),
            'api.openai.com/v1/chat/completions' => Http::sequence()
                ->push(['choices' => [['finish_reason' => 'stop', 'message' => ['content' => json_encode(['outcome' => 'answered', 'parts' => [['text' => 'Kiểm tra kết nối Internet.', 'sourceIds' => ['s1']]]])]]]])
                ->push(['choices' => [['finish_reason' => 'stop', 'message' => ['content' => json_encode(['outcome' => 'answered', 'parts' => [['text' => 'Sai nguồn.', 'sourceIds' => ['made-up']]]])]]]]),
        ]);
        $this->withToken($this->token($this->employee));
        $this->postJson('/api/v1/assistant/answers', ['question' => 'VPN 809'])->assertOk()->assertJsonPath('data.mode', 'openai')->assertJsonPath('data.outcome', 'answered')->assertJsonPath('data.sources.0.id', 's1');
        $this->postJson('/api/v1/assistant/answers', ['question' => 'VPN 809'])->assertOk()->assertJsonPath('data.outcome', 'handoff')->assertJsonCount(0, 'data.sources');
        $this->postJson('/api/v1/assistant/answers', ['question' => 'VPN 809'])->assertStatus(503)->assertJsonPath('code', 'RAG_UNAVAILABLE');
    }

    public function test_index_failure_keeps_published_version_and_older_jobs_cannot_replace_newer(): void
    {
        $article = KnowledgeArticle::where('code', 'KB-DEMO-VPN-WINDOWS')->firstOrFail();
        $old = KnowledgeArticleVersion::findOrFail($article->published_version_id);
        $new = $old->replicate(['indexed_at']);
        $new->version_number = 2;
        $new->index_status = 'PENDING';
        $new->save();
        config(['rag.mode' => 'openai', 'rag.api_key' => 'test-only']);
        Http::fake(['api.openai.com/*' => Http::response([], 503)]);
        try {
            IndexKnowledgeVersion::dispatchSync($new->id);
            $this->fail('Provider failure should be reported.');
        } catch (ApiException) {
            $this->assertEquals($old->id, $article->fresh()->published_version_id);
            $this->assertSame('FAILED', $new->fresh()->index_status);
        }
        config(['rag.mode' => 'search']);
        IndexKnowledgeVersion::dispatchSync($new->id);
        IndexKnowledgeVersion::dispatchSync($old->id);
        $this->assertEquals($new->id, $article->fresh()->published_version_id);
    }

    public function test_source_withdrawn_during_model_response_is_not_returned(): void
    {
        config(['rag.mode' => 'openai', 'rag.api_key' => 'test-only']);
        Http::preventStrayRequests();
        Http::fake(function ($request) {
            if (str_ends_with($request->url(), '/embeddings')) {
                return Http::response(['data' => [['index' => 0, 'embedding' => array_fill(0, 1536, 0.01)]]]);
            }
            $input = json_decode($request['messages'][1]['content'], true);
            KnowledgeArticle::whereKey($input['sources'][0]['articleId'])->update(['withdrawn_at' => now()]);

            return Http::response(['choices' => [['finish_reason' => 'stop', 'message' => ['content' => json_encode([
                'outcome' => 'answered', 'parts' => [['text' => 'Kiểm tra theo hướng dẫn vừa thu hồi.', 'sourceIds' => ['s1']]],
            ])]]]]);
        });
        $this->withToken($this->token($this->employee))->postJson('/api/v1/assistant/answers', ['question' => 'VPN 809 Windows'])
            ->assertOk()->assertJsonPath('data.outcome', 'handoff')->assertJsonCount(0, 'data.sources');
    }

    public function test_error_code_can_be_in_title_and_keywords_and_metadata_hash_is_stable(): void
    {
        $article = KnowledgeArticle::where('code', 'KB-DEMO-VPN-WINDOWS')->firstOrFail();
        $version = KnowledgeArticleVersion::findOrFail($article->published_version_id)->replicate(['indexed_at']);
        $version->version_number = 2;
        $version->content = "## Kiểm tra VPN\nGhi lại thời điểm và ứng dụng đang sử dụng trước khi liên hệ IT.";
        $version->index_status = 'PENDING';
        $version->applies_to = ['os' => 'Windows', 'device' => 'Laptop'];
        $hash = $version->inputHash();
        $version->applies_to = ['device' => 'Laptop', 'os' => 'Windows'];
        $this->assertSame($hash, $version->inputHash());
        $version->content_hash = $hash;
        $version->save();
        IndexKnowledgeVersion::dispatchSync($version->id);
        $this->withToken($this->token($this->employee))->postJson('/api/v1/assistant/answers', ['question' => 'VPN 809 Windows'])
            ->assertOk()->assertJsonPath('data.outcome', 'answered')->assertJsonPath('data.sources.0.version', 2);
    }
}
