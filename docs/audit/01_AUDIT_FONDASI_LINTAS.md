# STAGE 1 — AUDIT FONDASI LINTAS (READ-ONLY)

**Target Audit:** Repository LINTAS / MBKM (`C:\Users\subag\Documents\mbkm\mbkm_fakultas`)  
**Tanggal Audit:** 27 November 2026  
**Peran Auditor:** Senior Laravel Software Architect & Security Auditor  
**Sifat Audit:** Read-Only (tanpa mengubah source code, konfigurasi, skema database, ataupun data)  
**Dokumen Acuan yang Tersedia:**  
- `CATATAN_ARSITEKTUR_MBKM.md`  
- `CATATAN_KEAMANAN_MBKM.md`  
- `pondasi_integrasi.md` (Versi 1.0, 22 November 2026)  
- `../DOKUMENTASI_API_INFOR_ARSIP.md` (Versi 1.0, 23 November 2026)  
- `../dokumentasi_penomoran-surat.md` (27 November 2026)  
- Laporan audit sebelumnya di `docs/audit-integrasi-tahap-2/` dan `dokumentasi/audit-perbaikan/`

---

## 1. Executive Summary

Fondasi teknis integrasi pada repository **LINTAS** (sebelumnya bernama MBKM Fakultas) telah memiliki komponen inti yang terstruktur di lapisan model, service, API, migrasi, dan pengujian otomatis terisolasi (33 unit/feature test pada SQLite in-memory lulus). Namun, hasil audit source code aktual membuktikan bahwa **alur kerja end-to-end (E2E) persetujuan surat berbasis Kaprodi dan Infor-Arsip belum tersambung ke alur pengajuan produksi**, dan masih terdapat beberapa ketidaksesuaian kontrak API serta celah logika/keamanan yang harus diperbaiki sebelum memasuki staging terhubung maupun produksi.

**Temuan paling kritis:**
1. **[BLOCKER / MISSING] Jembatan Workflow Pengajuan → Kaprodi Tidak Ada di Kode Produksi:** Model `SuratPersetujuan` (`app/Models/SuratPersetujuan.php`) hanya dibuat di dalam test (`tests/Feature/SecurityAndIntegrationTest.php`, `tests/Feature/DocumentNumberServiceTest.php`), **tidak pernah dibuat (`::create`) di `Mahasiswa\PengajuanController` maupun `Admin\PengajuanController`**. Alur admin/mahasiswa aktual masih memakai unggahan file manual dan template lama (`SuratController`) ke disk `public`. Rute unduh mahasiswa (`mahasiswa.surat-resmi.download` dan `mahasiswa.surat-resmi.preview`) juga belum tertaut di view mahasiswa manapun.
2. **[HIGH / SECURITY & CONTRACT] Fallback Bearer Auth pada Webhook & URL Unduhan Arbitrer (SSRF Risk):** `InforArsipVerificationController::authorizeWebhookRequest()` (`L382-393`) tetap menerima Bearer `service_token` apabila signature HMAC gagal (bahkan di `production`), dan header `X-Infor-Arsip-Timestamp` bersifat opsional (`L362`). Selain itu, `webhookPublished()` (`L191-200`) masih mengizinkan unduhan dari field `download_url` arbitrer serta payload `final_pdf_base64` / multipart file yang menyimpang dari kontrak `DOKUMENTASI_API_INFOR_ARSIP.md` bagian 6 & 8.
3. **[HIGH / WORKFLOW & LOGIC] Celah State Machine Kaprodi, Race Condition, & Perilaku `Http::retry`:** Method `SuratPersetujuanController::approve()` (`L136-142`) tidak memblokir status `ditolak_kaprodi`/`dibatalkan` dan tidak mengunci baris `surat_persetujuans` dengan `lockForUpdate()`, sedangkan `reject()` (`L221-248`) tidak memblokir surat yang sudah `disetujui_kaprodi`/`terbit`. Selain itu, `InforArsipService::sendLetter()` (`L180`) memakai `->retry($this->retryTimes, $this->retrySleep)` dengan parameter `$throw = true` (default Laravel), sehingga respons `404` (untuk fallback `/documents/register-qr`) maupun `503`/`429` akan melempar `RequestException` ke blok `catch (\Throwable)` (`L294`) dan langsung menandai surat `gagal_terbit` definitif.
4. **[MEDIUM / CONTRACT & DOMAIN] Ketidaksesuaian `jenis_surat`, Template Kop Surat, & Rekonsiliasi Timeout:** `InforArsipService::sendLetter()` (`L151`) selalu mengirim `'document_type' => 'surat_magang'` tanpa memetakan atau memvalidasi jenis `surat_persetujuan` (`surat_pengantar`, `surat_keterangan`, `sk_magang`, `sk_seminar`). Template PDF awal (`resources/views/surat/preliminary_pdf.blade.php:133`) mencantumkan alamat Pekanbaru sementara `InforArsipService.php:156` mengirim `UIN Sultan Maulana Hasanuddin Banten`. Endpoint rekonsiliasi IA-02 (`InforArsipService::checkStatus()`) tidak dipanggil oleh job, command, maupun controller mana pun di luar test.

**Kesimpulan Kelayakan:** **BELUM LULUS STAGE 1 / NOT READY FOR PRODUCTION.**

---

## 2. Stack dan Struktur Sistem Aktual

### 2.1 Stack Terverifikasi (`composer.json`, `phpunit.xml`, `config/app.php`)
- **Framework:** Laravel Framework `^12.0` (`composer.json:11`)
- **Bahasa / Runtime:** PHP `^8.2` (`composer.json:9`)
- **Paket Utama:**
  - `barryvdh/laravel-dompdf` `^3.1` (`composer.json:10`)
  - `maatwebsite/excel` `^3.1` (`composer.json:14`)
  - `laravel/ui` `^4.6` (`composer.json:13`)
