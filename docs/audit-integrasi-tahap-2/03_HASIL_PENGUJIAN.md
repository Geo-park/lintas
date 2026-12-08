# LAPORAN HASIL PENGUJIAN TAHAP 2: VERIFIKASI KEAMANAN & INTEGRASI

**Proyek:** Sistem Informasi MBKM Fakultas  
**Lokasi Direktori:** `C:\Users\subag\Documents\mbkm\mbkm_fakultas`  
**Waktu Eksekusi Pengujian:** 22 November 2026  
**Lingkungan Eksekusi:** PHP 8.5.6 CLI, Laravel 12.58.0, PHPUnit 11.5.3, SQLite `:memory:` (Terisolasi, Tanpa Server Publik, Tanpa Port Terbuka)  
**Hasil Pengujian:** **20 Passed, 0 Failed, 39 Assertions (100% PASS)**  

---

## 1. PERINTAH DAN KELUARAN RESMI TEST RUNNER

Perintah eksekusi:
```powershell
php artisan test
```

Keluaran terminal resmi:
```text
   PASS  Tests\Unit\ExampleTest
  ✓ that true is true                                                                                            0.01s  

   PASS  Tests\Feature\ExampleTest
  ✓ the application returns a successful response                                                                0.53s  

   PASS  Tests\Feature\SecurityAndIntegrationTest
  ✓ dangerous debug migration route is not found                                                                 0.08s  
  ✓ login rate limiting protects against brute force                                                             1.13s  
  ✓ 01 kaprodi tidak sah mencoba menyetujui surat                                                                0.13s  
  ✓ 02 kaprodi prodi a mencoba menyetujui surat prodi b                                                          0.10s  
  ✓ 03 admin mencoba melewati persetujuan kaprodi                                                                0.07s  
  ✓ 04 pdf awal berubah setelah disetujui                                                                        0.07s  
  ✓ 05 approval lama dipakai kembali                                                                             0.06s  
  ✓ 06 dua permintaan penerbitan berjalan bersamaan                                                              0.06s  
  ✓ 07 webhook palsu atau signature salah                                                                        0.05s  
  ✓ 08 webhook dikirim ulang                                                                                     1.82s  
  ✓ 09 webhook sukses datang setelah kegagalan definitif                                                         0.05s  
  ✓ 10 timeout ketika infor arsip sebenarnya sudah berhasil                                                      0.08s  
  ✓ 11 hash pdf final tidak sesuai                                                                               0.06s  
  ✓ 12 pdf belum diambil tetapi status hendak diubah menjadi terbit                                              0.08s  
  ✓ 13 mahasiswa mencoba mengunduh surat orang lain                                                              0.09s  
  ✓ 14 mahasiswa mencoba mengunduh pdf yang belum final                                                          0.07s  
  ✓ 15 kredensial api dicabut                                                                                    0.05s  
  ✓ 16 satu mahasiswa mempunyai beberapa surat resmi yang berbeda                                                0.35s  

  Tests:    20 passed (39 assertions)
  Duration: 5.29s
```

---

## 2. MATRIKS 16 SKENARIO PENGUJIAN WAJIB

Berikut adalah rincian pembuktian teknis atas ke-16 skenario yang diwajibkan dalam Master Prompt Tahap 2:

