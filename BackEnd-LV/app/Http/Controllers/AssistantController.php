<?php

namespace App\Http\Controllers;

use App\Services\Rag\Assistant;
use App\Services\Rag\KnowledgeSearch;
use App\Support\ApiException;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class AssistantController extends Controller
{
    public function answer(Request $request, Assistant $assistant): JsonResponse
    {
        abort_unless($request->user()->canRequestSupport(), 403);
        $input = $request->only(['question', 'clarification']);
        $validator = Validator::make($input, ['question' => 'required|string|max:2000', 'clarification' => 'nullable|string|max:1000']);
        if ($validator->fails()) {
            return ApiResponse::error(422, 'VALIDATION_ERROR', 'Nhập câu hỏi tối đa 2.000 ký tự và thông tin bổ sung tối đa 1.000 ký tự.', $validator->errors()->toArray());
        }
        if (trim($input['question']) === '') {
            throw new ApiException(422, 'VALIDATION_ERROR', 'Vui lòng nhập câu hỏi.');
        }

        return ApiResponse::data($assistant->answer($request->user(), $input['question'], $input['clarification'] ?? null));
    }

    public function article(Request $request, int $id, KnowledgeSearch $search): JsonResponse
    {
        abort_unless($request->user()->canRequestSupport(), 403);
        $query = $search->scope($request->user())->where('knowledge_articles.id', $id);
        if ($request->has('version')) {
            abort_unless(is_string($request->query('version')) && ctype_digit($request->query('version')), 404);
            $query->where('v.version_number', (int) $request->query('version'));
        }
        $chunks = $query->orderBy('c.chunk_index')->get();
        abort_if($chunks->isEmpty(), 404);
        $first = $chunks->first();

        return ApiResponse::data([
            'id' => $id, 'title' => $first->title, 'version' => $first->version_number,
            'sections' => $chunks->map(fn ($chunk) => ['sectionId' => $chunk->section_key, 'title' => $chunk->section_title, 'content' => $chunk->content])->all(),
        ]);
    }
}
