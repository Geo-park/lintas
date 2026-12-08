# CHANGELOG PERBAIKAN SISTEM MBKM FAKULTAS

**Proyek:** Sistem Informasi MBKM Fakultas  
**Lokasi Direktori:** `C:\Users\subag\Documents\mbkm\mbkm_fakultas`  
**Periode Perbaikan:** 22 November 2026  
**Auditor & Pelaksana:** Senior Laravel Engineer, Software Architect & QA Engineer  

Dokumen ini mencatat seluruh perubahan kode sumber secara terperinci menggunakan format standar audit `FIX-XXX`. Seluruh modifikasi dirancang secara minimal, modular, non-destruktif, serta mempertahankan kompatibilitas penuh dengan alur akademik yang telah berjalan.

---

### ID: FIX-001
- **Komponen:** Routing & System Security
- **File:** `routes/web.php`
- **Tanggal:** 22 November 2026
- **Alasan Perubahan:** Menghilangkan celah eksekusi DDL database tanpa autentikasi yang dapat diakses publik melalui endpoint debug.
- **Sebelum:**
  ```php
  Route::get('/run-migration-temp-direct', function () {
      \Illuminate\Support\Facades\Artisan::call('migrate', [
          '--path' => 'database/migrations/2026_07_05_000001_create_kelayakan_seminar_document_validations_table.php',
          '--force' => true,
      ]);
      return 'Migrated: ' . \Illuminate\Support\Facades\Artisan::output();
  });
  ```
- **Sesudah:**
  ```php
  // Endpoint debug berbahaya /run-migration-temp-direct telah dihapus secara permanen.
  ```
- **Dampak terhadap Fitur Lain:** Nol efek samping negatif. Seluruh rute produksi tetap beroperasi normal.
- **Cara Verifikasi:** Automated Feature Test `test_dangerous_debug_migration_route_is_not_found` menghasilkan respon HTTP 404 Not Found.

---

### ID: FIX-002
- **Komponen:** Authentication & Brute-Force Protection
- **File:** `routes/web.php`
- **Tanggal:** 22 November 2026
- **Alasan Perubahan:** Mencegah serangan *credential stuffing* dan *brute-force attack* pada endpoint login sistem.
- **Sebelum:**
  ```php
  Route::post('/login', [LoginController::class, 'login'])->name('login.post');
  ```
- **Sesudah:**
  ```php
  Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:5,1')->name('login.post');
  ```
- **Dampak terhadap Fitur Lain:** Pengguna yang memasukkan kredensial yang salah lebih dari 5 kali dalam 1 menit akan ditahan secara aman selama 60 detik tanpa mengganggu sesi pengguna lain.
- **Cara Verifikasi:** Automated Feature Test `test_login_rate_limiting_protects_against_brute_force` memverifikasi percobaan ke-1 s.d ke-5 diproses autentikasi, dan percobaan ke-6 menghasilkan respon HTTP 429 Too Many Requests.

---

### ID: FIX-003
- **Komponen:** Storage & Filesystem Security
- **File:** `config/filesystems.php`
- **Tanggal:** 22 November 2026
- **Alasan Perubahan:** Mencegah direct HTTP serving pada disk private (`app/private`) bawaan Laravel 11/12 yang berpotensi membocorkan berkas internal.
- **Sebelum:**
  ```php
  'local' => [
      'driver' => 'local',
      'root' => storage_path('app/private'),
      'serve' => true,
      'throw' => false,
  ],
  ```
- **Sesudah:**
  ```php
  'local' => [
      'driver' => 'local',
      'root' => storage_path('app/private'),
      'serve' => false,
      'throw' => false,
  ],
  ```
- **Dampak terhadap Fitur Lain:** Berkas privat hanya dapat diakses melalui controller terautentikasi (seperti stream PDF resmi). Disk `public` tetap berfungsi normal untuk aset UI.
- **Cara Verifikasi:** Pemeriksaan statis konfigurasi PHP dan verifikasi penyimpanan internal surat resmi.

---

