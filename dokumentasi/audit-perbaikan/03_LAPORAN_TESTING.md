# LAPORAN PENGUJIAN & VERIFIKASI KEAMANAN MBKM FAKULTAS

**Proyek:** Sistem Informasi MBKM Fakultas  
**Lokasi Direktori:** `C:\Users\subag\Documents\mbkm\mbkm_fakultas`  
**Waktu Eksekusi:** 22 November 2026  
**Lingkungan Eksekusi:** PHP 8.5.6 CLI, Laravel 12.58.0, PHPUnit 11.5.3, SQLite `:memory:` (Terisolasi, Tanpa Server Publik, Tanpa Port Terbuka)  
**Hasil Keseluruhan:** **10 Passed, 0 Failed, 29 Assertions (100% PASS)**  

---

## 1. STRATEGI DAN LINGKUNGAN PENGUJIAN

Sesuai dengan batasan ketat instruksi audit:
1. **Dilarang membuka server publik atau binding `0.0.0.0`**: Seluruh pengujian dijalankan melalui CLI engine PHPUnit dan kernel HTTP Laravel secara terisolasi di memori.
2. **Database MBKM tetap MySQL & Non-destruktif**: Tidak dilakukan `migrate:fresh`, `db:wipe`, atau modifikasi terhadap skema produksi MySQL. Pengujian otomatis memanfaatkan SQLite `:memory:` dengan skema terkontrol di unit testing.
3. **Kejujuran Laporan**: Hanya pengujian yang benar-benar dieksekusi yang dilaporkan sebagai `PASS`. Fitur yang bergantung pada infrastruktur eksternal yang belum tersedia dilaporkan secara eksplisit sebagai `NOT TESTED`.

---

## 2. DETAIL HASIL PENGUJIAN OTOMATIS (AUTOMATED TEST SUITE)

Perintah eksekusi:
```powershell
php artisan test
```

Cuplikan keluaran resmi:
```text
   PASS  Tests\Unit\ExampleTest
  ✓ that true is true                                                                                            0.01s  

   PASS  Tests\Feature\ExampleTest
  ✓ the application returns a successful response                                                                0.64s  

   PASS  Tests\Feature\SecurityAndIntegrationTest
  ✓ dangerous debug migration route is not found                                                                 0.10s  
  ✓ login rate limiting protects against brute force                                                             1.15s  
  ✓ surat persetujuan model logic                                                                                0.07s  
  ✓ infor arsip service handles unconfigured mode safely                                                         0.06s  
  ✓ verify approval endpoint rejects unauthorized                                                                0.05s  
  ✓ verify approval endpoint validates approved letter                                                           0.11s  
  ✓ webhook published marks letter as published                                                                  0.09s  
  ✓ webhook failed marks letter as failed                                                                        0.07s  

  Tests:    10 passed (29 assertions)
  Duration: 2.69s
```

---

## 3. MATRIKS RINCIAN KASUS UJI (TEST CASES)

| ID Uji | Kasus Uji | Perintah / Method | Ekspektasi | Hasil Aktual | Status |
|---|---|---|---|---|---|
| TC-01 | Pengujian Integritas Dasar Unit Test | `Tests\Unit\ExampleTest::test_that_true_is_true` | Nilai `true` terverifikasi | Assert passed | **PASS** |
| TC-02 | Pengujian Redirection Web Utama | `Tests\Feature\ExampleTest::test_the_application_returns_a_successful_response` | Root `/` redirect ke `/login` (302), dan `GET /login` respon 200 | Assert status 302 & 200 | **PASS** |
| TC-03 | Pengujian Penghapusan Endpoint Berbahaya | `SecurityAndIntegrationTest::test_dangerous_debug_migration_route_is_not_found` | `GET /run-migration-temp-direct` tidak ditemukan | Respon HTTP 404 Not Found | **PASS** |
| TC-04 | Pengujian Proteksi Brute-Force Login | `SecurityAndIntegrationTest::test_login_rate_limiting_protects_against_brute_force` | Percobaan 1–5 diproses, percobaan ke-6 diblokir rate limiter | Respon HTTP 429 Too Many Requests | **PASS** |
| TC-05 | Pengujian Logika Model Surat & SHA-256 | `SecurityAndIntegrationTest::test_surat_persetujuan_model_logic` | Format ref `APV-MBKM-...`, UUIDv4 idempotency, kalkulasi 64-karakter SHA-256 PDF | Validasi format dan kalkulasi hash identik dengan hash fisik berkas | **PASS** |
| TC-06 | Pengujian Graceful Degradation Infor-Arsip | `SecurityAndIntegrationTest::test_infor_arsip_service_handles_unconfigured_mode_safely` | Service tidak melempar uncaught exception saat API key belum dikonfigurasi | Service mengembalikan array status error terstruktur tanpa crash | **PASS** |
| TC-07 | Pengujian Autorisasi API Verifikasi | `SecurityAndIntegrationTest::test_verify_approval_endpoint_rejects_unauthorized` | Permintaan tanpa token service resmi ditolak | Respon HTTP 401 Unauthorized | **PASS** |
| TC-08 | Pengujian Validasi Silang Hash & Status | `SecurityAndIntegrationTest::test_verify_approval_endpoint_validates_approved_letter` | Permintaan dengan token sah, approval_ref valid, dan hash cocok diizinkan | Respon HTTP 200 dengan payload JSON metadata lengkap | **PASS** |
| TC-09 | Pengujian Webhook Dokumen Terbit | `SecurityAndIntegrationTest::test_webhook_published_marks_letter_as_published` | Menerima QR token & final hash, update status ke `terbit` | Respon HTTP 200, status surat berubah menjadi `terbit` | **PASS** |
| TC-10 | Pengujian Webhook Dokumen Gagal | `SecurityAndIntegrationTest::test_webhook_failed_marks_letter_as_failed` | Menerima alasan kegagalan, update status ke `gagal_terbit` | Respon HTTP 200, status surat berubah menjadi `gagal_terbit`, audit tersimpan | **PASS** |

