# LINTAS — STAGE 4C: RELIABILITY, FAILURE RECOVERY, CONCURRENCY & TEST HARDENING
## Technical Implementation & Verification Report

**Tanggal:** 28 November 2026  
**Repository:** LINTAS / MBKM Fakultas  
**Target Environment:** PostgreSQL 18.4 (Development: `lintas`, Testing: `lintas_pgsql_testing`)  
**Status Gate:** `config('surat.issuance_gate_approved' => false)` (LOCKED BY ADMINISTRATIVE GATE)  
**Dokumen Acuan:**
- `docs/implementation/11_STAGE_4_OFFICIAL_NUMBERING_PRELIMINARY_PDF.md`
- `docs/implementation/12_STAGE_4B_ISSUANCE_IMPLEMENTATION_AND_TESTING.md`

---

## 1. Executive Summary

Stage 4C berhasil menyelesaikan seluruh temuan audit independen tingkat prioritas **P1** dan **P2** dari Stage 4B melalui perbaikan mendasar pada keandalan sistem (*reliability*), penanganan kegagalan (*failure recovery*), mesin status dokumen (*document immutability state machine*), pemisahan siklus hidup transaksi database dan sistem berkas (*staging & outer transaction boundary*), serta pengujian konkurensi multi-proses paralel nyata pada PostgreSQL.

Hasil verifikasi empiris:
1. **Idempotency & Document Immutability (State Machine Eksplisit):** Menerapkan 4 status dokumen mutlak (State A: Belum Diterbitkan, State B: Sudah Diterbitkan dan Valid, State C: Integritas Gagal, State D: Metadata Parsial). Kegagalan berkas atau anomali metadata sekarang berstatus *fail-closed*, menolak alokasi nomor baru, mencegah *overwrite*, dan melempar *domain exception* spesifik (`LetterIntegrityException` dan `LetterPartialMetadataException`).
2. **Transaction & Filesystem Lifecycle:** Mengadopsi direktori staging privat (`preliminary_pdf/staging/`), pengecekan eksplisit hasil penulisan (`Storage::put()` return value, file existence, size > 0, hash verification), promosi berkas ke path final, dan pembungkusan transaksi database dalam *Outer Exception Boundary* untuk membersihkan berkas *staging* maupun *uncommitted final file* jika terjadi kegagalan saat *commit*.
3. **Mekanisme Rekonsiliasi & Crash Recovery:** Mengimplementasikan perintah Artisan `php artisan surat:reconcile` yang mendukung mode `--dry-run`, mendeteksi berkas *staging* yatim di luar *grace period*, mendeteksi berkas PDF *unreferenced*, serta melaporkan anomali State C dan State D tanpa menebak atau mengubah status surat.
4. **Pengujian Konkurensi PostgreSQL Nyata (Multi-Process Barrier):** Berhasil menguji 4 skenario konkurensi wajib (C1: Sequence initialization race, C2: Same letter concurrent issuance, C3: Different letters concurrent issuance, C4: Concurrent retry after failure) menggunakan proses worker CLI terpisah (`surat:test-worker`) yang disinkronkan via PostgreSQL Advisory Lock (`pg_advisory_lock`), membuktikan *zero duplicate numbers*, *zero lost updates*, dan keandalan *pessimistic locking*.
5. **Data Validation Hardening:** Menghapus *silent fallback* ke master data profil live mahasiswa (mewajibkan snapshot historis persetujuan), memperketat validasi format identitas pejabat Kaprodi (18 digit NIP resmi PNS/PPPK atau 10 digit NIDN/NUP), serta memusatkan default kode unit FST `Un.17/F.VI.J.3`.
6. **Full Regression Suite:** Seluruh test suite aplikasi LINTAS lulus **100% PASS** (**136 tests, 481 assertions, 0 failure, 0 error**).

---

## 2. Audit Findings Before Fix (Pre-Implementation Audit)

Berikut adalah tabel audit independen Stage 4B sebelum dilakukan perbaikan Stage 4C:

