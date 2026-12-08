# LAPORAN AUDIT AWAL KODE SUMBER & ARSITEKTUR MBKM FAKULTAS

**Proyek:** Sistem Informasi MBKM Fakultas  
**Lokasi Direktori:** `C:\Users\subag\Documents\mbkm\mbkm_fakultas`  
**Framework / Stack:** Laravel 12.58.0, PHP 8.2+ (Runtime: PHP 8.5.6 CLI), MySQL, Bootstrap 5.3  
**Tanggal Audit:** 22 November 2026  
**Auditor:** Senior Laravel Engineer, Software Architect & Security Auditor  

---

## 1. KONDISI UMUM SEBELUM PERBAIKAN

Sebelum audit ini dilakukan, repository berada dalam status pengembangan aktif dengan berbagai fitur operasional yang sudah berjalan (Manajemen Mahasiswa, Dosen Pembimbing, Mitra Magang, Pembimbing Lapangan, Logbook Harian/Mingguan, Absensi Berbasis Geotagging, Penilaian 2-Stage, dan Pengajuan Kelayakan Seminar).

Namun, pemeriksaan menyeluruh terhadap basis kode (*source code actual inspection*) mengungkapkan disparitas kritis antara dokumentasi fungsional/arsitektur dengan implementasi nyata pada sistem, terutama pada sisi **keamanan siber**, **alur penerbitan surat akademik**, dan **kesiapan integrasi eksternal (Infor-Arsip)**.

---

## 2. DAFTAR TEMUAN AUDIT SUMBER KODE

### TEMUAN 01 — [CRITICAL]: Route Debug Berbahaya Tanpa Autentikasi
- **Lokasi:** `routes/web.php` (baris 280–286)
- **Bukti Teknis:**
  ```php
  Route::get('/run-migration-temp-direct', function () {
      \Illuminate\Support\Facades\Artisan::call('migrate', [
          '--path' => 'database/migrations/2026_07_05_000001_create_kelayakan_seminar_document_validations_table.php',
          '--force' => true,
      ]);
      return 'Migrated: ' . \Illuminate\Support\Facades\Artisan::output();
  });
  ```
- **Dampak:** Siapa pun di internet dapat memicu eksekusi DDL database secara langsung via HTTP GET tanpa autentikasi, tanpa otorisasi role, dan tanpa CSRF token. Potensi DoS, database race condition, dan eskalasi manipulasi skema.
- **Rekomendasi:** Hapus route ini secara permanen dari `routes/web.php`.
- **Status:** **FIXED** (Telah dihapus dan diverifikasi mengembalikan HTTP 404).

---

### TEMUAN 02 — [HIGH]: Ketiadaan Proteksi Brute-Force pada Endpoint Login
- **Lokasi:** `routes/web.php` (baris 55), `app/Http/Controllers/Auth/LoginController.php`
- **Bukti Teknis:**
  ```php
  // Kondisi lama
  Route::post('/login', [LoginController::class, 'login'])->name('login.post');
  ```
  Endpoint login tidak memanfaatkan rate limiting bawaan Laravel (`throttle`).
- **Dampak:** Sistem rentan terhadap serangan *automated brute-force*, *credential stuffing*, dan penyerapan sumber daya database melalui pencarian hash password tak terbatas.
- **Rekomendasi:** Terapkan rate limiter `throttle:5,1` (maksimal 5 percobaan per menit per IP/kredensial).
- **Status:** **FIXED** (Telah diterapkan dan lolos pengujian unit dengan respon HTTP 429 Too Many Requests pada percobaan ke-6).

---

### TEMUAN 03 — [HIGH]: Konfigurasi Private Storage Terbuka untuk HTTP Serving
- **Lokasi:** `config/filesystems.php` (baris 26)
- **Bukti Teknis:**
  ```php
  'local' => [
      'driver' => 'local',
      'root' => storage_path('app/private'),
      'serve' => true, // <-- KERENTANAN
      'throw' => false,
  ],
  ```
- **Dampak:** Parameter `'serve' => true` pada driver `'local'` di Laravel 11/12 mengaktifkan mekanisme internal file serving yang dapat membuka celah pembacaan dokumen privat via endpoint internal.
- **Rekomendasi:** Matikan fitur serving otomatis pada disk privat dengan mengubah `'serve' => false`.
- **Status:** **FIXED** (Diubah menjadi `'serve' => false`).

---

### TEMUAN 04 — [HIGH]: Ketiadaan Entitas & Alur Persetujuan Kaprodi
- **Lokasi:** `app/Models/User.php`, `app/Http/Controllers/Admin/SuratController.php`, skema database.
- **Bukti Teknis:**
  1. Role `kaprodi` tidak didefinisikan dalam enum `users.role` maupun konstanta model `User`.
  2. Tabel `prodis` tidak memiliki relasi atau data identitas Kaprodi (NIP, nama pejabat, user ID).
  3. Dokumen surat magang diterbitkan secara sepihak oleh Admin tanpa jejak otorisasi formal pejabat program studi.
  4. Status surat (`status_surat_pengantar`, `status_surat_keterangan`) dilekatkan langsung sebagai kolom enum pada tabel `pengajuan_magangs`, sehingga tidak memiliki nomor agenda persetujuan mandiri, jejak audit riwayat approval, maupun relasi dokumen terpisah.
