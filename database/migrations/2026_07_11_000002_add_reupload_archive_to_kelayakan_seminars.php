<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('kelayakan_seminars', function (Blueprint $table) {
            if (! Schema::hasColumn('kelayakan_seminars', 'requires_reupload_after_revision')) {
                $table->boolean('requires_reupload_after_revision')->default(false)->after('status');
            }
            if (! Schema::hasColumn('kelayakan_seminars', 'reupload_required_at')) {
                $table->timestamp('reupload_required_at')->nullable()->after('requires_reupload_after_revision');
            }
            if (! Schema::hasColumn('kelayakan_seminars', 'reupload_completed_at')) {
                $table->timestamp('reupload_completed_at')->nullable()->after('reupload_required_at');
            }
            if (! Schema::hasColumn('kelayakan_seminars', 'archive_note')) {
                $table->text('archive_note')->nullable()->after('reupload_completed_at');
            }
        });

        if (! Schema::hasTable('kelayakan_seminar_archives')) {
            Schema::create('kelayakan_seminar_archives', function (Blueprint $table) {
                $table->id();
                $table->foreignId('kelayakan_seminar_id')->constrained('kelayakan_seminars')->cascadeOnDelete();
                $table->foreignId('pengajuan_id')->nullable()->constrained('pengajuan_magangs')->nullOnDelete();
                $table->foreignId('mahasiswa_id')->nullable()->constrained('mahasiswa_profiles')->nullOnDelete();
                $table->string('judul_laporan')->nullable();
                $table->text('output_magang')->nullable();
                $table->text('catatan_mahasiswa')->nullable();
                $table->string('laporan_hasil_magang')->nullable();
                $table->string('laporan_hasil_magang_original_name')->nullable();
                $table->string('draft_jurnal')->nullable();
                $table->string('draft_jurnal_original_name')->nullable();
                $table->string('produk_magang')->nullable();
                $table->string('produk_magang_original_name')->nullable();
                $table->text('produk_magang_link')->nullable();
                $table->string('status_lama')->nullable();
                $table->string('status_persetujuan_dosen_lama')->nullable();
                $table->string('status_persetujuan_pembimbing_lama')->nullable();
                $table->timestamp('archived_at')->nullable();
                $table->text('archive_note')->nullable();
                $table->timestamps();

                $table->unique('kelayakan_seminar_id', 'kelayakan_archive_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('kelayakan_seminar_archives');

        Schema::table('kelayakan_seminars', function (Blueprint $table) {
            foreach (['archive_note', 'reupload_completed_at', 'reupload_required_at', 'requires_reupload_after_revision'] as $column) {
                if (Schema::hasColumn('kelayakan_seminars', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