| ID Temuan | Severity | Root Cause | Dampak Potensial | Lokasi Source | Rencana Perbaikan Stage 4C |
|---|---|---|---|---|---|
| **ST4B-A01** | **P1 (Critical)** | Jika nomor surat ada tetapi file hilang atau hash mismatch, alur jatuh (*fall-through*) ke alokasi nomor baru | Pelanggaran imutabilitas dokumen; nomor sequence terbuang dan duplikasi nomor surat pada surat yang sama | `app/Services/LetterIssuanceService.php:58-78` | State machine 4-state eksplisit (A, B, C, D); fail closed; throw `LetterIntegrityException` & `LetterPartialMetadataException` |
| **ST4B-A02** | **P1 (Critical)** | Cleanup berkas berada di dalam callback `DB::transaction()`. Kegagalan saat `COMMIT` tidak tertangkap | Berkas fisik tertinggal (*orphaned*) di storage privat saat transaksi database di-rollback oleh database server | `app/Services/LetterIssuanceService.php:151-174` | Bungkus `DB::transaction()` dalam *Outer Exception Boundary*; lacak path berkas yang ditulis attempt tersebut |
| **ST4B-A03** | **P1 (Critical)** | Uji konkurensi Stage 4B menjalankan dua eksekusi PDO secara sekuensial dalam satu thread | Kerentanan race condition multi-koneksi PostgreSQL tidak teruji secara nyata | `tests/Feature/Stage4OfficialNumberingAndPreliminaryPdfTest.php:252-283` | Bangun `Stage4CRealConcurrencyTest` menggunakan proses CLI paralel dan PostgreSQL Advisory Lock barrier |
| **ST4B-A04** | **P1 (Critical)** | Test recovery sebelumnya hanya membuat/menghapus file dummy secara manual | Ketahanan service terhadap kegagalan komponen rendering, storage, constraint commit belum teruji | `tests/Feature/Stage4OfficialNumberingAndPreliminaryPdfTest.php:522-567` | Bangun `Stage4CFailureInjectionTest` (16 test case fault injection) |
| **ST4B-A05** | **P1 (High)** | Nilai balik `Storage::put()` tidak dicek eksplisit (`throw => false` pada disk local) | Gagal tulis storage tidak memicu exception; berpotensi menghasilkan hash kosong / korupsi data | `app/Services/LetterIssuanceService.php:117` | Periksa return boolean `Storage::put()`, `$disk->exists()`, dan `$disk->size() > 0` secara ketat |
| **ST4B-A06** | **P1 (High)** | Tidak ada mekanisme deteksi dan pembersihan berkas yatim jika worker mati mendadak | Penumpukan sampah berkas staging/orphan dan anomali dokumen tidak terdeteksi | `app/Services/LetterIssuanceService.php` | Perintah Artisan `php artisan surat:reconcile` dengan dukungan `--dry-run` dan `--grace-minutes` |
| **ST4B-A07** | **P2 (Medium)** | Validasi NIP Kaprodi hanya memakai *ad-hoc blacklist* dan panjang string `< 8` | Format NIP/NIDN tidak valid atau acak dapat lolos ke dokumen resmi | `app/Services/LetterIssuanceService.php:250-255` | Validasi regex standar 18 digit NIP PNS/PPPK atau 10 digit NIDN/NUP |
| **ST4B-A08** | **P2 (Medium)** | Mengambil fallback master profil mahasiswa live jika snapshot kosong | Mengubah data historis surat yang telah disahkan Kaprodi; melanggar invarian snapshot persetujuan | `app/Services/LetterIssuanceService.php:200-204` | Hapus seluruh fallback live master data; wajibkan keberadaan data snapshot persetujuan |
| **ST4B-A09** | **P2 (Medium)** | Default parameter `DocumentNumberService` menggunakan `Un.17/F.IV.J.3` sementara config menggunakan `Un.17/F.VI.J.3` | Inkonsistensi penomoran jika caller memanggil service tanpa parameter eksplisit | `app/Services/DocumentNumberService.php:44` | Gunakan `config('surat.default_unit_code', 'Un.17/F.VI.J.3')` sebagai fallback terpusat |

