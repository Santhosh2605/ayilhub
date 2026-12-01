<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('source_service_id')->constrained('services')->cascadeOnDelete();
            $table->foreignId('target_service_id')->constrained('services')->cascadeOnDelete();
            $table->string('name')->nullable();
            // rest, soap, grpc, jdbc, amqp, kafka, saml, oidc, sftp, tcp
            $table->string('protocol', 32)->default('rest');
            // outbound, inbound, bidirectional
            $table->string('direction', 24)->default('outbound');
            $table->unsignedInteger('port')->nullable();
            $table->string('auth_method', 48)->nullable();
            $table->string('data_classification', 32)->default('internal');
            $table->text('description')->nullable();
            // healthy, degraded, down, unknown
            $table->string('status', 24)->default('unknown');
            $table->unsignedInteger('latency_ms')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamps();

            $table->index(['project_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_connections');
    }
};
