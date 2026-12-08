<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KelayakanSeminarArchive extends Model
{
    protected $fillable = [
        'kelayakan_seminar_id',
        'pengajuan_id',
        'mahasiswa_id',
        'judul_laporan',
        'output_magang',
        'catatan_mahasiswa',
        'laporan_hasil_magang',
        'laporan_hasil_magang_original_name',
        'draft_jurnal',
        'draft_jurnal_original_name',
        'produk_magang',
        'produk_magang_original_name',
        'produk_magang_link',
        'status_lama',
        'status_persetujuan_dosen_lama',
        'status_persetujuan_pembimbing_lama',
        'archived_at',
        'archive_note',
    ];

    protected $casts = [
        'archived_at' => 'datetime',
    ];

    public function kelayakanSeminar()
    {
        return $this->belongsTo(KelayakanSeminar::class);
    }

    public function pengajuan()
    {
        return $this->belongsTo(PengajuanMagang::class, 'pengajuan_id');
    }

    public function documentPath(string $documentKey): ?string
    {
        return match ($documentKey) {
            'draft_jurnal' => $this->draft_jurnal,
            'produk_magang' => $this->produk_magang,
            default => $this->laporan_hasil_magang,
        };
    }

    public function documentOriginalName(string $documentKey): ?string
    {
        return match ($documentKey) {
            'draft_jurnal' => $this->draft_jurnal_original_name,
            'produk_magang' => $this->produk_magang_original_name,
            default => $this->laporan_hasil_magang_original_name,
        };
    }
}
