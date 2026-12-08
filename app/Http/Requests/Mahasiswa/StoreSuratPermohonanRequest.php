<?php

namespace App\Http\Requests\Mahasiswa;

use Illuminate\Foundation\Http\FormRequest;

class StoreSuratPermohonanRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Otorisasi berbasis role; server-side identity resolution ada di controller
        return auth()->check() && auth()->user()->hasRoleAccess('mahasiswa');
    }

    protected function prepareForValidation(): void
    {
        $this->merge(\App\Models\Periode::tanggalMagangTetap());
    }

    public function rules(): array
    {
        return [
            // Instansi dari master mitra (opsional; jika ada, nama/alamat dari DB)
            'mitra_id'              => ['nullable', 'integer', 'exists:mitras,id'],

            // Input manual instansi (wajib jika mitra_id kosong)
            'nama_instansi_tujuan'  => ['required_without:mitra_id', 'nullable', 'string', 'max:255'],
            'alamat_instansi_tujuan'=> ['nullable', 'string', 'max:500'],
            'kota_instansi_tujuan'  => ['nullable', 'string', 'max:100'],

            // Detail kegiatan
            'bidang_divisi'         => ['nullable', 'string', 'max:200'],
            'posisi_magang'         => ['required', 'string', 'max:200'],
            'kontak_instansi'       => ['nullable', 'string', 'max:50'],
            'email_instansi'        => ['nullable', 'email', 'max:255'],
            'nama_penerima_surat'   => ['required', 'string', 'max:255'],
            'jabatan_penerima_surat'=> ['required', 'string', 'max:255'],
            'tanggal_mulai'         => ['required', 'date'],
            'tanggal_selesai'       => ['nullable', 'date', 'after_or_equal:tanggal_mulai'],
            'deskripsi_kegiatan'    => ['nullable', 'string', 'max:2000'],

            // Periode akademik (opsional)
            'periode_id'            => ['exclude'],
        ];
    }

    public function messages(): array
    {
        return [
            'nama_instansi_tujuan.required_without'  => 'Nama instansi wajib diisi jika tidak memilih dari daftar mitra.',
            'posisi_magang.required'                 => 'Posisi/divisi magang wajib diisi.',
            'nama_penerima_surat.required'           => 'Nama penerima surat wajib diisi.',
            'jabatan_penerima_surat.required'        => 'Jabatan penerima surat wajib diisi.',
            
            'tanggal_selesai.after_or_equal'         => 'Tanggal selesai harus setelah tanggal mulai.',
            'mitra_id.exists'                        => 'Mitra yang dipilih tidak valid.',
            'periode_id.exists'                      => 'Periode yang dipilih tidak valid.',
        ];
    }
}