### ID: FIX-004
- **Komponen:** Infor-Arsip Integration Configuration
- **File:** `config/infor_arsip.php`
- **Tanggal:** 22 November 2026
- **Alasan Perubahan:** Menyediakan konfigurasi terpusat dan aman untuk integrasi *service-to-service* dengan aplikasi Infor-Arsip (PostgreSQL) tanpa mengekspos rahasia sistem.
- **Sebelum:** Berkas belum ada.
- **Sesudah:**
  ```php
  <?php

  return [
      'enabled' => env('INFOR_ARSIP_ENABLED', false),
      'base_url' => env('INFOR_ARSIP_BASE_URL', 'https://arsip.unri.ac.id/api/v1'),
      'api_key' => env('INFOR_ARSIP_API_KEY', null),
      'webhook_secret' => env('INFOR_ARSIP_WEBHOOK_SECRET', null),
      'service_token' => env('MBKM_SERVICE_TOKEN', null),
      'timeout_seconds' => (int) env('INFOR_ARSIP_TIMEOUT', 15),
      'storage_disk' => env('INFOR_ARSIP_DISK', 'local'),
  ];
  ```
- **Dampak terhadap Fitur Lain:** Mengaktifkan mode *standby/sandbox* jika kredensial `.env` belum diisi, sehingga sistem MBKM tidak pernah *crash* saat Infor-Arsip offline.
- **Cara Verifikasi:** Automated Test `test_infor_arsip_service_handles_unconfigured_mode_safely`.

---

### ID: FIX-005
- **Komponen:** Database Schema & Kaprodi Role Preparation
- **File:** `database/migrations/2026_11_22_000001_add_kaprodi_to_prodis_table.php`
- **Tanggal:** 22 November 2026
- **Alasan Perubahan:** Mengaitkan program studi dengan pejabat Kaprodi yang sah (NIP, nama lengkap, dan akun pengguna).
- **Sebelum:** Tabel `prodis` hanya memiliki `id`, `fakultas_id`, `kode_prodi`, `nama_prodi`, `jenjang`.
- **Sesudah:**
  ```php
  Schema::table('prodis', function (Blueprint $table) {
      $table->foreignId('kaprodi_user_id')->nullable()->constrained('users')->nullOnDelete();
      $table->string('kaprodi_nama')->nullable();
      $table->string('kaprodi_nip')->nullable();
  });
  ```
- **Dampak terhadap Fitur Lain:** Kolom bersifat *nullable*, tidak merusak data eksisting program studi.
- **Cara Verifikasi:** Validasi skema migrasi non-destruktif dan integritas relasi model `Prodi`.

---

### ID: FIX-006
- **Komponen:** Database Schema & Document Lifecycle
- **File:** `database/migrations/2026_11_22_000002_create_surat_persetujuans_table.php`
- **Tanggal:** 22 November 2026
- **Alasan Perubahan:** Memisahkan status penerbitan surat resmi dari status siklus magang mahasiswa serta mendukung pelacakan SHA-256 hash dan token QR digital.
- **Sebelum:** Status surat digabung dalam kolom enum `status_surat_pengantar` dan `status_surat_keterangan` di tabel `pengajuan_magangs`.
- **Sesudah:**
  Dibuat tabel `surat_persetujuans` dengan field:
  - `pengajuan_id`, `mahasiswa_id`, `prodi_id`
  - `jenis_surat` (`surat_pengantar`, `surat_keterangan`, `sk_magang`, `sk_seminar`)
  - `nomor_surat`, `nomor_agenda`
  - `approval_ref` (unik, e.g. `APV-MBKM-2026-XXXXX`)
  - `idempotency_key` (UUIDv4)
  - `kaprodi_user_id`, `kaprodi_nama`, `kaprodi_nip`, `approved_at`, `catatan_kaprodi`
  - `status` (`draft`, `menunggu_kaprodi`, `disetujui_kaprodi`, `ditolak_kaprodi`, `dikirim_ke_arsip`, `terbit`, `gagal_terbit`, `dibatalkan`)
  - `preliminary_pdf_path`, `preliminary_pdf_hash` (SHA-256 berkas awal sebelum QR)
  - `qr_token`, `qr_verification_url`
  - `final_pdf_path`, `final_pdf_hash` (SHA-256 berkas resmi bertanda QR)
  - `infor_arsip_doc_id`, `infor_arsip_response`, `failure_reason`, `sync_status`