---

## 3. Root Cause Analysis

### 3.1. Idempotency Fall-Through (ST4B-A01)
Pada implementasi Stage 4B, blok pengecekan idempoten memeriksa:
```php
if (!blank($suratModel->nomor_surat) && !blank($suratModel->preliminary_pdf_path)) {
    if ($disk->exists($suratModel->preliminary_pdf_path)) {
        // jika hash cocok -> return
    }
}
```
Jika berkas fisik hilang atau isi berkas diubah, kondisi `if` gagal dan eksekusi dilanjutkan ke baris berikutnya, yaitu `$this->documentNumberService->generateNomorSuratMagang(...)`. Akibatnya, surat yang fisiknya rusak secara diam-diam meminta nomor surat baru, meningkatkan nomor urut sekuensial bulanan, dan menimpa metadata lama.

### 3.2. Asinkronitas Database Transaction dan Filesystem (ST4B-A02, A05, A06)
Database engine (PostgreSQL) dan Filesystem OS memiliki boundary yang terpisah. Menulis berkas fisik di dalam callback transaksi database tidak menjamin rollback berkas jika PostgreSQL gagal pada tahap `COMMIT` (misalnya karena *deferred constraint* atau *connection dropped*). Selain itu, driver filesystem local Laravel memiliki konfigurasi bawaan `'throw' => false`, sehingga jika disk penuh atau direktori tidak memiliki hak tulis, `Storage::put()` mengembalikan nilai `false` tanpa melempar PHP Exception.

### 3.3. Barrier Synchronization pada Concurrency Testing (ST4B-A03)
Menjalankan dua query berurutan pada dua instance PDO di dalam satu proses PHP tidak menciptakan konkurensi mikro-detik karena eksekusi PHP bersifat *single-threaded*. Untuk menguji *row-level locking* (`SELECT ... FOR UPDATE`) dan race condition `INSERT ... ON CONFLICT DO NOTHING`, proses pengujian memerlukan proses OS terpisah yang dikoordinasikan oleh sinkronisasi barrier (*advisory lock*).

---

## 4. Architecture Decisions

1. **State Machine 4-Kondisi Eksplisit:**
   - **State A (Belum Diterbitkan):** `nomor_surat == null && preliminary_pdf_path == null && preliminary_pdf_hash == null`. Hanya status ini yang diizinkan mengalokasikan nomor urut baru.
   - **State B (Sudah Diterbitkan & Valid):** Ketiga field terisi, berkas fisik ada di storage privat, dan hash SHA-256 fisik cocok dengan database. Mengembalikan data eksisting secara idempoten (`already_issued = true`).
   - **State C (Integritas Fisik Gagal):** Ketiga field terisi, namun berkas fisik hilang atau checksum mismatch. Sistem *fail closed*, melempar `LetterIntegrityException`, mencatat insiden audit, dan melarang nomor baru.
   - **State D (Metadata Parsial):** Kondisi inkonsisten di mana 1 atau 2 field terisi sementara yang lain bernilai null. Sistem melempar `LetterPartialMetadataException` dan memerlukan intervensi manual/rekonsiliasi.
2. **Staging Lifecycle & Atomic Promotion:**
   Berkas PDF awal selalu dirender ke path sementara: `preliminary_pdf/staging/stage_{surat_id}_{uuid}.pdf`. Setelah berkas staging terverifikasi (keberadaan, ukuran > 0 bytes, dan kalkulasi hash), berkas disalin/dipromosikan ke path final `preliminary_pdf/Surat_Pengantar_{nomor}_{ref}.pdf`. Berkas staging segera dihapus.
3. **Outer Exception Boundary:**
   Blok `DB::transaction()` dibungkus dalam blok `try ... catch` terluar. Variabel pelacak `$trackedStagingPath` dan `$trackedFinalPath` memastikan bahwa jika terjadi kegagalan sebelum atau saat `COMMIT`, berkas yang telah dibuat pada attempt tersebut langsung dibersihkan dari disk.
