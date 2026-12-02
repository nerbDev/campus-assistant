<?php

namespace App\Jobs;

use App\Models\Document;
use App\Models\DocumentChunk;
use App\Services\DocumentTextExtractor;
use App\Services\OllamaService;
use App\Services\TextChunker;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Throwable;

class IngestDocumentJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    // Large documents can take a while to embed chunk-by-chunk; allow generous time.
    public int $timeout = 600;
    public int $tries = 2;

    public function __construct(protected Document $document)
    {
    }

    public function handle(
        DocumentTextExtractor $extractor,
        TextChunker $chunker,
        OllamaService $ollama
    ): void {
        $this->document->update(['status' => 'processing']);

        try {
            $disk = config('rag.documents.disk', 'local');
            $absolutePath = Storage::disk($disk)->path($this->document->file_path);

            // 1. Extract raw text from the PDF/DOCX
            $rawText = $extractor->extract($absolutePath);

            if (trim($rawText) === '') {
                throw new \RuntimeException('No extractable text found in document (possibly a scanned/image-only file).');
            }

            // 2. Split into overlapping chunks
            $chunks = $chunker->chunk($rawText);

            if (empty($chunks)) {
                throw new \RuntimeException('Text extraction succeeded but produced zero chunks.');
            }

            // 3. Clear any previous chunks (in case this is a re-ingestion of an updated file)
            $this->document->chunks()->delete();

            // 4. Embed in batches to avoid hammering Ollama with hundreds of single calls
            $batchSize = 20;
            $chunkIndex = 0;

            foreach (array_chunk($chunks, $batchSize) as $batch) {
                $embeddings = $ollama->embedBatch($batch);

                foreach ($batch as $i => $chunkText) {
                    $chunkModel = DocumentChunk::create([
                        'document_id' => $this->document->id,
                        'chunk_index' => $chunkIndex,
                        'content' => $chunkText,
                        'token_count' => (int) round(mb_strlen($chunkText) / 4), // rough estimate
                    ]);

                    $chunkModel->setEmbedding($embeddings[$i]);

                    $chunkIndex++;
                }
            }

            $this->document->markAsIngested();
        } catch (Throwable $e) {
            $this->document->markAsFailed($e->getMessage());
            throw $e; // let the queue's failed-job handling / logs capture it too
        }
    }
}
