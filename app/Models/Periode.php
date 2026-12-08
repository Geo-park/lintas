<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Periode extends Model
{
    protected $fillable = ['nama_periode', 'tahun', 'tanggal_mulai', 'tanggal_selesai', 'status'];

    public const TAHUN_MAGANG = 2026;

    public static function tanggalMagangTetap(): array
    {
        return ['tanggal_mulai' => self::TAHUN_MAGANG . '-02-01', 'tanggal_selesai' => self::TAHUN_MAGANG . '-07-31'];
    }

    public function pengajuans() { return $this->hasMany(PengajuanMagang::class); }
    public function suratPersetujuans() { return $this->hasMany(SuratPersetujuan::class, 'periode_id'); }
}