- **Testing Stack:** PHPUnit `^11.5.50` (`composer.json:23`), Mockery `^1.6` (`composer.json:21`), menggunakan SQLite `:memory:` pada `phpunit.xml:27-28`.
- **Konfigurasi Dasar Aplikasi:** `config/app.php:16` menetapkan `'name' => env('APP_NAME', 'LINTAS')` dan `L68` `'timezone' => env('APP_TIMEZONE', 'Asia/Jakarta')`.
- **Basis Data Produksi/Lokal Aktual:** MySQL (64 file migrasi terverifikasi status `[Ran]` via `php artisan migrate:status`, batch 1 s.d. batch 4). Tidak ditemukan koneksi silang ke PostgreSQL Infor-Arsip pada pemeriksaan struktur modul integrasi.

### 2.2 Komponen Utama Terkait Surat, Role, dan Integrasi
- **Routing:**
  - Web: `routes/web.php` (`L1-307`) — mencakup Auth (`L55-58`), Dashboard/Role Switch (`L61-83`), Admin (`L86-142`), Shared Auth (`L144-164`), Mahasiswa (`L167-211`, `L304-307`), Dosen (`L214-241`), Pembimbing Lapangan (`L244-272`), Mitra (`L273-290`), Kaprodi (`L293-301`).
  - API: `routes/api.php` (`L15-19`) — prefix `v1/infor-arsip` dengan middleware `throttle:60,1` dan tiga endpoint: `verify-approval`, `webhook/document-published`, `webhook/document-failed`.
  - Console: `routes/console.php` (`L1-12`) — registrasi 3 command (`ClearDemoData`, `SyncPembimbingLapangan`, `ForceKelayakanSeminarReupload`), **tidak ada scheduler/command rekonsiliasi Infor-Arsip**.
- **Middleware:** `bootstrap/app.php:16` mendaftarkan alias `'role' => \App\Http\Middleware\RoleMiddleware::class`. Handler global `PostTooLargeException` ada pada `bootstrap/app.php:20-22`.
- **Model Terkait Persuratan & Role:**
  - `app/Models/User.php` — relasi multi-profil (`mahasiswaProfile`, `dosen`, `mitraUser`, `pembimbingLapangan`, `kaprodiProdi`), `availableRoles()`, `hasRoleAccess()`, `activeRole()`.
  - `app/Models/Prodi.php` — kolom `kaprodi_user_id`, `kaprodi_nama`, `kaprodi_nip` dan relasi `kaprodiUser()`, `suratPersetujuans()`.
  - `app/Models/SuratPersetujuan.php` — menyimpan metadata surat, `approval_ref`, `source_document_id`, `idempotency_key`, `preliminary_pdf_path/hash`, `final_pdf_path/hash`, `qr_token`, `qr_verification_url`, `infor_arsip_doc_id`, `status`, `sync_status`.
  - `app/Models/DocumentSequence.php` — counter penomoran surat bulanan.
  - `app/Models/PengajuanMagang.php` & `app/Models/Dokumen.php` — alur pengajuan existing dan arsip dokumen pada disk `public`.
- **Controller & Service:**
  - `app/Http/Controllers/Kaprodi/SuratPersetujuanController.php` — dashboard, antrean, riwayat, detail, approve, reject, preview PDF awal.
  - `app/Http/Controllers/Mahasiswa/SuratResmiController.php` — unduh & pratinjau PDF final terproteksi IDOR.
  - `app/Http/Controllers/API/InforArsipVerificationController.php` — endpoint MB-01, MB-02, MB-03.
  - `app/Services/DocumentNumberService.php` — generator nomor surat bulanan `4XXX/Un.17/F.IV.J.3/PP.001/{ROMAN_MONTH}/{YEAR}`.
  - `app/Services/InforArsipService.php` — klien HTTP ke Infor-Arsip (IA-01, IA-02, IA-03) dan verifikasi HMAC webhook.
- **Template & Views:**
  - `resources/views/surat/preliminary_pdf.blade.php` — template PDF awal untuk Infor-Arsip.
  - `resources/views/kaprodi/{dashboard,persetujuan/index,persetujuan/history,persetujuan/show}.blade.php`.
  - Template lama tetap ada: `resources/views/surat/{sk_individual,sk_kolektif,sk_seminar,surat_keterangan,surat_pengantar}.blade.php`.

---

## 3. Matriks Audit Komprehensif

