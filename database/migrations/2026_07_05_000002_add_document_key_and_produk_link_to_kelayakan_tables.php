<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('kelayakan_seminars') && !Schema::hasColumn('kelayakan_seminars', 'produk_magang_link')) {
            Schema::table('kelayakan_seminars', function (Blueprint $table) {
                $table->string('produk_magang_link', 2048)->nullable()->after('produk_magang');
            });
        }

        if (Schema::hasTable('kelayakan_seminar_catatan_histories') && !Schema::hasColumn('kelayakan_seminar_catatan_histories', 'document_key')) {
            Schema::table('kelayakan_seminar_catatan_histories', function (Blueprint $table) {
                $table->string('document_key', 60)->nullable()->after('nama_pemberi')->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('kelayakan_seminars') && Schema::hasColumn('kelayakan_seminars', 'produk_magang_link')) {
            Schema::table('kelayakan_seminars', function (Blueprint $table) {
                $table->dropColumn('produk_magang_link');
            });
        }

        if (Schema::hasTable('kelayakan_seminar_catatan_histories') && Schema::hasColumn('kelayakan_seminar_catatan_histories', 'document_key')) {
            Schema::table('kelayakan_seminar_catatan_histories', function (Blueprint $table) {
                $table->dropIndex(['document_key']);
                $table->dropColumn('document_key');
            });
        }
    }
};
