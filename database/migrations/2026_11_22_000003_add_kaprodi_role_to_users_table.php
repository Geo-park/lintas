<?php

use App\Support\MigrationSchemaHelper;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        MigrationSchemaHelper::transactional(function () {
            MigrationSchemaHelper::updateEnumColumn(
                'users',
                'role',
                ['superadmin', 'admin', 'mahasiswa', 'dosen', 'mitra', 'pembimbing_lapangan', 'kaprodi'],
                false,
                'mahasiswa'
            );
        });
    }

    public function down(): void
    {
        MigrationSchemaHelper::transactional(function () {
            if (DB::table('users')->where('role', 'kaprodi')->doesntExist()) {
                MigrationSchemaHelper::updateEnumColumn(
                    'users',
                    'role',
                    ['superadmin', 'admin', 'mahasiswa', 'dosen', 'mitra', 'pembimbing_lapangan'],
                    false,
                    'mahasiswa'
                );
            }
        });
    }
};