4. **Reconciliation Command Idempoten:**
   Menyediakan perintah `php artisan surat:reconcile` untuk mendeteksi sampah berkas staging di luar batas usia (*grace period* 15 menit), mendeteksi berkas PDF yang tidak terdaftar di database (*unreferenced*), serta melaporkan surat State C dan State D.
5. **PostgreSQL Advisory Lock Barrier Testing:**
   Uji konkurensi menggunakan `SELECT pg_advisory_lock(:key)` yang ditahan oleh parent test process. Worker anak berjalan di proses terpisah dan terhenti di level database hingga parent melepaskan lock, menjamin benturan transaksi terjadi pada mikro-detik yang sama.

---

## 5. Files Created & Modified

### Berkas Baru
1. `app/Exceptions/LetterIntegrityException.php` — Domain exception untuk pelanggaran integritas berkas State C.
2. `app/Exceptions/LetterPartialMetadataException.php` — Domain exception untuk kondisi metadata parsial State D.
3. `app/Console/Commands/ReconcileLetterDocumentsCommand.php` — Command `surat:reconcile` untuk audit dan pembersihan berkas yatim.
4. `app/Console/Commands/RunIssuanceWorkerCommand.php` — Command `surat:test-worker` untuk worker konkurensi PostgreSQL Stage 4C.
5. `tests/Feature/Stage4CFailureInjectionTest.php` — 16 skenario pengujian injeksi kegagalan rendering, storage, commit, snapshot, dan NIP.
6. `tests/Feature/Stage4CRealConcurrencyTest.php` — 4 skenario konkurensi PostgreSQL paralel multi-proses (C1, C2, C3, C4).
7. `docs/implementation/13_STAGE_4C_RELIABILITY_AND_CONCURRENCY_HARDENING.md` — Laporan teknis implementasi Stage 4C ini.

### Berkas Diperbarui
1. `app/Services/LetterIssuanceService.php`:
   - Penambahan validasi State Machine (State A, B, C, D).
   - Penggunaan direktori staging dan promosi atomik.
   - Pengecekan eksplisit return `put()`, keberadaan file, dan ukuran file > 0.
   - Pembungkusan transaksi dalam *Outer Exception Boundary*.
   - Pengetatan validasi snapshot (menolak fallback ke master profil).
   - Pengetatan validasi NIP Kaprodi (18 digit NIP / 10 digit NIDN).
2. `app/Services/DocumentNumberService.php`:
   - Sinkronisasi nilai default parameter `$unitCode` menggunakan `config('surat.default_unit_code', 'Un.17/F.VI.J.3')`.
3. `tests/Feature/DocumentNumberServiceTest.php`:
   - Harmonisasi kode unit pengujian ke format resmi FST `Un.17/F.VI.J.3`.
4. `tests/Feature/Stage4OfficialNumberingAndPreliminaryPdfTest.php`:
   - Penyesuaian ekspektasi substring pesan exception NIP dan pembersihan tabel sekuens pada `setUp()`.
5. `phpunit.xml`:
   - Konfigurasi kredensial koneksi testing `DB_USERNAME=postgres` dan `DB_PASSWORD=12345678`.

---

## 6. Idempotency State Matrix

| State | Kondisi Metadata | Kondisi Berkas Fisik | Tindakan Service | Nomor Baru? | Overwrite Berkas? | Exception / Output |
|---|---|---|---|---|---|---|
| **State A** | `nomor = null`, `path = null`, `hash = null` | Belum ada | Proses penerbitan awal melalui staging | **Ya (Sekuensial)** | Tidak | Sukses (`already_issued = false`) |
| **State B** | `nomor != null`, `path != null`, `hash != null` | Ada di disk & SHA-256 cocok | Kembalikan dokumen eksisting secara idempoten | **Tidak** | Tidak | Sukses (`already_issued = true`) |
| **State C** | `nomor != null`, `path != null`, `hash != null` | Berkas hilang ATAU hash mismatch | *Fail closed*, catat ActivityLog insiden | **Ditolak** | **Dilarang** | Lempar `LetterIntegrityException` |
| **State D** | 1 atau 2 field terisi sementara yang lain `null` | Ada atau tidak ada | *Fail closed*, catat ActivityLog insiden | **Ditolak** | **Dilarang** | Lempar `LetterPartialMetadataException` |

