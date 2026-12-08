<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HandlesSecurePublicFiles;
use App\Models\Bimbingan;
use App\Models\KelayakanSeminar;
use App\Models\KelayakanSeminarArchive;
use App\Models\User;
use Illuminate\Support\Facades\Log;

class KelayakanSeminarDocumentController extends Controller
{
    use HandlesSecurePublicFiles;

    public function preview(KelayakanSeminar $kelayakan, string $documentKey)
    {
        $this->authorizeDocumentAccess($kelayakan, $documentKey);
        $path = $this->documentPath($kelayakan, $documentKey);
        $filename = $this->documentFilename($kelayakan, $documentKey, $path);
        $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

        if (!in_array($extension, ['pdf', 'png', 'jpg', 'jpeg', 'webp'], true)) {
            return $this->publicDownloadResponse($path, $filename);
        }

        return $this->publicInlineResponse($path, $filename);
    }

    public function download(KelayakanSeminar $kelayakan, string $documentKey)
    {
        $this->authorizeDocumentAccess($kelayakan, $documentKey);
        $path = $this->documentPath($kelayakan, $documentKey);

        return $this->publicDownloadResponse($path, $this->documentFilename($kelayakan, $documentKey, $path));
    }

    public function previewArchive(KelayakanSeminarArchive $archive, string $documentKey)
    {
        $archive->loadMissing('kelayakanSeminar');
        abort_unless($archive->kelayakanSeminar && $this->canAccess($archive->kelayakanSeminar), 403);

        $path = $this->archiveDocumentPath($archive, $documentKey);
        $filename = $archive->documentOriginalName($documentKey) ?: basename($this->normalizePublicPath($path) ?: $path);
        $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

        if (!in_array($extension, ['pdf', 'png', 'jpg', 'jpeg', 'webp'], true)) {
            return $this->publicDownloadResponse($path, $filename);
        }

        return $this->publicInlineResponse($path, $filename);
    }

    public function downloadArchive(KelayakanSeminarArchive $archive, string $documentKey)
    {
        $archive->loadMissing('kelayakanSeminar');
        abort_unless($archive->kelayakanSeminar && $this->canAccess($archive->kelayakanSeminar), 403);

        $path = $this->archiveDocumentPath($archive, $documentKey);
        $filename = $archive->documentOriginalName($documentKey) ?: basename($this->normalizePublicPath($path) ?: $path);

        return $this->publicDownloadResponse($path, $filename);
    }

    private function documentPath(KelayakanSeminar $kelayakan, string $documentKey): ?string
    {
        abort_unless(in_array($documentKey, ['laporan_hasil_magang', 'draft_jurnal', 'produk_magang'], true), 404);

        $path = match ($documentKey) {
            'draft_jurnal' => $kelayakan->draft_jurnal,
            'produk_magang' => $kelayakan->produk_magang,
            default => $kelayakan->laporan_hasil_magang,
        };

        abort_if(blank($path), 404);

        return $path;
    }

    private function documentFilename(KelayakanSeminar $kelayakan, string $documentKey, ?string $path): string
    {
        $originalName = match ($documentKey) {
            'draft_jurnal' => $kelayakan->draft_jurnal_original_name,
            'produk_magang' => $kelayakan->produk_magang_original_name,
            default => $kelayakan->laporan_hasil_magang_original_name,
        };

        return $originalName ?: basename($this->normalizePublicPath($path) ?: $path);
    }

    private function archiveDocumentPath(KelayakanSeminarArchive $archive, string $documentKey): ?string
    {
        abort_unless(in_array($documentKey, ['laporan_hasil_magang', 'draft_jurnal', 'produk_magang'], true), 404);

        $path = $archive->documentPath($documentKey);
        abort_if(blank($path), 404);

        return $path;
    }

    private function canAccess(KelayakanSeminar $kelayakan): bool
    {
        $kelayakan->loadMissing([
            'dosen.user',
            'pembimbingLapangan.user',
            'pengajuan.bimbingans.dosen.user',
            'pengajuan.pembimbingLapangan.user',
            'pengajuan.pembimbingLapanganLegacy.user',
        ]);
        $user = auth()->user();
        if (!$user) {
            return false;
        }

        return $this->userCanAccessKelayakanDocument($user, $kelayakan);
    }