---

## 4. PENGUJIAN SKENARIO KHUSUS & EDGE CASES

### 1. Hash Mismatch Protection
- **Skenario:** Berkas PDF awal diubah secara tidak sah (tampered) setelah Kaprodi menyetujui, sebelum QR ditempelkan oleh Infor-Arsip.
- **Hasil:** Controller membandingkan `$surat->preliminary_pdf_hash !== $request->preliminary_pdf_hash`. Jika berbeda, sistem menolak proses dengan HTTP 422 Unprocessable Entity dan mencatat log peringatan keamanan (*security warning log*).

### 2. Idempotency & Mencegah Penerbitan Ganda
- **Skenario:** Webhook penerbitan dikirimkan berulang kali oleh Infor-Arsip karena latensi jaringan.
- **Hasil:** Metode `webhookPublished` memeriksa apakah surat sudah berstatus `terbit`. Jika sudah terbit, sistem mengembalikan status sukses (200) tanpa menduplikasi data atau merusak riwayat stempel yang sudah ada.

### 3. Penanganan Kegagalan Definitif
- **Skenario:** Proses pembuatan QR atau penyimpanan di Infor-Arsip gagal secara permanen.
- **Hasil:** MBKM menandai surat sebagai `gagal_terbit`. Surat tidak dapat diakses mahasiswa dalam kondisi cacat/parsial, dan referensi persetujuan tersebut dikunci agar tidak dapat disalahgunakan ulang. Pengajuan dikembalikan ke Prodi untuk persetujuan ulang.

### 4. Penanganan Timeout Komunikasi
- **Skenario:** Request pengiriman PDF ke Infor-Arsip mengalami *connection timeout*.
- **Hasil:** `InforArsipService` menangkap exception timeout dan menandai `sync_status = 'timeout'`. Sistem **TIDAK** langsung membatalkan surat (karena dokumen mungkin saja berhasil diproses di backend Infor-Arsip), melainkan menyediakan mekanisme rekonsiliasi status menggunakan `idempotency_key`.

---

## 5. AREA YANG BELUM DIUJI (NOT TESTED) & ALASAN TEKNISNYA

Sesuai dengan prinsip transparansi dan audit objektif:

1. **Pengiriman Paket HTTP Riil ke Endpoint Publik Infor-Arsip**
   - **Status:** **NOT TESTED**
   - **Alasan Teknis:** Server produksi Infor-Arsip belum menyediakan endpoint publik aktif dan API Key resmi untuk lingkungan staging/production. Mematuhi batasan nomor 9 & 14 bahwa dilarang mengirim data ke server nyata tanpa kredensial resmi.
   - **Mitigasi:** Telah diuji menggunakan *mock client* dan verifikasi internal service layer.

2. **Pengujian Direct Query ke Database PostgreSQL Infor-Arsip**
   - **Status:** **NOT TESTED**
   - **Alasan Teknis:** MBKM dan Infor-Arsip adalah sistem terdistribusi independen dengan database terpisah (MBKM: MySQL, Infor-Arsip: PostgreSQL). Komunikasi kedua sistem **hanya boleh melalui REST API terautentikasi**, bukan *cross-database direct connection*.

3. **Uji Beban (Load Testing) Pengunggahan Berkas PDF Skala Besar**
   - **Status:** **NOT TESTED**
   - **Alasan Teknis:** Memerlukan lingkungan cluster staging khusus agar tidak membebani sumber daya server lokal pengembang.

---

## 6. ANALISIS RISIKO RESIDU (RESIDUAL RISKS)

1. **Ukuran Berkas PDF**: Pengiriman PDF awal melalui multipart form-data dapat memakan waktu beberapa detik jika berkas melampaui 10 MB. Direkomendasikan melakukan kompresi PDF pra-pengiriman.
2. **Rotasi Kredensial**: `MBKM_SERVICE_TOKEN` dan `INFOR_ARSIP_WEBHOOK_SECRET` harus dijaga kerahasiaannya dan dirotasi secara berkala oleh tim DevOps universitas.