| Area | Status | Bukti `file:baris` | Penjelasan | Risiko |
|---|---|---|---|---|
| **1. Arsitektur & Role** | | | | |
| Skema role `kaprodi` di DB & Model `User` | **MATCH** | `database/migrations/2026_11_22_000003_add_kaprodi_role_to_users_table.php:10-12`; `database/migrations/2026_11_22_000001_add_kaprodi_to_prodis_table.php:12-20`; `app/Models/User.php:24,55-59,93` | Kolom `users.role` mendukung enum `'kaprodi'`, tabel `prodis` memiliki `kaprodi_user_id`, `kaprodi_nama`, `kaprodi_nip`, dan `User::availableRoles()` mendeteksi relasi `kaprodiProdi()`. | Rendah |
| Manajemen akun & assignment Kaprodi di Admin UI | **MISSING** | `app/Http/Controllers/Admin/UserController.php:18`; `resources/views/admin/users/create.blade.php:20`; `app/Http/Controllers/Admin/MasterDataController.php:54-81`; `resources/views/admin/master/reference.blade.php:14-68` | `UserController::$roles` hanya memuat 6 role lama (`superadmin`, `admin`, `mahasiswa`, `dosen`, `mitra`, `pembimbing_lapangan`), dan CRUD Program Studi di `MasterDataController` tidak menyediakan input `kaprodi_user_id`, `kaprodi_nama`, atau `kaprodi_nip`. Penetapan Kaprodi tidak dapat dilakukan melalui UI Admin. | Tinggi (Operasional buntu tanpa SQL/seeder manual) |
| Pembatasan Kaprodi per Program Studi (ABAC) | **MATCH** | `app/Http/Controllers/Kaprodi/SuratPersetujuanController.php:22-40,102-111,125-133,226-228,258-260`; `routes/web.php:293` | Route group memakai `role:kaprodi`. `resolveKaprodiProdi()` memaksa user memiliki relasi `prodis.kaprodi_user_id`, dan `show`, `approve`, `reject`, `previewPreliminaryPdf` memblokir akses lintas prodi dengan HTTP `403`. | Rendah |
| State machine `approve()` dan `reject()` Kaprodi | **MISMATCH** | `app/Http/Controllers/Kaprodi/SuratPersetujuanController.php:136-142,221-248` | `approve()` hanya menolak `isApproved()`, `terbit`, dan `gagal_terbit` — tidak menolak `ditolak_kaprodi` atau `dibatalkan`, serta tidak memakai `lockForUpdate()`. `reject()` tidak memeriksa apakah surat sudah `disetujui_kaprodi`, `dikirim_ke_arsip`, atau `terbit`. | Tinggi (Surat yang sudah terbit/dikirim dapat diubah statusnya menjadi ditolak; potensi race condition persetujuan ganda) |
| Workflow end-to-end Mahasiswa → Admin → Kaprodi | **MISSING** | `app/Http/Controllers/Mahasiswa/PengajuanController.php:145-180,212-280`; `app/Http/Controllers/Admin/PengajuanController.php:61-200`; `app/Http/Controllers/Admin/SuratController.php:15-108` | Tidak ada satu pun controller produksi yang membuat record `SuratPersetujuan` (`menunggu_kaprodi`). `Admin\PengajuanController` masih mengandalkan unggah file manual ke disk `public`, dan view mahasiswa (`resources/views/mahasiswa/pengajuan/show.blade.php`, `dokumen/index.blade.php`) tidak menautkan rute `mahasiswa.surat-resmi.download`. | Kritis (Blocker E2E alur surat resmi) |
| **2. Penerbitan & Penomoran Surat** | | | | |
| Format nomor surat target `4XXX/Un.17/F.IV.J.3/PP.001/{ROMAN_MONTH}/{YEAR}` | **MATCH** | `app/Services/DocumentNumberService.php:15-28,42-95`; `database/migrations/2026_11_27_000001_create_document_sequences_table.php:12-26` | `generateNomorSuratMagang()` menghasilkan prefix `'4'`, urutan 3 digit (`str_pad(..., 3, '0', STR_PAD_LEFT)`), unit `Un.17/F.IV.J.3`, klasifikasi `PP.001`, bulan Romawi, dan tahun pada zona waktu `Asia/Jakarta`. | Rendah |
| Reset bulanan, batas 001–999, & row-level locking | **MISMATCH** | `app/Services/DocumentNumberService.php:53-83`; `app/Http/Controllers/Kaprodi/SuratPersetujuanController.php:159-171`; `resources/views/kaprodi/persetujuan/show.blade.php:128-131` | Service sudah memakai `DB::transaction` + `lockForUpdate()` + unique constraint bulanan + `RuntimeException` >999. Namun, `SuratPersetujuanController::approve()` mengizinkan override manual via input `$request->input('nomor_surat')` (`L160-161`) dan menangkap semua `\Throwable` (`L167-169`) dengan fallback senyap ke format `'B/YYYY/...'` alih-alih menghentikan penerbitan saat kuota 999 tercapai sesuai `dokumentasi_penomoran-surat.md:73`. | Tinggi (Pelanggaran aturan bisnis penomoran resmi & potensi bypass nomor) |
| Pemetaan jenis surat ke `surat_magang` | **MISMATCH** | `database/migrations/2026_11_22_000002_create_surat_persetujuans_table.php:17`; `app/Services/InforArsipService.php:151` | Tabel `surat_persetujuans` memiliki enum `['surat_pengantar', 'surat_keterangan', 'sk_magang', 'sk_seminar']`, sedangkan `InforArsipService.php:151` langsung meng-hardcode `'document_type' => 'surat_magang'` tanpa membatasi atau memetakan jenis surat yang memang masuk cakupan Infor-Arsip. | Sedang (Ketidakjelasan scope surat vs SK Seminar/SK Magang) |
| Pembuatan PDF awal tanpa QR & tanda tangan visual | **MISMATCH** | `resources/views/surat/preliminary_pdf.blade.php:131-133,191-199`; `app/Http/Controllers/Kaprodi/SuratPersetujuanController.php:175-189` | Template benar tidak memiliki tanda tangan gambar dan menyediakan kotak `[Stempel QR]` di atas nama/NIP Kaprodi. Namun baris `131-133` masih mencetak alamat `Kampus Bina Widya Km. 12,5 Simpang Baru, Pekanbaru 28293` (instansi berbeda), sedangkan metadata ke Infor-Arsip (`InforArsipService.php:156`) mengirim `UIN Sultan Maulana Hasanuddin Banten`. Selain itu, posisi X/Y QR pada halaman belum divalidasi terhadap template ini pada server Infor-Arsip. | Sedang (Kesalahan identitas kop surat resmi & risiko posisi QR meleset) |
| Penyimpanan privat & SHA-256 PDF awal | **MATCH** | `config/filesystems.php:33-39`; `app/Http/Controllers/Kaprodi/SuratPersetujuanController.php:178-188`; `app/Services/InforArsipService.php:123-135` | Disk `local` mengarah ke `storage/app/private` (`serve => false`). Hash SHA-256 PDF awal dihitung setelah disimpan, dicatat ke database, dan diverifikasi ulang via `hash_equals()` sebelum dispatch ke Infor-Arsip. | Rendah |
| **3. Integrasi Infor-Arsip** | | | | |
| Konfigurasi domain API & HTTPS enforcement | **MISMATCH** | `config/infor_arsip.php:18-28`; `app/Services/InforArsipService.php:37-70` | Tidak ada domain instansi lain sebagai default dan HTTPS wajib saat `app()->isProduction()`. Namun `config/infor_arsip.php:19` membaca `INFOR_ARSIP_BASE_URL` sedangkan `DOKUMENTASI_API_INFOR_ARSIP.md:27` merekomendasikan `INFOR_ARSIP_ORIGIN`. Fungsi `buildUrl('/v/...')` di `InforArsipVerificationController.php:239` juga berpotensi menghasilkan `/api/v1/v/{token}` bila `qr_verification_url` tidak dikirim webhook. | Sedang |
| Pengiriman `POST /api/v1/documents/issue` (IA-01) | **MISMATCH** | `app/Services/InforArsipService.php:146-279`; `vendor/laravel/framework/src/Illuminate/Http/Client/PendingRequest.php:659` | Payload menyertakan field tambahan non-kontrak (`file_pdf`, `mahasiswa_nim`, `kaprodi_nip`, dll.). Pemanggilan `->retry($this->retryTimes, $this->retrySleep)` pada `L180` memakai `$throw = true` default, sehingga respons HTTP `404` (fallback L188) atau `503`/`429` melempar `RequestException` ke `catch (\Throwable)` (`L294`) dan langsung menandai `gagal_terbit` definitif, melanggar `DOKUMENTASI_API_INFOR_ARSIP.md:148`. | Tinggi (Kegagalan sementara `503`/`429` mematikan approval Kaprodi secara permanen) |
| Verifikasi silang `POST /api/v1/infor-arsip/verify-approval` (MB-01) | **MATCH** | `app/Http/Controllers/API/InforArsipVerificationController.php:19-94,324-354` | Memeriksa service token dengan `hash_equals()`, mengecek daftar `revoked_tokens`, memvalidasi kecocokan `approval_ref`, `source_document_id`, status `isApproved()`, dan `hash_equals()` atas `preliminary_pdf_hash`. | Rendah |
| Endpoint rekonsiliasi berdasarkan idempotency key (IA-02) | **MISMATCH** | `app/Services/InforArsipService.php:399-457`; `routes/console.php:1-12` | `InforArsipService::checkStatus()` memanggil `GET /documents/by-idempotency/{key}/status`, namun **tidak dipanggil oleh scheduler, job, command, maupun controller** di luar unit test. Surat dengan `sync_status = 'timeout'` tidak pernah direkonsiliasi otomatis maupun manual lewat UI. | Tinggi (Surat timeout menggantung selamanya tanpa pemulihan) |
| Keamanan & kontrak Webhook `document-published` & `document-failed` (MB-02/MB-03) | **MISMATCH** | `app/Http/Controllers/API/InforArsipVerificationController.php:101-315,356-407` | 1) `authorizeWebhookRequest()` (`L362`) tidak mewajibkan header timestamp; 2) `L382-393` menyediakan fallback Bearer token ketika signature gagal tanpa guard `!app()->isProduction()`; 3) `webhookPublished()` (`L177-200`) tetap menerima multipart file, base64, dan `download_url` arbitrer meski kontrak baru mewajibkan webhook metadata ringan + pengambilan via IA-03 (`document_id`); 4) Replay protection berbasis cache key signature berdurasi 10 menit (`L396-405`), bukan deduplikasi `event_id` persisten. | Kritis / Tinggi |
| Pengambilan PDF final privat, verifikasi SHA-256, & status `terbit` | **MISMATCH** | `app/Http/Controllers/API/InforArsipVerificationController.php:202-249`; `app/Services/InforArsipService.php:311-393`; `app/Http/Controllers/Mahasiswa/SuratResmiController.php:65-104` | Jalur IA-03 (`downloadFinalPdf`) sudah memverifikasi SHA-256 sebelum `markPublished()`, dan `SuratResmiController` membatasi unduhan hanya untuk pemilik/`terbit`. Namun karena fallback Opsi A/B/C masih aktif di `webhookPublished()` dan `fetchAndStoreFinalPdf()` (`L331-333`) menerima URL penuh apa pun (`http://`/`https://`), kontrol domain asal saat webhook terkompromi tidak terkunci hanya ke `INFOR_ARSIP_BASE_URL`/`ORIGIN`. | Tinggi |
| **4. Kompatibilitas Fitur Existing** | | | | |
| Logbook, absensi, bimbingan, seminar, penilaian, & role existing | **NOT VERIFIED** (Secara Runtime) / **MATCH** (Secara Isolasi Skema) | `routes/web.php:86-290`; `tests/Feature/SecurityAndIntegrationTest.php`; `database/migrations/2026_06_01_000001_update_dokumens_enum.php:9` | Secara struktur kode, tabel baru (`surat_persetujuans`, `document_sequences`) dan controller Kaprodi terpisah dari modul logbook, absensi, bimbingan, seminar, dan penilaian. Namun **tidak ada satu pun automated regression test** untuk modul-modul tersebut, dan ditemukan duplikasi deklarasi route pada `routes/web.php:231-233`, `L264-267`, dan `L283-284` (termasuk `routes/web.php:284` yang menimpa route name `mitra.pengajuan.show`). | Sedang |