- **Dampak terhadap Fitur Lain:** Tidak menghapus atau mengubah kolom lama di `pengajuan_magangs`, sehingga fitur cetak lama tetap kompatibel selama masa transisi.
- **Cara Verifikasi:** Pengujian migrasi isolasi pada SQLite test database.

---

### ID: FIX-007
- **Komponen:** Eloquent Model & Document Hashing
- **File:** `app/Models/SuratPersetujuan.php`
- **Tanggal:** 22 November 2026
- **Alasan Perubahan:** Menyediakan logika bisnis untuk kalkulasi hash kriptografis SHA-256, pembuatan referensi persetujuan, transisi status aman, dan penanganan kegagalan dokumen.
- **Sebelum:** Berkas belum ada.
- **Sesudah:**
  Implementasi metode penting:
  - `generateApprovalRef()`: Format unik `APV-MBKM-{TAHUN}-{RANDOM10}`
  - `generateIdempotencyKey()`: Standar UUIDv4
  - `calculatePreliminaryHash($path)`: SHA-256 berkas PDF pra-QR
  - `calculateFinalHash($path)`: SHA-256 berkas PDF resmi pasca-QR
  - `markApproved(...)`: Mengunci referensi persetujuan dan waktu approval
  - `markPublished(...)`: Menyimpan QR token, verifikasi URL, dan mengubah status ke `terbit`
  - `markFailed(...)`: Mencatat audit kegagalan dan mengubah status ke `gagal_terbit`
- **Dampak terhadap Fitur Lain:** Mengisolasi logika persetujuan surat ke dalam model mandiri.
- **Cara Verifikasi:** Automated Test `test_surat_persetujuan_model_logic`.

---

### ID: FIX-008
- **Komponen:** RBAC / ABAC Role Expansion
- **File:** `app/Models/Prodi.php`, `app/Models/User.php`
- **Tanggal:** 22 November 2026
- **Alasan Perubahan:** Mendukung deteksi peran Kaprodi secara dinamis dan transisi peran pengguna (*active role switching*).
- **Sebelum:** Model `User` hanya mendukung role `superadmin`, `admin`, `mahasiswa`, `dosen`, `mitra`, `pembimbing_lapangan`.
- **Sesudah:**
  - `app/Models/Prodi.php`: Ditambahkan relasi `kaprodiUser()` dan `suratPersetujuans()`.
  - `app/Models/User.php`: Ditambahkan relasi `kaprodiProdi()`, deteksi role `kaprodi` pada `availableRoles()`, helper `isKaprodi()`, dan label peran `'kaprodi' => 'Ketua Program Studi'`.
- **Dampak terhadap Fitur Lain:** Dosen yang ditunjuk sebagai Kaprodi dapat berpindah peran antara Dosen dan Kaprodi secara mulus melalui endpoint `/mode/switch` tanpa merusak izin dosen pembimbingnya.
- **Cara Verifikasi:** Unit test peran dan helper method pada model `User`.

---

### ID: FIX-009
- **Komponen:** Service-to-Service Integration Client
- **File:** `app/Services/InforArsipService.php`
- **Tanggal:** 22 November 2026
- **Alasan Perubahan:** Menghubungkan MBKM dengan Infor-Arsip secara aman melalui REST API dengan proteksi timeout, idempotency, dan verifikasi HMAC signature.
- **Sebelum:** Berkas belum ada.
- **Sesudah:**
  - Metode `sendLetter(SuratPersetujuan $surat)`: Mengirim PDF awal (tanpa QR) dan metadata via multipart POST dengan header idempotency key.
  - Penanganan timeout: Menandai `sync_status = 'timeout'` tanpa membatalkan surat secara gegabah, mencegah penerbitan ganda.
  - Metode `checkStatus(string $idempotencyKey)`: Memeriksa status dokumen jika terjadi koneksi terputus.
  - Metode `verifyWebhookSignature($payload, $signature)`: Verifikasi keabsahan pesan webhook Infor-Arsip menggunakan HMAC-SHA256.
- **Dampak terhadap Fitur Lain:** Terisolasi penuh di layer service; tidak mengganggu alur MBKM jika integrasi belum diaktifkan (`INFOR_ARSIP_ENABLED=false`).
- **Cara Verifikasi:** Automated Test `test_infor_arsip_service_handles_unconfigured_mode_safely`.

