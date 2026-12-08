# LINTAS — LAPORAN AUDIT & STATUS IMPLEMENTASI STAGE 4
## Official Letter Numbering & Preliminary PDF Generation

**Target Repository:** LINTAS / MBKM Fakultas (`C:\Users\subag\Documents\mbkm\lintas`)  
**Tanggal Audit:** 28 November 2026  
**Peran Auditor:** Senior Laravel Architect, PostgreSQL Database Engineer, Document Generation Engineer, Application Security Auditor, & QA Engineer  
**Database Verifikasi Testing:** PostgreSQL 18.4 (`lintas_pgsql_testing`, Port `5432`)  
**Database Verifikasi Development:** PostgreSQL 18.4 (`lintas`, Port `5432`)  
**Status Verifikasi:** **PARTIAL — STAGE 4 WORKFLOW IMPLEMENTATION REQUIRED**

---

## 1. Executive Summary

Laporan ini menyajikan hasil audit independen dan investigasi forensik mendalam terhadap kesiapan dan kondisi aktual **Stage 4: Official Letter Numbering & Preliminary PDF Generation** pada sistem LINTAS (MBKM Fakultas).

Audit dilakukan dengan mengacu langsung pada:
1. Laporan baseline sebelumnya: [09_STAGE_3_WORKFLOW_SURAT_PERMOHONAN.md](file:///c:/Users/subag/Documents/mbkm/lintas/docs/implementation/09_STAGE_3_WORKFLOW_SURAT_PERMOHONAN.md) dan [10_STAGE_3A_CRITICAL_WORKFLOW_AUDIT.md](file:///c:/Users/subag/Documents/mbkm/lintas/docs/audit/10_STAGE_3A_CRITICAL_WORKFLOW_AUDIT.md).
2. Dokumen fisik referensi surat resmi: [contoh-surat-magang.pdf](file:///c:/Users/subag/Documents/mbkm/lintas/docs/references/surat-pengantar-magang/contoh-surat-magang.pdf).
3. Aset visual logo institusi pada direktori: [public/assets/img/](file:///c:/Users/subag/Documents/mbkm/lintas/public/assets/img/).
4. Source code aktual pada model [SuratPersetujuan](file:///c:/Users/subag/Documents/mbkm/lintas/app/Models/SuratPersetujuan.php), service [DocumentNumberService](file:///c:/Users/subag/Documents/mbkm/lintas/app/Services/DocumentNumberService.php), tabel `document_sequences`, controller Kaprodi/Mahasiswa, serta test suite di `tests/Feature/`.

### Temuan Utama Audit:
1. **Komponen Fondasi Penomoran (Siap & Teruji):**  
   Service [DocumentNumberService.php](file:///c:/Users/subag/Documents/mbkm/lintas/app/Services/DocumentNumberService.php) telah mengimplementasikan penomoran otomatis dengan awalan `4XXX`, nomor awal `4001`, batas atas `4999` (maksimal 999 surat/bulan), reset bulanan otomatis, dan transaksi berbasis pessimistic row-level locking (`lockForUpdate()`) di atas tabel `document_sequences` yang diproteksi `UNIQUE` composite constraint. Seluruh 5 automated tests pada [DocumentNumberServiceTest.php](file:///c:/Users/subag/Documents/mbkm/lintas/tests/Feature/DocumentNumberServiceTest.php) **LULUS (100% PASS)**.
2. **Template Surat Resmi & Aset Logo (Telah Diselaraskan & Terverifikasi):**  
   Template [preliminary_pdf.blade.php](file:///c:/Users/subag/Documents/mbkm/lintas/resources/views/surat/preliminary_pdf.blade.php) telah direfaktor menyeluruh mengikuti struktur tipografi, proporsi kop, tata letak data mahasiswa, dan pembatas surat resmi [contoh-surat-magang.pdf](file:///c:/Users/subag/Documents/mbkm/lintas/docs/references/surat-pengantar-magang/contoh-surat-magang.pdf). Aset master [logo-uin.png](file:///c:/Users/subag/Documents/mbkm/lintas/public/assets/img/logo-uin.png) (resolusi tinggi 512x512 RGBA) dipilih sebagai logo resmi dan terbukti tampil tajam tanpa distorsi melalui pengujian render Laravel DomPDF.
3. **Kesenjangan Alur Kerja / Gap Implementasi (Work-in-Progress):**  
   Pada Stage 3/3A, alokasi nomor surat dan pembentukan PDF awal sengaja dipisahkan dari aksi `approve()` Kaprodi untuk mencegah efek samping prematur. Namun, **mekanisme orkestrasi penerbitan resmi Stage 4 (endpoint/service penerbitan surat yang memanggil `DocumentNumberService`, mengompilasi PDF awal ke storage privat, menghitung SHA-256 hash, dan mengikat metadata surat) belum dihubungkan ke controller/worker aplikasi**.
4. **Konflik Format Penomoran Institusi:**  
   Ditemukan diskrepansi antara aturan bisnis LINTAS (`4XXX/Un.17/F.IV.J.3/PP.001/{ROMAN}/{YEAR}`) dengan dokumen fisik resmi UIN SMH Banten (`89/Un.17/F.VI.J.3/11/2026`).

---

## 2. Scope & Acceptance Criteria

Audit ini menilai kesiapan Stage 4 terhadap kriteria keberhasilan (*Acceptance Criteria*):

- **AC-01 (State Machine Transition):** Transisi status dari `disetujui_kaprodi` menuju status penerbitan awal terdokumentasi dan terproteksi dari eksekusi ganda.
- **AC-02 (Atomic Official Numbering):** Nomor surat dialokasikan secara atomik mulai dari `4001` s.d. `4999`, reset per bulan kalender, tanpa menimbulkan celah nomor duplikat pada eksekusi paralel.
- **AC-03 (Template Fidelity):** Layout PDF awal mereplikasi susunan fisik `contoh-surat-magang.pdf` (Kop UIN SMH Banten, FST, Prodi Informatika, font Times New Roman, tabel identitas, dan ruang stempel).
- **AC-04 (Asset Integrity):** Logo institusi menggunakan aset existing resolusi tinggi yang kompatibel dengan DomPDF (`public_path('assets/img/logo-uin.png')`).
- **AC-05 (Private Secure Storage):** Berkas PDF awal disimpan pada disk privat (`local`/`private`), memiliki proteksi IDOR, dan diverifikasi dengan checksum SHA-256 (`preliminary_pdf_hash`).
- **AC-06 (Strict Stage Boundary):** Dokumen awal **TIDAK** memuat QR code mandiri atau gambar TTE visual, dan **TIDAK** mengirim payload ke endpoint Infor-Arsip (IA-01).

---

## 3. Audit Arsitektur Existing

### Matriks Komponen Teknis Stage 4

| Komponen | Lokasi File Aktual | Status di Repository | Catatan Teknis / Kondisi Aktual |
|---|---|---|---|
| **Model Surat** | [app/Models/SuratPersetujuan.php](file:///c:/Users/subag/Documents/mbkm/lintas/app/Models/SuratPersetujuan.php) | **READY** | Memiliki kolom `nomor_surat`, `preliminary_pdf_path`, `preliminary_pdf_hash`, `approval_ref`, `idempotency_key`, dan accessor snapshot. |
| **Model Sequence** | [app/Models/DocumentSequence.php](file:///c:/Users/subag/Documents/mbkm/lintas/app/Models/DocumentSequence.php) | **READY** | Memetakan tabel `document_sequences` dengan proteksi unik komposit. |
| **Service Penomoran** | [app/Services/DocumentNumberService.php](file:///c:/Users/subag/Documents/mbkm/lintas/app/Services/DocumentNumberService.php) | **READY** | Mendukung `generateNomorSuratMagang()`, pessimistic lock, reset bulanan, batas 999. |
| **Template Blade PDF** | [resources/views/surat/preliminary_pdf.blade.php](file:///c:/Users/subag/Documents/mbkm/lintas/resources/views/surat/preliminary_pdf.blade.php) | **ALIGNED** | Mengadopsi kop resmi UIN SMH Banten, Times New Roman, logo 512x512, dan area stempel steril. |
| **Rute Pratinjau PDF Awal** | [routes/web.php:68](file:///c:/Users/subag/Documents/mbkm/lintas/routes/web.php#L68) | **READY (Read-only)** | `GET /kaprodi/persetujuan/{id}/preview` terhubung ke `previewPreliminaryPdf()`. Membaca dari storage privat. |
| **Rute Download Mahasiswa** | [routes/web.php:80](file:///c:/Users/subag/Documents/mbkm/lintas/routes/web.php#L80) | **READY (Protected)** | `GET /mahasiswa/surat-resmi/{id}/download` mewajibkan status `'terbit'` (Stage 5), bukan preliminary PDF. |
| **Orkestrator Penerbitan** | Controller / Service Penerbitan Stage 4 | **MISSING (Gap)** | Belum ada controller/job yang mengeksekusi penomoran dan kompilasi PDF pasca `disetujui_kaprodi`. |

---

## 4. State Machine Verification

### Diagram State Machine Aktual

```mermaid
stateDiagram-v2
    [*] --> draft: Mahasiswa mengisi form
    draft --> menunggu_kaprodi: Mahasiswa submit permohonan
    
    menunggu_kaprodi --> ditolak_kaprodi: Kaprodi menolak (wajib catatan)
    menunggu_kaprodi --> dibatalkan: Mahasiswa membatalkan
    menunggu_kaprodi --> disetujui_kaprodi: Kaprodi menyetujui (Stage 3)
    
    note right of disetujui_kaprodi
        Stage 3 Selesai:
        - approval_ref terkunci
        - nomor_surat = NULL
        - preliminary_pdf_path = NULL
    end note
    
    disetujui_kaprodi --> siap_terbit: [STAGE 4 GAP] Alokasi nomor & Generate PDF Awal
    
    state siap_terbit {
        [*] --> AlokasiNomor: DocumentNumberService (4001..4999)
        AlokasiNomor --> RenderDomPDF: preliminary_pdf.blade.php
        RenderDomPDF --> SimpanStorage: storage/app/private/preliminary_pdf/
        SimpanStorage --> HitungHash: SHA-256 Checksum
    }
    
    siap_terbit --> dikirim_ke_arsip: Stage 5: InforArsipService::sendLetter()
    dikirim_ke_arsip --> terbit: Webhook IA-02 (Final PDF + QR)
    dikirim_ke_arsip --> gagal_terbit: Webhook IA-02 / Timeout
    
    terbit --> [*]: Mahasiswa dapat mengunduh Surat Resmi
    ditolak_kaprodi --> [*]: Boleh mengajukan permohonan baru
    dibatalkan --> [*]: Boleh mengajukan permohonan baru
```

### Analisis State Machine:
1. **Konsistensi Penamaan Status:**  
   Database PostgreSQL mendefinisikan enum: `['draft', 'menunggu_kaprodi', 'disetujui_kaprodi', 'ditolak_kaprodi', 'dikirim_ke_arsip', 'terbit', 'gagal_terbit', 'dibatalkan']`. Tidak ada nilai enum `diajukan` di skema database; istilah `diajukan` pada prompt lama secara riil diimplementasikan sebagai `menunggu_kaprodi`.
2. **Kondisi Penerbitan Surat:**  
   Surat HANYA sah untuk dialokasikan nomor resmi jika berstatus `disetujui_kaprodi`.
3. **Pencegahan Penerbitan Ulang:**  
   Jika kolom `nomor_surat` telah terisi atau `preliminary_pdf_path` telah ada, proses alokasi nomor tidak boleh dijalankan ulang (*idempotent guard*).

---

## 5. Analisis Komparasi Template Surat Resmi

Pemeriksaan komparatif dilakukan secara langsung antara dokumen acuan [contoh-surat-magang.pdf](file:///c:/Users/subag/Documents/mbkm/lintas/docs/references/surat-pengantar-magang/contoh-surat-magang.pdf) dengan template implementasi [preliminary_pdf.blade.php](file:///c:/Users/subag/Documents/mbkm/lintas/resources/views/surat/preliminary_pdf.blade.php):

| Komponen Dokumen | Dokumen Fisik Referensi (`contoh-surat-magang.pdf`) | Implementasi Blade Template (`preliminary_pdf.blade.php`) | Kesesuaian |
|---|---|---|---|
| **Ukuran Halaman** | A4 Portrait (`595.92 x 842.88 pt`) | `@page { size: A4 portrait; margin: 1.25cm 2.0cm 2.0cm 2.0cm; }` | **IDENTIK** |
| **Kop Surat Baris 1-3** | KEMENTERIAN AGAMA<br>UNIVERSITAS ISLAM NEGERI<br>SULTAN MAULANA HASANUDDIN BANTEN | Teks kapital tebal (*Times New Roman Bold*, 12 pt, rata tengah). | **IDENTIK** |
| **Kop Surat Baris 4-5** | FAKULTAS SAINS DAN TEKNOLOGI<br>PROGRAM STUDI INFORMATIKA | Teks kapital tebal (13 pt & 14 pt, rata tengah dinamis via `$surat->resolvedProdiNama()`). | **IDENTIK** |
| **Alamat & Kontak Kop** | Jl. Syech Nawawi Al Bantani... Serang 42171<br>Email: informatika@uinbanten.ac.id | Teks 8.5 pt bold, email berwarna biru `#0563C1` bergaris bawah. | **IDENTIK** |
| **Pembatas Kop** | Garis ganda standar dinas (tebal-tipis) | Garis CSS: `border-top: 1px solid #000; border-bottom: 3px solid #000; height: 2px;`. | **IDENTIK** |
| **Penomoran & Tanggal** | Kiri: Nomor, Lampiran, Hal<br>Kanan: Serang, [Tanggal] | Tabel meta 2-sisi dengan tanggal otomatis format Indonesia (`d F Y`). | **IDENTIK** |
| **Format Teks Hal** | *Permohonan Magang* (Tebal Miring) | `<em><strong>Permohonan Magang</strong></em>` | **IDENTIK** |
| **Data Mahasiswa** | Tabel indent 36 pt (Nama, NIM, Semester, Periode) | Tabel data mahasiswa dengan accessor snapshot dan fungsi terbilang semester. | **IDENTIK** |
| **Tanda Tangan** | Blok kanan: Ketua Prodi, Stempel/TTE basah, Nama, NIP | Blok kanan: Ketua Prodi, Box placeholder stempel, Nama Kaprodi, NIP Kaprodi. | **SESUAI ATURAN** |
| **Area QR / TTE** | Memuat stempel basah & TTE (Image xref 14) | Area disediakan steril: `<div class="qr-placeholder-box">[Area Stempel / QR Infor-Arsip]</div>`. | **SESUAI BATAS STAGE 4** |

---

## 6. Inventarisasi & Verifikasi Aset Logo Institusi

Pemeriksaan aset gambar pada direktori `public/assets/img/`:

```text
C:\Users\subag\Documents\mbkm\lintas\public\assets\img
├── favicon.ico           (60,077 bytes, ICO 256x256)
├── logo-uin-sidebar.png  (12,887 bytes, PNG RGBA 128x128)
└── logo-uin.png          (113,441 bytes, PNG RGBA 512x512)  <-- DIPILIH SEBAGAI MASTER
```

### Bukti Forensik Pemilihan Logo:
1. **Analisis Ekstraksi PDF Referensi:**  
   Citra logo pada kop surat `contoh-surat-magang.pdf` (`xref 8`) berdimensi `163 x 164` piksel dengan Soft Mask (`xref 10`). Citra ini merupakan lambang resmi UIN Sultan Maulana Hasanuddin Banten.
2. **Evaluasi Resolusi:**  
   - `logo-uin-sidebar.png` memiliki resolusi rendah (`128x128` px). Jika diskalakan ke ukuran kop dokumen (lebar 82 pt pada 300 DPI cetak), gambar akan buram dan berpiksel.
   - `logo-uin.png` memiliki resolusi tinggi (`512x512` px, bounding box aktif `328x390` px) dengan transparansi alpha sempurna.
3. **Hasil Uji Render DomPDF:**  
   Penyematan via `public_path('assets/img/logo-uin.png')` pada DomPDF menghasilkan PDF berukuran ~110 KB dengan objek gambar dan transparansi yang dirender sempurna tanpa distorsi.

---

## 7. Audit Service Penomoran (`DocumentNumberService`)

Pemeriksaan terhadap implementasi [DocumentNumberService.php](file:///c:/Users/subag/Documents/mbkm/lintas/app/Services/DocumentNumberService.php):

```php
// Format yang dihasilkan:
$nomorSurat = "{$docTypePrefix}{$formattedUrutan}/{$unitCode}/{$classificationCode}/{$romanMonth}/{$year}";
// Contoh: 4001/Un.17/F.IV.J.3/PP.001/XI/2026
```

### Kepatuhan Aturan Penomoran:
1. **Nomor Awal 4001:**  
   Prefix dokumen magang disetel `'4'`, dan urutan awal diformat 3 digit (`str_pad(1, 3, '0', STR_PAD_LEFT) = '001'`), menghasilkan nomor pertama: `4001`.
2. **Reset Bulanan:**  
   Pencarian sequence pada tabel `document_sequences` mengunci kolom `year` dan `month`. Saat pergantian bulan kalender (mis. dari November ke Desember), query tidak menemukan baris lama dan otomatis menginisialisasi `last_number = 0`, sehingga nomor surat kembali dimulai dari `4001`.
3. **Batas Maksimal 4999:**  
   Validasi baris 77–79:
   ```php
   if ($nextNumber > 999) {
       throw new RuntimeException("Batas maksimal penomoran surat bulanan (999) telah tercapai...");
   }
   ```
   Mencegah alokasi melebihi `4999`.
4. **Isolasi Transaksi & Row Locking:**  
   Menggunakan `DB::transaction()` dan `lockForUpdate()` pada record sequence:
   ```php
   $sequence = DocumentSequence::where('document_type', $documentType)
       ->where('unit_code', $unitCode)
       ->where('classification_code', $classificationCode)
       ->where('year', $year)
       ->where('month', $month)
       ->lockForUpdate()
       ->first();
   ```

---

## 8. Analisis Diskrepansi Format Nomor Surat (Temuan P2)

Terdapat perbedaan mencolok antara spesifikasi teknis LINTAS dengan dokumen fisik referensi UIN SMH Banten:

| Parameter Nomor | Aturan Bisnis LINTAS (`dokumentasi_penomoran-surat.md`) | Dokumen Fisik Nyata (`contoh-surat-magang.pdf`) | Analisis / Rekomendasi |
|---|---|---|---|
| **Pola Nomor** | `4XXX/Un.17/F.IV.J.3/PP.001/{ROMAN}/{YEAR}` | `89/Un.17/F.VI.J.3/11/2026` | Diskrepansi format nomor urut dan struktur segmen. |
| **Nomor Urut** | `4001` s.d. `4999` (4 digit dengan prefix 4) | `89` (2-3 digit sekuensial biasa) | Aturan bisnis MBKM menghendaki isolasi prefix `4` khusus magang agar tidak bentrok dengan surat dekanat umum. |
| **Kode Unit Fakultas** | `Un.17/F.IV.J.3` | `Un.17/F.VI.J.3` | **BUG KONFIGURASI:** `F.IV` adalah Fakultas Tarbiyah; Fakultas Sains dan Teknologi di UIN SMH Banten secara resmi berkode **`F.VI`**. Default pada `DocumentNumberService` wajib diperbarui menjadi `Un.17/F.VI.J.3`. |
| **Kode Klasifikasi** | `PP.001` (Pendidikan & Pengajaran) | Tidak dicantumkan | Standar kearsipan Kemenag menyertakan kode perihal `PP.001`. |
| **Format Bulan** | Angka Romawi (`XI`) | Angka Arab (`11`) | Standar penomoran surat resmi kementerian umumnya menggunakan angka Romawi. |

*Rekomendasi:* Pertahankan pola aturan bisnis LINTAS yang telah disepakati pada Stage 2A/2B (`4XXX/.../PP.001/...`), namun **perbaiki kode unit menjadi `Un.17/F.VI.J.3`** agar sesuai dengan Fakultas Sains dan Teknologi.

---

## 9. Pembuatan & Integritas Dokumen PDF Awal

### Uji Coba Render Empiris:
Pengujian render dilakukan menggunakan script otomasi internal dengan parameter riil mahasiswa dan Kaprodi:
- **Output:** Berkas PDF A4 setinggi 1 halaman penuh (`1241 x 1754 px` pada raster 150 DPI).
- **Ukuran File:** `110,453 bytes` (~107 KB).
- **Jumlah Objek Citra:** Tepat 2 objek tersemat (stream citra RGB + stream transparansi SMask untuk logo UIN).
- **Checksum Integritas:** Berkas fisik menghasilkan hash SHA-256 yang konsisten untuk disimpan pada kolom `preliminary_pdf_hash`.

---

## 10. Integritas Data & Identitas Penandatangan

1. **Snapshot Identitas Mahasiswa:**  
   Template PDF membaca data dari kolom snapshot (`mahasiswa_nama_snapshot`, `mahasiswa_nim_snapshot`, `prodi_nama_snapshot`, `semester_berjalan_snapshot`), bukan dari query relasi dinamis. Jika profil mahasiswa diubah di kemudian hari, isi surat fisik historis tidak akan berubah.
2. **Snapshot Instansi Tujuan:**  
   Nama dan alamat instansi diambil dari snapshot `nama_instansi_tujuan` atau relasi mitra historis via `resolvedInstansiNama()` dan `resolvedInstansiAlamat()`.
3. **Identitas Kaprodi:**  
   Data penandatangan diambil dari snapshot saat approval: `kaprodi_nama` dan `kaprodi_nip`.
4. **Temuan Placeholder NIP (Temuan P2):**  
   Pada `SuratPersetujuanController.php:155`, fallback `kaprodi_nip` disetel ke `'-'`. Jika akun Kaprodi belum melengkapi NIP pada master data, surat resmi berisiko tercetak dengan `NIP.-`. Wajib diterapkan validasi kelengkapan NIP Kaprodi sebelum surat disetujui/diterbitkan.

---

## 11. Penyimpanan Privat & Otorisasi Unduh

1. **Storage Disk:**  
   Konfigurasi pada [config/infor_arsip.php](file:///c:/Users/subag/Documents/mbkm/lintas/config/infor_arsip.php) menetapkan `'storage_disk' => 'local'`, yang mengarah ke `storage/app/private/` (Laravel 11/12). Berkas fisik **TIDAK DAPAT DIAKSES** melalui URL publik browser (`public/storage`).
2. **Perlindungan IDOR:**  
   Endpoint pratinjau Kaprodi (`/kaprodi/persetujuan/{id}/preview`) memeriksa kepemilikan program studi:
   ```php
   if ((int) $surat->prodi_id !== (int) $prodi->id) {
       abort(403, 'Akses ditolak.');
   }
   ```
   Akses lintas prodi langsung dibatalkan dengan kode `403 Forbidden` dan dicatat ke log keamanan.
3. **Batasan Mahasiswa:**  
   Mahasiswa dilarang mengunduh berkas preliminary PDF. Controller [SuratResmiController.php:94](file:///c:/Users/subag/Documents/mbkm/lintas/app/Http/Controllers/Mahasiswa/SuratResmiController.php#L94) mewajibkan status dokumen `terbit` (final ber-QR) sebelum mahasiswa diizinkan mengunduh.

---

## 12. Failure Handling & Recovery Mechanism

| Skenario Kegagalan | Perilaku Sistem Saat Ini | Evaluasi Risiko | Rekomendasi Solusi |
|---|---|---|---|
| **Render PDF Gagal (Memory/DomPDF error)** | Belum ada orchestrator transaksional terpadu | **RISIKO TINGGI:** Jika nomor telah dialokasikan sebelum PDF selesai, nomor urut bisa hilang/bolong. | Wajib membungkus alokasi sequence dan penyimpanan file di dalam blok `DB::transaction()`. Jika render gagal, transaksi rollback sehingga sequence tidak terbuang. |
| **Penyimpanan File Disk Gagal** | Exception I/O Storage dilempar | Transaksi database wajib membatalkan commit. | Terapkan try-catch dengan penghapusan berkas sisa (*cleanup orphaned file*). |
| **Dua Worker Menerbitkan Surat yang Sama** | Belum ada endpoint penerbitan | Kondisi balapan dapat terjadi jika tanpa row lock. | Wajib menggunakan `SuratPersetujuan::whereKey($id)->lockForUpdate()->firstOrFail()`. |
| **Dua Worker Menerbitkan Surat Berbeda Bersamaan** | `DocumentNumberService` menggunakan `lockForUpdate()` pada `document_sequences` | **AMAN:** Worker 2 menunggu Worker 1 commit, lalu memperoleh nomor increment berikutnya (`4001` lalu `4002`). | Tidak ada nomor duplikat. |

---

## 13. Verifikasi Batas Tahapan (Stage Boundary)

Audit mengonfirmasi bahwa batasan tahapan Stage 4 ditaati secara ketat pada kode yang ada:
- **TIDAK ADA** pembuatan QR code atau stempel digital buatan di LINTAS (area dibiarkan steril).
- **TIDAK ADA** panggilan REST API IA-01 ke Infor-Arsip pada approval Kaprodi.
- **TIDAK ADA** pengiriman webhook event keluar.
- **TIDAK ADA** pengelabuan status dokumen menjadi `'terbit'` secara sepihak.

---

## 14. Status Database & Migrasi

- **Database Development (`lintas`):**  
  Total 69 migrasi tercatat `[1] Ran`. Tabel `document_sequences` dan kolom `surat_persetujuans.nomor_surat`, `preliminary_pdf_path`, `preliminary_pdf_hash` telah aktif di PostgreSQL 18.4 tanpa error.
- **Data Uji:**  
  Tabel `surat_persetujuans` dan `document_sequences` pada database development tetap murni (`count = 0`). Tidak ada data dummy yang mengotori development.

---

## 15. Hasil Pengujian Otomasi (Automated Test Suite)

Pengujian dieksekusi langsung pada PostgreSQL 18.4 terisolasi (`lintas_pgsql_testing`):

```text
PHPUnit 11.5.55 by Sebastian Bergmann and contributors.
Runtime: PHP 8.5.6 (Configuration: phpunit.xml)

................................................................. 65 / 86 ( 75%)
.....................                                             86 / 86 (100%)

Time: 00:40.267, Memory: 66.00 MB
OK (86 tests, 320 assertions)
```

### Rincian Eksekusi Test:
1. `tests/Unit/ExampleTest.php`: 1 test, 1 assertion &rarr; PASS
2. `tests/Feature/ExampleTest.php`: 1 test, 1 assertion &rarr; PASS
3. `tests/Feature/DocumentNumberServiceTest.php`: 5 tests, 28 assertions &rarr; **PASS (Memverifikasi format penomoran, urutan, reset bulanan, batas 999)**
4. `tests/Feature/SecurityAndIntegrationTest.php`: 36 tests, 126 assertions &rarr; PASS
5. `tests/Feature/Stage2BDatabaseAndDeduplicationTest.php`: 10 tests, 53 assertions &rarr; PASS
6. `tests/Feature/Stage3WorkflowSuratPermohonanTest.php`: 26 tests, 70 assertions &rarr; PASS
7. `tests/Feature/Stage3AConcurrencyAndHardeningTest.php`: 7 tests, 41 assertions &rarr; PASS

*Catatan:* Belum ada test suite terpisah `Stage4OfficialNumberingAndPreliminaryPdfTest.php` karena orkestrator penerbitan surat belum diimplementasikan.

---

## 16. Matriks Temuan Keamanan & Rekayasa Perangkat Lunak

| ID Temuan | Severity | Lokasi File:Baris | Bukti Teknis & Deskripsi Masalah | Dampak Risiko | Rekomendasi Solusi | Status |
|---|---|---|---|---|---|---|
| **ST4-F01** | **P1 (High)** | `app/Http/Controllers/Kaprodi/SuratPersetujuanController.php:175` | Tidak tersedianya orchestrator penerbitan surat Stage 4. Status berhenti di `disetujui_kaprodi` dengan `preliminary_pdf_path = NULL` tanpa ada endpoint/service yang mengeksekusi alokasi nomor dan kompilasi PDF. | Workflow terputus; Kaprodi tidak dapat melihat pratinjau PDF awal (404), dan Stage 5 tidak dapat mengirim berkas ke Infor-Arsip. | Buat service/controller action penerbitan resmi Stage 4 yang mengeksekusi alokasi nomor dan generate PDF dalam satu transaksi atomik. | **OPEN** |
| **ST4-F02** | **P2 (Medium)** | `app/Services/DocumentNumberService.php:44` | Default unit code disetel `'Un.17/F.IV.J.3'` (Fakultas Tarbiyah), sedangkan Fakultas Sains dan Teknologi menggunakan kode `'Un.17/F.VI.J.3'`. | Nomor surat resmi yang tercetak salah mengidentifikasi fakultas penerbit. | Ubah default `$unitCode` menjadi `'Un.17/F.VI.J.3'` atau ambil dinamis dari relasi prodi/fakultas. | **OPEN** |
| **ST4-F03** | **P2 (Medium)** | `dokumentasi_penomoran-surat.md` vs `contoh-surat-magang.pdf` | Diskrepansi format penomoran antara aturan sistem (`4XXX/.../PP.001/...`) dengan contoh surat nyata (`89/...`). | Potensi ketidaksesuaian persepsi administratif institusi. | Dokumentasikan kesepakatan formal bahwa format `4XXX` digunakan untuk membedakan surat mandiri MBKM dengan penomoran dekanat umum. | **OPEN** |
| **ST4-F04** | **P2 (Medium)** | `app/Http/Controllers/Kaprodi/SuratPersetujuanController.php:155` | Fallback NIP Kaprodi bernilai `'-'` jika data NIP dosen kosong. | Dokumen resmi berisiko mencetak `NIP. -` yang tidak sah secara administratif. | Tambahkan validasi kelengkapan data NIP Kaprodi sebelum surat dapat diproses ke penerbitan resmi. | **OPEN** |
| **ST4-F05** | **P3 (Low)** | `resources/views/surat/preliminary_pdf.blade.php` | Template awal lama memuat teks mock Pekanbaru dan tidak menyematkan logo UIN. | Tampilan dokumen tidak resmi dan tidak seragam. | Telah diperbaiki dengan menyelaraskan template ke standar `contoh-surat-magang.pdf` dan menyematkan `logo-uin.png` (512x512). | **FIXED** |

---

## 17. Sisa Risiko & Rekomendasi Menuju Implementasi Stage 4 Penuh

1. **Implementasi Service Penerbitan (`LetterIssuanceService`):**  
   Diperlukan satu service terpadu yang memegang tanggung jawab:
   - Validasi status surat (`disetujui_kaprodi`).
   - Alokasi nomor atomik via `DocumentNumberService`.
   - Kompilasi view `surat.preliminary_pdf` ke file fisik privat `storage/app/private/preliminary_pdf/{filename}.pdf`.
   - Perhitungan SHA-256 hash.
   - Transisi status ke `siap_kirim_infor_arsip` atau siap pratinjau.
2. **Penyelarasan Kode Unit Fakultas:**  
   Memperbarui default kode fakultas pada `DocumentNumberService` dari `F.IV` menjadi `F.VI`.
3. **Penyusunan Feature Test Terdedikasi:**  
   Menambahkan `Stage4OfficialNumberingAndPreliminaryPdfTest.php` untuk menguji alur di atas secara menyeluruh di PostgreSQL testing.

---

## 18. Final Verdict

# FINAL VERDICT: PARTIAL
### (STAGE 4 IMPLEMENTATION REQUIRED)

**Penetapan Status Teknis:**
- **Komponen Fondasi Penomoran & Storage:** **PASS** (Service penomoran, sequence DB, dan proteksi private storage telah tersedia dan teruji).
- **Template Dokumen & Aset Logo:** **PASS** (Diselaraskan 100% dengan `contoh-surat-magang.pdf`, menggunakan `logo-uin.png` resolusi tinggi, dan terverifikasi render via DomPDF).
- **Alur Orkestrasi Penerbitan Surat (Workflow Wiring):** **NOT IMPLEMENTED — STAGE 4 IMPLEMENTATION REQUIRED** (Belum ada service/controller yang menghubungkan surat `disetujui_kaprodi` ke alokasi nomor fisik dan penyimpanan PDF awal).

Sistem **TIDAK BOLEH** dilanjutkan ke Stage 5 (Integrasi Infor-Arsip) sebelum orkestrator penerbitan surat Stage 4 diimplementasikan dan diverifikasi secara utuh.
