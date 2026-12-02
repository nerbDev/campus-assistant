<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            // e.g. handbook, enrollment_guideline, course_prerequisite, faculty_schedule
            $table->string('category');
            $table->string('department')->nullable();
            $table->string('academic_year')->nullable();
            $table->string('file_path');           // path on the documents disk
            $table->string('original_filename');
            $table->string('mime_type')->nullable();
            $table->unsignedBigInteger('uploaded_by')->nullable(); // FK to users
            // pending -> processing -> ingested -> failed
            $table->string('status')->default('pending');
            $table->text('processing_error')->nullable();
            $table->timestamp('ingested_at')->nullable();
            $table->timestamps();

            $table->foreign('uploaded_by')->references('id')->on('users')->nullOnDelete();
            $table->index(['category', 'department']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('documents');
    }
};
