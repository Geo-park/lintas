<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('document_sequences')) {
            Schema::create('document_sequences', function (Blueprint $table) {
                $table->id();
                $table->string('document_type', 50)->default('surat_magang');
                $table->string('unit_code', 50)->default('Un.17/F.IV.J.3');
                $table->string('classification_code', 50)->default('PP.001');
                $table->unsignedSmallInteger('year');
                $table->unsignedTinyInteger('month');
                $table->unsignedInteger('last_number')->default(0);
                $table->timestamps();

                $table->unique(
                    ['document_type', 'unit_code', 'classification_code', 'year', 'month'],
                    'doc_seq_type_unit_class_ym_unique'
                );
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('document_sequences');
    }
};