    private function authorizeDocumentAccess(KelayakanSeminar $kelayakan, string $documentKey): void
    {
        if ($this->canAccess($kelayakan)) {
            return;
        }

        $user = auth()->user();
        Log::warning('Kelayakan document access denied', [
            'user_id' => $user?->id,
            'role' => $user?->role,
            'active_role' => session('active_role') ?? $user?->getAttribute('active_role') ?? $user?->activeRole(),
            'kelayakan_id' => $kelayakan->id,
            'mahasiswa_id' => $kelayakan->mahasiswa_id,
            'pengajuan_id' => $kelayakan->pengajuan_id,
            'dosen_id' => $kelayakan->dosen_id,
            'pembimbing_lapangan_id' => $kelayakan->pembimbing_lapangan_id,
            'pengajuan_pembimbing_lapangan_id' => $kelayakan->pengajuan?->pembimbing_lapangan_id,
            'document_key' => $documentKey,
            'resolved_dosen_ids' => $this->resolvedDosenIds($user, $kelayakan),
            'resolved_pembimbing_ids' => $this->resolvedPembimbingIds($user, $kelayakan),
        ]);

        abort(403);
    }

    private function userCanAccessKelayakanDocument(User $user, KelayakanSeminar $kelayakan): bool
    {
        $activeRole = session('active_role') ?? $user->getAttribute('active_role') ?? $user->role;
        $rolesToCheck = collect([$user->role, $activeRole])->filter()->unique()->values();

        if ($user->hasRoleAccess('admin') || $user->hasRoleAccess('superadmin')) {
            return true;
        }

        if ($user->hasRoleAccess('mahasiswa') && $this->idsMatch($kelayakan->mahasiswa_id, $user->mahasiswaProfile?->id)) {
            return true;
        }

        $canAccessAsDosen = false;
        if ($user->hasRoleAccess('dosen') || $rolesToCheck->contains('dosen')) {
            $dosenId = $user->dosen?->id;
            $dosenUserId = $user->id;
            $dosenEmail = strtolower((string) $user->email);
            $bimbinganDosenIds = $kelayakan->pengajuan?->bimbingans
                ? $kelayakan->pengajuan->bimbingans->pluck('dosen_id')->filter()->all()
                : [];
            $bimbinganDosenUserIds = $kelayakan->pengajuan?->bimbingans
                ? $kelayakan->pengajuan->bimbingans->map(fn($bimbingan) => $bimbingan->dosen?->user_id)->filter()->all()
                : [];
            $relatedDosens = collect([$kelayakan->dosen])
                ->merge($kelayakan->pengajuan?->bimbingans?->map(fn($bimbingan) => $bimbingan->dosen) ?? collect())
                ->filter();
            $matchesDosenProfile = $dosenId && (
                $this->idsMatch($kelayakan->dosen_id, $dosenId)
                || $this->idsMatch($kelayakan->pengajuan?->getAttribute('dosen_id'), $dosenId)
                || $this->idsMatch($kelayakan->pengajuan?->getAttribute('dosen_pembimbing_id'), $dosenId)
                || in_array((int) $dosenId, array_map('intval', $bimbinganDosenIds), true)
                || $relatedDosens->contains(fn($dosen) => $this->idsMatch($dosen->id, $dosenId))
            );
            $matchesDosenUser = $this->idsMatch($kelayakan->dosen?->user_id, $dosenUserId)
                || in_array((int) $dosenUserId, array_map('intval', $bimbinganDosenUserIds), true)
                || $relatedDosens->contains(fn($dosen) => $this->idsMatch($dosen->user_id, $dosenUserId));
            $matchesDosenEmail = $dosenEmail !== '' && $relatedDosens
                ->contains(fn($dosen) => strtolower((string) $dosen->email_dosen) === $dosenEmail);

            $canAccessAsDosen = $matchesDosenProfile
                || $matchesDosenUser
                || $matchesDosenEmail
                || Bimbingan::where('pengajuan_id', $kelayakan->pengajuan_id)
                    ->where(function ($query) use ($dosenId, $dosenUserId) {
                        $query->whereHas('dosen', fn($q) => $q->where('user_id', $dosenUserId));
                        if ($dosenId) {
                            $query->orWhere('dosen_id', $dosenId);
                        }
                    })
                    ->exists();
        }

        $canAccessAsPembimbing = false;
        if ($user->hasRoleAccess('pembimbing_lapangan') || $rolesToCheck->contains('pembimbing_lapangan')) {
            $pembimbingId = $user->pembimbingLapangan?->id;
            $pembimbingUserId = $user->id;
            $pembimbingEmail = strtolower((string) $user->email);
            $relatedPembimbings = collect([
                $kelayakan->pembimbingLapangan,
                $kelayakan->pengajuan?->pembimbingLapangan,
                $kelayakan->pengajuan?->pembimbingLapanganLegacy,
            ])->filter();
            $matchesPembimbingProfile = $pembimbingId && $relatedPembimbings
                ->contains(fn($pembimbing) => $this->idsMatch($pembimbing->id, $pembimbingId));
            $matchesPembimbingUser = $relatedPembimbings
                ->contains(fn($pembimbing) => $this->idsMatch($pembimbing->user_id, $pembimbingUserId));
            $matchesPembimbingEmail = $pembimbingEmail !== '' && $relatedPembimbings
                ->contains(fn($pembimbing) => strtolower((string) $pembimbing->email) === $pembimbingEmail);

            $canAccessAsPembimbing = $this->idsMatch($kelayakan->pembimbing_lapangan_id, $pembimbingId)
                || $this->idsMatch($kelayakan->getAttribute('pembimbing_id'), $pembimbingId)
                || $this->idsMatch($kelayakan->pembimbingLapangan?->user_id, $pembimbingUserId)
                || $this->idsMatch($kelayakan->pengajuan?->pembimbing_lapangan_id, $pembimbingId)
                || $this->idsMatch($kelayakan->pengajuan?->getAttribute('pembimbing_id'), $pembimbingId)
                || $this->idsMatch($kelayakan->pengajuan?->pembimbingLapangan?->user_id, $pembimbingUserId)
                || $this->idsMatch($kelayakan->pengajuan?->pembimbingLapanganLegacy?->id, $pembimbingId)
                || $this->idsMatch($kelayakan->pengajuan?->pembimbingLapanganLegacy?->user_id, $pembimbingUserId)
                || $matchesPembimbingProfile
                || $matchesPembimbingUser
                || $matchesPembimbingEmail;
        }

        return $canAccessAsDosen || $canAccessAsPembimbing;
    }

