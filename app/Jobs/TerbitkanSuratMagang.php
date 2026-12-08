<?php

namespace App\Jobs;

use App\Models\SuratPersetujuan;
use App\Services\InforArsipService;
use App\Services\LetterIssuanceService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;

class TerbitkanSuratMagang implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public array $backoff = [60, 300, 900];

    public function __construct(public int $suratId) {}

    public function handle(LetterIssuanceService $penerbit, InforArsipService $arsip): void
    {
        $surat = SuratPersetujuan::findOrFail($this->suratId);

        if ($surat->needsReconciliation()) {
            $hasil = $arsip->reconcileStatus($surat);
        } elseif ($surat->status === 'disetujui_kaprodi') {
            $penerbit->issue($surat);
            $hasil = $arsip->sendLetter($surat->refresh());
        } else {
            return;
        }

        if (!$hasil['success'] && $surat->refresh()->status !== 'gagal_terbit') {
            throw new RuntimeException($hasil['error'] ?? 'Penerbitan surat belum selesai.');
        }
    }
}
