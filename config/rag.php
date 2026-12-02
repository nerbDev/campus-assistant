<?php

return [

    'ollama' => [
        'base_url' => env('OLLAMA_BASE_URL', 'http://127.0.0.1:11434'),
        'chat_model' => env('OLLAMA_CHAT_MODEL', 'llama3.1'),
        'embed_model' => env('OLLAMA_EMBED_MODEL', 'nomic-embed-text'),
        'embed_dimensions' => env('OLLAMA_EMBED_DIMENSIONS', 768),
    ],

    'chunking' => [
        'size' => env('RAG_CHUNK_SIZE', 800),      // characters per chunk
        'overlap' => env('RAG_CHUNK_OVERLAP', 150), // overlap between chunks
    ],

    'retrieval' => [
        'top_k' => env('RAG_TOP_K', 5),
    ],

    'documents' => [
        'disk' => env('DOCUMENTS_DISK', 'local'),
        'categories' => [
            'handbook' => 'Student Handbook',
            'enrollment_guideline' => 'Enrollment Guidelines',
            'course_prerequisite' => 'Course Prerequisites',
            'faculty_schedule' => 'Faculty Schedules',
        ],
    ],

];
