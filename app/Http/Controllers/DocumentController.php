<?php

namespace App\Http\Controllers;

use App\Jobs\IngestDocumentJob;
use App\Models\Document;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;

class DocumentController extends Controller
{
    /**
     * List uploaded documents with their ingestion status.
     */
    public function index(): JsonResponse
    {
        $documents = Document::latest()->paginate(20);

        return response()->json($documents);
    }

    /**
     * Handle a new document upload and dispatch it for ingestion.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'category' => 'required|in:handbook,enrollment_guideline,course_prerequisite,faculty_schedule',
            'department' => 'nullable|string|max:255',
            'academic_year' => 'nullable|string|max:20',
            'file' => 'required|file|mimes:pdf,docx|max:20480', // 20MB max
        ]);

        $file = $request->file('file');
        $disk = config('rag.documents.disk', 'local');

        $storedPath = $file->store('documents', $disk);

        $document = Document::create([
            'title' => $validated['title'],
            'category' => $validated['category'],
            'department' => $validated['department'] ?? null,
            'academic_year' => $validated['academic_year'] ?? null,
            'file_path' => $storedPath,
            'original_filename' => $file->getClientOriginalName(),
            'mime_type' => $file->getClientMimeType(),
            'uploaded_by' => $request->user()?->id,
            'status' => 'pending',
        ]);

        IngestDocumentJob::dispatch($document);

        return response()->json([
            'message' => 'Document uploaded. Ingestion has started in the background.',
            'document' => $document,
        ], 201);
    }

    /**
     * Check ingestion status of a single document (for polling from the admin UI).
     */
    public function show(Document $document): JsonResponse
    {
        return response()->json(
            $document->loadCount('chunks')
        );
    }

    /**
     * Re-run ingestion (e.g. after fixing a failed document, or updating the file).
     */
    public function reingest(Document $document): JsonResponse
    {
        IngestDocumentJob::dispatch($document);

        return response()->json(['message' => 'Re-ingestion queued.']);
    }

    public function destroy(Document $document): JsonResponse
    {
        $disk = config('rag.documents.disk', 'local');
        Storage::disk($disk)->delete($document->file_path);
        $document->delete(); // chunks cascade-delete via the FK constraint

        return response()->json(['message' => 'Document deleted.']);
    }
}
