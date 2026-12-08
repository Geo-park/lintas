<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HandlesSecurePublicFiles;
use App\Models\Bimbingan;
use App\Models\Logbook;
use App\Models\PengajuanMagang;

class LogbookLampiranController extends Controller
{
    use HandlesSecurePublicFiles;

    public function preview(Logbook $logbook)
    {
        $logbook->loadMissing('pengajuan.mahasiswa', 'pengajuan.pembimbingLapangan', 'pengajuan.mitra.mitraUsers.user');
        abort_unless($this->canAccess($logbook), 403);

        $path = $this->normalizePublicPath($logbook->lampiran_pdf);
        abort_if(!$path || !$this->publicFileExists($path), 404);

        $filename = 'Lampiran Diary Magang ' . ($logbook->pengajuan?->mahasiswa?->nama_lengkap ?? 'Mahasiswa') . '.pdf';

        return $this->publicInlineResponse($path, $filename);
    }

    private function canAccess(Logbook $logbook): bool
    {
        $user = auth()->user();
        if (!$user || !$logbook->pengajuan) {
            return false;
        }

        if ($user->hasRoleAccess('admin') || $user->hasRoleAccess('superadmin')) {
            return true;
        }

        if ($user->hasRoleAccess('mahasiswa') && $this->idsMatch($logbook->pengajuan->mahasiswa_id, $user->mahasiswaProfile?->id)) {
            return true;
        }

        if ($user->hasRoleAccess('dosen') && Bimbingan::where('pengajuan_id', $logbook->pengajuan_id)
            ->where('dosen_id', $user->dosen?->id)
            ->exists()) {
            return true;
        }

        if ($user->hasRoleAccess('pembimbing_lapangan') && $this->idsMatch($logbook->pengajuan->pembimbing_lapangan_id, $user->pembimbingLapangan?->id)) {
            return true;
        }

        if ($user->hasRoleAccess('mitra')) {
            return PengajuanMagang::whereKey($logbook->pengajuan_id)
                ->whereHas('mitra.mitraUsers', fn($query) => $query->where('user_id', $user->id))
                ->exists();
        }

        return false;
    }

    protected function idsMatch($left, $right): bool
    {
        return $left !== null && $right !== null && (int) $left === (int) $right;
    }
}
