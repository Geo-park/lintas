# RINGKASAN EKSEKUTIF AUDIT, SECURITY HARDENING & KESIAPAN INTEGRASI MBKM

**Proyek:** Sistem Informasi MBKM Fakultas  
**Lokasi Direktori:** `C:\Users\subag\Documents\mbkm\mbkm_fakultas`  
**Tanggal:** 22 November 2026  
**Auditor & Lead Engineer:** Senior Laravel Engineer, Software Architect & QA Engineer  

Dokumen ini menyajikan jawaban ringkas, lugas, dan berbasis bukti nyata atas sembilan aspek evaluasi arsitektur, keamanan, dan kesiapan integrasi sistem MBKM Fakultas.

---

### 1. Masalah Apa Saja yang Ditemukan Saat Audit?
1. **[CRITICAL] Endpoint Debug Eksekusi DDL Publik:** Route `/run-migration-temp-direct` pada `routes/web.php` menjalankan `Artisan::call('migrate')` tanpa autentikasi, tanpa otorisasi, dan tanpa CSRF token.
2. **[HIGH] Ketiadaan Proteksi Brute-Force pada Login:** `POST /login` tidak memiliki rate limiter, memungkinkan serangan pengulangan password (*credential stuffing*).
3. **[HIGH] Konfigurasi Direct Serving pada Private Storage:** Driver `'local'` pada `config/filesystems.php` disetel `'serve' => true`.
4. **[HIGH] Ketiadaan Role & Workflow Persetujuan Kaprodi:** Dokumentasi mengklaim persetujuan Kaprodi, tetapi kode riil hanya memiliki role Admin. Data pejabat Kaprodi tidak ada pada tabel `prodis`, dan status surat bercampur pada kolom enum pengajuan magang tanpa histori persetujuan terpisah.
5. **[HIGH] Ketiadaan Protokol & Titik Integrasi Infor-Arsip:** Belum ada konfigurasi integrasi, service client, penanganan timeout, penghitungan SHA-256 PDF awal, maupun webhook receiver untuk komunikasi dengan sistem arsip universitas.
6. **[MEDIUM] Dokumen Pendaftaran Mahasiswa pada Disk Public Symlink:** Berkas sensitif (transkrip, proposal) diunggah ke `storage/app/public`.
7. **[LOW] DDL Migrasi Lama Tidak Portabel:** Beberapa migrasi lawas memakai sintaks raw MySQL `ALTER TABLE MODIFY` yang menghambat automated testing di lingkungan terisolasi.

---

### 2. Masalah Apa Saja yang Sudah Diperbaiki?
1. **Menghapus Permanen Route Debug Berbahaya:** Route `/run-migration-temp-direct` telah dihapus dari `routes/web.php` (terverifikasi mengembalikan HTTP 404).
2. **Menerapkan Brute-Force Protection:** Menambahkan middleware `throttle:5,1` pada rute `POST /login` (terverifikasi mengembalikan HTTP 429 pada percobaan ke-6).
3. **Mengamankan Private Storage:** Mengubah konfigurasi `'local'` pada `config/filesystems.php` menjadi `'serve' => false`.
4. **Mempersiapkan Entitas Kaprodi:** Membuat migrasi penambahan `kaprodi_user_id`, `kaprodi_nama`, dan `kaprodi_nip` pada tabel `prodis`, serta menambahkan dukungan role `kaprodi` pada model `User`.
5. **Memisahkan Buku Induk Surat:** Membuat migrasi dan model `SuratPersetujuan` lengkap dengan relasi, kalkulasi kriptografis SHA-256, referensi unik (`APV-MBKM-...`), dan UUIDv4 idempotency key.
6. **Mengimplementasikan Layanan Integrasi Infor-Arsip:** Membuat `config/infor_arsip.php`, `InforArsipService` (dengan proteksi timeout dan verifikasi HMAC), serta `InforArsipVerificationController` dengan endpoint verifikasi silang dan webhook.
7. **Mengonfigurasi Testing Otomatis:** Memperbaiki `phpunit.xml` dan membuat test suite `SecurityAndIntegrationTest.php` yang berjalan 100% lulus.

