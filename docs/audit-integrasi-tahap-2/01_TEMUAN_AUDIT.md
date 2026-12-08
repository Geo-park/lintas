# LAPORAN TEMUAN AUDIT TAHAP 2: KOMPATIBILITAS MBKM–INFOR-ARSIP

**Proyek:** Sistem Informasi MBKM Fakultas  
**Lokasi Direktori:** `C:\Users\subag\Documents\mbkm\mbkm_fakultas`  
**Tanggal Audit:** 22 November 2026  
**Auditor:** Senior Laravel Architect, Security Engineer, Integration Engineer, QA Engineer  

---

## 1. PENDAHULUAN & METODOLOGI

Audit Tahap 2 dilakukan sebagai evaluasi mendalam terhadap hasil hardening Tahap 1. Pemeriksaan difokuskan pada **kompatibilitas riil antarsistem**, **kelengkapan alur kerja Kaprodi dari backend hingga antarmuka pengguna**, **integritas dokumen fisik PDF final**, serta **ketahanan keamanan protokol API & Webhook**.

Pemeriksaan kode sumber aktual membuktikan bahwa klaim kesiapan integrasi sebelumnya masih memiliki kekurangan substansial pada layer kontrol akses (ABAC), penanganan unduhan fisik, dan pencegahan serangan *replay*.

---

## 2. DAFTAR TEMUAN AUDIT TAHAP 2

### TEMUAN T2-01 — [CRITICAL]: Webhook Menandai Status 'Terbit' Tanpa Menerima Berkas Fisik PDF Final
- **Lokasi:** `app/Http/Controllers/API/InforArsipVerificationController.php` (fungsi `webhookPublished`)
- **Severity:** **CRITICAL**
- **Bukti Teknis:**
  Pada implementasi awal, metode `webhookPublished` hanya menerima payload JSON (`qr_token`, `final_pdf_hash`) lalu langsung mengeksekusi:
  ```php
  $surat->update([
      'status' => 'terbit',
      'qr_token' => $request->qr_token,
      'final_pdf_hash' => $request->final_pdf_hash,
  ]);
  ```
  Sistem **tidak mengunduh ataupun menerima berkas fisik PDF final bertanda QR**. Kolom `$surat->final_pdf_path` tetap kosong.
- **Dampak:** Terjadi inkonsistensi fatal (*phantom issuance*): sistem mencatat surat telah berstatus "terbit", namun saat mahasiswa hendak mengunduh surat, berkas fisik tidak ada di server.
- **Rekomendasi:** Wajibkan penerimaan berkas fisik melalui multipart/base64 atau unduh langsung via service token, hitung hash SHA-256 berkas fisik di disk privat, dan **TOLAK** transisi ke status `terbit` jika berkas fisik belum terverifikasi secara lokal.
- **Status:** **FIXED** (Telah diimplementasikan pada `webhookPublished` dan metode `fetchAndStoreFinalPdf`).

---

### TEMUAN T2-02 — [HIGH]: Ketiadaan Controller, Route, dan UI Workflow Kaprodi
- **Lokasi:** `routes/web.php`, direktori `app/Http/Controllers/Kaprodi`, `resources/views/layouts/sidebar.blade.php`
- **Severity:** **HIGH**
- **Bukti Teknis:**
  1. Tahap 1 menambahkan kolom Kaprodi pada tabel `prodis` dan model `User`, namun **tidak ada controller** untuk Kaprodi.
  2. Rute `/kaprodi/*` belum terdaftar di `routes/web.php`.
  3. Pada redirect `/dashboard`, peran `kaprodi` jatuh ke `default => redirect('/')`.
  4. Pada `sidebar.blade.php`, tidak ada menu untuk peran `kaprodi`, sehingga menu kosong ketika dosen berganti peran (*mode switch*) ke Kaprodi.
- **Dampak:** Pejabat Kaprodi tidak memiliki sarana untuk memeriksa permohonan, menandatangani draf surat, atau menolak permohonan secara mandiri di antarmuka sistem.
- **Rekomendasi:** Bangun `Kaprodi\SuratPersetujuanController`, rute `/kaprodi/*`, view antrean persetujuan (mengikuti Design System Oat Milk & Warm White), dan integrasikan ke navbar/sidebar.
- **Status:** **FIXED** (Controller, rute, view dashboard/index/show, dan template PDF awal selesai dibuat).

---

### TEMUAN T2-03 — [HIGH]: Ketiadaan Otorisasi Lintas Program Studi (ABAC) pada Surat
- **Lokasi:** Logika persetujuan surat akademik.
- **Severity:** **HIGH**
- **Bukti Teknis:**
  Belum ada aturan otorisasi berbasis atribut (ABAC) yang memastikan bahwa hanya Kaprodi dari program studi yang bersangkutan yang dapat menyetujui surat mahasiswa. Tanpa batasan ini, Kaprodi Teknik Informatika dapat menyetujui surat mahasiswa Sistem Informasi atau Teknik Elektro.
- **Dampak:** Pelanggaran batas kewenangan akademik (*privilege escalation* antarfakultas/prodi).
- **Rekomendasi:** Terapkan verifikasi ketat: `(int) $surat->prodi_id === (int) $prodi->id`. Jika tidak cocok, sistem wajib melempar respon HTTP 403 Forbidden dan mencatat audit log keamanan.
- **Status:** **FIXED** (Telah diuji dan lolos pada Feature Test `test_02_kaprodi_prodi_a_mencoba_menyetujui_surat_prodi_b`).

---

