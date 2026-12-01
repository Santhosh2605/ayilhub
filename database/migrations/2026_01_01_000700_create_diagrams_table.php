<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('diagrams', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            // solution, network, integration, data_flow, deployment
            $table->string('diagram_type', 48)->default('solution');
            $table->string('version', 24)->default('v1.0');
            $table->string('environment', 32)->default('production');

            // Stored on the private disk; never served directly from public/.
            $table->string('file_path');
            $table->string('original_name');
            $table->string('extension', 12);
            $table->string('mime_type', 128);
            $table->unsignedBigInteger('file_size')->default(0);
            $table->string('checksum', 64)->nullable();

            // Latest revision of a title within a project.
            $table->boolean('is_current')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['project_id', 'diagram_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('diagrams');
    }
};
