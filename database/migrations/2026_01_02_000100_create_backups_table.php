<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('backups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();

            // pending -> running -> completed | failed
            $table->string('status', 24)->default('pending');
            // manual | scheduled
            $table->string('trigger', 24)->default('manual');
            // daily | weekly — drives the retention policy.
            $table->string('tier', 16)->default('daily');

            $table->string('filename')->nullable();
            $table->string('disk', 48)->default('backups');
            $table->unsignedBigInteger('size')->default(0);
            $table->string('checksum', 64)->nullable();

            // Copy of manifest.json so the UI never has to open the archive.
            $table->json('manifest')->nullable();

            // Set when backup:verify-restore has successfully restored this archive.
            $table->string('verification_status', 24)->default('unverified');
            $table->timestamp('verified_at')->nullable();
            $table->text('verification_notes')->nullable();

            $table->text('error')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['tier', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('backups');
    }
};