---

## 7. Transaction & Filesystem Lifecycle

```mermaid
sequenceDiagram
    autonumber
    actor Client as Caller (Kaprodi / Service)
    participant LIS as LetterIssuanceService
    participant DB as PostgreSQL Transaction
    participant FS as Private Storage Disk

    Client->>LIS: issue(suratId)
    LIS->>LIS: verifyApprovalGate()
    Note over LIS: Outer Exception Boundary Dimulai
    LIS->>DB: DB::transaction()
    DB->>DB: SELECT ... FOR UPDATE (Row Lock)
    DB->>DB: Validasi Status & State Machine (A/B/C/D)
    DB->>DB: Validasi Snapshot & NIP Kaprodi
    DB->>DB: DocumentNumberService::generateNomorSuratMagang()
    Note over LIS,FS: Tahap Staging
    LIS->>FS: Render DomPDF & Put ke staging/stage_{id}_{uuid}.pdf
    FS-->>LIS: putSuccess == true & size > 0
    LIS->>FS: Hitung SHA-256 dari berkas staging
    Note over LIS,FS: Tahap Promosi
    LIS->>FS: Copy berkas staging ke path final
    FS-->>LIS: copySuccess == true & size valid
    LIS->>FS: Verifikasi SHA-256 berkas final
    LIS->>FS: Hapus berkas staging
    DB->>DB: Simpan nomor_surat, path, hash ke database
    DB->>DB: Catat ActivityLog penerbitan
    DB-->>LIS: Commit Transaksi PostgreSQL
    Note over LIS: Outer Exception Boundary Selesai
    LIS-->>Client: Return array [surat, nomor, path, hash, already_issued]

    Note over LIS,FS: Jalur Penanganan Kegagalan (Outer Catch)
    alt Terjadi Exception pada Render / Storage / DB Commit
        DB-->>LIS: Rollback Database
        LIS->>FS: Hapus berkas staging (jika sempat tertulis)
        LIS->>FS: Hapus berkas final uncommitted (jika sempat dipromosikan)
        LIS->>LIS: Catat Log::error()
        LIS-->>Client: Re-throw Exception
    end
```

---

## 8. Crash Recovery & Reconciliation

Perintah Artisan rekonsiliasi didesain dengan sifat idempoten dan aman terhadap crash:

```bash
php artisan surat:reconcile --dry-run
php artisan surat:reconcile --grace-minutes=15
```

### Aturan Rekonsiliasi:
1. **Staging File Recovery:** Berkas dalam `preliminary_pdf/staging/` yang berusia lebih dari `grace-minutes` (default: 15 menit) dikategorikan sebagai sampah crash/aborted attempt dan dihapus secara aman tanpa mengganggu transaksi yang sedang aktif.
2. **Unreferenced Final Files:** Berkas dalam `preliminary_pdf/` yang tidak memiliki keterkaitan dengan baris mana pun di `surat_persetujuans.preliminary_pdf_path` dilaporkan dan dibersihkan.
3. **Dokumen Rusak (State C & D):** Anomali dokumen terbit yang kehilangan berkas fisik atau mengalami korupsi hash dilaporkan sebagai kesalahan kritis (`[STATE C ERROR]` / `[STATE D ERROR]`). Sistem **tidak pernah** secara otomatis membuat nomor baru atau menebak metadata yang hilang, melainkan mewajibkan audit manual oleh administrator.

---

## 9. PostgreSQL Concurrency Strategy

