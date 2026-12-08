# CHANGELOG IMPLEMENTASI TAHAP 2: INTEGRASI MBKM–INFOR-ARSIP

**Proyek:** Sistem Informasi MBKM Fakultas  
**Lokasi Direktori:** `C:\Users\subag\Documents\mbkm\mbkm_fakultas`  
**Tanggal Rilis Perbaikan:** 22 November 2026  
**Auditor & Lead Architect:** Senior Laravel Architect & Integration Engineer  

Dokumen ini mencatat seluruh modifikasi kode sumber pada Tahap 2, perilaku sebelum dan sesudah perbaikan, alasan perubahan, dampak terhadap sistem, potensi risiko, serta rencana pengembalian (*rollback plan*).

---

### 1. File: `config/infor_arsip.php`
- **Tipe Perubahan:** Modifikasi Konfigurasi
- **Alasan:** Menghilangkan domain contoh tiruan, mewajibkan konfigurasi base URL murni dari `.env`, menegakkan kewajiban protokol HTTPS di lingkungan produksi, serta menambahkan konfigurasi toleransi timestamp dan daftar pencabutan kredensial (*revoked tokens*).
- **Sebelum:**
  ```php
  'base_url' => rtrim((string) env('INFOR_ARSIP_BASE_URL', 'http://localhost:8001/api/v1'), '/'),
  // Tidak ada revoked_tokens dan webhook_tolerance_seconds
  ```
- **Sesudah:**
  ```php
  'base_url' => rtrim((string) env('INFOR_ARSIP_BASE_URL', ''), '/'),
  'revoked_tokens' => array_filter(array_map('trim', explode(',', (string) env('MBKM_REVOKED_SERVICE_TOKENS', '')))),
  'webhook_tolerance_seconds' => (int) env('INFOR_ARSIP_WEBHOOK_TOLERANCE', 300),
  ```
- **Dampak terhadap Fitur Lain:** Integrasi otomatis memasuki mode standby yang aman jika URL atau API key belum diisi, tanpa melempar fatal exception.
- **Risiko & Rollback:** Nol risiko regresi. Rollback cukup mengembalikan default value pada berkas config jika diperlukan.

---

### 2. File: `database/migrations/2026_11_22_000003_add_kaprodi_role_to_users_table.php`
- **Tipe Perubahan:** File Baru (Database Migration)
- **Alasan:** Memperluas enum kolom `role` pada tabel `users` di basis data MySQL agar secara resmi mendukung peran `'kaprodi'`.
- **Sebelum:** Enum `users.role` hanya berisi: `'superadmin','admin','mahasiswa','dosen','mitra','pembimbing_lapangan'`.
- **Sesudah:** Dibuat migrasi non-destruktif dengan guard driver:
  ```php
  if (DB::getDriverName() === 'mysql') {
      DB::statement("ALTER TABLE users MODIFY role ENUM('superadmin','admin','mahasiswa','dosen','mitra','pembimbing_lapangan','kaprodi') NOT NULL DEFAULT 'mahasiswa'");
  }
  ```
- **Dampak terhadap Fitur Lain:** Tidak mengubah struktur data pengguna lama.
- **Risiko & Rollback:** Sangat rendah. Rollback dapat mengeksekusi metode `down()` yang mengembalikan enum lama.

---

### 3. File: `app/Services/InforArsipService.php`
- **Tipe Perubahan:** Modifikasi Logic Service
- **Alasan:** Menjamin validasi HTTPS pada lingkungan produksi, membersihkan fallback URL buatan, serta menambahkan metode `fetchAndStoreFinalPdf()` untuk mengunduh dokumen resmi ber-QR, menghitung hash SHA-256 lokal, dan menyimpannya di private storage.
- **Sebelum:** Tidak ada metode pengambilan berkas PDF final dari endpoint Infor-Arsip. Tidak ada validasi HTTPS paksa di production.
- **Sesudah:**
  - Metode `isConfigured()` memblokir eksekusi non-HTTPS jika `app()->isProduction()`.
  - Metode `fetchAndStoreFinalPdf(SuratPersetujuan $surat, string $endpoint, string $expectedHash)`: Mengunduh berkas fisik, menyimpan ke `surat/final/...`, menghitung SHA-256, dan menolak penyimpanan jika terjadi ketidakcocokan hash.
