# LINTAS — LAPORAN IMPLEMENTASI & PENGUJIAN STAGE 4B
## Official Letter Issuance Orchestration, Preliminary PDF & PostgreSQL Testing

**Target Repository:** LINTAS / MBKM Fakultas (`C:\Users\subag\Documents\mbkm\lintas`)  
**Tanggal:** 28 November 2026  
**Peran:** Senior Laravel Architect, PostgreSQL Engineer, Application Security Engineer, dan QA Automation Engineer  
**Database Verifikasi Testing:** PostgreSQL 18.4 (`lintas_pgsql_testing`, Port `5432`)  
**Database Verifikasi Development:** PostgreSQL 18.4 (`lintas`, Port `5432`)  
**Status Akhir:** **PARTIAL (TECHNICAL IMPLEMENTATION COMPLETE & TESTED — ADMINISTRATIVE APPROVAL & ACTOR ROLE PENDING DEKANAT)**

---

## 1. Executive Summary

Stage 4B berhasil menuntaskan kesenjangan teknis (*technical gap*) yang diidentifikasi pada laporan audit Stage 4 ([11_STAGE_4_OFFICIAL_NUMBERING_PRELIMINARY_PDF.md](file:///c:/Users/subag/Documents/mbkm/lintas/docs/implementation/11_STAGE_4_OFFICIAL_NUMBERING_PRELIMINARY_PDF.md)). Seluruh orkestrasi penerbitan nomor surat resmi, kompilasi berkas fisik preliminary PDF, proteksi konkurensi PostgreSQL, dan mekanisme penanganan kegagalan (*failure recovery*) telah diimplementasikan secara terisolasi tanpa melanggar batasan tahapan maupun aturan bisnis yang disepakati.

### Hasil Utama Implementasi:
1. **Administrative Approval Gate:**  
   Mekanisme gerbang persetujuan administratif resmi diimplementasikan via [config/surat.php](file:///c:/Users/subag/Documents/mbkm/lintas/config/surat.php) (`issuance_gate_approved = false` secara default). Penerbitan nomor resmi diblokir secara mutlak pada level domain hingga izin administratif tertulis dari dekanat diterbitkan.
2. **Letter Issuance Service Terpadu:**  
   Dibangun [app/Services/LetterIssuanceService.php](file:///c:/Users/subag/Documents/mbkm/lintas/app/Services/LetterIssuanceService.php) yang mengorkestrasi validasi prasyarat (status `disetujui_kaprodi`, kelengkapan snapshot, identitas NIP Kaprodi non-dummy), row-level locking PostgreSQL (`SELECT FOR UPDATE`), alokasi nomor sekuensial, render DomPDF, penyimpanan privat, dan perhitungan checksum SHA-256.
3. **Pengerasan Konkurensi DocumentNumberService:**  
   Menutup potensi *race condition* inisialisasi awal bulan pada tabel `document_sequences` dengan menggabungkan PostgreSQL `INSERT ... ON CONFLICT DO NOTHING` + row lock eksklusif, menjamin transisi sekuensial `4001`, `4002`, dst., tanpa pernah memicu duplikasi atau deadlock.
4. **Perlindungan Integritas Database Terakhir (Migrasi Non-Destruktif):**  
   Menambahkan migrasi [2026_11_28_000005_add_unique_nomor_surat_to_surat_persetujuans_table.php](file:///c:/Users/subag/Documents/mbkm/lintas/database/migrations/2026_11_28_000005_add_unique_nomor_surat_to_surat_persetujuans_table.php) yang mendefinisikan partial unique index `uq_surat_persetujuans_nomor_surat` (`WHERE nomor_surat IS NOT NULL`) pada PostgreSQL.
5. **Pembersihan Template Preliminary PDF:**  
   Menghapus teks placeholder kasar `[Area Stempel / QR Infor-Arsip]` dari berkas produksi, menyisakan area kosong steril setinggi 55 pt yang siap diinjeksi QR resmi oleh Infor-Arsip pada Stage 5.
6. **Hasil Pengujian Penuh (116 Tests PASS):**  
   - Sebanyak **30 test baru** pada [tests/Feature/Stage4OfficialNumberingAndPreliminaryPdfTest.php](file:///c:/Users/subag/Documents/mbkm/lintas/tests/Feature/Stage4OfficialNumberingAndPreliminaryPdfTest.php) **LULUS 100% (74 assertions)** di PostgreSQL 18.4 nyata (termasuk 2 koneksi PDO mentah independen).
   - Seluruh regresi test suite: **116 tests, 394 assertions LULUS (100% PASS, 0 Failures)**.

---

## 2. Baseline & Scope

### Dokumen Acuan Baseline:
- `docs/implementation/09_STAGE_3_WORKFLOW_SURAT_PERMOHONAN.md`
- `docs/audit/10_STAGE_3A_CRITICAL_WORKFLOW_AUDIT.md`
- `docs/implementation/11_STAGE_4_OFFICIAL_NUMBERING_PRELIMINARY_PDF.md`
- `docs/references/surat-pengantar-magang/contoh-surat-magang.pdf`
- `public/assets/img/logo-uin.png`

### Batasan Tahapan yang Ditegakkan:
- **TIDAK ADA** pembuatan QR code atau stempel digital buatan di aplikasi LINTAS.
- **TIDAK ADA** panggilan API keluar ke Infor-Arsip (IA-01).
- **TIDAK ADA** pengubahan status surat menjadi `'terbit'` (status tetap `'disetujui_kaprodi'`).
- **TIDAK ADA** pembocoran preliminary PDF kepada mahasiswa sebagai surat final.
- **TIDAK ADA** pembuatan nomor surat dummy pada database development `lintas`.

---

## 3. Administrative Approval Gate

Sesuai arahan audit, pola nomor surat LINTAS (`4XXX/Un.17/F.VI.J.3/PP.001/{ROMAN}/{YEAR}`) merupakan rancangan teknis yang membutuhkan gerbang pengaman administratif (*approval gate*).

### Implementasi Teknis:
1. **File Konfigurasi:** [config/surat.php:16](file:///c:/Users/subag/Documents/mbkm/lintas/config/surat.php#L16)
   ```php
   'issuance_gate_approved' => (bool) env('OFFICIAL_LETTER_ISSUANCE_APPROVED', false),
   ```
2. **Validasi Service:** [app/Services/LetterIssuanceService.php:177-187](file:///c:/Users/subag/Documents/mbkm/lintas/app/Services/LetterIssuanceService.php#L177-L187)
   ```php
   public function verifyApprovalGate(): void
   {
       if (!config('surat.issuance_gate_approved', false)) {
           throw new AdministrativeApprovalGateException(
               'Penerbitan nomor surat resmi diblokir oleh Administrative Approval Gate. Dekanat/Fakultas belum mengaktifkan konfigurasi persetujuan administratif penomoran resmi.'
           );
       }
   }
   ```
3. **Perilaku Default:** Pada lingkungan development dan production, nilai default adalah `false`. Upaya eksekusi penerbitan tanpa approval gate aktif akan langsung melempar `AdministrativeApprovalGateException` (diverifikasi pada `test_09`).

---

## 4. Arsitektur & Daftar File yang Dibuat / Diubah

### File Baru:
1. [config/surat.php](file:///c:/Users/subag/Documents/mbkm/lintas/config/surat.php) — Konfigurasi gerbang administratif, kode unit resmi `Un.17/F.VI.J.3`, kode klasifikasi `PP.001`, dan direktori storage privat.
2. [app/Exceptions/LetterIssuanceException.php](file:///c:/Users/subag/Documents/mbkm/lintas/app/Exceptions/LetterIssuanceException.php) — Base exception domain untuk alur penerbitan surat.
3. [app/Exceptions/AdministrativeApprovalGateException.php](file:///c:/Users/subag/Documents/mbkm/lintas/app/Exceptions/AdministrativeApprovalGateException.php) — Exception spesifik pemblokiran approval gate.
4. [app/Services/LetterIssuanceService.php](file:///c:/Users/subag/Documents/mbkm/lintas/app/Services/LetterIssuanceService.php) — Service domain orkestrasi penerbitan resmi, kompilasi PDF, hash SHA-256, dan recovery failure.
5. [database/migrations/2026_11_28_000005_add_unique_nomor_surat_to_surat_persetujuans_table.php](file:///c:/Users/subag/Documents/mbkm/lintas/database/migrations/2026_11_28_000005_add_unique_nomor_surat_to_surat_persetujuans_table.php) — Migrasi PostgreSQL partial unique index `uq_surat_persetujuans_nomor_surat`.
6. [tests/Feature/Stage4OfficialNumberingAndPreliminaryPdfTest.php](file:///c:/Users/subag/Documents/mbkm/lintas/tests/Feature/Stage4OfficialNumberingAndPreliminaryPdfTest.php) — Test suite komprehensif 30 test case (Numbering, Issuance, Concurrency, Failure Recovery).

### File Diubah:
1. [app/Services/DocumentNumberService.php](file:///c:/Users/subag/Documents/mbkm/lintas/app/Services/DocumentNumberService.php) — Penambahan `insertOrIgnore` atomik untuk inisialisasi awal bulan dan bounded retry (`3`).
2. [resources/views/surat/preliminary_pdf.blade.php](file:///c:/Users/subag/Documents/mbkm/lintas/resources/views/surat/preliminary_pdf.blade.php) — Pembersihan placeholder teks kasar menjadi ruang kosong steril 55 pt.
3. [app/Http/Controllers/Kaprodi/SuratPersetujuanController.php](file:///c:/Users/subag/Documents/mbkm/lintas/app/Http/Controllers/Kaprodi/SuratPersetujuanController.php) — Penyelarasan disk storage pada `previewPreliminaryPdf()`.

---

## 5. Alur Kerja Penerbitan Dokumen (Issuance Workflow)

```mermaid
sequenceDiagram
    autonumber
    actor Caller as Domain Caller / Future Issuance Actor
    participant LIS as LetterIssuanceService
    participant Gate as Approval Gate
    participant DB as PostgreSQL (surat_persetujuans)
    participant DNS as DocumentNumberService
    participant Seq as PostgreSQL (document_sequences)
    participant DomPDF as PDF Engine (DomPDF)
    participant Disk as Private Storage (local)

    Caller->>LIS: issue($suratId)
    LIS->>Gate: verifyApprovalGate()
    alt Gate Belum Disetujui
        Gate-->>LIS: Throw AdministrativeApprovalGateException
        LIS-->>Caller: Rejection (Gate Closed)
    end

    LIS->>DB: BEGIN TRANSACTION (isolation: Read Committed)
    LIS->>DB: SELECT * FROM surat_persetujuans WHERE id = ? FOR UPDATE
    LIS->>LIS: Validasi Status == 'disetujui_kaprodi'
    
    alt Dokumen Sudah Terbit Sebelumnya (Idempotency)
        LIS->>Disk: verifyFileIntegrity(preliminary_pdf_path)
        Disk-->>LIS: Valid & Hash Match
        LIS-->>Caller: Return existing document (already_issued = true)
    end

    LIS->>LIS: validateLetterCompleteness (Mahasiswa, Instansi, Kaprodi non-dummy NIP)
    
    LIS->>DNS: generateNomorSuratMagang(date, 'Un.17/F.VI.J.3', 'PP.001', '4')
    DNS->>Seq: INSERT ... ON CONFLICT DO NOTHING (Atomic Month Init)
    DNS->>Seq: SELECT * FROM document_sequences WHERE ... FOR UPDATE
    DNS->>Seq: UPDATE document_sequences SET last_number = last_number + 1
    DNS-->>LIS: nomor_surat = '4001/Un.17/F.VI.J.3/PP.001/XI/2026'

    LIS->>DomPDF: loadView('surat.preliminary_pdf', ['surat' => $suratModel])->output()
    DomPDF-->>LIS: pdfBytes (A4, 1 halaman, ~110 KB)

    LIS->>Disk: put('preliminary_pdf/Surat_Pengantar_...pdf', pdfBytes)
    LIS->>Disk: hash_file('sha256', targetPath)
    
    LIS->>DB: UPDATE surat_persetujuans SET nomor_surat = ?, preliminary_pdf_path = ?, preliminary_pdf_hash = ?
    LIS->>DB: INSERT INTO activity_logs (Penerbitan nomor surat resmi)
    LIS->>DB: COMMIT TRANSACTION
    
    LIS-->>Caller: Return [surat, nomor_surat, pdf_path, pdf_hash, already_issued = false]
```

---

## 6. Strategi Penomoran & Konkurensi PostgreSQL

### Masalah Awal (Root Cause):
Pada PostgreSQL default, `SELECT ... FOR UPDATE` terhadap baris yang belum ada (misal pada detik pertama pergantian bulan baru) menghasilkan *empty set* (0 baris) dan **TIDAK memperoleh lock apapun**. Jika dua request paralel masuk bersamaan, keduanya membaca baris kosong dan sama-sama mengeksekusi `INSERT`, mengakibatkan salah satu worker terkena *unique constraint violation*.

### Solusi Teknis Teruji:
Pada [app/Services/DocumentNumberService.php:54-69](file:///c:/Users/subag/Documents/mbkm/lintas/app/Services/DocumentNumberService.php#L54-L69):
```php
// 1. Inisialisasi atomik baris sequence untuk bulan baru menggunakan INSERT ... ON CONFLICT DO NOTHING
DB::table('document_sequences')->insertOrIgnore([
    'document_type'       => $documentType,
    'unit_code'           => $unitCode,
    'classification_code' => $classificationCode,
    'year'                => $year,
    'month'               => $month,
    'last_number'         => 0,
    'created_at'          => now(),
    'updated_at'          => now(),
]);

// 2. Pessimistic row-level locking pada baris yang sudah dijamin ada
$sequence = DocumentSequence::where('document_type', $documentType)
    ->where('unit_code', $unitCode)
    ->where('classification_code', $classificationCode)
    ->where('year', $year)
    ->where('month', $month)
    ->lockForUpdate()
    ->firstOrFail();
```
- Operasi `insertOrIgnore` diterjemahkan oleh PostgreSQL grammar menjadi:
  `INSERT INTO "document_sequences" ... ON CONFLICT DO NOTHING`.
- Jika baris belum ada, baris baru terbentuk dengan `last_number = 0`.
- Jika baris sudah ada atau dibuat oleh transaksi paralel lain sepersekian milidetik sebelumnya, PostgreSQL otomatis mengabaikan insert tanpa melempar exception.
- Query berikutnya `lockForUpdate()->firstOrFail()` **DIJAMIN SELALU MENEMUKAN BARIS**, sehingga row-level exclusive lock aktif 100%. Worker kedua tertahan di antrean hingga Worker 1 selesai commit.

---

## 7. PostgreSQL Constraints & Integritas Skema

1. **Composite Unique Index pada Sequences:**  
   `doc_seq_type_unit_class_ym_unique` pada `(document_type, unit_code, classification_code, year, month)`.
2. **Partial Unique Index pada Surat Persetujuan:**  
   Ditambahkan via migrasi `2026_11_28_000005`:
   ```sql
   CREATE UNIQUE INDEX IF NOT EXISTS uq_surat_persetujuans_nomor_surat 
   ON surat_persetujuans (nomor_surat) 
   WHERE nomor_surat IS NOT NULL;
   ```
   Index ini menjamin bahwa database PostgreSQL menolak keras jika ada dua surat berbeda yang memuat nomor surat resmi yang sama.

---

## 8. Verifikasi Visual Template & Logo Institusi

Pengujian kompilasi visual dilakukan terhadap [resources/views/surat/preliminary_pdf.blade.php](file:///c:/Users/subag/Documents/mbkm/lintas/resources/views/surat/preliminary_pdf.blade.php):
- **Dimensi Halaman:** Tepat 1 halaman A4 (`596 x 842 pt` / `1241 x 1754 px` pada rasterisasi 150 DPI).
- **Logo Institusi:** Menggunakan master asset `public/assets/img/logo-uin.png` (`512x512` piksel, RGBA). Logo tersemat melalui objek stream PDF dan alpha soft mask (`SMask`), tampil jernih tanpa artefak kotak hitam.
- **Area Stempel / QR:** Placeholder teks kasar `[Area Stempel / QR Infor-Arsip]` telah dihapus. Disediakan ruang kosong steril `<div class="qr-placeholder-box"></div>` setinggi 55 pt, siap diinjeksi QR pada finalisasi Infor-Arsip (Stage 5).

---

## 9. Penyimpanan Privat & Integritas SHA-256

1. **Storage Disk Privat:**  
   Berkas PDF disimpan pada disk `'local'` (`storage/app/private/preliminary_pdf/`). Tidak ada symbolic link atau eksposur rute web publik.
2. **Kalkulasi Checksum Mandiri:**  
   Checksum dihitung langsung dari berkas fisik yang telah tertulis di media penyimpanan menggunakan `hash_file('sha256', $absolutePath)`.
3. **Verifikasi Integritas:**  
   Method `verifyFileIntegrity(SuratPersetujuan $surat)` memvalidasi keberadaan fisik berkas dan mencocokkan SHA-256 riil terhadap `preliminary_pdf_hash` database. Jika berkas fisik hilang atau isi berkas diubah secara ilegal, integritas dinyatakan gugur (`false`).

---

## 10. Penanganan Kegagalan & Pemulihan (Failure Handling & Recovery)

| Skenario Kegagalan | Mekanisme Pertahanan & Pemulihan | Hasil Uji Otomasi |
|---|---|---|
| **Render DomPDF Gagal** | Exception tertangkap; blok `DB::transaction()` otomatis melakukan rollback. Sequence tidak ter-increment dan `nomor_surat` tetap `NULL`. | **PASS** (`test_20`) |
| **Penyimpanan Storage Disk Gagal (I/O Error)** | Storage melempar exception; transaksi database di-rollback penuh. | **PASS** (`test_21`) |
| **Database Gagal Commit (Constraint Conflict)** | Blok `try-catch` di dalam `LetterIssuanceService` mendeteksi file fisik telah tertulis di disk. File orphan tersebut langsung dihapus dari disk (`$disk->delete($writtenFilePath)`) sebelum exception dilempar keluar. Storage tetap bersih dari berkas sampah. | **PASS** (`test_22`, `test_23`) |
| **Retry Pasca Penerbitan Sukses** | Idempotency guard mendeteksi nomor dan berkas telah valid. Mengembalikan data dokumen eksisting tanpa memicu penomoran ganda atau penulisan berkas baru. | **PASS** (`test_17`) |
| **Berkas Fisik Hilang / Dimanipulasi** | `verifyFileIntegrity()` mendeteksi ketidaksesuaian hash secara deterministik. | **PASS** (`test_24`, `test_25`) |

---

## 11. Otorisasi & Keputusan Aktor Penerbit

Berdasarkan instruksi ketat audit Stage 4:
> *"Jika aktor penerbit belum ditetapkan dalam business rules: Implementasikan service domain yang dapat diuji. Jangan mengekspos endpoint penerbitan ke pengguna. Dokumentasikan keputusan otorisasi sebagai BLOCKED BY BUSINESS DECISION."*

### Kondisi Aktual:
- **Service Domain Tersedia:** [LetterIssuanceService](file:///c:/Users/subag/Documents/mbkm/lintas/app/Services/LetterIssuanceService.php) dapat dipanggil oleh controller atau worker internal mana pun yang berwenang.
- **Endpoint Publik Ditiadakan:** Tidak ada route HTTP publik/web yang mengekspos pemanggilan `LetterIssuanceService::issue()` kepada pengguna browser secara sepihak.
- **Rute Pratinjau Kaprodi Tetap Terproteksi:** Rute `/kaprodi/persetujuan/{id}/preview` diproteksi middleware `role:kaprodi` dan pemeriksaan kepemilikan Program Studi (`(int) $surat->prodi_id === (int) $prodi->id`).
- **Rute Download Mahasiswa Terproteksi:** Rute `/mahasiswa/surat-resmi/{id}/download` menolak pengunduhan berkas yang belum berstatus `'terbit'` (mencegah mahasiswa mengunduh preliminary PDF).

---

## 12. Hasil Uji Otomasi Stage 4 (30 Tests)

Dijalankan pada PostgreSQL 18.4 (`lintas_pgsql_testing`):

```text
PHPUnit 11.5.55 by Sebastian Bergmann and contributors.
Runtime: PHP 8.5.6 (Configuration: phpunit.xml)

..............................                                    30 / 30 (100%)

Time: 00:18.858, Memory: 70.00 MB
OK (30 tests, 74 assertions)
```

### Rincian Cakupan 30 Test:
1. `test_01`: Nomor pertama dimulai dari 4001 (`4001/Un.17/F.VI.J.3/PP.001/XI/2026`).
2. `test_02`: Penomoran sekuensial berikutnya menghasilkan 4002.
3. `test_03`: Reset nomor urut bulanan saat berganti bulan.
4. `test_04`: Proteksi batas maksimal 4999 (999 nomor/bulan).
5. `test_05`: Format kode unit resmi `Un.17/F.VI.J.3`.
6. `test_06`: Format angka Romawi bulan I s.d. XII.
7. `test_07`: Penegakan unique constraint pada `document_sequences`.
8. `test_08`: **Uji konkurensi 2 koneksi PDO independen** pada inisialisasi bulan baru.
9. `test_09`: Approval gate disabled menolak penerbitan.
10. `test_10`: Status selain `disetujui_kaprodi` ditolak.
11. `test_11`: Identitas Kaprodi dengan NIP dummy/fallback ditolak.
12. `test_12`: Data snapshot mahasiswa tidak lengkap ditolak.
13. `test_13`: Penerbitan berhasil menghasilkan PDF fisik.
14. `test_14`: Nomor surat resmi tersimpan pada model.
15. `test_15`: PDF tersimpan secara privat pada disk lokal.
16. `test_16`: Checksum SHA-256 identik dengan bytes fisik.
17. `test_17`: Idempotensi retry pasca sukses tanpa alokasi nomor baru.
18. `test_18`: Dua worker menerbitkan surat yang sama hanya mengalokasikan 1 nomor.
19. `test_19`: Dua worker menerbitkan dua surat berbeda mendapat 2 nomor berurutan.
20. `test_20`: Render PDF gagal memicu rollback dan sequence tidak terbuang.
21. `test_21`: Penolakan transaksi saat penyimpanan storage gagal.
22. `test_22`: Rollback database membersihkan berkas orphan pada disk.
23. `test_23`: Mekanisme pembersihan berkas sisa saat error.
24. `test_24`: Deteksi berkas fisik hilang via `verifyFileIntegrity()`.
25. `test_25`: Deteksi modifikasi isi berkas (tampering) via SHA-256 mismatch.
26. `test_26`: Mahasiswa ditolak mengunduh preliminary PDF (HTTP 403).
27. `test_27`: Akses pratinjau lintas Program Studi ditolak (HTTP 403).
28. `test_28`: Verifikasi preliminary PDF steril dari QR code mandiri.
29. `test_29`: Verifikasi tidak ada panggilan HTTP keluar ke Infor-Arsip.
30. `test_30`: Status surat tetap `disetujui_kaprodi`, tidak berubah prematur ke `terbit`.

---

## 13. Hasil Uji Regresi Penuh Test Suite (116 Tests)

Dijalankan terhadap seluruh test suite aplikasi pada PostgreSQL 18.4 (`lintas_pgsql_testing`):

```text
PHPUnit 11.5.55 by Sebastian Bergmann and contributors.
Runtime: PHP 8.5.6 (Configuration: phpunit.xml)

...............................................................  63 / 116 ( 54%)
.....................................................           116 / 116 (100%)

Time: 00:50.526, Memory: 80.00 MB
OK (116 tests, 394 assertions)
```

| Kelompok Test Suite | Jumlah Test | Assertions | Status |
|---|---|---|---|
| `tests/Unit/ExampleTest.php` | 1 | 1 | **PASS** |
| `tests/Feature/ExampleTest.php` | 1 | 1 | **PASS** |
| `tests/Feature/DocumentNumberServiceTest.php` | 5 | 28 | **PASS** |
| `tests/Feature/SecurityAndIntegrationTest.php` | 36 | 126 | **PASS** |
| `tests/Feature/Stage2BDatabaseAndDeduplicationTest.php` | 10 | 53 | **PASS** |
| `tests/Feature/Stage3WorkflowSuratPermohonanTest.php` | 26 | 70 | **PASS** |
| `tests/Feature/Stage3AConcurrencyAndHardeningTest.php` | 7 | 41 | **PASS** |
| `tests/Feature/Stage4OfficialNumberingAndPreliminaryPdfTest.php` | 30 | 74 | **PASS** |
| **TOTAL KESELURUHAN** | **116 Tests** | **394 Assertions** | **100% PASS** |

---

## 14. Matriks Temuan Keamanan & Rekayasa Perangkat Lunak

| ID Temuan | Severity | Lokasi File:Baris | Bukti & Deskripsi Masalah | Solusi yang Diterapkan | Status |
|---|---|---|---|---|---|
| **ST4B-F01** | **P1 (High)** | `app/Services/DocumentNumberService.php:54-69` | Potensi race condition pada pembuatan baris sequence awal bulan di PostgreSQL (*empty set locking gap*). | Menggunakan `insertOrIgnore` atomik (`INSERT ... ON CONFLICT DO NOTHING`) sebelum mengeksekusi `lockForUpdate()`. | **FIXED** |
| **ST4B-F02** | **P1 (High)** | `database/migrations/` | Kolom `surat_persetujuans.nomor_surat` belum diproteksi index unik pada skema database. | Dibuat migrasi `2026_11_28_000005` yang menambahkan partial unique index `uq_surat_persetujuans_nomor_surat`. | **FIXED** |
| **ST4B-F03** | **P2 (Medium)** | `app/Services/LetterIssuanceService.php:177` | Ketiadaan approval gate dapat memicu penerbitan nomor resmi prematur sebelum disahkan pimpinan. | Dibuat Administrative Approval Gate di `config/surat.php` dengan default `DISABLED`. | **FIXED** |
| **ST4B-F04** | **P2 (Medium)** | `resources/views/surat/preliminary_pdf.blade.php` | Teks placeholder `[Area Stempel / QR Infor-Arsip]` tercetak kasar pada dokumen. | Dihapus dari view; diganti dengan ruang vertikal kosong steril setinggi 55 pt. | **FIXED** |
| **ST4B-F05** | **P2 (Medium)** | `app/Services/LetterIssuanceService.php:237-246` | Fallback NIP bernilai `'-'` berisiko mencetak dokumen resmi cacat administratif. | Validasi ketat diterapkan; NIP bernilai `'-'`, `'NIP-KAPRODI'`, atau panjang < 8 digit ditolak keras. | **FIXED** |

---

## 15. Keputusan Terbuka (Open Decisions)

1. **Administrative Approval Gate Activation:**  
   Penerbitan surat resmi saat ini berstatus `DISABLED` secara default. Pembukaan gerbang (`OFFICIAL_LETTER_ISSUANCE_APPROVED=true`) menunggu persetujuan resmi Dekanat FST UIN SMH Banten.
2. **Penetapan Aktor Penerbit (Blocked by Business Decision):**  
   Pihak manajemen fakultas perlu menetapkan secara tertulis aktor yang berwenang menekan tombol "Terbitkan Nomor & PDF":
   - **Opsi A:** Otomatis diterbitkan di latar belakang (Queue Worker) saat Kaprodi menyetujui surat.
   - **Opsi B:** Tombol khusus untuk Kaprodi di antarmuka riwayat persetujuan.
   - **Opsi C:** Tombol verifikasi akhir oleh Tata Usaha / Subbag Akademik Fakultas.  
   *(Sebelum ada keputusan tertulis, tidak ada endpoint HTTP yang diekspos ke antarmuka pengguna).*

---

## 16. Final Verdict

# FINAL VERDICT: PARTIAL
### (TECHNICAL IMPLEMENTATION COMPLETE & VERIFIED — ADMINISTRATIVE APPROVAL & ACTOR ROLE PENDING DEKANAT)

- **Fondasi Teknis & Orkestrasi:** **PASS** (LetterIssuanceService, DocumentNumberService, DomPDF render, private storage, failure recovery, dan database constraint terbukti 100% lulus uji di PostgreSQL 18.4).
- **Pengujian Otomasi & Regresi:** **PASS** (116 tests, 394 assertions lulus tanpa kegagalan).
- **Kesiapan Administratif & Otorisasi:** **PENDING / BLOCKED BY BUSINESS DECISION** (Approval gate berstatus `DISABLED` secara aman; penunjukan role aktor penerbit menunggu surat keputusan dekanat).

Sistem dinyatakan aman secara arsitektur dan siap dihubungkan ke Stage 5 begitu persetujuan administratif fakultas disahkan.