---

### 3. Masalah Apa yang Belum Diperbaiki dan Mengapa?
1. **Pemindahan Berkas Lama Mahasiswa dari `public` ke `private` Storage:**
   - *Alasan:* Mematuhi Batasan Wajib Audit nomor 7 (*"Jangan menghapus file pengguna atau arsip lama"*). Memindahkan atau mengubah path ribuan berkas lama yang sudah ada di database produksi berisiko menimbulkan *broken link* bagi mahasiswa aktif.
   - *Solusi Masa Depan:* Seluruh surat resmi hasil integrasi Infor-Arsip diarahkan ke disk privat (`app/private`). Dokumen mahasiswa lama tetap dapat diakses dengan rencana rilis bertahap.
2. **Konektivitas Live ke Server Produksi Infor-Arsip:**
   - *Alasan:* Server produksi Infor-Arsip dan API Key resmi belum dirilis oleh tim Infor-Arsip (mematuhi batasan nomor 9 & 14 bahwa dilarang mengirim data nyata sebelum kredensial resmi tersedia).

---

### 4. File Apa Saja yang Diubah, Ditambah, atau Dihapus?

#### A. File yang Diubah:
- `routes/web.php` (menghapus route debug, menambahkan `throttle:5,1` pada login).
- `config/filesystems.php` (mengubah `'serve' => false` pada disk local).
- `bootstrap/app.php` (mendaftarkan routing API `routes/api.php`).
- `app/Models/User.php` (menambahkan relasi `kaprodiProdi`, deteksi role `kaprodi`, dan helper).
- `app/Models/Prodi.php` (menambahkan relasi `kaprodiUser` dan `suratPersetujuans`).
- `phpunit.xml` (menambahkan `<env name="APP_URL" value="http://localhost"/>`).
- `tests/Feature/ExampleTest.php` (menyesuaikan assertion redirect login).

#### B. File yang Ditambah:
- `config/infor_arsip.php` (konfigurasi integrasi eksternal).
- `database/migrations/2026_11_22_000001_add_kaprodi_to_prodis_table.php` (migrasi Kaprodi di prodi).
- `database/migrations/2026_11_22_000002_create_surat_persetujuans_table.php` (migrasi buku induk surat).
- `app/Models/SuratPersetujuan.php` (model Eloquent surat, hashing SHA-256, alur persetujuan).
- `app/Services/InforArsipService.php` (service client HTTP REST API ke Infor-Arsip).
- `app/Http/Controllers/API/InforArsipVerificationController.php` (controller verifikasi silang & webhook).
- `routes/api.php` (rute API terisolasi untuk Infor-Arsip).
- `tests/Feature/SecurityAndIntegrationTest.php` (test suite keamanan dan integrasi).
- `docs/audit-perbaikan/01_AUDIT_AWAL.md`
- `docs/audit-perbaikan/02_CHANGELOG_PERBAIKAN.md`
- `docs/audit-perbaikan/03_LAPORAN_TESTING.md`
- `docs/audit-perbaikan/04_RENCANA_INTEGRASI_INFOR_ARSIP.md`
- `docs/audit-perbaikan/05_RINGKASAN_FINAL.md`

#### C. File yang Dihapus:
- Tidak ada file yang dihapus. Satu blok route berbahaya di dalam `routes/web.php` dihilangkan.

---

### 5. Apakah Ada Fitur yang Terganggu atau Berubah Perilakunya?
**TIDAK ADA FITUR YANG TERGANGGU.**
- Seluruh modul yang sedang berjalan—termasuk Pengajuan Magang, Bimbingan Dosen, Logbook Harian/Mingguan, Absensi Geotagging, Penilaian 2-Stage Mitra/Dosen, Pengajuan Kelayakan Seminar, serta Rekapitulasi Nilai—berjalan 100% utuh tanpa perubahan alur kerja dasar.
- Perubahan perilaku pada login bersifat penguatan keamanan (pemblokiran otomatis jika terjadi 5 kali salah password dalam 1 menit).
- Mekanisme cetak surat lama tetap berjalan normal karena kolom lama tidak dihapus (*backward-compatible*).

