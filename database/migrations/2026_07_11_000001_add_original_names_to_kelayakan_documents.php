<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('kelayakan_seminars')) {
            Schema::table('kelayakan_seminars', function (Blueprint $table) {
                if (!Schema::hasColumn('kelayakan_seminars', 'laporan_hasil_magang_original_name')) {
                    $table->string('laporan_hasil_magang_original_name')->nullable()->after('laporan_hasil_magang');
                }
                if (!Schema::hasColumn('kelayakan_seminars', 'produk_magang_original_name')) {
                    $table->string('produk_magang_original_name')->nullable()->after('produk_magang');
                }
                if (!Schema::hasColumn('kelayakan_seminars', 'draft_jurnal_original_name')) {
                    $table->string('draft_jurnal_original_name')->nullable()->after('draft_jurnal');
                }
            });
        }

        if (Schema::hasTable('kelayakan_seminar_catatan_histories')) {
            Schema::table('kelayakan_seminar_catatan_histories', function (Blueprint $table) {
                if (!Schema::hasColumn('kelayakan_seminar_catatan_histories', 'file_path')) {
                    $table->string('file_path')->nullable()->after('document_key');
                }
                if (!Schema::hasColumn('kelayakan_seminar_catatan_histories', 'file_original_name')) {
                    $table->string('file_original_name')->nullable()->after('file_path');
                }
                if (!Schema::hasColumn('kelayakan_seminar_catatan_histories', 'produk_magang_link')) {
                    $table->string('produk_magang_link', 2048)->nullable()->after('file_original_name');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('kelayakan_seminar_catatan_histories')) {
            Schema::table('kelayakan_seminar_catatan_histories', function (Blueprint $table) {
                foreach (['produk_magang_link', 'file_original_name', 'file_path'] as $column) {
                    if (Schema::hasColumn('kelayakan_seminar_catatan_histories', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }

        if (Schema::hasTable('kelayakan_seminars')) {
            Schema::table('kelayakan_seminars', function (Blueprint $table) {
                foreach (['draft_jurnal_original_name', 'produk_magang_original_name', 'laporan_hasil_magang_original_name'] as $column) {
                    if (Schema::hasColumn('kelayakan_seminars', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
    }
};
