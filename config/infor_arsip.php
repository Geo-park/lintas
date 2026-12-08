<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Infor-Arsip Integration Configuration
    |--------------------------------------------------------------------------
    |
    | Konfigurasi integrasi penerbitan surat resmi ber-QR antara MBKM Fakultas
    | dan aplikasi Infor-Arsip (aplikasi terpisah berbasis PostgreSQL).
    |
    | KEBIJAKAN KEAMANAN:
    | 1. Base URL murni berasal dari environment (.env). Tanpa fallback domain tiruan.
    | 2. Pada lingkungan produksi, protokol HTTPS wajib digunakan.
    | 3. Jika konfigurasi belum lengkap, integrasi harus dinonaktifkan secara aman (standby mode).
    |
    */
    'enabled' => (bool) env('INFOR_ARSIP_ENABLED', false),
    'origin' => rtrim((string) (env('INFOR_ARSIP_ORIGIN') ?: env('INFOR_ARSIP_BASE_URL', '')), '/'),
    'base_url' => rtrim((string) (env('INFOR_ARSIP_BASE_URL') ?: env('INFOR_ARSIP_ORIGIN', '')), '/'),
    'require_https' => env('INFOR_ARSIP_REQUIRE_HTTPS'),
    'api_key' => env('INFOR_ARSIP_API_KEY'),
    'webhook_secret' => env('INFOR_ARSIP_WEBHOOK_SECRET'),
    'service_token' => env('LINTAS_INFOR_ARSIP_SERVICE_TOKEN', env('MBKM_INFOR_ARSIP_SERVICE_TOKEN')),
    'revoked_tokens' => array_filter(array_map('trim', explode(',', (string) env('MBKM_REVOKED_SERVICE_TOKENS', '')))),
    'webhook_tolerance_seconds' => (int) env('INFOR_ARSIP_WEBHOOK_TOLERANCE', 300), // Toleransi 5 menit untuk timestamp
    'timeout' => (int) env('INFOR_ARSIP_TIMEOUT', 15), // Timeout request HTTP dalam detik
    'retry_times' => (int) env('INFOR_ARSIP_RETRY', 2),
    'retry_sleep' => (int) env('INFOR_ARSIP_RETRY_SLEEP', 500), // Milidetik
    'max_pdf_bytes' => (int) env('INFOR_ARSIP_MAX_PDF_BYTES', 20 * 1024 * 1024), // Batas maksimal unduhan PDF final (20 MB)
    'storage_disk' => env('INFOR_ARSIP_STORAGE_DISK', 'local'), // Disk private storage untuk berkas PDF final
];
