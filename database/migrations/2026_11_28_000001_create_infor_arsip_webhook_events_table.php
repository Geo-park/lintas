<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('infor_arsip_webhook_events')) {
            Schema::create('infor_arsip_webhook_events', function (Blueprint $table) {
                $table->id();
                $table->string('event_id', 128)->unique();
                $table->string('event_type', 64)->index();
                $table->string('payload_sha256', 64);
                $table->string('processing_status', 32)->default('processing')->index();
                $table->foreignId('surat_persetujuan_id')
                    ->nullable()
                    ->constrained('surat_persetujuans')
                    ->nullOnDelete();
                $table->string('source_document_id', 64)->nullable()->index();
                $table->string('approval_ref', 64)->nullable()->index();
                $table->string('idempotency_key', 64)->nullable()->index();
                $table->string('infor_arsip_doc_id', 128)->nullable()->index();
                $table->unsignedSmallInteger('response_status_code')->nullable();
                $table->text('failure_message')->nullable();
                $table->unsignedInteger('attempt_count')->default(1);
                $table->unsignedInteger('conflict_count')->default(0);
                $table->timestamp('received_at');
                $table->timestamp('processed_at')->nullable();
                $table->timestamp('last_conflict_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('infor_arsip_webhook_events');
    }
};
