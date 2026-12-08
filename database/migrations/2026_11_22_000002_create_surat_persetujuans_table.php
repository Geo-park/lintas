<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('surat_persetujuans')) {
            Schema::create('surat_persetujuans', function (Blueprint $table) {
                $table->id();
                $table->foreignId('pengajuan_id')->constrained('pengajuan_magangs')->cascadeOnDelete();
                $table->foreignId('mahasiswa_id')->constrained('mahasiswa_profiles')->cascadeOnDelete();
                $table->foreignId('prodi_id')->nullable()->constrained('prodis')->nullOnDelete();
                $table->enum('jenis_surat', ['surat_pengantar', 'surat_keterangan', 'sk_magang', 'sk_seminar'])->default('surat_pengantar');
                $table->string('nomor_surat')->nullable();
                $table->string('nomor_agenda')->nullable();
                $table->string('approval_ref', 64)->unique()->index();
                $table->string('source_document_id', 64)->nullable()->index();
                $table->string('idempotency_key', 64)->unique()->index();
                $table->foreignId('kaprodi_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('kaprodi_nama')->nullable();
                $table->string('kaprodi_nip')->nullable();
                $table->enum('status', [
                    'draft',
                    'menunggu_kaprodi',
                    'disetujui_kaprodi',
                    'ditolak_kaprodi',
                    'dikirim_ke_arsip',
                    'terbit',
                    'gagal_terbit',
                    'dibatalkan',
                ])->default('draft');
                $table->text('catatan_kaprodi')->nullable();
                $table->timestamp('approved_at')->nullable();
                $table->string('preliminary_pdf_path')->nullable();
                $table->string('preliminary_pdf_hash', 64)->nullable()->index();
                $table->string('qr_token')->nullable()->index();
                $table->text('qr_verification_url')->nullable();
                $table->string('final_pdf_path')->nullable();
                $table->string('final_pdf_hash', 64)->nullable()->index();
                $table->string('infor_arsip_doc_id')->nullable()->index();
                $table->json('infor_arsip_response')->nullable();
                $table->text('failure_reason')->nullable();
                $table->enum('sync_status', ['idle', 'processing', 'pending_delivery', 'synced', 'failed', 'timeout', 'unknown'])->default('idle');
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('surat_persetujuans');
    }
};
