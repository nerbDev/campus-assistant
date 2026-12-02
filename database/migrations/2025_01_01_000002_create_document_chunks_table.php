<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_chunks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('chunk_index'); // order within the document
            $table->text('content');                // the raw chunk text
            $table->unsignedInteger('token_count')->nullable();
            $table->string('page_reference')->nullable(); // e.g. "p. 12"
            $table->timestamps();

            $table->index(['document_id', 'chunk_index']);
        });

        // pgvector has no native Blueprint column type in Laravel, so we
        // add it with raw SQL. Dimension must match OLLAMA_EMBED_DIMENSIONS
        // (768 for nomic-embed-text).
        DB::statement('ALTER TABLE document_chunks ADD COLUMN embedding vector(768)');

        // IVFFlat index for fast approximate nearest-neighbor search.
        // "lists" is a tuning knob — 100 is a reasonable default for a
        // campus-scale document set; increase as your chunk count grows.
        DB::statement('
            CREATE INDEX document_chunks_embedding_idx
            ON document_chunks
            USING ivfflat (embedding vector_cosine_ops)
            WITH (lists = 100)
        ');
    }

    public function down(): void
    {
        Schema::dropIfExists('document_chunks');
    }
};
