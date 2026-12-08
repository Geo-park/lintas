<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('logbooks', 'lampiran_pdf')) {
            return;
        }

        Schema::table('logbooks', function (Blueprint $table) {
            $table->string('lampiran_pdf')->nullable()->after('bukti_foto');
        });
    }

    public function down(): void
    {
        if (!Schema::hasColumn('logbooks', 'lampiran_pdf')) {
            return;
        }

        Schema::table('logbooks', function (Blueprint $table) {
            $table->dropColumn('lampiran_pdf');
        });
    }
};
