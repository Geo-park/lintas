<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('surat_persetujuans')) {
            return;
        }

        // 1. Lepaskan FK lama pada pengajuan_id (cascadeOnDelete) agar bisa diubah menjadi nullable + nullOnDelete
        $this->dropForeignKeyIfExists('surat_persetujuans', 'pengajuan_id');

        Schema::table('surat_persetujuans', function (Blueprint $table) {
            $table->unsignedBigInteger('pengajuan_id')->nullable()->change();
            $table->string('approval_ref', 64)->nullable()->change();
            $table->string('idempotency_key', 64)->nullable()->change();
        });

        Schema::table('surat_persetujuans', function (Blueprint $table) {
            $table->foreign('pengajuan_id')
                ->references('id')
                ->on('pengajuan_magangs')
                ->nullOnDelete();
        });

        // 2. Tambahkan relasi & atribut snapshot Surat Permohonan Magang mandiri
        Schema::table('surat_persetujuans', function (Blueprint $table) {
            if (!Schema::hasColumn('surat_persetujuans', 'periode_id')) {
                $table->foreignId('periode_id')->nullable()->after('prodi_id')->constrained('periodes')->nullOnDelete();
            }
            if (!Schema::hasColumn('surat_persetujuans', 'mitra_id')) {
                $table->foreignId('mitra_id')->nullable()->after('periode_id')->constrained('mitras')->nullOnDelete();
            }
            if (!Schema::hasColumn('surat_persetujuans', 'nama_instansi_tujuan')) {
                $table->string('nama_instansi_tujuan')->nullable()->after('mitra_id');
            }
            if (!Schema::hasColumn('surat_persetujuans', 'alamat_instansi_tujuan')) {
                $table->text('alamat_instansi_tujuan')->nullable()->after('nama_instansi_tujuan');
            }
            if (!Schema::hasColumn('surat_persetujuans', 'kota_instansi_tujuan')) {
                $table->string('kota_instansi_tujuan', 120)->nullable()->after('alamat_instansi_tujuan');
            }
            if (!Schema::hasColumn('surat_persetujuans', 'bidang_divisi')) {
                $table->string('bidang_divisi', 150)->nullable()->after('kota_instansi_tujuan');
            }
            if (!Schema::hasColumn('surat_persetujuans', 'posisi_magang')) {
                $table->string('posisi_magang', 150)->nullable()->after('bidang_divisi');
            }
            if (!Schema::hasColumn('surat_persetujuans', 'kontak_instansi')) {
                $table->string('kontak_instansi', 100)->nullable()->after('posisi_magang');
            }
            if (!Schema::hasColumn('surat_persetujuans', 'email_instansi')) {
                $table->string('email_instansi', 150)->nullable()->after('kontak_instansi');
            }
            if (!Schema::hasColumn('surat_persetujuans', 'nama_penerima_surat')) {
                $table->string('nama_penerima_surat', 150)->nullable()->after('email_instansi');
            }
            if (!Schema::hasColumn('surat_persetujuans', 'jabatan_penerima_surat')) {
                $table->string('jabatan_penerima_surat', 150)->nullable()->after('nama_penerima_surat');
            }
            if (!Schema::hasColumn('surat_persetujuans', 'tanggal_mulai')) {
                $table->date('tanggal_mulai')->nullable()->after('jabatan_penerima_surat');
            }
            if (!Schema::hasColumn('surat_persetujuans', 'tanggal_selesai')) {
                $table->date('tanggal_selesai')->nullable()->after('tanggal_mulai');
            }
            if (!Schema::hasColumn('surat_persetujuans', 'deskripsi_kegiatan')) {
                $table->text('deskripsi_kegiatan')->nullable()->after('tanggal_selesai');
            }
            if (!Schema::hasColumn('surat_persetujuans', 'mahasiswa_nim_snapshot')) {
                $table->string('mahasiswa_nim_snapshot', 50)->nullable()->after('deskripsi_kegiatan');
            }
            if (!Schema::hasColumn('surat_persetujuans', 'mahasiswa_nama_snapshot')) {
                $table->string('mahasiswa_nama_snapshot', 150)->nullable()->after('mahasiswa_nim_snapshot');
            }
            if (!Schema::hasColumn('surat_persetujuans', 'prodi_nama_snapshot')) {
                $table->string('prodi_nama_snapshot', 150)->nullable()->after('mahasiswa_nama_snapshot');
            }
            if (!Schema::hasColumn('surat_persetujuans', 'fakultas_nama_snapshot')) {
                $table->string('fakultas_nama_snapshot', 150)->nullable()->after('prodi_nama_snapshot');
            }
            if (!Schema::hasColumn('surat_persetujuans', 'semester_berjalan_snapshot')) {
                $table->unsignedTinyInteger('semester_berjalan_snapshot')->nullable()->after('fakultas_nama_snapshot');
            }
            if (!Schema::hasColumn('surat_persetujuans', 'tahun_akademik_snapshot')) {
                $table->string('tahun_akademik_snapshot', 50)->nullable()->after('semester_berjalan_snapshot');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('surat_persetujuans')) {
            return;
        }

        $this->dropForeignKeyIfExists('surat_persetujuans', 'periode_id');
        $this->dropForeignKeyIfExists('surat_persetujuans', 'mitra_id');

        Schema::table('surat_persetujuans', function (Blueprint $table) {
            $columns = [
                'periode_id',
                'mitra_id',
                'nama_instansi_tujuan',
                'alamat_instansi_tujuan',
                'kota_instansi_tujuan',
                'bidang_divisi',
                'posisi_magang',
                'kontak_instansi',
                'email_instansi',
                'nama_penerima_surat',
                'jabatan_penerima_surat',
                'tanggal_mulai',
                'tanggal_selesai',
                'deskripsi_kegiatan',
                'mahasiswa_nim_snapshot',
                'mahasiswa_nama_snapshot',
                'prodi_nama_snapshot',
                'fakultas_nama_snapshot',
                'semester_berjalan_snapshot',
                'tahun_akademik_snapshot',
            ];

            $existing = array_values(array_filter($columns, fn (string $col) => Schema::hasColumn('surat_persetujuans', $col)));
            if (!empty($existing)) {
                $table->dropColumn($existing);
            }
        });

        // Kembalikan constraint NOT NULL secara aman HANYA bila tidak ada data NULL (zero data loss)
        if (DB::table('surat_persetujuans')->whereNull('approval_ref')->doesntExist()) {
            Schema::table('surat_persetujuans', function (Blueprint $table) {
                $table->string('approval_ref', 64)->nullable(false)->change();
            });
        }

        if (DB::table('surat_persetujuans')->whereNull('idempotency_key')->doesntExist()) {
            Schema::table('surat_persetujuans', function (Blueprint $table) {
                $table->string('idempotency_key', 64)->nullable(false)->change();
            });
        }

        if (DB::table('surat_persetujuans')->whereNull('pengajuan_id')->doesntExist()) {
            $this->dropForeignKeyIfExists('surat_persetujuans', 'pengajuan_id');
            Schema::table('surat_persetujuans', function (Blueprint $table) {
                $table->unsignedBigInteger('pengajuan_id')->nullable(false)->change();
                $table->foreign('pengajuan_id')
                    ->references('id')
                    ->on('pengajuan_magangs')
                    ->cascadeOnDelete();
            });
        }
    }

    private function dropForeignKeyIfExists(string $table, string $column): void
    {
        $foreignKeys = Schema::getForeignKeys($table);
        foreach ($foreignKeys as $fk) {
            if (in_array($column, $fk['columns'] ?? [], true)) {
                $fkName = $fk['name'] ?? null;
                Schema::table($table, function (Blueprint $blueprint) use ($column, $fkName) {
                    if ($fkName) {
                        $blueprint->dropForeign($fkName);
                    } else {
                        $blueprint->dropForeign([$column]);
                    }
                });
                break;
            }
        }
    }
};
