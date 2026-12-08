<?php

namespace App\Http\Controllers\Mahasiswa;

use App\Http\Controllers\Controller;
use App\Models\SuratPersetujuan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class SuratResmiController extends Controller
{
    /**
     * Mengunduh surat resmi yang telah disetujui Kaprodi dan dibubuhi QR token Infor-Arsip.
     * Dilengkapi proteksi IDOR dan verifikasi status terbit resmi.
     */
    public function download($id)
    {
        $surat = $this->authorizeLetterAccess($id);

        $storageDisk = config('infor_arsip.storage_disk', 'local');
        $disk = Storage::disk($storageDisk);

        if (blank($surat->final_pdf_path) || !$disk->exists($surat->final_pdf_path)) {
            Log::error('SuratResmiController: Final PDF file not found in private storage', [
                'surat_id' => $surat->id,
                'final_pdf_path' => $surat->final_pdf_path,
            ]);
            abort(404, 'Berkas fisik surat resmi tidak ditemukan di penyimpanan privat server.');
        }

        $cleanNomor = $surat->nomor_surat ? Str::slug(str_replace(['/', '\\'], '-', $surat->nomor_surat)) : $surat->approval_ref;
        $fileName = $surat->jenis_surat === 'surat_pengantar'
            ? 'surat_pengantar_magang.pdf'
            : 'Surat_Resmi_' . Str::slug($surat->jenis_surat) . '_' . $cleanNomor . '.pdf';

        return $disk->download($surat->final_pdf_path, $fileName, [
            'Cache-Control' => 'no-cache, no-store, private',
            'Pragma' => 'no-cache',
        ]);
    }

    /**
     * Menampilkan pratinjau inline PDF surat resmi bertanda QR.
     */
    public function preview($id)
    {
        $surat = $this->authorizeLetterAccess($id);

        $storageDisk = config('infor_arsip.storage_disk', 'local');
        $disk = Storage::disk($storageDisk);

        if (blank($surat->final_pdf_path) || !$disk->exists($surat->final_pdf_path)) {
            abort(404, 'Berkas fisik surat resmi tidak ditemukan di penyimpanan privat server.');
        }

        $fileName = $surat->jenis_surat === 'surat_pengantar' ? 'surat_pengantar_magang.pdf' : null;

        return $disk->response($surat->final_pdf_path, $fileName, [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'no-cache, no-store, private',
        ]);
    }

    /**
     * Memvalidasi otorisasi kepemilikan dan status surat resmi.
     */
    protected function authorizeLetterAccess($id): SuratPersetujuan
    {
        if (!config('infor_arsip.enabled', false)) {
            abort(503, 'Fitur pengunduhan surat resmi ber-QR Infor-Arsip sedang dinonaktifkan.');
        }

        $user = auth()->user();
        if (!$user) {
            abort(401, 'Silakan login terlebih dahulu.');
        }

        $surat = SuratPersetujuan::findOrFail($id);

        // ABAC / IDOR Protection: Mahasiswa HANYA dapat mengunduh surat miliknya sendiri
        $mahasiswaProfile = $user->mahasiswaProfile;
        $isOwner = $mahasiswaProfile && (int) $surat->mahasiswa_id === (int) $mahasiswaProfile->id;
        $isAdmin = in_array($user->activeRole(), ['admin', 'superadmin'], true);

        if (!$isOwner && !$isAdmin) {
            Log::critical('SECURITY INCIDENT: IDOR attempt to download another student letter', [
                'attempted_by_user_id' => $user->id,
                'target_surat_id' => $surat->id,
                'surat_owner_mahasiswa_id' => $surat->mahasiswa_id,
                'client_ip' => request()->ip(),
            ]);
            abort(403, 'Akses ditolak: Anda tidak berhak mengakses atau mengunduh surat milik mahasiswa lain.');
        }

        // Keamanan Dokumen: Surat yang belum berstatus 'terbit' TIDAK BOLEH diunduh
        if ($surat->status !== 'terbit') {
            Log::warning('Unauthorized download attempt on un-published letter', [
                'surat_id' => $surat->id,
                'current_status' => $surat->status,
                'user_id' => $user->id,
            ]);
            abort(403, 'Surat belum resmi diterbitkan. Dokumen dalam status: ' . $surat->status);
        }

        return $surat;
    }
}
