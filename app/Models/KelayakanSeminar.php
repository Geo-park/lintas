<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KelayakanSeminar extends Model
{
    protected $fillable = [
        'pengajuan_id', 'mahasiswa_id', 'dosen_id', 'pembimbing_lapangan_id',
        'laporan_hasil_magang', 'laporan_hasil_magang_original_name', 'output_magang',
        'produk_magang', 'produk_magang_original_name', 'produk_magang_link',
        'draft_jurnal', 'draft_jurnal_original_name', 'catatan_mahasiswa', 'status',
        'requires_reupload_after_revision', 'reupload_required_at', 'reupload_completed_at', 'archive_note',
        'submitted_at', 'status_persetujuan_dosen', 'catatan_dosen', 'tanggal_persetujuan_dosen',
        'status_persetujuan_pembimbing', 'catatan_pembimbing', 'tanggal_persetujuan_pembimbing',
    ];

    protected $casts = [
        'requires_reupload_after_revision' => 'boolean',
        'reupload_required_at' => 'datetime',
        'reupload_completed_at' => 'datetime',
        'submitted_at' => 'datetime',
        'tanggal_persetujuan_dosen' => 'datetime',
        'tanggal_persetujuan_pembimbing' => 'datetime',
    ];

    public function pengajuan() { return $this->belongsTo(PengajuanMagang::class, 'pengajuan_id'); }
    public function mahasiswa() { return $this->belongsTo(MahasiswaProfile::class, 'mahasiswa_id'); }
    public function dosen() { return $this->belongsTo(Dosen::class); }
    public function pembimbingLapangan() { return $this->belongsTo(PembimbingLapangan::class, 'pembimbing_lapangan_id'); }
    public function catatanHistories() { return $this->hasMany(KelayakanSeminarCatatanHistory::class)->latest(); }
    public function documentValidations() { return $this->hasMany(KelayakanSeminarDocumentValidation::class); }
    public function archives() { return $this->hasMany(KelayakanSeminarArchive::class); }
    public function latestArchive() { return $this->hasOne(KelayakanSeminarArchive::class)->latestOfMany(); }

    public function isApproved(): bool
    {
        return $this->dokumenWajibTersedia() && $this->semuaDokumenDisetujui();
    }

    public function wajibUploadUlang(): bool
    {
        return (bool) $this->requires_reupload_after_revision && filled($this->reupload_required_at);
    }

    public function activeDocumentHistoryExists(string $documentKey): bool
    {
        if (! $this->wajibUploadUlang()) {
            return true;
        }

        $histories = $this->relationLoaded('catatanHistories')
            ? $this->catatanHistories
            : $this->catatanHistories()->get();

        return $histories
            ->where('document_key', $documentKey)
            ->filter(fn($history) => strcasecmp((string) $history->role_pemberi, 'Mahasiswa') === 0)
            ->contains(fn($history) => $history->created_at && $history->created_at->greaterThanOrEqualTo($this->reupload_required_at));
    }

    public function dokumenWajibTersedia(): bool
    {
        return $this->documentAvailable('laporan_hasil_magang')
            && $this->documentAvailable('draft_jurnal')
            && $this->documentAvailable('produk_magang');
    }

    public function documentAvailable(string $documentKey): bool
    {
        if ($this->wajibUploadUlang() && ! $this->activeDocumentHistoryExists($documentKey)) {
            return false;
        }

        return match ($documentKey) {
            'laporan_hasil_magang' => filled($this->laporan_hasil_magang),
            'draft_jurnal' => filled($this->draft_jurnal),
            'produk_magang' => filled($this->produk_magang) || filled($this->produk_magang_link),
            default => false,
        };
    }

    public function missingDocumentMessages(): array
    {
        $messages = [];

        if (! $this->documentAvailable('laporan_hasil_magang')) {
            $messages[] = 'Laporan Hasil Magang belum dikirim.';
        }

        if (! $this->documentAvailable('draft_jurnal')) {
            $messages[] = 'Draft Jurnal belum dikirim.';
        }

        if (! $this->documentAvailable('produk_magang')) {
            $messages[] = 'Produk Magang belum dikirim.';
        }

        return $messages;
    }

    public function documentValidationStatus(string $documentKey): string
    {
        if (! $this->documentAvailable($documentKey)) {
            return 'belum_dikirim';
        }

        $validations = $this->relationLoaded('documentValidations')
            ? $this->documentValidations
            : $this->documentValidations()->get();

        $documentValidations = $validations->where('document_key', $documentKey);

        if ($documentValidations->contains('status', 'revisi')) {
            return 'revisi';
        }

        foreach (KelayakanSeminarDocumentValidation::reviewerRoles() as $role) {
            $validation = $documentValidations->where('reviewer_role', $role)->first();

            if ($this->wajibUploadUlang() && $validation && $validation->updated_at && $validation->updated_at->lessThan($this->reupload_required_at)) {
                return 'menunggu';
            }

            if (($validation->status ?? 'menunggu') !== 'disetujui') {
                return 'menunggu';
            }
        }

        return 'disetujui';
    }

    public function documentStatusLabel(string $documentKey): string
    {
        return match ($this->documentValidationStatus($documentKey)) {
            'belum_dikirim' => 'Belum Dikirim',
            'revisi' => 'Direvisi',
            'disetujui' => 'Valid',
            default => 'Menunggu Validasi',
        };
    }

    public function documentStatusBadge(string $documentKey): string
    {
        return match ($this->documentValidationStatus($documentKey)) {
            'belum_dikirim' => 'secondary',
            'revisi' => 'danger',
            'disetujui' => 'success',
            default => 'warning text-dark',
        };
    }

    public function semuaDokumenDisetujui(): bool
    {
        $validations = $this->relationLoaded('documentValidations')
            ? $this->documentValidations
            : $this->documentValidations()->get();

        foreach (KelayakanSeminarDocumentValidation::documentKeys() as $documentKey) {
            foreach (KelayakanSeminarDocumentValidation::reviewerRoles() as $role) {
                $validation = $validations
                    ->where('document_key', $documentKey)
                    ->where('reviewer_role', $role)
                    ->first();

                if ($this->wajibUploadUlang() && $validation && $validation->updated_at && $validation->updated_at->lessThan($this->reupload_required_at)) {
                    return false;
                }

                if (($validation->status ?? 'menunggu') !== 'disetujui') {
                    return false;
                }
            }
        }

        return true;
    }

    public function statusRingkas(): string
    {
        $pengajuan = $this->relationLoaded('pengajuan') ? $this->pengajuan : $this->pengajuan()->first();
        if ($this->wajibUploadUlang() && ! $this->dokumenWajibTersedia()) {
            return 'Belum Lengkap';
        }

        if ($pengajuan && $this->hasActiveSeminarSubmissionAfterReupload()) {
            return 'Seminar Sudah Diajukan';
        }

        if ($this->missingDocumentMessages() !== []) {
            return 'Belum Lengkap';
        }

        foreach (KelayakanSeminarDocumentValidation::documentKeys() as $documentKey) {
            if ($this->documentValidationStatus($documentKey) === 'revisi') {
                return 'Perlu Revisi Dokumen';
            }
        }

        return $this->isApproved() ? 'Siap Ajukan Seminar' : 'Menunggu Validasi Dokumen';
    }

    public function statusSeminarHasil(): string
    {
        $pengajuan = $this->relationLoaded('pengajuan') ? $this->pengajuan : $this->pengajuan()->first();

        if ($this->wajibUploadUlang() && ! $this->dokumenWajibTersedia()) {
            return 'Kelayakan Belum Lengkap';
        }

        if ($pengajuan && $pengajuan->status_seminar === 'selesai' && $this->hasActiveSeminarSubmissionAfterReupload()) {
            return 'Selesai';
        }

        if ($pengajuan && $this->hasActiveSeminarSubmissionAfterReupload() && ($pengajuan->status_seminar === 'terjadwal' || filled($pengajuan->seminar_tanggal))) {
            return 'Terjadwal';
        }

        if (! $this->dokumenWajibTersedia()) {
            return 'Kelayakan Belum Lengkap';
        }

        if ($this->semuaDokumenDisetujui()) {
            return 'Jadwal Belum Diterbitkan';
        }

        return 'Kelayakan Masih Ada Yang Belum Divalidasi';
    }

    public function statusSeminarHasilBadge(): string
    {
        return match ($this->statusSeminarHasil()) {
            'Selesai' => 'success',
            'Terjadwal' => 'primary',
            'Jadwal Belum Diterbitkan' => 'info text-dark',
            'Kelayakan Masih Ada Yang Belum Divalidasi' => 'warning text-dark',
            default => 'secondary',
        };
    }

    public function hasActiveSeminarSubmissionAfterReupload(): bool
    {
        $pengajuan = $this->relationLoaded('pengajuan') ? $this->pengajuan : $this->pengajuan()->first();
        if (! $pengajuan) {
            return false;
        }

        if (! $this->wajibUploadUlang()) {
            return in_array($pengajuan->status_seminar, ['menunggu_jadwal', 'terjadwal', 'selesai'], true)
                || filled($pengajuan->seminar_tanggal);
        }

        $histories = $pengajuan->relationLoaded('statusHistories')
            ? $pengajuan->statusHistories
            : $pengajuan->statusHistories()->get();

        return $histories
            ->where('status', 'seminar_diajukan')
            ->contains(fn($history) => $history->created_at && $history->created_at->greaterThanOrEqualTo($this->reupload_required_at));
    }

}
