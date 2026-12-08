<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Menambahkan partial unique index pada nomor_surat untuk menjamin lapisan perlindungan
     * database terakhir terhadap duplikasi alokasi nomor surat resmi.
     */
    public function up(): void
    {
        if (Schema::hasTable('surat_persetujuans')) {
            if (DB::getDriverName() === 'pgsql') {
                DB::statement('
                    CREATE UNIQUE INDEX IF NOT EXISTS uq_surat_persetujuans_nomor_surat 
                    ON surat_persetujuans (nomor_surat) 
                    WHERE nomor_surat IS NOT NULL
                ');
            } else {
                Schema::table('surat_persetujuans', function (Blueprint $table) {
                    $table->unique('nomor_surat', 'uq_surat_persetujuans_nomor_surat');
                });
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('surat_persetujuans')) {
            if (DB::getDriverName() === 'pgsql') {
                DB::statement('DROP INDEX IF EXISTS uq_surat_persetujuans_nomor_surat');
            } else {
                Schema::table('surat_persetujuans', function (Blueprint $table) {
                    $table->dropUnique('uq_surat_persetujuans_nomor_surat');
                });
            }
        }
    }
};
