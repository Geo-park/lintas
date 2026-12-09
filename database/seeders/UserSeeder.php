<?php

namespace Database\Seeders;

use App\Models\Fakultas;
use App\Models\Mitra;
use App\Models\Periode;
use App\Models\Prodi;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

class UserSeeder extends Seeder
{
    private const WEAK_PASSWORDS = [
        'password',
        'password123',
        '123456',
        '12345678',
        '123456789',
        'admin',
        'admin123',
        'qwerty',
        'qwerty123',
        'secret',
    ];

    public function run(): void
    {
        $configuredPassword = $this->resolveConfiguredPassword();

        DB::transaction(function () use ($configuredPassword): void {
            Fakultas::updateOrCreate(
                ['nama_fakultas' => 'Fakultas Teknik'],
                ['nama_fakultas' => 'Fakultas Teknik']
            );

            $fakultas = Fakultas::where('nama_fakultas', 'Fakultas Teknik')->firstOrFail();

            $kaprodiUser = $this->upsertDevUser(
                'kaprodi.informatika@mbkm.ac.id',
                'Dr. Hendra Wijaya, M.Kom.',
                'kaprodi',
                $configuredPassword
            );

            $prodi = Prodi::updateOrCreate(
                ['nama_prodi' => 'Informatika'],
                [
                    'nama_prodi' => 'Informatika',
                    'kaprodi_user_id' => $kaprodiUser->id,
                    'kaprodi_nama' => $kaprodiUser->name,
                    'kaprodi_nip' => '198504122015041001',
                ]
            );

            Periode::where('nama_periode', '!=', 'Periode Magang 2026')
                ->where('status', 'aktif')
                ->update(['status' => 'nonaktif']);

            Periode::updateOrCreate(
                ['nama_periode' => 'Periode Magang 2026'],
                [
                    'tahun' => 2026,
                    'tanggal_mulai' => '2026-07-01',
                    'tanggal_selesai' => '2026-12-31',
                    'status' => 'aktif',
                ]
            );

            Mitra::updateOrCreate(
                ['nama_instansi' => 'PT Inovasi Digital Nusantara'],
                [
                    'jenis_instansi' => 'Perusahaan',
                    'bidang_industri' => 'Teknologi Informasi',
                    'alamat' => 'Jl. Merdeka No. 10',
                    'kota' => 'Jakarta',
                    'provinsi' => 'DKI Jakarta',
                    'email' => 'hr@inovasidigital.test',
                    'no_telp' => '021123456',
                    'website' => 'https://inovasidigital.test',
                    'status_mitra' => 'terdaftar',
                    'status_mitra_detail' => 'aktif',
                    'jenis_mitra' => 'ber_mou',
                    'nomor_mou' => 'MOU/MBKM/2026/001',
                    'tanggal_mulai_mou' => '2026-01-01',
                    'tanggal_berakhir_mou' => '2026-12-31',
                    'status_mou' => 'aktif',
                    'pembimbing_lapangan_nama' => 'Rina Pratiwi',
                    'pembimbing_lapangan_jabatan' => 'HR Manager',
                    'pembimbing_lapangan_kontak' => '081200000001',
                ]
            );

            Mitra::updateOrCreate(
                ['nama_instansi' => 'CV Kreatif Teknologi'],
                [
                    'jenis_instansi' => 'Perusahaan',
                    'bidang_industri' => 'Software House',
                    'alamat' => 'Jl. Kaliurang No. 22',
                    'kota' => 'Yogyakarta',
                    'provinsi' => 'DI Yogyakarta',
                    'email' => 'kontak@kreatifteknologi.test',
                    'no_telp' => '0274123456',
                    'status_mitra' => 'terdaftar',
                    'status_mitra_detail' => 'aktif',
                    'jenis_mitra' => 'non_mou',
                    'status_mou' => 'tidak',
                    'pembimbing_lapangan_nama' => 'Dimas Arya',
                    'pembimbing_lapangan_jabatan' => 'Project Lead',
                    'pembimbing_lapangan_kontak' => '081200000002',
                ]
            );

            $this->upsertDevUser(
                'superadmin@mbkm.ac.id',
                'Super Admin',
                'superadmin',
                $configuredPassword
            );

            $this->upsertDevUser(
                'admin@mbkm.ac.id',
                'Admin MBKM',
                'admin',
                $configuredPassword
            );
        });
    }

    private function resolveConfiguredPassword(): ?string
    {
        $raw = env('DEV_SEED_PASSWORD');
        if ($raw === null || trim((string) $raw) === '') {
            return null;
        }

        $password = (string) $raw;
        if (mb_strlen($password) < 12 || in_array(mb_strtolower($password), self::WEAK_PASSWORDS, true)) {
            throw new RuntimeException('DEV_SEED_PASSWORD harus minimal 12 karakter dan tidak boleh memakai password default yang lemah.');
        }

        return $password;
    }

    private function upsertDevUser(string $email, string $name, string $role, ?string $configuredPassword): User
    {
        $existing = User::where('email', $email)->first();

        $attributes = [
            'name' => $name,
            'role' => $role,
            'status' => 'aktif',
        ];

        if ($configuredPassword !== null) {
            if ($existing === null || !Hash::check($configuredPassword, $existing->password)) {
                $attributes['password'] = Hash::make($configuredPassword);
            }
        } elseif ($existing === null) {
            $attributes['password'] = Hash::make(Str::password(24));
        }

        return User::updateOrCreate(['email' => $email], $attributes);
    }
}
