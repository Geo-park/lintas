<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KelayakanSeminarCatatanHistory extends Model
{
    protected $fillable = [
        'kelayakan_seminar_id',
        'user_id',
        'role_pemberi',
        'nama_pemberi',
        'document_key',
        'file_path',
        'file_original_name',
        'produk_magang_link',
        'status_tindakan',
        'catatan',
    ];

    public function kelayakanSeminar()
    {
        return $this->belongsTo(KelayakanSeminar::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
