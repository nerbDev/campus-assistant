<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Document extends Model
{
    use HasFactory;

    protected $fillable = [
        'title',
        'category',
        'department',
        'academic_year',
        'file_path',
        'original_filename',
        'mime_type',
        'uploaded_by',
        'status',
        'processing_error',
        'ingested_at',
    ];

    protected $casts = [
        'ingested_at' => 'datetime',
    ];

    // Category constants keep this consistent across the ingestion
    // pipeline, the admin upload form, and the retrieval filters.
    public const CATEGORY_HANDBOOK = 'handbook';
    public const CATEGORY_ENROLLMENT = 'enrollment_guideline';
    public const CATEGORY_PREREQUISITE = 'course_prerequisite';
    public const CATEGORY_FACULTY_SCHEDULE = 'faculty_schedule';

    public function chunks(): HasMany
    {
        return $this->hasMany(DocumentChunk::class);
    }

    public function markAsIngested(): void
    {
        $this->update(['status' => 'ingested', 'ingested_at' => now()]);
    }

    public function markAsFailed(string $error): void
    {
        $this->update(['status' => 'failed', 'processing_error' => $error]);
    }
}
