<?php

namespace App\Services\Rag;

use App\Models\User;
use App\Support\ApiException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class Assistant
{
    public function __construct(private KnowledgeSearch $search, private OpenAiGateway $ai, private AnswerValidator $validator) {}

    public function answer(User $user, string $question, ?string $clarification): array
    {
        $started = microtime(true);
        $question = RagText::redact(trim($question.($clarification ? "\nThông tin bổ sung: ".$clarification : '')));
        $mode = config('rag.mode');
        if (! in_array($mode, ['search', 'openai'], true)) {
            throw new ApiException(503, 'RAG_NOT_CONFIGURED', 'Trợ lý chưa được cấu hình đúng chế độ.');
        }
        $vector = $mode === 'openai' ? $this->ai->embeddings([$question])[0] : null;
        $rows = $this->search->find($user, $question, $vector);
        $sources = [];
        foreach ($rows as $index => $row) {
            $sources[] = [
                'id' => 's'.($index + 1), 'articleId' => $row->article_id, 'version' => $row->version_number,
                'sectionId' => $row->section_key, 'title' => $row->title, 'sectionTitle' => $row->section_title,
                'excerpt' => $row->content,
                'appliesTo' => json_decode($row->applies_to, true) ?: [],
            ];
        }
        $draft = ['title' => mb_substr(preg_replace('/\s+/u', ' ', $question), 0, 200), 'description' => $question];
        $result = ['outcome' => 'handoff', 'parts' => [['text' => 'Chưa tìm thấy hướng dẫn phù hợp. Bạn có thể gửi yêu cầu để kỹ thuật viên hỗ trợ.', 'sourceIds' => []]]];
        $alreadyTried = preg_match('/\bda\s+thu\b.*\bvan\b/us', strtolower(Str::ascii($question)));
        if ($alreadyTried) {
            $result['parts'][0]['text'] = 'Các bước đã thử chưa giải quyết được sự cố. Bạn có thể gửi yêu cầu kèm các bước đã thực hiện để kỹ thuật viên tiếp tục kiểm tra.';
        }
        if ($sources && ! $alreadyTried) {
            $primary = $sources[0];
            $sectionSources = array_values(array_filter($sources, fn ($source) => $source['articleId'] === $primary['articleId'] && $source['sectionId'] === $primary['sectionId']));
            $candidate = $mode === 'openai' ? $this->ai->answer($question, $sources) : [
                'outcome' => 'answered',
                'parts' => array_map(fn ($source) => ['text' => RagText::answerExcerpt($source['excerpt']), 'sourceIds' => [$source['id']]], array_slice($sectionSources, 0, 2)),
            ];
            if ($mode === 'search' && isset($sources[0]['appliesTo']['os']) && ! preg_match('/windows|macos|mac os|macbook|linux|ubuntu/i', $question)) {
                $candidate = ['outcome' => 'needs_clarification', 'parts' => [['text' => 'Bạn đang sử dụng Windows, macOS hay Linux?', 'sourceIds' => []]]];
            }
            if ($this->validator->isValid($candidate, array_column($sources, 'id')) && ! ($clarification && $candidate['outcome'] === 'needs_clarification')) {
                $result = $candidate;
            }
        }
        // A source can be withdrawn or have its permissions changed while the provider is replying.
        $currentUser = User::with('roles')->find($user->id);
        if (! $currentUser || ! $currentUser->is_active) {
            throw new ApiException(403, 'ACCOUNT_DISABLED', 'Tài khoản đã bị vô hiệu hóa.');
        }
        $current = $this->search->scope($currentUser)->whereIn('c.id', array_column($rows, 'id'))->pluck('c.id')->all();
        if (count($current) !== count($rows)) {
            $result = ['outcome' => 'handoff', 'parts' => [['text' => 'Nguồn hướng dẫn vừa thay đổi. Hãy hỏi lại để tìm hướng dẫn hiện hành hoặc tạo yêu cầu hỗ trợ.', 'sourceIds' => []]]];
            $sources = [];
        }
        $usedIds = array_unique(array_merge([], ...array_column($result['parts'], 'sourceIds')));
        $sources = array_values(array_filter($sources, fn ($source) => in_array($source['id'], $usedIds, true)));
        Log::info('rag.answer', ['mode' => $mode, 'outcome' => $result['outcome'], 'article_versions' => array_map(fn ($s) => [$s['articleId'], $s['version']], $sources), 'duration_ms' => (int) ((microtime(true) - $started) * 1000)]);

        return [...$result, 'sources' => $sources, 'ticketDraft' => $draft, 'mode' => $mode];
    }
}