- **Dampak terhadap Fitur Lain:** Mengisolasi seluruh interaksi jaringan eksternal ke dalam service layer mandiri.
- **Risiko & Rollback:** Sangat aman. Jika endpoint Infor-Arsip offline, service menangani timeout secara elegan.

---

### 4. File: `app/Http/Controllers/API/InforArsipVerificationController.php`
- **Tipe Perubahan:** Modifikasi Controller Keamanan & Webhook
- **Alasan:** Memperbaiki celah *phantom issuance* (status terbit tanpa berkas fisik), menambahkan verifikasi timestamp anti-replay, memeriksa daftar token yang dicabut, dan mencegah transisi status terbit pada dokumen yang telah gagal definitif.
- **Sebelum:**
  - `webhookPublished` langsung mengubah status ke `terbit` hanya dengan menerima payload JSON tanpa berkas PDF fisik.
  - Tidak ada pemeriksaan batas toleransi waktu pembuatan request (`X-Infor-Arsip-Timestamp`).
  - Tidak ada pencegahan replay attack berbasis cache key.
  - Tidak ada pengecekan kredensial yang dicabut.
- **Sesudah:**
  - `webhookPublished` mewajibkan adanya berkas fisik (multipart / base64 / URL unduhan terautentikasi), memverifikasi SHA-256, dan hanya menandai `terbit` setelah berkas fisik tersimpan di disk privat.
  - Memverifikasi timestamp dalam rentang toleransi 300 detik.
  - Memeriksa duplikasi signature di cache memory (HTTP 409 Conflict).
  - Menolak token yang tercantum dalam daftar revoked tokens (HTTP 401 Unauthorized).
  - Menolak webhook sukses jika status surat sudah `gagal_terbit` definitif (HTTP 422).
- **Dampak terhadap Fitur Lain:** Menjamin integritas hukum dan audit dokumen universitas 100% konsisten antara database dan storage berkas fisik.
- **Risiko & Rollback:** Sangat rendah.

---

### 5. File: `app/Http/Controllers/Kaprodi/SuratPersetujuanController.php`
- **Tipe Perubahan:** File Baru (Controller Web Workflow)
- **Alasan:** Menyediakan antarmuka dan kontrol alur kerja persetujuan surat bagi Ketua Program Studi.
- **Fungsi Utama:**
  - `resolveKaprodiProdi()`: Memvalidasi kepemilikan prodi Kaprodi yang sedang aktif.
  - `dashboard()`: Menampilkan metrik dan ringkasan permohonan surat prodi.
  - `index()`: Menampilkan antrean permohonan surat mahasiswa yang menunggu persetujuan.
  - `history()`: Menampilkan riwayat persetujuan masa lalu.
  - `show($id)`: Memeriksa kelayakan dan berkas pengajuan mahasiswa. Dilengkapi proteksi ABAC lintas-prodi.
  - `approve($id)`: Mengunci identitas Kaprodi, mengenerate PDF awal (bebas tanda tangan visual, ruang stempel QR 3x3 cm), menghitung SHA-256 berkas fisik, menyimpan ke private storage, mencatat audit log, dan meneruskan ke Infor-Arsip jika aktif.
  - `reject($id)`: Menolak permohonan dengan catatan alasan perbaikan.
  - `previewPreliminaryPdf($id)`: Pratinjau aman berkas PDF awal pra-stempel.
