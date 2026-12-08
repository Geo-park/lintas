<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Prodi extends Model
{
    protected $fillable = [
        'nama_prodi',
        'kaprodi_user_id',
        'kaprodi_nama',
        'kaprodi_nip',
    ];

    public function fakultas() { return $this->belongsTo(Fakultas::class); }
    public function mahasiswaProfiles() { return $this->hasMany(MahasiswaProfile::class); }
    public function dosens() { return $this->hasMany(Dosen::class); }
    public function kaprodiUser() { return $this->belongsTo(User::class, 'kaprodi_user_id'); }
    public function suratPersetujuans() { return $this->hasMany(SuratPersetujuan::class); }
}