---

## 4. Temuan Keamanan dan Severity

| ID | Severity | Temuan Keamanan | Lokasi (`file:baris`) | Dampak |
|---|---|---|---|---|
| **SEC-01** | **HIGH** | **Fallback Autentikasi Bearer pada Webhook & Timestamp Opsional:** Dalam `authorizeWebhookRequest()`, apabila verifikasi HMAC-SHA256 gagal, controller jatuh ke pemeriksaan Bearer token (`MBKM_INFOR_ARSIP_SERVICE_TOKEN`) tanpa mengecek lingkungan non-produksi. Header `X-Infor-Arsip-Timestamp` juga hanya dicek jika header hadir (`if ($timestamp)`). | `app/Http/Controllers/API/InforArsipVerificationController.php:361-393` | Jika `service_token` bocor (atau header timestamp dibuang oleh penyerang), penyerang dapat memalsukan callback `document-published` / `document-failed` tanpa memiliki `webhook_secret` maupun batasan waktu 300 detik. |
| **SEC-02** | **HIGH** | **Potensi SSRF / Fetch dari URL Arbitrer (`download_url`):** `webhookPublished()` meneruskan `$request->download_url` langsung ke `fetchAndStoreFinalPdf()`, yang mengizinkan URL penuh `http://` atau `https://` apa pun di luar origin Infor-Arsip (dan menempelkan header `Authorization: Bearer <INFOR_ARSIP_API_KEY>` ke URL target tersebut pada `L341`). | `app/Http/Controllers/API/InforArsipVerificationController.php:191-193`; `app/Services/InforArsipService.php:331-347` | Jika kredensial webhook/token bocor, penyerang dapat memicu request server-side ke host internal atau mencuri `INFOR_ARSIP_API_KEY` melalui URL target eksternal yang dikontrol penyerang. |
| **SEC-03** | **HIGH** | **Celah Transisi Status & Non-Atomic `approve()` / `reject()`:** `reject()` tidak memblokir surat berstatus `terbit` atau `disetujui_kaprodi`, dan `approve()` tidak memblokir `ditolak_kaprodi`/`dibatalkan` serta tidak menggunakan lock DB (`lockForUpdate()`). | `app/Http/Controllers/Kaprodi/SuratPersetujuanController.php:136-142,221-248` | Kaprodi atau eksekusi request ganda dapat merusak integritas dokumen yang telah `terbit` menjadi `ditolak_kaprodi`, atau memicu alokasi nomor surat ganda pada klik paralel. |
| **SEC-04** | **MEDIUM** | **Replay Cache Deduplikasi Lemah (Berbasis Signature, TTL 10 Menit):** Replay protection webhook memakai `Cache::put('webhook_replay_' . $signature, true, now()->addMinutes(10))`. Jika cache berbasis array/file ter-flush atau melewati 10 menit tanpa timestamp wajib (`SEC-01`), atau event ID tidak dicatat di DB, deduplikasi `event_id` sesuai kontrak tidak dijamin permanen. | `app/Http/Controllers/API/InforArsipVerificationController.php:396-406` | Permintaan `document-failed` atau callback berulang dapat diproses ulang jika TTL cache lewat dan timestamp tidak dikirim. |
| **SEC-05** | **MEDIUM** | **Penggunaan Ulang File di Disk `public` pada Alur Surat Lama & Password Default Hardcoded:** Alur `Admin\PengajuanController` & `Admin\SuratController` menyimpan PDF surat pengantar/SK ke disk `public` (`storage/app/public/surat/...`), dan pembuatan akun Pembimbing Lapangan otomatis memakai sandi statis `'12345678'`. (`public/storage` saat ini `False`/belum di-symlink pada workspace lokal, namun tetap berisiko jika symlink diaktifkan di server). | `app/Http/Controllers/Admin/PengajuanController.php:376,410,576`; `app/Http/Controllers/Admin/SuratController.php:23,60,89` | Berkas surat lama tidak terlindungi oleh private storage jika `storage:link` dijalankan di produksi; akun pembimbing lapangan awal rentan terhadap password guessing bila pengguna tidak segera mengganti sandi. |
| **SEC-06** | **LOW** | **Silent Switching `active_role` pada `RoleMiddleware` & Leakage Trace di Log:** `RoleMiddleware` otomatis memutasi `session('active_role')` saat mengunjungi route role lain yang dimiliki user. Selain itu `InforArsipService::sendLetter()` (`L298`) dan `Log` lain di `verifyApproval` (`L58-59`) mencatat `trace` atau `expected`/`received` hash di log. | `app/Http/Middleware/RoleMiddleware.php:30-32`; `app/Services/InforArsipService.php:296-299` | Efek samping session tersembunyi untuk pengguna multi-role; log stack trace penuh berisiko menyimpan detail konteks HTTP internal jika tidak disanitasi. |