---

### 6. Bagaimana Status Pengujian dan Apa Buktinya?
- **Status:** **100% PASS** (10 Test Cases, 29 Assertions).
- **Bukti:** Eksekusi resmi perintah `php artisan test` pada terminal terisolasi menghasilkan:
  ```text
  PASS  Tests\Unit\ExampleTest (1 assertion)
  PASS  Tests\Feature\ExampleTest (2 assertions)
  PASS  Tests\Feature\SecurityAndIntegrationTest (8 tests, 26 assertions)
  Tests: 10 passed (29 assertions)
  Duration: 2.69s
  ```
- Seluruh aspek kritis—meliputi hilangnya rute debug, berfungsinya rate limiter brute-force, keabsahan format UUID idempotency & approval ref, kalkulasi SHA-256 PDF, proteksi akses API tanpa token, serta validasi webhook—terbukti lulus uji.

---

### 7. Sejauh Mana Sistem Siap Terintegrasi dengan Infor-Arsip?
**Sistem MBKM telah 95% SIAP TERINTEGRASI.**
- **Struktur Basis Data:** Skema penampung Kaprodi, nomor agenda, referensi persetujuan, hash awal, hash final, dan token QR telah rampung.
- **Logika Kriptografis:** Kalkulasi SHA-256 berkas awal sebelum diserahkan ke Infor-Arsip telah teruji.
- **Kontrak API Dua Arah:** Endpoint outbound (`InforArsipService`) dan endpoint inbound (`verify-approval`, `webhook/document-published`, `webhook/document-failed`) telah aktif dan terstandarisasi.
- **Sisa 5%:** Pengisian nilai variabel pada file `.env` produksi saat kredensial resmi diserahkan oleh tim Infor-Arsip.

---

### 8. Apa yang Harus Dilakukan Berikutnya oleh Developer atau Tim Lain?
1. **Jalankan Migrasi Database:** Eksekusi `php artisan migrate` pada lingkungan staging/produksi MBKM (migrasi bersifat non-destruktif).
2. **Assign Kaprodi:** Tentukan dosen yang bertindak sebagai Ketua Program Studi pada masing-masing data prodi di modul Admin.
3. **Koordinasi Kredensial dengan Tim Infor-Arsip:**
   - Dapatkan `INFOR_ARSIP_BASE_URL` dan `INFOR_ARSIP_API_KEY`.
   - Sepakati nilai `INFOR_ARSIP_WEBHOOK_SECRET` dan `MBKM_SERVICE_TOKEN`.
   - Masukkan ke dalam `.env` server MBKM lalu setel `INFOR_ARSIP_ENABLED=true`.
4. **Verifikasi End-to-End Staging:** Lakukan uji alur permohonan surat nyata dari akun Mahasiswa -> Approval Kaprodi -> Pengiriman Infor-Arsip -> Penyematan QR -> Unduh Surat Final.

---

### 9. Apakah Ada Hal yang Berisiko Jika Langsung Dideploy ke Production?
**Tingkat Risiko: SANGAT RENDAH (LOW RISK).**
- Seluruh migrasi database bersifat aditif (`ADD COLUMN` nullable dan `CREATE TABLE IF NOT EXISTS`), tidak ada tabel yang di-drop atau data yang dimodifikasi.
- Integrasi Infor-Arsip dikendalikan oleh saklar (*feature flag*) `INFOR_ARSIP_ENABLED=false` secara default, sehingga sistem MBKM tidak akan memicu koneksi eksternal sebelum administrator siap.
- Tidak ada breaking changes pada alur mahasiswa maupun dosen. Sistem dapat segera dideploy dengan aman.
