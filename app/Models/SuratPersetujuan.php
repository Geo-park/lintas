<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class SuratPersetujuan extends Model
{
    /**
     * Daftar field aman yang boleh diisi oleh alur pengajuan surat mandiri mahasiswa.
     * Field keputusan/integrasi (status, approval_ref, nomor_surat, hash, dll.) dikunci di server.
     */
    public const STANDALONE_SUBMISSION_FIELDS = [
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
    ];

    protected $fillable = [
        'pengajuan_id',
        'mahasiswa_id',
        'prodi_id',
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
        'jenis_surat',
        'nomor_surat',
        'nomor_agenda',
        'approval_ref',
        'source_document_id',
        'idempotency_key',
        'kaprodi_user_id',
        'kaprodi_nama',
        'kaprodi_nip',
        'status',
        'catatan_kaprodi',
        'approved_at',
        'preliminary_pdf_path',
        'preliminary_pdf_hash',
        'qr_token',
        'qr_verification_url',
        'final_pdf_path',
        'final_pdf_hash',
        'infor_arsip_doc_id',
        'infor_arsip_response',
        'failure_reason',
        'sync_status',
    ];

    protected $casts = [
        'tanggal_mulai' => 'date',
        'tanggal_selesai' => 'date',
        'semester_berjalan_snapshot' => 'integer',
        'approved_at' => 'datetime',
        'infor_arsip_response' => 'array',
    ];

    public function pengajuan()
    {
        return $this->belongsTo(PengajuanMagang::class, 'pengajuan_id');
    }

    public function mahasiswa()
    {
        return $this->belongsTo(MahasiswaProfile::class, 'mahasiswa_id');
    }

    public function prodi()
    {
        return $this->belongsTo(Prodi::class, 'prodi_id');
    }

    public function periode()
    {
        return $this->belongsTo(Periode::class, 'periode_id');
    }

    public function mitra()
    {
        return $this->belongsTo(Mitra::class, 'mitra_id');
    }

    public function kaprodiUser()
    {
        return $this->belongsTo(User::class, 'kaprodi_user_id');
    }

    public function pengajuanMagangs()
    {
        return $this->hasMany(PengajuanMagang::class, 'surat_persetujuan_id');
    }

    public function webhookEvents()
    {
        return $this->hasMany(InforArsipWebhookEvent::class, 'surat_persetujuan_id');
    }

    /**
     * Mengisi snapshot identitas mahasiswa, prodi/fakultas, dan semester berjalan saat permohonan dibuat/disahkan.
     */
    public function fillIdentitySnapshot(?MahasiswaProfile $mahasiswa = null, ?Periode $periode = null): void
    {
        $mahasiswa ??= $this->mahasiswa;
        $periode ??= $this->periode;

        if ($mahasiswa) {
            $mahasiswa->loadMissing(['prodi.fakultas', 'fakultas']);
            $this->mahasiswa_nim_snapshot = $this->mahasiswa_nim_snapshot ?: $mahasiswa->nim;
            $this->mahasiswa_nama_snapshot = $this->mahasiswa_nama_snapshot ?: $mahasiswa->nama_lengkap;
            $this->prodi_nama_snapshot = $this->prodi_nama_snapshot ?: $mahasiswa->prodi?->nama_prodi;
            $this->fakultas_nama_snapshot = $this->fakultas_nama_snapshot
                ?: ($mahasiswa->fakultas?->nama_fakultas ?: $mahasiswa->prodi?->fakultas?->nama_fakultas);
            if ($this->semester_berjalan_snapshot === null && $mahasiswa->semester !== null) {
                $this->semester_berjalan_snapshot = (int) $mahasiswa->semester;
            }
        }

        if ($periode) {
            $this->tahun_akademik_snapshot = $this->tahun_akademik_snapshot ?: $periode->nama_periode;
        }
    }

    public function resolvedInstansiNama(): string
    {
        return (string) ($this->nama_instansi_tujuan
            ?: $this->mitra?->nama_instansi
            ?: $this->pengajuan?->mitra?->nama_instansi
            ?: $this->pengajuan?->nama_instansi_manual
            ?: '-');
    }

    public function resolvedInstansiAlamat(): string
    {
        return (string) ($this->alamat_instansi_tujuan
            ?: $this->mitra?->alamat
            ?: $this->pengajuan?->mitra?->alamat
            ?: $this->pengajuan?->alamat_instansi_manual
            ?: '-');
    }

    public function resolvedBidangDivisi(): string
    {
        return (string) ($this->bidang_divisi
            ?: $this->posisi_magang
            ?: $this->pengajuan?->posisi_magang
            ?: '-');
    }

    public function resolvedMahasiswaNama(): string
    {
        return (string) ($this->mahasiswa_nama_snapshot ?: $this->mahasiswa?->nama_lengkap ?: '-');
    }

    public function resolvedMahasiswaNim(): string
    {
        return (string) ($this->mahasiswa_nim_snapshot ?: $this->mahasiswa?->nim ?: '-');
    }

    public function resolvedProdiNama(): string
    {
        return (string) ($this->prodi_nama_snapshot
            ?: $this->prodi?->nama_prodi
            ?: $this->mahasiswa?->prodi?->nama_prodi
            ?: '-');
    }

    public static function generateApprovalRef(): string
    {
        return 'APV-MBKM-' . date('Y') . '-' . strtoupper(Str::random(10));
    }

    public static function generateSourceDocumentId(): string
    {
        return 'SURAT-MBKM-' . date('Y') . '-' . strtoupper(Str::random(10));
    }

    public static function generateIdempotencyKey(): string
    {
        return (string) Str::uuid();
    }

    public function calculatePreliminaryHash(string $absolutePath): ?string
    {
        if (file_exists($absolutePath)) {
            $hash = hash_file('sha256', $absolutePath);
            $this->preliminary_pdf_hash = $hash;
            return $hash;
        }
        return null;
    }

    public function calculateFinalHash(string $absolutePath): ?string
    {
        if (file_exists($absolutePath)) {
            $hash = hash_file('sha256', $absolutePath);
            $this->final_pdf_hash = $hash;
            return $hash;
        }
        return null;
    }

    public function isApproved(): bool
    {
        return in_array($this->status, ['disetujui_kaprodi', 'dikirim_ke_arsip', 'terbit'], true);
    }

    public function isPublished(): bool
    {
        return $this->status === 'terbit' && filled($this->final_pdf_path) && filled($this->qr_token);
    }

    /**
     * Menentukan apakah surat berada pada status tidak pasti/antrean yang siap direkonsiliasi via IA-02.
     */
    public function needsReconciliation(): bool
    {
        return $this->status === 'dikirim_ke_arsip'
            && filled($this->idempotency_key)
            && in_array($this->sync_status, ['processing', 'pending_delivery', 'timeout', 'unknown'], true);
    }

    /**
     * Scope query untuk daftar surat yang memerlukan rekonsiliasi IA-02.
     */
    public function scopePendingReconciliation($query)
    {
        return $query->where('status', 'dikirim_ke_arsip')
            ->whereNotNull('idempotency_key')
            ->whereIn('sync_status', ['processing', 'pending_delivery', 'timeout', 'unknown']);
    }

    /**
     * Mencatat kondisi sinkronisasi sementara/tidak diketahui tanpa menandai surat gagal_terbit.
     */
    public function markSyncUncertain(string $syncStatus = 'unknown', ?array $rawResponse = null): void
    {
        $allowedSyncStatuses = ['processing', 'pending_delivery', 'timeout', 'unknown'];
        if (!in_array($syncStatus, $allowedSyncStatuses, true)) {
            $syncStatus = 'unknown';
        }

        $payload = [
            'status' => 'dikirim_ke_arsip',
            'sync_status' => $syncStatus,
        ];

        if ($rawResponse !== null) {
            $payload['infor_arsip_response'] = $rawResponse;
        }

        $this->update($payload);
    }

    public function markApproved(int $kaprodiUserId, string $nama, ?string $nip = null, ?string $catatan = null): void
    {
        $this->update([
            'kaprodi_user_id' => $kaprodiUserId,
            'kaprodi_nama' => $nama,
            'kaprodi_nip' => $nip,
            'catatan_kaprodi' => $catatan,
            'status' => 'disetujui_kaprodi',
            'approved_at' => now(),
            'approval_ref' => $this->approval_ref ?: self::generateApprovalRef(),
            'idempotency_key' => $this->idempotency_key ?: self::generateIdempotencyKey(),
        ]);
    }

    public function markPublished(
        string $qrToken,
        string $qrUrl,
        string $finalPdfPath,
        string $finalHash,
        ?string $inforArsipDocId = null,
        ?array $rawResponse = null
    ): void {
        $this->update([
            'status' => 'terbit',
            'sync_status' => 'synced',
            'qr_token' => $qrToken,
            'qr_verification_url' => $qrUrl,
            'final_pdf_path' => $finalPdfPath,
            'final_pdf_hash' => $finalHash,
            'infor_arsip_doc_id' => $inforArsipDocId,
            'infor_arsip_response' => $rawResponse,
            'failure_reason' => null,
        ]);
    }

    public function markFailed(string $reason, ?array $rawResponse = null): void
    {
        $this->update([
            'status' => 'gagal_terbit',
            'sync_status' => 'failed',
            'failure_reason' => $reason,
            'infor_arsip_response' => $rawResponse,
        ]);
    }
}