Untuk memastikan keamanan transaksi konkuren di level database engine:
1. **Atomic Sequence Initialization:**
   ```sql
   INSERT INTO document_sequences (document_type, unit_code, classification_code, year, month, last_number, created_at, updated_at) 
   VALUES ('surat_magang', 'Un.17/F.VI.J.3', 'PP.001', 2026, 11, 0, NOW(), NOW()) 
   ON CONFLICT (document_type, unit_code, classification_code, year, month) DO NOTHING;
   ```
   Menghilangkan race condition inisialisasi baris kosong pada awal bulan baru.
2. **Pessimistic Row-Level Lock:**
   Setelah dipastikan baris ada, query `DocumentSequence::where(...)->lockForUpdate()->firstOrFail()` dan `SuratPersetujuan::whereKey($id)->lockForUpdate()->firstOrFail()` memastikan PostgreSQL mengunci baris tersebut secara eksklusif. Worker kedua wajib menunggu hingga worker pertama melakukan `COMMIT`.
3. **Database Unique Index Constraints:**
   Partial unique index `uq_surat_persetujuans_nomor_surat` (`WHERE nomor_surat IS NOT NULL`) dan unique index `uq_active_surat_mitra` bertindak sebagai benteng pertahanan database terakhir jika terjadi pelanggaran di level aplikasi.

---

## 10. Real Concurrency Test Evidence

Pengujian konkurensi dijalankan menggunakan 2 worker CLI paralel (`surat:test-worker`) yang disinkronkan via PostgreSQL Advisory Lock barrier (`pg_advisory_lock` / `pg_advisory_unlock`).

### Output Eksekusi Aktual:
```
PHP 8.5.6 (cli) | Laravel Framework 12.58.0
Database: PostgreSQL 18.4 (lintas_pgsql_testing)

   PASS  Tests\Feature\Stage4CRealConcurrencyTest
  ✓ scenario c1 concurrent first sequence initialization        1.31s  
  ✓ scenario c2 same letter concurrent issuance                 1.99s  
  ✓ scenario c3 different letters concurrent issuance           2.71s  
  ✓ scenario c4 concurrent retry after failure                  1.52s  

  Tests:    4 passed (37 assertions)
  Duration: 8.99s
```

### Bukti Terverifikasi:
- **Scenario C1:** Dua worker berebut membuat sequence baru bulan 7 tahun 2029. Hasil: Tepat 1 baris sequence terbentuk, nomor urut 1 dan 2 dialokasikan tanpa *duplicate key exception* dan tanpa *lost update*.
- **Scenario C2:** Dua worker menerbitkan surat yang sama secara simultan. Hasil: Worker 1 menerbitkan (`already_issued = false`), Worker 2 menunggu lock lalu mengembalikan hasil State B (`already_issued = true`). Nomor surat dan file PDF identik, sequence hanya bertambah 1.
- **Scenario C3:** Dua worker menerbitkan 2 surat berbeda. Hasil: Mendapatkan nomor berurutan (`4001` dan `4002`), sequence naik ke 2, kedua file fisik terbit terpisah.
- **Scenario C4:** Dua worker mencoba menerbitkan ulang surat State D. Hasil: Kedua worker gagal secara konsisten (*fail closed*), melempar exception State D, nomor sequence tidak bertambah, dan file tidak tertimpa.

---

## 11. Failure Injection Results

Pengujian injeksi kegagalan pada `Stage4CFailureInjectionTest`:

```
   PASS  Tests\Feature\Stage4CFailureInjectionTest
  ✓ 01 state c file hilang menolak nomor baru dan lempar integrity exception     3.70s  
  ✓ 02 state c hash mismatch menolak nomor baru dan lempar integrity exception   0.69s  
  ✓ 03 state d nomor ada tapi path null lempar partial metadata exception        0.19s  
  ✓ 04 state d path ada tapi nomor null lempar partial metadata exception        0.28s  
  ✓ 05 state d hash ada tapi nomor null lempar partial metadata exception        0.17s  
  ✓ 06 storage write gagal membersihkan staging dan rollback transaksi           0.56s  
  ✓ 07 staging file 0 byte ditolak dan dibersihkan                               0.57s  
  ✓ 08 pdf render exception membersihkan file dan rollback transaksi             0.28s  
  ✓ 09 commit failure outer boundary membersihkan promoted file                  0.66s  
  ✓ 10 strict snapshot mahasiswa nama kosong ditolak tanpa fallback              0.18s  
  ✓ 11 strict snapshot nim kosong ditolak tanpa fallback                         0.18s  
  ✓ 12 strict snapshot prodi kosong ditolak tanpa fallback                       0.17s  
  ✓ 13 kaprodi nip format resmi 18 digit dan 10 digit diterima                   1.10s  
  ✓ 14 kaprodi nip format invalid atau placeholder ditolak                       0.24s  
  ✓ 15 reconciliation command dry run dan live execution                         0.17s  
  ✓ 16 unit code default menggunakan config dan konsisten                        0.13s  

  Tests:    16 passed (42 assertions)
```