---

### ID: FIX-010
- **Komponen:** API Controller & Webhook Receiver
- **File:** `app/Http/Controllers/API/InforArsipVerificationController.php`
- **Tanggal:** 22 November 2026
- **Alasan Perubahan:** Menyediakan endpoint bagi Infor-Arsip untuk memverifikasi persetujuan Kaprodi dan melaporkan hasil penerbitan/kegagalan dokumen.
- **Sebelum:** Berkas belum ada.
- **Sesudah:**
  - `verifyApproval(Request $request)`: Validasi silang `approval_ref` dan kesesuaian hash SHA-256 PDF awal. Mengembalikan data mahasiswa dan Kaprodi jika valid.
  - `webhookPublished(Request $request)`: Menerima token QR, URL validasi, hash final, dan menandai surat sah berstatus `terbit`.
  - `webhookFailed(Request $request)`: Menerima alasan kegagalan, menandai `gagal_terbit`, dan mencegah dokumen parsial diterbitkan.
  - Metode otorisasi privat dengan token `X-MBKM-Service-Token` atau `Bearer`, diperiksa menggunakan fungsi konstan waktu `hash_equals()`.
- **Dampak terhadap Fitur Lain:** Hanya merespon request API eksternal yang terautentikasi.
- **Cara Verifikasi:** Automated Test `test_verify_approval_endpoint_rejects_unauthorized`, `test_verify_approval_endpoint_validates_approved_letter`, `test_webhook_published_marks_letter_as_published`, dan `test_webhook_failed_marks_letter_as_failed`.

---

### ID: FIX-011
- **Komponen:** API Routing & Bootstrap Registration
- **File:** `routes/api.php`, `bootstrap/app.php`
- **Tanggal:** 22 November 2026
- **Alasan Perubahan:** Membuka jalur REST API terisolasi di bawah prefix `/api/v1/infor-arsip` dengan rate limiting.
- **Sebelum:** File `routes/api.php` belum terdaftar pada `bootstrap/app.php`.
- **Sesudah:**
  - `bootstrap/app.php`: Ditambahkan parameter routing `api: __DIR__.'/../routes/api.php'`.
  - `routes/api.php`: Mendaftarkan:
    - `POST /api/v1/infor-arsip/verify-approval`
    - `POST /api/v1/infor-arsip/webhook/document-published`
    - `POST /api/v1/infor-arsip/webhook/document-failed`
    Dibatasi dengan middleware `throttle:60,1`.
- **Dampak terhadap Fitur Lain:** Seluruh rute web existing pada `routes/web.php` tetap tidak terpengaruh.
- **Cara Verifikasi:** Pemeriksaan via `php artisan route:list` dan eksekusi PHPUnit feature tests.

---

### ID: FIX-012
- **Komponen:** Testing Infrastructure & Environment Setup
- **File:** `phpunit.xml`, `tests/Feature/SecurityAndIntegrationTest.php`, `tests/Feature/ExampleTest.php`
- **Tanggal:** 22 November 2026
- **Alasan Perubahan:** Memastikan seluruh pengujian otomatis dapat dijalankan secara terisolasi tanpa server hidup, tanpa MySQL lokal berjalan, dan tanpa membuka port publik.
- **Sebelum:**
  - `phpunit.xml` belum mendefinisikan `APP_URL`, menyebabkan feature test salah mengarahkan request ke subfolder Apache lokal.
  - Belum ada pengujian otomatis untuk celah keamanan kritis dan integrasi Infor-Arsip.
- **Sesudah:**
  - Ditambahkan `<env name="APP_URL" value="http://localhost"/>` pada `phpunit.xml`.
  - Dibuat `tests/Feature/SecurityAndIntegrationTest.php` yang mencakup 8 pengujian komprehensif.
  - Diperbarui `tests/Feature/ExampleTest.php` untuk memvalidasi redirect login secara benar.
- **Dampak terhadap Fitur Lain:** Memberikan jaminan *regression-free* bagi pengembangan masa depan.
- **Cara Verifikasi:** Eksekusi `php artisan test` menghasilkan 10 tests passed (29 assertions) 100% hijau.