Cuplikan kode bukti untuk `SEC-01` dan `SEC-02` (`app/Http/Controllers/API/InforArsipVerificationController.php:382-393` dan `app/Services/InforArsipService.php:331-347`):
```php
// InforArsipVerificationController.php:382-393 (fallback tanpa cek non-production)
if (!$signatureValid) {
    $bearer = $request->bearerToken();
    $configuredToken = config('infor_arsip.service_token');
    if (blank($configuredToken) || blank($bearer) || !hash_equals($configuredToken, (string) $bearer)) {
        ...
        abort(401, 'Webhook signature atau token tidak valid.');
    }
}

// InforArsipService.php:331-347 (menerima URL absolut arbitrer + mengirim apiKey)
$url = str_starts_with($downloadEndpointOrUrl, 'http://') || str_starts_with($downloadEndpointOrUrl, 'https://')
    ? $downloadEndpointOrUrl
    : $this->buildUrl($downloadEndpointOrUrl);
...
$response = Http::withToken($this->apiKey)...->get($url);
```

---

## 5. Daftar Ketidaksesuaian Kontrak API (vs `DOKUMENTASI_API_INFOR_ARSIP.md` & `dokumentasi_penomoran-surat.md`)

1. **Penanganan `503` / `429` / `404` pada `InforArsipService::sendLetter()` (`app/Services/InforArsipService.php:180,188,273-295`):**
   - *Kontrak (`DOKUMENTASI_API_INFOR_ARSIP.md:148`):* Kode `503` dan gangguan sementara **tidak boleh** menandai approval gagal definitif (`gagal_terbit`).
   - *Aktual:* `->retry(2, 500)` tanpa `$throw = false` melempar `RequestException` pada status HTTP `4xx`/`5xx`, mem-bypass pengecekan `$response->status() === 404` (`L188`), langsung masuk ke `catch (\Throwable)` (`L294`), dan memanggil `$surat->markFailed()` — menghanguskan `approval_ref` Kaprodi pada error transien.
