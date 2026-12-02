<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class OllamaService
{
    protected string $baseUrl;
    protected string $chatModel;
    protected string $embedModel;

    public function __construct()
    {
        $this->baseUrl = rtrim(config('rag.ollama.base_url'), '/');
        $this->chatModel = config('rag.ollama.chat_model');
        $this->embedModel = config('rag.ollama.embed_model');
    }

    /**
     * Generate an embedding vector for a single piece of text.
     * Returns a plain array of floats (e.g. 768 numbers for nomic-embed-text).
     */
    public function embed(string $text): array
    {
        $response = Http::timeout(60)->post("{$this->baseUrl}/api/embed", [
            'model' => $this->embedModel,
            'input' => $text,
        ]);

        if ($response->failed()) {
            throw new RuntimeException(
                "Ollama embedding request failed: {$response->status()} {$response->body()}"
            );
        }

        // /api/embed returns { "embeddings": [[...]] } — one vector per input
        $embeddings = $response->json('embeddings');

        if (empty($embeddings) || !isset($embeddings[0])) {
            throw new RuntimeException('Ollama returned no embedding data.');
        }

        return $embeddings[0];
    }

    /**
     * Embed multiple chunks in one call (more efficient than one-by-one).
     * Returns an array of vectors, in the same order as $texts.
     */
    public function embedBatch(array $texts): array
    {
        $response = Http::timeout(120)->post("{$this->baseUrl}/api/embed", [
            'model' => $this->embedModel,
            'input' => $texts,
        ]);

        if ($response->failed()) {
            throw new RuntimeException(
                "Ollama batch embedding request failed: {$response->status()} {$response->body()}"
            );
        }

        $embeddings = $response->json('embeddings');

        if (empty($embeddings)) {
            throw new RuntimeException('Ollama returned no embedding data.');
        }

        return $embeddings;
    }

    /**
     * Ask the chat model a question, optionally grounded in retrieved context.
     * $context is an array of strings (the retrieved chunk contents).
     */
    public function chat(string $question, array $context = []): string
    {
        $contextBlock = empty($context)
            ? 'No relevant context was found in the school documents.'
            : implode("\n\n---\n\n", $context);

        $systemPrompt = <<<PROMPT
You are a helpful assistant for Kolehiyo ng Subic (KNS) students. Answer
the student's question using ONLY the context provided below, which comes
from official school documents (student handbook, enrollment guidelines,
course prerequisites, faculty schedules).

Rules:
- If the answer is not contained in the context, say you don't have that
  information in the official documents and suggest the student check with
  the registrar or relevant office.
- Do not make up policies, dates, or requirements that are not in the context.
- Be concise and direct.
- Write in a friendly, clear tone appropriate for students.

Context from official documents:
{$contextBlock}
PROMPT;

        $response = Http::timeout(120)->post("{$this->baseUrl}/api/chat", [
            'model' => $this->chatModel,
            'stream' => false,
            'messages' => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $question],
            ],
        ]);

        if ($response->failed()) {
            throw new RuntimeException(
                "Ollama chat request failed: {$response->status()} {$response->body()}"
            );
        }

        return trim($response->json('message.content', ''));
    }
}