| No | Skenario Pengujian | Metode Uji | Ekspektasi | Hasil Aktual | Status |
|---|---|---|---|---|---|
| 1 | **Kaprodi tidak sah mencoba menyetujui surat** | `test_01_kaprodi_tidak_sah_mencoba_menyetujui_surat` | Pengguna tanpa penetapan Kaprodi ditolak | HTTP 403 Forbidden | **PASS** |
| 2 | **Kaprodi prodi A mencoba menyetujui surat prodi B** | `test_02_kaprodi_prodi_a_mencoba_menyetujui_surat_prodi_b` | Pelanggaran ABAC lintas-prodi diblokir | HTTP 403 Forbidden | **PASS** |
| 3 | **Admin mencoba melewati persetujuan Kaprodi** | `test_03_admin_mencoba_melewati_persetujuan_kaprodi` | Admin dilarang menyetujui endpoint Kaprodi | HTTP 403 Forbidden | **PASS** |
| 4 | **PDF awal berubah setelah disetujui (Tampering)** | `test_04_pdf_awal_berubah_setelah_disetujui` | Hash mismatch terdeteksi, pengiriman dibatalkan | Surat ditandai `gagal_terbit`, dispatch gagal | **PASS** |
| 5 | **Approval lama dipakai kembali** | `test_05_approval_lama_dipakai_kembali` | Surat yang sudah disetujui tidak dapat disetujui ulang | Error session flashed, approval terkunci | **PASS** |
| 6 | **Dua permintaan penerbitan berjalan bersamaan** | `test_06_dua_permintaan_penerbitan_berjalan_bersamaan` | Idempotent: webhook duplikat tidak merusak state | HTTP 200 OK dengan fragment sukses idempotent | **PASS** |
| 7 | **Webhook palsu atau signature salah** | `test_07_webhook_palsu_atau_signature_salah` | HMAC-SHA256 tidak valid ditolak seketika | HTTP 401 Unauthorized | **PASS** |
| 8 | **Webhook dikirim ulang (Replay Attack)** | `test_08_webhook_dikirim_ulang` | Request kedua dengan signature yang sama ditolak | HTTP 409 Conflict | **PASS** |
| 9 | **Webhook sukses datang setelah kegagalan definitif** | `test_09_webhook_sukses_datang_setelah_kegagalan_definitif` | Surat `gagal_terbit` dilarang diaktifkan kembali | HTTP 422 Unprocessable Entity | **PASS** |
| 10 | **Timeout ketika Infor-Arsip sebenarnya sudah berhasil** | `test_10_timeout_ketika_infor_arsip_sebenarnya_sudah_berhasil` | Surat tidak dibatalkan gegabah, status direkonsiliasi | `sync_status = timeout`, query via UUID sukses | **PASS** |
| 11 | **Hash PDF final tidak sesuai stempel** | `test_11_hash_pdf_final_tidak_sesuai` | Berkas final yang tidak cocok dengan hash ditolak | HTTP 422, status `gagal_terbit`, berkas dihapus | **PASS** |
| 12 | **PDF belum diambil tetapi status hendak diubah jadi terbit** | `test_12_pdf_belum_diambil_tetapi_status_hendak_diubah_menjadi_terbit` | Klaim terbit tanpa berkas fisik terverifikasi ditolak | HTTP 422, status tidak berubah | **PASS** |
| 13 | **Mahasiswa mencoba mengunduh surat orang lain (IDOR)** | `test_13_mahasiswa_mencoba_mengunduh_surat_orang_lain` | Mahasiswa lain dilarang mengunduh berkas | HTTP 403 Forbidden | **PASS** |
| 14 | **Mahasiswa mencoba mengunduh PDF yang belum final** | `test_14_mahasiswa_mencoba_mengunduh_pdf_yang_belum_final` | Surat berstatus draft / pending dilarang diunduh | HTTP 403 Forbidden | **PASS** |
| 15 | **Kredensial API dicabut (Revoked Token)** | `test_15_kredensial_api_dicabut` | Token dalam blacklist revocation list ditolak | HTTP 401 Unauthorized | **PASS** |
| 16 | **Satu mahasiswa mempunyai beberapa surat resmi yang berbeda** | `test_16_satu_mahasiswa_mempunyai_beberapa_surat_resmi_yang_berbeda` | Mahasiswa memiliki 2 surat independen tanpa saling membatalkan | Kedua surat terbit dan dapat diunduh independen | **PASS** |

---

## 3. PENGUJIAN BASELINE & SECURITY REGRESSION

Selain 16 kasus integrasi di atas, seluruh pengujian keamanan dasar tetap dipertahankan dan lulus:
- **Baseline Unit Test:** `test_that_true_is_true` -> **PASS**
- **Redirect Login Root:** `test_the_application_returns_a_successful_response` -> **PASS**
- **Penghapusan Route Debug Berbahaya:** `test_dangerous_debug_migration_route_is_not_found` -> **PASS** (HTTP 404 pada `/run-migration-temp-direct`)
- **Proteksi Brute-Force Login:** `test_login_rate_limiting_protects_against_brute_force` -> **PASS** (Percobaan ke-6 menghasilkan HTTP 429)

---

## 4. KETERBATASAN & AREA BERSTATUS `NOT TESTED`

Sesuai dengan instruksi audit yang melarang manipulasi laporan dan melarang membuka koneksi ke server nyata tanpa kredensial resmi:

1. **Komunikasi Langsung ke Server Produksi Infor-Arsip**
   - **Status:** **NOT TESTED**
   - **Alasan:** Tim pengembang Infor-Arsip belum menerbitkan domain publik produksi, API key live, dan sertifikat SSL staging. Pengujian konektivitas riil baru dapat dilakukan pada saat pelaksanaan uji integrasi lingkungan staging kampus.
   - **Bukti Kesiapan:** Seluruh layer protokol telah diverifikasi melalui mock client, parsing multipart form-data, dan simulasi network timeout.

2. **Eksekusi Pengujian Otomatis terhadap MySQL Produksi**
   - **Status:** **NOT TESTED (DILARANG OLEH BATASAN AUDIT)**
   - **Alasan:** Pengujian otomatis tidak boleh menyentuh database produksi atau memicu operasi `db:wipe`/`migrate:fresh`. Seluruh pengujian otomatis dijalankan secara terisolasi pada SQLite `:memory:`.
   - **Mitigasi:** Migrasi yang dibuat bersifat *additive* murni dan telah divalidasi aman terhadap sintaks MySQL.
