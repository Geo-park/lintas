<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prodis', function (Blueprint $table) {
            if (!Schema::hasColumn('prodis', 'kaprodi_user_id')) {
                $table->foreignId('kaprodi_user_id')->nullable()->after('nama_prodi')->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('prodis', 'kaprodi_nama')) {
                $table->string('kaprodi_nama')->nullable()->after('kaprodi_user_id');
            }
            if (!Schema::hasColumn('prodis', 'kaprodi_nip')) {
                $table->string('kaprodi_nip')->nullable()->after('kaprodi_nama');
            }
        });
    }

    public function down(): void
    {
        Schema::table('prodis', function (Blueprint $table) {
            if (Schema::hasColumn('prodis', 'kaprodi_user_id')) {
                $table->dropConstrainedForeignId('kaprodi_user_id');
            }
            if (Schema::hasColumn('prodis', 'kaprodi_nip')) {
                $table->dropColumn('kaprodi_nip');
            }
            if (Schema::hasColumn('prodis', 'kaprodi_nama')) {
                $table->dropColumn('kaprodi_nama');
            }
        });
    }
};