2. **Webhook `document-published` Masih Menerima File/Base64/URL Arbitrer (`InforArsipVerificationController.php:177-211`):**
   - *Kontrak (`DOKUMENTASI_API_INFOR_ARSIP.md:186,204,232`):* Webhook hanya boleh mengirim metadata kecil (`document_id`, `source_document_id`, `idempotency_key`, `final_pdf_sha256`, `event_id`), **tanpa `final_pdf_base64` dan tanpa `download_url` arbitrer**; MBKM wajib mengunduh via IA-03 berdasarkan `INFOR_ARSIP_ORIGIN` tepercaya + `document_id`.
   - *Aktual:* Opsi A (multipart), Opsi B (`final_pdf_base64`), dan Opsi C (`download_url`) masih aktif lebih dulu sebelum Opsi D (IA-03).
3. **Konstruksi URL Verifikasi QR Fallback (`InforArsipVerificationController.php:239`):**
   - *Kontrak (`DOKUMENTASI_API_INFOR_ARSIP.md:45`):* Route publik `/v/{token}` berada di **luar** namespace `/api/v1`.
   - *Aktual:* Fallback `$service->buildUrl('/v/' . $qrToken)` menambahkan prefix `/api/v1` sehingga menghasilkan `{base}/api/v1/v/{token}` apabila field `qr_verification_url` tidak dikirim.
4. **Konvensi Environment Origin vs Base URL (`config/infor_arsip.php:19`):**
   - *Kontrak (`DOKUMENTASI_API_INFOR_ARSIP.md:27,352`):* Menyeragamkan `INFOR_ARSIP_ORIGIN`.
   - *Aktual:* Menggunakan `INFOR_ARSIP_BASE_URL` (namun `buildUrl()` sudah melakukan deduplikasi `/api/v1`).
5. **Sinkronisasi Isu `document_id` pada Respons `202 Accepted` (`InforArsipService.php:208,241-247`):**
   - *Kontrak (`DOKUMENTASI_API_INFOR_ARSIP.md:137,351`):* Kontrak menandai perlunya keputusan bersama mengenai `document_id` vs `issuance_attempt_id` pada respons `202`.
   - *Aktual:* MBKM menyimpan `$data['document_id']` dari respons `202` ke kolom `infor_arsip_doc_id` dan kemudian menimpanya bila `webhookPublished` membawa `document_id` final.
6. **Payload Multipart Ekstra (`InforArsipService.php:159-168,181-182`):**
   - Mengirim dua field file (`file` dan `file_pdf`) serta field tambahan (`mahasiswa_nim`, `kaprodi_nip`, `jenis_surat`, `nomor_surat`) di luar daftar 13 field multipart pada Bagian 4 `DOKUMENTASI_API_INFOR_ARSIP.md:85-99`.
7. **Endpoint IA-02 Rekonsiliasi Tidak Terjadwal (`InforArsipService.php:399-457`):**
   - *Kontrak (`DOKUMENTASI_API_INFOR_ARSIP.md:166,170,275`):* Timeout/`unknown` wajib direkonsiliasi menggunakan `GET /api/v1/documents/by-idempotency/{key}/status`.
   - *Aktual:* Method `checkStatus()` ada di service, tetapi tidak ada job/scheduler/tombol UI yang menjalankannya pada surat berstatus `timeout` atau `processing`.
8. **Override & Fallback Penomoran Surat (`Kaprodi/SuratPersetujuanController.php:159-171`):**
   - *Kontrak (`dokumentasi_penomoran-surat.md:27,73,96`):* Nomor otomatis mengikuti bulan/tahun penerbitan dan **harus berhenti + melapor ke admin jika urutan melebihi 999**.
   - *Aktual:* Form Kaprodi (`show.blade.php:129`) mengizinkan input manual `nomor_surat`, dan blok `catch` di `approve()` (`L167-169`) justru menghasilkan nomor format lama `'B/YYYY/...'` alih-alih menghentikan penerbitan saat terjadi kegagalan penomoran.
9. **Label UI Kaprodi Keliru untuk `dikirim_ke_arsip` (`resources/views/kaprodi/{dashboard,persetujuan/show,persetujuan/history}.blade.php`):**
   - Status `dikirim_ke_arsip` ditampilkan ke Kaprodi sebagai badge `"Infor-Arsip Nonaktif"` (`dashboard.blade.php:133-134`, `show.blade.php:113-114`, `history.blade.php:61-62`), padahal secara semantik `dikirim_ke_arsip` berarti **telah dikirim ke Infor-Arsip**.

---

## 6. Hasil Pengujian yang Benar-Benar Dijalankan

