<?php

use App\Support\MigrationSchemaHelper;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        MigrationSchemaHelper::transactional(function () {
            MigrationSchemaHelper::updateEnumColumn(
                'pengajuan_magangs',
                'status_pengajuan',
                ['pending', 'disetujui', 'revisi', 'ditolak', 'berjalan', 'selesai', 'dibatalkan'],
                false,
                'pending'
            );
        });
    }

    public function down(): void
    {
        MigrationSchemaHelper::transactional(function () {
            MigrationSchemaHelper::updateEnumColumn(
                'pengajuan_magangs',
                'status_pengajuan',
                ['pending', 'disetujui', 'revisi', 'ditolak', 'berjalan', 'selesai'],
                false,
                'pending'
            );
        });
    }
};
