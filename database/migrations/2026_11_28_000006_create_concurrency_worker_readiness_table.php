<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Tabel pelacak kesiapan (readiness registration) worker untuk pengujian konkurensi deterministik.
     */
    public function up(): void
    {
        if (!Schema::hasTable('concurrency_worker_readiness')) {
            Schema::create('concurrency_worker_readiness', function (Blueprint $table) {
                $table->id();
                $table->bigInteger('barrier_key')->index();
                $table->string('worker_id', 64);
                $table->string('status', 32)->default('READY');
                $table->timestamps();

                $table->unique(['barrier_key', 'worker_id'], 'uq_barrier_worker');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('concurrency_worker_readiness');
    }
};