### TEMUAN T2-04 — [HIGH]: Ketiadaan Controller Unduhan Surat Resmi Mahasiswa & Kerentanan IDOR
- **Lokasi:** `routes/web.php`, `app/Http/Controllers/Mahasiswa`
- **Severity:** **HIGH**
- **Bukti Teknis:**
  Tidak ada endpoint aman bagi mahasiswa untuk mengunduh berkas fisik surat resmi (`SuratPersetujuan`). Controller lama `DokumenController` hanya melayani berkas lampiran yang diunggah mahasiswa (`Dokumen`), bukan surat dinas bertanda tangan QR.
- **Dampak:** Mahasiswa tidak dapat mengakses surat resmi yang sudah terbit, atau berpotensi terjadi kerentanan IDOR (Insecure Direct Object Reference) jika route unduhan dibuat tanpa verifikasi kepemilikan NIM/User ID.
- **Rekomendasi:** Buat `Mahasiswa\SuratResmiController` dengan pengecekan:
  1. Mahasiswa hanya dapat mengunduh surat miliknya (`$surat->mahasiswa_id === $authMahasiswa->id`).
  2. Surat wajib berstatus `terbit`.
  3. Berkas fisik wajib tersimpan di private storage (`local`).
- **Status:** **FIXED** (Telah diuji dan lolos pada Feature Test `test_13` dan `test_14`).

---

### TEMUAN T2-05 — [MEDIUM]: Domain Tiruan Hardcoded `arsip.unri.ac.id` pada Konfigurasi
- **Lokasi:** `config/infor_arsip.php`, `tests/Feature/SecurityAndIntegrationTest.php`
- **Severity:** **MEDIUM**
- **Bukti Teknis:** Konfigurasi default menyertakan URL contoh fiktif.
- **Dampak:** Potensi kebocoran request ke domain yang tidak dikuasai jika environment tidak diatur dengan cermat.
- **Rekomendasi:** Hapus domain fiktif. Gunakan `env('INFOR_ARSIP_BASE_URL', '')` murni tanpa fallback domain buatan. Wajibkan protokol HTTPS pada lingkungan `production`.
- **Status:** **FIXED** (Konfigurasi dan service client dibersihkan, validasi HTTPS diaktifkan di production).

---

### TEMUAN T2-06 — [MEDIUM]: Ketiadaan Timestamp Tolerance & Replay Protection pada Webhook
- **Lokasi:** `app/Http/Controllers/API/InforArsipVerificationController.php` (fungsi `authorizeWebhookRequest`)
- **Severity:** **MEDIUM**
- **Bukti Teknis:** Webhook hanya memeriksa HMAC signature tanpa memeriksa waktu pembuatan request (*timestamp*) dan tanpa mencatat *replay key*.
- **Dampak:** Penyerang yang menyadap lalu lintas jaringan dapat mengirimkan ulang payload webhook yang sama (*replay attack*) untuk memicu eksekusi status berulang.
- **Rekomendasi:**
  1. Wajibkan header `X-Infor-Arsip-Timestamp` dengan toleransi maksimal 300 detik (5 menit).
  2. Simpan signature pada cache memory (`Cache::put`) selama 10 menit; tolak request dengan signature yang sama dengan HTTP 409 Conflict.
- **Status:** **FIXED** (Telah diimplementasikan dan lolos Feature Test `test_08_webhook_dikirim_ulang`).

---

### TEMUAN T2-07 — [MEDIUM]: Ketiadaan Mekanisme Pencabutan Kredensial (Token Revocation)
- **Lokasi:** `app/Http/Controllers/API/InforArsipVerificationController.php` (fungsi `authorizeServiceRequest`)
- **Severity:** **MEDIUM**
- **Bukti Teknis:** Sistem tidak memiliki daftar hitam (*revocation list*) untuk token service yang terindikasi bocor sebelum rotasi konfigurasi menyeluruh dilakukan.
- **Dampak:** Token yang bocor tetap dapat digunakan hingga aplikasi di-restart/redeploy.
- **Rekomendasi:** Tambahkan pengecekan terhadap daftar `config('infor_arsip.revoked_tokens')` dan segera blokir akses dengan HTTP 401 jika token yang dicabut digunakan.
- **Status:** **FIXED** (Telah diimplementasikan dan lolos Feature Test `test_15_kredensial_api_dicabut`).

---

## 3. MATRIKS EVALUASI SEVERITY & PERBAIKAN

| ID Temuan | Komponen Terdampak | Severity | Dampak Integritas | Status Akhir |
|---|---|---|---|---|
| T2-01 | Webhook & Final Storage | **CRITICAL** | Berkas fisik tidak tersimpan saat terbit | **FIXED** |
| T2-02 | Kaprodi Workflow & UI | **HIGH** | Alur persetujuan Kaprodi tidak dapat diakses | **FIXED** |
| T2-03 | ABAC Cross-Prodi Security | **HIGH** | Potensi eskalasi wewenang antar program studi | **FIXED** |
| T2-04 | Mahasiswa Download & IDOR | **HIGH** | Dokumen sensitif berpotensi bocor ke user lain | **FIXED** |
| T2-05 | Konfigurasi API & HTTPS | **MEDIUM** | Hardcoded domain tiruan & unencrypted HTTP | **FIXED** |
| T2-06 | Webhook Replay & Timestamp | **MEDIUM** | Replay attacks pada callback dokumen | **FIXED** |
| T2-07 | Token Revocation Check | **MEDIUM** | Token bocor tidak dapat dibekukan seketika | **FIXED** |
