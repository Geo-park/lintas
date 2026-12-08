# LAPORAN AKHIR AUDIT TAHAP 2: KESIAPAN INTEGRASI MBKM–INFOR-ARSIP

**Proyek:** Sistem Informasi MBKM Fakultas  
**Lokasi Direktori:** `C:\Users\subag\Documents\mbkm\mbkm_fakultas`  
**Tanggal:** 22 November 2026  
**Auditor & Tim Arsitek:** Senior Laravel Architect, Security Engineer, Integration Engineer, QA Engineer  

---

## 1. RINGKASAN EKSEKUTIF AUDIT TAHAP 2

Audit Tahap 2 menuntaskan seluruh disparitas dan celah integrasi yang belum terselesaikan pada fase hardening awal. Pemeriksaan berfokus pada pembuktian kode sumber aktual (*code-level verification*) dan pengujian otomatis tanpa membuka port server, tanpa merusak basis data MySQL produksi, dan tanpa mengganggu alur akademik eksisting (Logbook, Absensi Geotagging, Penilaian 2-Stage, dan Kelayakan Seminar).

### Tingkat Kesiapan Sistem:
Berdasarkan bukti empiris dan pengujian 20 test cases otomatis (39 assertions, 100% PASS):
- **Kesiapan Struktural & Arsitektur:** **100% LENGKAP**.
- **Kesiapan Uji Lingkungan Staging:** **SIAP DIUJI (STAGING-READY)**.
- **Kesiapan Produksi:** Memerlukan penyelesaian tahap uji koneksi end-to-end dengan server Infor-Arsip nyata di lingkungan staging kampus sebelum rilis live.

---

## 2. REKAPITULASI PERBAIKAN SELESAI

### A. Alur Kerja & Otorisasi Kaprodi (Selesai 100%)
1. **Model & Database:** Menambahkan dukungan role `kaprodi` pada enum `users.role` MySQL dan relasi pada model `User` dan `Prodi`.
2. **Controller & Routing:** Mengimplementasikan `Kaprodi\SuratPersetujuanController` dengan endpoint dashboard, antrean permohonan, riwayat, detail, persetujuan, penolakan, dan pratinjau draf.
3. **Antarmuka Pengguna (UI):** Menyediakan 4 tampilan antarmuka responsif bagi Kaprodi dengan standar **DESIGN.md** (Oat Milk `#F3EDE2` & Warm White `#FFFAF2`).
4. **Proteksi ABAC Lintas-Prodi:** Mengunci hak persetujuan sehingga Kaprodi Program Studi A ditolak secara tegas (HTTP 403) jika mencoba menyetujui surat mahasiswa Program Studi B.
5. **PDF Awal & Hashing Kriptografis:** Dokumen PDF awal yang diterbitkan Kaprodi memuat teks nama dan NIP pejabat, **bebas dari gambar tanda tangan visual basah**, dan menyediakan ruang kosong berukuran 3x3 cm untuk stempel QR digital Infor-Arsip. Berkas fisik disimpan di disk privat dan dihitung hash SHA-256-nya.

### B. Keamanan API & Webhook (Selesai 100%)
1. **Pembersihan Konfigurasi:** Menghapus seluruh domain fiktif. Base URL Infor-Arsip murni berasal dari environment (`INFOR_ARSIP_BASE_URL`), dan mewajibkan protokol HTTPS pada lingkungan produksi.
2. **Pencegahan Replay Attack:** Menerapkan verifikasi timestamp request dengan toleransi maksimal 300 detik (5 menit) dan penyimpanan signature unik pada cache memory selama 10 menit (HTTP 409 jika replayed).
3. **Pencabutan Kredensial Seketika:** Mendukung konfigurasi `revoked_tokens` yang langsung memblokir akses token yang bocor dengan HTTP 401 dan mencatat log insiden keamanan.
4. **Validasi Transisi Status Dokumen:** Menolak webhook terbit untuk dokumen yang telah berstatus `gagal_terbit` definitif, mencegah dokumen cacat diaktifkan kembali.