| Pengujian / Pemeriksaan | Lingkungan Eksekusi | Hasil | Cakupan & Catatan Empiris |
|---|---|---|---|
| `php artisan test` (`Tests\Unit\ExampleTest`) | SQLite `:memory:` (`phpunit.xml`) | **PASS** (1 test) | Assertion dasar PHPUnit berjalan. |
| `php artisan test` (`Tests\Feature\ExampleTest`) | SQLite `:memory:` | **PASS** (1 test) | Memverifikasi `/` redirect ke `/login` dan `/login` mengembalikan HTTP `200`. |
| `php artisan test` (`Tests\Feature\DocumentNumberServiceTest`) | SQLite `:memory:` (skema manual di `setUp()`) | **PASS** (5 tests) | Menguji format `4001/Un.17/F.IV.J.3/PP.001/XI/2026`, inkremen berurutan, reset bulanan, exception limit >999, dan `approve()` menetapkan nomor resmi. **Catatan:** tidak menguji konkurensi paralel nyata di MySQL dan tidak menggunakan `RefreshDatabase`. |
| `php artisan test` (`Tests\Feature\SecurityAndIntegrationTest`) | SQLite `:memory:` (skema manual di `setUp()`, `Http::fake()`, `Storage::fake()`) | **PASS** (26 tests) | Menguji hilangnya `/run-migration-temp-direct`, throttle login, ABAC Kaprodi lintas prodi, blocking admin, hash tampering PDF awal, reuse approval, double dispatch, HMAC palsu/replay, blocking `terbit` tanpa file final, anti-IDOR unduhan mahasiswa, revoked token, multi-surat, `verify-approval`, `documents/issue` mock, `by-idempotency` mock, `webhookPublished`/`Failed` mock, `buildUrl()`, dan mode nonaktif `503`. **Total keseluruhan suite:** `33 passed (92 assertions)`, durasi `57.26s`. |
| `php artisan migrate:status` | MySQL lokal (`mbkm_fakultas`) | **PASS** (Read-Only) | Seluruh 64 file migrasi berstatus `Ran` (Batch 1–4), termasuk tabel `prodis` (kaprodi columns), `surat_persetujuans`, `users.role` (`kaprodi`), dan `document_sequences`. |
| Migrasi penuh pada test suite (`RefreshDatabase`) | SQLite `:memory:` | **NOT TESTED / KNOWN INCOMPATIBLE** | Migrasi `database/migrations/2026_06_01_000001_update_dokumens_enum.php:9` memakai SQL mentah `ALTER TABLE dokumens MODIFY ... ENUM(...)` khusus MySQL sehingga gagal pada driver SQLite. |
| Uji integrasi E2E nyata LINTAS ↔ Infor-Arsip | HTTP live antar 2 aplikasi & MySQL + PostgreSQL | **NOT TESTED** | Tidak ada tes integrasi E2E antar server nyata yang dijalankan dalam audit Stage 1 ini (seluruh integrasi diuji dengan `Http::fake()`). |
| Uji regresi modul existing (Pengajuan, Logbook, Absensi, Bimbingan, Seminar, Kelayakan, Penilaian) | Feature/Browser Test | **NOT TESTED** | Tidak ditemukan file pengujian otomatis untuk modul-modul operasional existing tersebut di folder `tests/`. |
| Uji koordinat QR code pada PDF nyata `preliminary_pdf.blade.php` | DomPDF + FPDI nyata | **NOT TESTED** | Belum diverifikasi apakah kotak `[Stempel QR]` pada `preliminary_pdf.blade.php` cocok koordinat X/Y-nya dengan engine stempel Infor-Arsip tanpa menutupi teks nama/NIP Kaprodi. |

---

## 7. Rekomendasi Perbaikan (P0 / P1 / P2)

### Prioritas P0 (Blocker Wajib Sebelum Integrasi Staging / Lanjut Tahap Berikutnya)
1. **Sambungkan Alur Produksi Mahasiswa → Admin → Kaprodi (`SuratPersetujuan`):**
   - Implementasikan penciptaan record `SuratPersetujuan` (`menunggu_kaprodi`, `prodi_id` dari mahasiswa terkait, `pengajuan_id`) pada alur verifikasi/persetujuan `Admin\PengajuanController` (khusus pengajuan yang disahkan melalui alur surat resmi), lengkap dengan antarmuka/notifikasi ke Kaprodi terkait dan tampilan status + tombol unduh/preview `mahasiswa.surat-resmi.*` di halaman detail/dokumen mahasiswa.
2. **Tutup Fallback Autentikasi Webhook & SSRF `download_url`:**
   - Hapus fallback Bearer token pada `InforArsipVerificationController::authorizeWebhookRequest()`, wajibkan header `X-Infor-Arsip-Timestamp` yang valid, terapkan deduplikasi `event_id` permanen (atau kolom di log/tabel webhook), dan nonaktifkan pengunduhan dari `download_url` arbitrer serta payload PDF mentah dalam webhook sehingga pengambilan PDF final **hanya** melalui `IA-03` ke origin terkonfigurasi.
3. **Perbaiki Penanganan `Http::retry` dan Status `503` / `429` / `404` pada `InforArsipService::sendLetter()`:**
   - Gunakan `->retry($this->retryTimes, $this->retrySleep, ..., throw: false)` (atau tangani `RequestException` secara eksplisit) agar error sementara (`503`, `429`, `5xx`) dan `404` tidak langsung memicu `markFailed()` yang menghanguskan approval Kaprodi; pertahankan status `processing`/`unknown` untuk direkonsiliasi.
4. **Perbaiki Guard State Machine & Concurrency pada `SuratPersetujuanController`:**
   - Bungkus `approve()` dalam `DB::transaction` dengan `SuratPersetujuan::whereKey($id)->lockForUpdate()`, tolak status `ditolak_kaprodi` dan `dibatalkan`, serta blokir `reject()` jika surat sudah berstatus `disetujui_kaprodi`, `dikirim_ke_arsip`, atau `terbit`.

### Prioritas P1 (Tinggi — Wajib Sebelum UAT / Production Readiness)
1. **Penegakan Kebijakan Penomoran Surat (`dokumentasi_penomoran-surat.md`):**
   - Hilangkan silent fallback `'B/YYYY/...'` saat `DocumentNumberService` gagal (mis. kuota >999), agar penerbitan berhenti dan melaporkan error ke admin; putuskan apakah input manual `nomor_surat` oleh Kaprodi harus dihapus atau dibatasi ketat.
2. **Tambahkan UI Manajemen Akun & Penugasan Kaprodi:**
   - Tambahkan dukungan role `kaprodi` pada `Admin\UserController` (atau assignment Kaprodi pada menu Master Data Program Studi `Admin\MasterDataController`) agar admin tidak perlu menyunting database secara manual.
3. **Implementasikan Rekonsiliasi Otomatis / Manual IA-02 (`checkStatus`):**
   - Buat Artisan command / scheduled job dan/atau tombol sinkronisasi untuk memanggil `InforArsipService::checkStatus()` pada surat berstatus `dikirim_ke_arsip` dengan `sync_status` `timeout`/`processing`/`unknown`, dan lanjutkan ke `downloadFinalPdf()` bila status di Infor-Arsip sudah `issued`.
