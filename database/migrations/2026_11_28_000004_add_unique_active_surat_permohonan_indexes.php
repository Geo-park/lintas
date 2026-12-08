<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    /**
     * Run the migrations.
     * Menambahkan partial unique index pada PostgreSQL untuk memastikan secara absolut di tingkat basis data
     * bahwa seorang mahasiswa tidak dapat memiliki dua surat permohonan aktif untuk instansi yang sama (BR-04).
     */
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            // 1. Partial unique index untuk mitra terdaftar yang masih aktif
            DB::statement("
                CREATE UNIQUE INDEX IF NOT EXISTS uq_active_surat_mitra
                ON surat_persetujuans (mahasiswa_id, mitra_id)
                WHERE jenis_surat = 'surat_pengantar'
                  AND status NOT IN ('ditolak_kaprodi', 'dibatalkan')
                  AND mitra_id IS NOT NULL;
            ");

            // 2. Partial unique index untuk instansi manual (kanonikal huruf kecil dan trim) yang masih aktif
            DB::statement("
                CREATE UNIQUE INDEX IF NOT EXISTS uq_active_surat_manual
                ON surat_persetujuans (mahasiswa_id, LOWER(TRIM(nama_instansi_tujuan)))
                WHERE jenis_surat = 'surat_pengantar'
                  AND status NOT IN ('ditolak_kaprodi', 'dibatalkan')
                  AND mitra_id IS NULL
                  AND nama_instansi_tujuan IS NOT NULL;
            ");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("DROP INDEX IF EXISTS uq_active_surat_mitra;");
            DB::statement("DROP INDEX IF EXISTS uq_active_surat_manual;");
        }
    }
};