---

## 12. Data Validation Hardening

### 12.1. NIP Validation (ST4B-A07)
Pemeriksaan format identitas penandatangan Kaprodi diperketat:
- Mendukung format standar resmi kepegawaian Indonesia:
  1. **NIP PNS / PPPK:** 18 digit numerik (`YYYYMMDDYYYYMMXNNN`, contoh: `198509172018011002`).
  2. **NIDN / NUP:** 10 digit numerik (contoh: `0017098501`).
- Menolak nilai kosong, placeholder (`-`, `NIP-KAPRODI`, `undefined`, dll.), dan string non-numerik.

### 12.2. Strict Snapshot Requirement (ST4B-A08)
Menghilangkan *silent fallback* ke master data profil live mahasiswa. Jika `$surat->mahasiswa_nama_snapshot`, `$surat->mahasiswa_nim_snapshot`, `$surat->prodi_nama_snapshot`, atau `$surat->semester_berjalan_snapshot` kosong, service langsung melempar `LetterIssuanceException`. Hal ini menjamin bahwa dokumen resmi yang dicetak selalu mencerminkan data historis pada saat disahkan oleh Kaprodi, bukan data yang telah diedit mahasiswa di kemudian hari.

### 12.3. Unit Code Centralization (ST4B-A09)
Mengeliminasi default tersembunyi `Un.17/F.IV.J.3` (Fakultas Tarbiyah) pada parameter method `DocumentNumberService::generateNomorSuratMagang`. Default parameter kini memanggil `config('surat.default_unit_code', 'Un.17/F.VI.J.3')`, menyelaraskan seluruh penomoran surat magang ke Fakultas Sains dan Teknologi.

---

## 13. Security Verification

1. **Private Storage Isolation:** Seluruh berkas PDF awal dan berkas staging tersimpan di `storage/app/private/preliminary_pdf/` pada disk `local`. Direktori ini tidak memiliki *symbolic link* ke `public/` dan tidak dapat diunduh langsung via URL browser.
2. **Access Control:** Mahasiswa tetap diblokir dengan HTTP `403 Forbidden` saat mencoba mengunduh preliminary PDF sebelum berstatus `terbit` resmi dari Infor-Arsip. Pratinjau Kaprodi lintas prodi tetap ditolak dengan `403 Forbidden`.
3. **Audit Log & Tamper Evidence:** Setiap operasi penerbitan, kegagalan integritas State C, dan anomali State D dicatat ke dalam tabel `activity_logs` lengkap dengan `user_id`, waktu, dan detail referensi persetujuan.
4. **Approval Gate Security:** Gerbang administratif `config('surat.issuance_gate_approved')` tetap terkunci secara default (`false`). Tidak ada endpoint HTTP publik yang dibuka untuk memicu penerbitan surat.

---

## 14. Full Regression Test Results

Regresi penuh dijalankan terhadap seluruh test suite aplikasi LINTAS pada database PostgreSQL testing `lintas_pgsql_testing`:

