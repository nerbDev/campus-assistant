<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class DocumentChunk extends Model
{
    use HasFactory;

    protected $fillable = [
        'document_id',
        'chunk_index',
        'content',
        'token_count',
        'page_reference',
    ];

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    /**
     * Store an embedding vector for this chunk.
     * $embedding is a plain PHP array of floats (from Ollama).
     */
    public function setEmbedding(array $embedding): void
    {
        $vectorLiteral = '[' . implode(',', $embedding) . ']';

        DB::statement(
            'UPDATE document_chunks SET embedding = ? WHERE id = ?',
            [$vectorLiteral, $this->id]
        );
    }

    /**
     * Find the top-$limit chunks most similar to the given query embedding,
     * using cosine distance (pgvector's <=> operator). Lower distance = more similar.
     *
     * Optionally restrict to one or more document categories
     * (e.g. only search 'course_prerequisite' docs for a prereq question).
     */
    public static function similaritySearch(array $queryEmbedding, int $limit = 5, ?array $categories = null): array
    {
        $vectorLiteral = '[' . implode(',', $queryEmbedding) . ']';

        $sql = '
            SELECT
                document_chunks.id,
                document_chunks.document_id,
                document_chunks.content,
                document_chunks.page_reference,
                documents.title AS document_title,
                documents.category AS document_category,
                (document_chunks.embedding <=> ?::vector) AS distance
            FROM document_chunks
            JOIN documents ON documents.id = document_chunks.document_id
        ';

        $bindings = [$vectorLiteral];

        if (!empty($categories)) {
            $placeholders = implode(',', array_fill(0, count($categories), '?'));
            $sql .= " WHERE documents.category IN ($placeholders)";
            $bindings = array_merge($bindings, $categories);
        }

        $sql .= ' ORDER BY distance ASC LIMIT ?';
        $bindings[] = $limit;

        return DB::select($sql, $bindings);
    }
}
