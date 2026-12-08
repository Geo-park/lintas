<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Gerbang Persetujuan Administratif Penerbitan Surat Resmi (Approval Gate)
    |--------------------------------------------------------------------------
    |
    | Penerbitan nomor surat resmi berformat 4XXX/Un.17/F.VI.J.3/PP.001/{ROMAN}/{YEAR}
    | memerlukan persetujuan administratif tertulis dari pimpinan fakultas/dekanat.
    |
    | Secara default, penerbitan nomor resmi dinonaktifkan (DISABLED = false).
    | Jangan mengaktifkan penerbitan di lingkungan operasional/development sebelum
    | dekanat secara resmi menetapkan delegasi wewenang dan format penomoran.
    |
    */
    'issuance_gate_approved' => (bool) env('OFFICIAL_LETTER_ISSUANCE_APPROVED', false),

    /*
    |--------------------------------------------------------------------------
    | Parameter Format Penomoran Surat Resmi
    |--------------------------------------------------------------------------
    |
    | Kode unit resmi Fakultas Sains dan Teknologi UIN SMH Banten: Un.17/F.VI.J.3
    | Kode klasifikasi urusan Pendidikan/Pengajaran: PP.001
    | Prefix jenis dokumen magang mandiri: 4
    |
    */
    'default_unit_code' => env('LETTER_DEFAULT_UNIT_CODE', 'Un.17/F.VI.J.3'),
    'default_classification_code' => env('LETTER_DEFAULT_CLASSIFICATION_CODE', 'PP.001'),
    'doc_type_prefix' => env('LETTER_DOC_TYPE_PREFIX', '4'),

    /*
    |--------------------------------------------------------------------------
    | Konfigurasi Penyimpanan Berkas PDF Awal (Private Storage)
    |--------------------------------------------------------------------------
    |
    | Berkas preliminary PDF disimpan secara privat dan tidak boleh dapat
    | diakses publik melalui symbolic link atau URL browser langsung.
    |
    */
    'storage_disk' => env('LETTER_STORAGE_DISK', 'local'),
    'storage_directory' => 'preliminary_pdf',
];
