<?php

use App\Support\MigrationSchemaHelper;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration {
    public function up(): void
    {
        MigrationSchemaHelper::transactional(function () {
            MigrationSchemaHelper::updateEnumColumn('dokumens', 'jenis_dokumen', [
                'surat_permohonan',
                'surat_diterima',
                'proposal_magang',
                'laporan',
                'surat_pengantar',
                'surat_keterangan_magang',
                'sk_magang',
                'surat_seminar',
            ]);
        });
    }

    public function down(): void
    {
        MigrationSchemaHelper::transactional(function () {
            MigrationSchemaHelper::updateEnumColumn('dokumens', 'jenis_dokumen', [
                'surat_permohonan',
                'surat_diterima',
                'laporan',
                'surat_pengantar',
                'surat_keterangan_magang',
                'sk_magang',
                'surat_seminar',
            ]);
        });
    }
};