    private function resolvedDosenIds(?User $user, KelayakanSeminar $kelayakan): array
    {
        if (!$user) {
            return [];
        }

        return collect([
            $user->dosen?->id,
            $kelayakan->dosen_id,
            $kelayakan->pengajuan?->getAttribute('dosen_id'),
            $kelayakan->pengajuan?->getAttribute('dosen_pembimbing_id'),
        ])
            ->merge($kelayakan->pengajuan?->bimbingans?->pluck('dosen_id') ?? collect())
            ->filter(fn($id) => filled($id))
            ->map(fn($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    private function resolvedPembimbingIds(?User $user, KelayakanSeminar $kelayakan): array
    {
        if (!$user) {
            return [];
        }

        return collect([
            $user->pembimbingLapangan?->id,
            $kelayakan->pembimbing_lapangan_id,
            $kelayakan->getAttribute('pembimbing_id'),
            $kelayakan->pengajuan?->pembimbing_lapangan_id,
            $kelayakan->pengajuan?->getAttribute('pembimbing_id'),
            $kelayakan->pengajuan?->pembimbingLapangan?->id,
            $kelayakan->pengajuan?->pembimbingLapanganLegacy?->id,
        ])
            ->filter(fn($id) => filled($id))
            ->map(fn($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }
}