- **Dampak:** Tidak memenuhi standar akuntabilitas akademik perguruan tinggi; berkas surat yang digenerate tidak dapat divalidasi keabsahannya oleh sistem arsip universitas.
- **Rekomendasi:** 
  - Buat relasi Kaprodi pada tabel `prodis` (`kaprodi_user_id`, `kaprodi_nama`, `kaprodi_nip`).
  - Tambahkan kemampuan role `kaprodi` pada model `User`.
  - Buat tabel terpisah `surat_persetujuans` untuk melacak status persetujuan Kaprodi, referensi approval unik (`approval_ref`), dan idempotency key.
- **Status:** **FIXED & PREPARED** (Migration, model Eloquent, dan relasi telah selesai diimplementasikan).

---

### TEMUAN 05 — [HIGH]: Ketiadaan Standarisasi Protokol Integrasi Infor-Arsip
- **Lokasi:** Direktori `config/`, `app/Services/`, `routes/api.php`
- **Bukti Teknis:** Belum ada konfigurasi integrasi, service client, penghitungan SHA-256 hash PDF awal, maupun webhook endpoint untuk komunikasi dua arah dengan Infor-Arsip (aplikasi arsip terpisah berbasis PostgreSQL).
- **Dampak:** MBKM belum siap terhubung dengan Infor-Arsip; berisiko terjadi desinkronisasi dokumen, penerbitan ganda (*duplicate issuance*), dan ketiadaan validasi stempel QR digital.
- **Rekomendasi:**
  - Buat berkas konfigurasi `config/infor_arsip.php`.
  - Implementasikan `InforArsipService` dengan proteksi timeout, idempotency key (UUIDv4), dan verifikasi tanda tangan webhook HMAC-SHA256.
  - Implementasikan `InforArsipVerificationController` pada `routes/api.php` agar Infor-Arsip dapat melakukan verifikasi silang backend sebelum menyematkan QR code.
- **Status:** **FIXED & PREPARED** (Konfigurasi, Service, Controller API, dan Route API selesai dibuat dan lolos pengujian).

---

### TEMUAN 06 — [MEDIUM]: Dokumen Mahasiswa Disimpan pada Disk Public Symlink
- **Lokasi:** `app/Http/Controllers/Mahasiswa/DokumenController.php`
- **Bukti Teknis:** Pengunggahan dokumen pendaftaran, proposal, transkrip, dan surat rekomendasi diarahkan ke disk `public` (`storage/app/public/dokumen/...`).
- **Dampak:** Jika nama file mudah ditebak atau terindeks, berkas sensitif mahasiswa berpotensi diakses tanpa login melalui direct URL `storage/dokumen/...`.
- **Rekomendasi:** Seluruh dokumen resmi masa depan dan arsip final surat Kaprodi wajib disimpan pada disk privat (`local`), diakses hanya via *controller-authenticated streaming response* atau tanda tangan token verifikasi.
- **Status:** **PREPARED** (Surat persetujuan Infor-Arsip menggunakan private storage; panduan proteksi dokumen mahasiswa didokumentasikan).

---

### TEMUAN 07 — [LOW]: DDL Migrasi Lama Menggunakan Sintaks Khusus MySQL (ALTER TABLE MODIFY)
- **Lokasi:** `database/migrations/2026_06_01_000001_update_dokumens_enum.php` dan sejenisnya.
- **Bukti Teknis:** Migrasi menggunakan perintah mentah `DB::statement("ALTER TABLE ... MODIFY ...")`.
- **Dampak:** Tidak kompatibel dengan driver SQLite in-memory yang lazim digunakan untuk PHPUnit automated test suite.
- **Rekomendasi:** Test suite Feature & Security dikonfigurasi menggunakan Schema builder mandiri di memori tanpa memodifikasi skema migrasi produksi MySQL (mematuhi batasan bahwa MBKM tetap di MySQL dan non-destruktif).
- **Status:** **RESOLVED IN TEST SUITE** (Test suite berjalan 100% hijau pada PHPUnit).

---

## 3. RINGKASAN MATRIKS STATUS PERBAIKAN

| No | Komponen / Area | Tingkat Risiko | Status Sebelum | Status Sesudah |
|---|---|---|---|---|
| 1 | Debug Route `/run-migration-temp-direct` | **CRITICAL** | Terbuka Publik | **TERHAPUS (404 Not Found)** |
| 2 | Rate Limiting Login (`throttle:5,1`) | **HIGH** | Tidak Ada | **AKTIF (429 Too Many Requests)** |
| 3 | Filesystem Local Serve Configuration | **HIGH** | `serve => true` | **DIAMANKAN (`serve => false`)** |
| 4 | Entitas & Hak Akses Kaprodi | **HIGH** | Tidak Ada | **TERSEDIA & TERSTRUKTUR** |
| 5 | Pemisahan Status Surat dari Pengajuan | **HIGH** | Tercampur di Magang | **MODEL SURAT TERPISAH** |
| 6 | Integrasi API Infor-Arsip | **HIGH** | Belum Siap | **KONTRAK & SERVICE SELESAI** |
| 7 | Verifikasi Hash SHA-256 PDF Awal | **HIGH** | Belum Ada | **TERSEDIA PADA MODEL & API** |
| 8 | Webhook & Idempotency Key Handling | **HIGH** | Belum Ada | **TERUJI (UUID & HMAC-SHA256)** |

---

*Laporan audit awal ini menjadi dasar implementasi perbaikan pada berkas `02_CHANGELOG_PERBAIKAN.md`.*
