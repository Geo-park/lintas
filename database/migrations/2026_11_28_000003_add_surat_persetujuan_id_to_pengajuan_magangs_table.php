<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('pengajuan_magangs')) {
            return;
        }

        Schema::table('pengajuan_magangs', function (Blueprint $table) {
            if (!Schema::hasColumn('pengajuan_magangs', 'surat_persetujuan_id')) {
                $table->foreignId('surat_persetujuan_id')
                    ->nullable()
                    ->after('pengajuan_awal_id')
                    ->constrained('surat_persetujuans')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('pengajuan_magangs')) {
            return;
        }

        Schema::table('pengajuan_magangs', function (Blueprint $table) {
            if (Schema::hasColumn('pengajuan_magangs', 'surat_persetujuan_id')) {
                $table->dropConstrainedForeignId('surat_persetujuan_id');
            }
        });
    }
};
