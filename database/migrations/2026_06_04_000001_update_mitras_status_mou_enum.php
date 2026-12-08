<?php

use App\Support\MigrationSchemaHelper;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration {
    public function up(): void
    {
        MigrationSchemaHelper::transactional(function () {
            MigrationSchemaHelper::updateEnumColumn('mitras', 'status_mou', ['aktif', 'tidak', 'expired'], false, 'tidak');
        });
    }

    public function down(): void
    {
        MigrationSchemaHelper::transactional(function () {
            MigrationSchemaHelper::updateEnumColumn('mitras', 'status_mou', ['aktif', 'tidak'], false, 'aktif');
        });
    }
};
