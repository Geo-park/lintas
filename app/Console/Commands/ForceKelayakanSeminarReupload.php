<?php

namespace App\Console\Commands;

use App\Models\KelayakanSeminar;
use App\Models\KelayakanSeminarArchive;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ForceKelayakanSeminarReupload extends Command
{
    protected $signature = 'kelayakan:force-reupload {--dry-run : Tampilkan jumlah tanpa mengubah database}';

    protected $description = 'Menandai Kelayakan Seminar lama sebagai arsip read-only dan mewajibkan upload ulang dokumen aktif.';

    public function handle(): int
    {
        $query = KelayakanSeminar::query()
            ->with('pengajuan')
            ->where(function ($query) {
                $query->whereNotNull('laporan_hasil_magang')
                    ->orWhereNotNull('draft_jurnal')
                    ->orWhereNotNull('produk_magang')
                    ->orWhereNotNull('produk_magang_link')
                    ->orWhereNotNull('output_magang')
                    ->orWhereNotNull('catatan_mahasiswa');
            })
            ->where(function ($query) {
                $query->whereNull('reupload_required_at')
                    ->orWhere('requires_reupload_after_revision', false);
            });

        $count = (clone $query)->count();

        if ($this->option('dry-run')) {
            $this->info("Dry-run: {$count} kelayakan lama akan ditandai wajib upload ulang.");
            return self::SUCCESS;
        }

        $processed = 0;
        $note = 'Dokumen ini dikirim sebelum revisi alur Kelayakan Seminar. Dokumen lama disimpan sebagai arsip read-only dan mahasiswa wajib upload ulang.';

        $query->chunkById(100, function ($kelayakans) use (&$processed, $note) {
            foreach ($kelayakans as $kelayakan) {
                DB::transaction(function () use ($kelayakan, $note, &$processed) {
                    KelayakanSeminarArchive::firstOrCreate(
                        ['kelayakan_seminar_id' => $kelayakan->id],
                        [
                            'pengajuan_id' => $kelayakan->pengajuan_id,
                            'mahasiswa_id' => $kelayakan->mahasiswa_id,
                            'judul_laporan' => $kelayakan->pengajuan?->judul_laporan,
                            'output_magang' => $kelayakan->output_magang,
                            'catatan_mahasiswa' => $kelayakan->catatan_mahasiswa,
                            'laporan_hasil_magang' => $kelayakan->laporan_hasil_magang,
                            'laporan_hasil_magang_original_name' => $kelayakan->laporan_hasil_magang_original_name,
                            'draft_jurnal' => $kelayakan->draft_jurnal,
                            'draft_jurnal_original_name' => $kelayakan->draft_jurnal_original_name,
                            'produk_magang' => $kelayakan->produk_magang,
                            'produk_magang_original_name' => $kelayakan->produk_magang_original_name,
                            'produk_magang_link' => $kelayakan->produk_magang_link,
                            'status_lama' => $kelayakan->status,
                            'status_persetujuan_dosen_lama' => $kelayakan->status_persetujuan_dosen,
                            'status_persetujuan_pembimbing_lama' => $kelayakan->status_persetujuan_pembimbing,
                            'archived_at' => now(),
                            'archive_note' => $note,
                        ]
                    );

                    $kelayakan->update([
                        'laporan_hasil_magang' => null,
                        'laporan_hasil_magang_original_name' => null,
                        'draft_jurnal' => null,
                        'draft_jurnal_original_name' => null,
                        'produk_magang' => null,
                        'produk_magang_original_name' => null,
                        'produk_magang_link' => null,
                        'output_magang' => null,
                        'catatan_mahasiswa' => null,
                        'requires_reupload_after_revision' => true,
                        'reupload_required_at' => now(),
                        'reupload_completed_at' => null,
                        'archive_note' => $note,
                    ]);

                    $processed++;
                });
            }
        });

        $this->info("Selesai: {$processed} kelayakan lama ditandai wajib upload ulang.");

        return self::SUCCESS;
    }
}