### C. Pengambilan & Verifikasi PDF Final (Selesai 100%)
1. **Penghapusan Celah *Phantom Issuance*:** Menghilangkan kelemahan di mana status surat sebelumnya dapat berubah menjadi `terbit` hanya dengan menerima payload JSON tanpa berkas fisik.
2. **Mandatori Berkas Fisik:** Status surat hanya dapat menjadi `terbit` apabila berkas fisik PDF final diterima (via multipart/base64) atau berhasil diunduh dari Infor-Arsip (`fetchAndStoreFinalPdf`).
3. **Verifikasi Hash Berkas Fisik:** Menghitung ulang hash SHA-256 berkas yang diterima di disk privat; jika tidak cocok dengan `final_pdf_hash`, berkas segera dihapus dan surat ditandai `gagal_terbit`.
4. **Endpoint Unduhan Mahasiswa:** Mengimplementasikan `Mahasiswa\SuratResmiController` yang melayani unduhan dan pratinjau dokumen dari private storage dengan proteksi kepemilikan anti-IDOR.

---

## 3. MASALAH TERSISA & DEPENDENSI SISTEM LAIN

1. **Penyediaan Server & Domain Resmi Infor-Arsip:**
   MBKM siap mengirim dan menerima panggilan API, namun server Infor-Arsip universitas belum menyediakan URL resmi staging/produksi. Integrasi saat ini berjalan dalam mode *standby safe*.
2. **Pertukaran Kredensial Produksi:**
   Diperlukan pengisian 4 variabel rahasia pada file `.env` MBKM saat tim Infor-Arsip siap:
   - `INFOR_ARSIP_ENABLED=true`
   - `INFOR_ARSIP_BASE_URL=https://<domain-resmi-infor-arsip>/api/v1`
   - `INFOR_ARSIP_API_KEY=<kunci-api-dari-infor-arsip>`
   - `INFOR_ARSIP_WEBHOOK_SECRET=<secret-hmac-bersama>`
   - `MBKM_INFOR_ARSIP_SERVICE_TOKEN=<token-mbkm-untuk-infor-arsip>`
3. **Penetapan Akun Kaprodi Eksisting:**
   Data program studi yang ada di tabel `prodis` saat ini perlu diasosiasikan dengan akun dosen yang menjabat sebagai Kaprodi melalui modul Manajemen Data Master di Admin.

---

## 4. BUKTI PENGUJIAN OTOMATIS (TEST SUITE VERIFICATION)

Seluruh 16 skenario integrasi yang diwajibkan telah diuji secara komprehensif pada lingkungan terisolasi:

```text
   PASS  Tests\Unit\ExampleTest (1 assertion)
   PASS  Tests\Feature\ExampleTest (2 assertions)
   PASS  Tests\Feature\SecurityAndIntegrationTest (18 tests, 36 assertions)
   -------------------------------------------------------------------------
   Total Tests: 20 Passed, 0 Failed, 39 Assertions (Duration: 5.29s)
```

Semua skenario kritis—termasuk penolakan akses Kaprodi palsu, blokir persetujuan lintas-prodi, pencegahan tampering berkas awal, deteksi replay webhook, penolakan penerbitan tanpa berkas fisik, dan pencegahan unduhan IDOR—terbukti lulus uji dengan hasil actual yang akurat.

---

## 5. DAFTAR RISIKO SEBELUM PRODUCTION (RISK MATRIX)

| Risiko | Tingkat | Dampak | Mitigasi yang Telah Diterapkan |
|---|---|---|---|
| **Latensi Jaringan Transmisi PDF** | Rendah | Request timeout jika berkas > 10MB | Telah diterapkan HTTP retry 2x, timeout 15 detik, dan status rekonsiliasi non-destruktif |
| **Kebocoran Service Token** | Sedang | Akses ilegal ke endpoint verifikasi | Diterapkan mekanisme `revoked_tokens` untuk pencabutan seketika tanpa perlu deploy ulang |
| **Manipulasi URL Unduhan Mahasiswa** | Rendah | Upaya melihat surat mahasiswa lain | Diterapkan otorisasi ABAC kepemilikan NIM pada `SuratResmiController` (HTTP 403 jika IDOR) |
| **Kegagalan Server Infor-Arsip** | Rendah | Surat tertahan di status antrean | Mode *standby* aktif otomatis; draf PDF awal tetap aman tersimpan di MBKM |

---

## 6. KESIMPULAN AKHIR

Sistem Informasi MBKM Fakultas Sains dan Teknologi telah memenuhi seluruh standar arsitektur terdistribusi, kontrol akses berbasis peran (RBAC & ABAC), kepatuhan kriptografis dokumen, dan kesiapan integrasi dengan aplikasi Infor-Arsip. 

Sistem dinyatakan **STAGING-READY** dan dapat segera dihubungkan ke server uji Infor-Arsip tanpa risiko terhadap integritas data akademik yang sedang berjalan.