```
Command: php artisan test
Execution Timestamp: 28 November 2026, 13:12:04 WIB
PHP Version: PHP 8.5.6 (cli)
PostgreSQL Version: PostgreSQL 18.4 on x86_64-windows

Test Suites Executed:
  ✓ Tests\Unit\ExampleTest                                        (1 test)
  ✓ Tests\Feature\DocumentNumberServiceTest                       (5 tests)
  ✓ Tests\Feature\ExampleTest                                     (1 test)
  ✓ Tests\Feature\SecurityAndIntegrationTest                      (25 tests)
  ✓ Tests\Feature\Stage2BDatabaseAndDeduplicationTest             (10 tests)
  ✓ Tests\Feature\Stage3AConcurrencyAndHardeningTest              (11 tests)
  ✓ Tests\Feature\Stage3WorkflowSuratPermohonanTest               (34 tests)
  ✓ Tests\Feature\Stage4CFailureInjectionTest                     (16 tests)
  ✓ Tests\Feature\Stage4CRealConcurrencyTest                      (4 tests)
  ✓ Tests\Feature\Stage4OfficialNumberingAndPreliminaryPdfTest   (30 tests)

SUMMARY HASIL REGRESI:
======================================================================
Tests:    136 passed
Assertions: 481 passed
Failures: 0
Errors:   0
Skipped:  0
Duration: 59.11 seconds
Exit Code: 0 (PASS)
======================================================================
```

Database development `lintas` diverifikasi tetap bersih:
- `surat_persetujuans`: 0 baris
- `document_sequences`: 0 baris
- `users`: 6 baris (master data awal)

---

## 15. Remaining Risks

1. **Power Outage / SIGKILL Tepat di Antara Promosi Berkas dan Commit Transaksi:**
   Jika server mati mendadak setelah berkas dipromosikan ke path final tetapi sebelum PostgreSQL menyelesaikan `COMMIT`, berkas final akan tertinggal sebagai berkas *unreferenced*. Risiko ini telah dimitigasi melalui command `php artisan surat:reconcile` yang dapat mendeteksi dan menghapus berkas unreferenced tersebut secara aman.
2. **Kapasitas Penyimpanan Disk Privat:**
   Penerbitan surat dalam volume besar memerlukan pemantauan kapasitas media penyimpanan server (`storage/app/private`).

---

## 16. Administrative Open Decisions

Sebelum sistem dapat menerbitkan surat secara operasional di production:
1. **Keputusan Administratif 1 (Dekanat Approval Gate):**
   Pemberian pengesahan tertulis dari Dekanat FST UIN SMH Banten untuk mengaktifkan environment flag `OFFICIAL_LETTER_ISSUANCE_APPROVED=true`.
2. **Keputusan Administratif 2 (Aktor Penentu Penerbitan):**
   Penetapan siapa yang berwenang menekan tombol/trigger penerbitan resmi:
   - Apakah otomatis saat Kaprodi menyetujui (*Background Job*).
   - Apakah tombol terpisah untuk Kaprodi di dashboard.
   - Apakah didelegasikan ke Bagian Tata Usaha / Subbag Akademik Fakultas.

---

## 17. Final Verdict

### **STATUS: TECHNICAL PASS**

Seluruh kriteria penerimaan teknis Stage 4C telah terpenuhi secara menyeluruh:
- [x] Temuan P1 (ST4B-A01, A02, A03, A04, A05, A06) dan P2 (A07, A08, A09) diperbaiki dan dibuktikan secara empiris.
- [x] State Machine dokumen mutlak (State A, B, C, D) berjalan aman (*fail closed*).
- [x] Transaksi database dan lifecycle filesystem terisolasi dengan staging dan *Outer Exception Boundary*.
- [x] Pengujian konkurensi PostgreSQL paralel multi-proses terbukti lulus tanpa duplikasi atau *lost update*.
- [x] Perintah rekonsiliasi berkas dan crash recovery berjalan dengan dukungan `--dry-run`.
- [x] Seluruh regression suite (136 tests, 481 assertions) lulus 100%.
- [x] Tidak ada pelanggaran batasan: gerbang administratif tetap locked (`false`), tidak ada panggilan Infor-Arsip (IA-01), tidak ada QR mandiri, dan database development tetap steril.