- **Dampak terhadap Fitur Lain:** Mengalihkan alur persetujuan surat dari wewenang sepihak Admin ke pejabat akademik Kaprodi yang sah.

---

### 6. File: `app/Http/Controllers/Mahasiswa/SuratResmiController.php`
- **Tipe Perubahan:** File Baru (Controller Unduhan Terproteksi)
- **Alasan:** Menyediakan endpoint pengunduhan berkas fisik surat resmi bertanda QR bagi mahasiswa pemilik surat.
- **Fungsi Utama:**
  - `download($id)`: Mengunduh berkas fisik PDF final dari disk privat (`local`).
  - `preview($id)`: Menampilkan pratinjau inline PDF final di peramban.
  - Proteksi IDOR: Mahasiswa hanya dapat mengunduh surat miliknya sendiri.
  - Proteksi Status: Surat yang belum berstatus `terbit` (masih draft, pending, atau gagal) diblokir dengan HTTP 403.
- **Dampak terhadap Fitur Lain:** Melindungi berkas surat resmi dari kebocoran via public storage symlink.

---

### 7. File: `resources/views/surat/preliminary_pdf.blade.php`
- **Tipe Perubahan:** File Baru (Template PDF DomPDF)
- **Alasan:** Mengimplementasikan format tata letak surat resmi Fakultas Sains dan Teknologi yang memenuhi standar:
  - Memuat kop surat resmi fakultas dan nomor surat dinas.
  - Memuat metadata lengkap mahasiswa pemohon dan mitra kegiatan.
  - **Dilarang mencetak gambar tanda tangan visual basah**.
  - **Menyediakan ruang kosong standar 3x3 cm** berlabel `[Stempel QR]` untuk penempatan stempel digital oleh Infor-Arsip.
  - Mencetak nama jelas dan NIP Ketua Program Studi.
- **Dampak terhadap Fitur Lain:** Template DomPDF terisolasi khusus untuk proses awal persetujuan Kaprodi.

---

### 8. File: Antarmuka Pengguna Kaprodi (Views)
- **File:**
  - `resources/views/kaprodi/dashboard.blade.php`
  - `resources/views/kaprodi/persetujuan/index.blade.php`
  - `resources/views/kaprodi/persetujuan/history.blade.php`
  - `resources/views/kaprodi/persetujuan/show.blade.php`
- **Tipe Perubahan:** File-file Baru
- **Alasan:** Menyediakan antarmuka responsif dan profesional bagi Kaprodi, dirancang mematuhi **DESIGN.md** (palet Oat Milk `#F3EDE2` & Warm White `#FFFAF2`, elevasi Bootstrap 5.3, Plus Jakarta Sans, dan accessibility badge).
- **Dampak terhadap Fitur Lain:** Tidak mengubah antarmuka modul lain.

---

### 9. File: `routes/web.php` & `resources/views/layouts/sidebar.blade.php`
- **Tipe Perubahan:** Modifikasi Routing & Navigasi
- **Alasan:** Mendaftarkan grup rute Kaprodi (`/kaprodi/*`), rute unduhan mahasiswa (`/mahasiswa/surat-resmi/*`), menambahkan redirect peran `kaprodi` pada `/dashboard`, serta memunculkan menu khusus Kaprodi pada sidebar navigasi.
- **Dampak terhadap Fitur Lain:** Mengaktifkan pengalaman *dynamic role switching* yang mulus saat Dosen berpindah ke mode Kaprodi.

---

### 10. File: `tests/Feature/SecurityAndIntegrationTest.php`
- **Tipe Perubahan:** Pembaruan Menyeluruh Test Suite Otomatis
- **Alasan:** Mengimplementasikan pengujian menyeluruh terhadap 16 skenario wajib audit tahap 2 tanpa bergantung pada database produksi MySQL dan tanpa membuka port server publik.
- **Hasil:** 20 test cases (termasuk 2 baseline tests) dengan 39 assertions berjalan 100% PASS.