4. **Koreksi Kontrak Jenis Surat, Template Kop PDF Awal, & Label UI Kaprodi:**
   - Ketatkan validasi/pemetaan `jenis_surat` yang dikirim ke `document_type = 'surat_magang'`.
   - Perbaiki kop alamat pada `resources/views/surat/preliminary_pdf.blade.php:133` agar konsisten dengan institusi target, dan perbaiki fungsi `qr_verification_url` fallback di `InforArsipVerificationController.php:239` agar tidak menyisipkan `/api/v1`.
   - Ubah label badge `dikirim_ke_arsip` pada ketiga view Kaprodi dari `"Infor-Arsip Nonaktif"` menjadi label akurat seperti `"Diproses Infor-Arsip"`.

### Prioritas P2 (Menengah — Kualitas Kode & Regresi)
1. **Bersihkan Duplikasi Route pada `routes/web.php`:**
   - Hapus route ganda pada grup `dosen` (`L231-233`), `pembimbing` (`L264-267`), dan `mitra` (`L283-284`, yang saat ini bentrok/menimpa route name `mitra.pengajuan.show`).
2. **Perbaiki Portabilitas Migrasi & Tambahkan Regression Suite Existing:**
   - Tambahkan driver guard (`if (DB::getDriverName() === 'mysql')`) pada migrasi lama bila ingin menggunakan `RefreshDatabase` di CI, dan buat feature test regresi untuk modul pengajuan, logbook, absensi, bimbingan, seminar, penilaian, serta skema MySQL testing terisolasi.
3. **Hardening File Surat Lama & Kebijakan Password Awal:**
   - Migrasi bertahap berkas surat lama dari disk `public` ke `local` (`private`) dan ganti mekanisme password statis `'12345678'` pada akun Pembimbing Lapangan menjadi token reset/setup sementara.

---

## 8. Kriteria Kelulusan Stage 1

Stage 1 (Fondasi LINTAS) baru dapat dinyatakan **LULUS** apabila seluruh kriteria di bawah ini terpenuhi dan terverifikasi:
- [ ] Seluruh temuan **P0** selesai diimplementasikan dan diuji.
- [ ] Workflow nyata **Mahasiswa → Admin Verifikasi → `SuratPersetujuan` (`menunggu_kaprodi`) → Kaprodi Approve (`DocumentNumberService` + PDF Awal + SHA-256) → Dispatch Infor-Arsip** berjalan utuh tanpa pembuatan data manual di DB.
- [ ] Mahasiswa dapat melihat dan mengunduh PDF final ber-QR melalui UI setelah status `terbit` dan verifikasi SHA-256 berhasil.
- [ ] Webhook `MB-02`/`MB-03` menegakkan HMAC signature murni tanpa fallback bearer token, timestamp wajib valid, dan unduhan final hanya melalui `IA-03` ke origin tepercaya.
- [ ] Error transien (`503`/`429`/timeout) tidak lagi memicu `markFailed()` permanen, dan tersedia mekanisme rekonsiliasi `IA-02` (`checkStatus`).
- [ ] Seluruh kontrak API (field multipart, mapping `surat_magang`, URL `/v/{token}`, perilaku nomor >999) selaras dengan `DOKUMENTASI_API_INFOR_ARSIP.md` dan `dokumentasi_penomoran-surat.md`.
- [ ] Uji regresi modul existing (pengajuan, logbook, absensi, bimbingan, seminar, penilaian, SK kolektif) lulus di samping seluruh test integrasi.

---

## 9. Daftar Informasi yang Belum Bisa Diverifikasi (Memerlukan Keputusan / Bukti Tambahan)

1. **Pemicu Pembuatan `SuratPersetujuan` di Alur Bisnis Aktual:** Apakah `SuratPersetujuan` (`menunggu_kaprodi`) otomatis dibuat saat Mahasiswa mengajukan `surat_pengantar`, saat Admin menekan status `disetujui` pada pengajuan, atau melalui tombol terpisah "Ajukan Pengesahan Kaprodi" oleh Admin?
2. **Cakupan Jenis Surat pada Integrasi Infor-Arsip Tahap Ini:** Apakah `surat_keterangan`, `sk_magang`, dan `sk_seminar` di tabel `surat_persetujuans` tetap menggunakan alur lama (`Admin\SuratController` / `SkKolektifController`) sementara hanya `surat_pengantar` yang dipetakan menjadi `surat_magang` ke Infor-Arsip, atau mencakup keduanya?
3. **Otoritas Penomoran Surat (`manual override` vs `strict auto-sequence`):** Apakah Kaprodi tetap diizinkan mengisi kolom `nomor_surat` secara manual pada form `kaprodi/persetujuan/show.blade.php`, atau wajib 100% dikunci dari `DocumentNumberService` (`4XXX/Un.17/F.IV.J.3/PP.001/{ROMAN_MONTH}/{YEAR}`)?
4. **Identitas Resmi Kop Surat Institusi pada `preliminary_pdf.blade.php`:** Template `preliminary_pdf.blade.php:133` masih memuat alamat Pekanbaru sedangkan `InforArsipService.php:156` dan `CATATAN_ARSITEKTUR_MBKM.md` menyebut **UIN Sultan Maulana Hasanuddin Banten**. Kop surat resmi final (nama institusi, alamat, logo, dan ukuran margin untuk koordinat QR FPDI) perlu konfirmasi pemilik proses.
5. **Kesesuaian Koordinat Stempel QR pada PDF Nyata:** Ukuran/posisi kotak `[Stempel QR]` pada DomPDF `preliminary_pdf.blade.php` belum diuji langsung secara visual terhadap hasil stamping FPDI Infor-Arsip.
6. **Keputusan Kontrak `document_id` vs `issuance_attempt_id` pada Respons `202` & Format Signature HMAC (`rawBody` vs `timestamp.rawBody`):** Terbuka di `DOKUMENTASI_API_INFOR_ARSIP.md:137,214,351-353` dan memerlukan kesepakatan sinkron di kedua repository.
7. **Status Database Produksi Nyata & Migrasi Regresi:** Audit ini hanya memverifikasi skema MySQL lokal (`migrate:status`) dan test suite SQLite `:memory:`; kondisi server produksi, nilai konfigurasi lingkungan produksi, serta regresi fungsional fitur existing belum diverifikasi.
