<?php

namespace App\Http\Controllers;

use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\Document;
use App\Models\DocumentChunk;
use App\Services\OllamaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ChatController extends Controller
{
    public function __construct(protected OllamaService $ollama)
    {
    }

    /**
     * Ask a question. If chat_session_id is omitted, a new session is created.
     *
     * Request body:
     *   question (required)       - the student's question
     *   chat_session_id (optional) - continue an existing conversation
     *   category (optional)        - restrict retrieval to one document category,
     *                                 e.g. "course_prerequisite" (matches Document::CATEGORY_* constants)
     */
    public function ask(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'question' => 'required|string|max:2000',
            'chat_session_id' => 'nullable|exists:chat_sessions,id',
            'category' => 'nullable|in:handbook,enrollment_guideline,course_prerequisite,faculty_schedule',
        ]);

        $session = ($validated['chat_session_id'] ?? null)
            ? ChatSession::findOrFail($validated['chat_session_id'])
            : ChatSession::create([
                'user_id' => $request->user()?->id,
                'title' => str($validated['question'])->limit(60),
            ]);

        // 1. Save the student's question
        $session->messages()->create([
            'role' => 'user',
            'content' => $validated['question'],
        ]);

        // 2. Embed the question
        $questionEmbedding = $this->ollama->embed($validated['question']);

        // 3. Retrieve the most relevant chunks (optionally filtered by category)
        $topK = config('rag.retrieval.top_k', 5);
        $categories = isset($validated['category']) ? [$validated['category']] : null;

        $matches = DocumentChunk::similaritySearch($questionEmbedding, $topK, $categories);

        // 4. Build context + ask the LLM
        $contextTexts = array_map(fn ($row) => $row->content, $matches);
        $answer = $this->ollama->chat($validated['question'], $contextTexts);

        // 5. Build source citations for the response
        $sources = array_map(fn ($row) => [
            'document_id' => $row->document_id,
            'document_title' => $row->document_title,
            'document_category' => $row->document_category,
            'chunk_id' => $row->id,
            'page_reference' => $row->page_reference,
            'relevance' => round((1 - $row->distance) * 100, 1), // cosine distance -> rough % similarity
        ], $matches);

        // 6. Save the assistant's answer with its sources
        $assistantMessage = $session->messages()->create([
            'role' => 'assistant',
            'content' => $answer,
            'sources' => $sources,
        ]);

        return response()->json([
            'chat_session_id' => $session->id,
            'answer' => $answer,
            'sources' => $sources,
            'message_id' => $assistantMessage->id,
        ]);
    }

    /**
     * Fetch full history for a chat session (for reloading a conversation in the UI).
     */
    public function history(ChatSession $chatSession): JsonResponse
    {
        return response()->json([
            'chat_session_id' => $chatSession->id,
            'title' => $chatSession->title,
            'messages' => $chatSession->messages,
        ]);
    }

    /**
     * List recent chat sessions (e.g. for a "your conversations" sidebar).
     */
    public function sessions(Request $request): JsonResponse
    {
        $sessions = ChatSession::query()
            ->when($request->user(), fn ($q) => $q->where('user_id', $request->user()->id))
            ->latest()
            ->limit(50)
            ->get(['id', 'title', 'created_at']);

        return response()->json($sessions);
    }

    /**
     * Record thumbs up/down feedback on an assistant answer.
     */
    public function feedback(Request $request, ChatMessage $chatMessage): JsonResponse
    {
        $validated = $request->validate([
            'was_helpful' => 'required|boolean',
        ]);

        $chatMessage->update(['was_helpful' => $validated['was_helpful']]);

        return response()->json(['message' => 'Feedback recorded.']);
    }
}
