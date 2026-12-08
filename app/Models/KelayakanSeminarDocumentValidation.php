<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KelayakanSeminarDocumentValidation extends Model
{
    protected $fillable = [
        'kelayakan_seminar_id',
        'document_key',
        'reviewer_role',
        'reviewer_id',
        'status',
        'catatan',
        'reviewed_at',
    ];

    protected $casts = [
        'reviewed_at' => 'datetime',
    ];

    public static function documentKeys(): array
    {
        return ['laporan_hasil_magang', 'draft_jurnal', 'produk_magang'];
    }

    public static function reviewerRoles(): array
    {
        return ['dosen', 'pembimbing_lapangan'];
    }

    public function kelayakanSeminar()
    {
        return $this->belongsTo(KelayakanSeminar::class);
    }
}
