# LINTAS — FINAL VERIFICATION GATE REPORT
## End-to-End Independent Audit Stage 3 – 4C.3 Before Stage 5

**Tanggal Audit:** 28 November 2026  
**Repository:** LINTAS / MBKM Fakultas (`c:\Users\subag\Documents\mbkm\lintas`)  
**Mode Audit:** **READ-ONLY** (Zero production code changes)  
**Target Environment:** PostgreSQL 18.4 (`testing` -> `lintas_pgsql_testing`, `local` dev -> `lintas`)  
**Status Gate Administratif:** `config('surat.issuance_gate_approved') === false` (`OFFICIAL_LETTER_ISSUANCE_APPROVED=false`)  
**Keputusan Akhir:** **CONDITIONAL GO — READY FOR STAGE 5 (Development/Testing Only; Production Issuance Remains Gated)**

---

## 1. Executive Summary

Audit akhir (*Final Verification Gate*) dilakukan secara **read-only** terhadap keseluruhan alur *end-to-end* LINTAS mulai dari pengajuan Surat Permohonan Magang oleh Mahasiswa (Stage 3/3A), persetujuan Kaprodi, gerbang administratif, alokasi nomor surat resmi bulanan, hingga pembuatan dan publikasi atomik *preliminary PDF* tanpa QR beserta mekanisme ketahanan kegagalan dan rekonsiliasi (Stage 4B–4C.3).

### Jawaban atas 5 Pertanyaan Utama Audit
1. **Apakah surat hanya dapat diterbitkan setelah disetujui Kaprodi dan memenuhi persyaratan administratif?**  
   **YA.** Route Kaprodi dilindungi middleware `auth` + `role:kaprodi` dan validasi kepemilikan prodi (`resolveKaprodiProdi()`, `prodi_id` check -> `403`). `LetterIssuanceService::issue()` memverifikasi `verifyApprovalGate()` (`issuance_gate_approved`) dan mewajibkan `status === 'disetujui_kaprodi'` serta kelengkapan snapshot + format NIP resmi sebelum mengalokasikan nomor.
2. **Apakah nomor surat resmi dialokasikan secara unik, konsisten, dan aman dari concurrent request?**  
   **YA.** `DocumentNumberService::generateNomorSuratMagang()` menggunakan `insertOrIgnore` + `SELECT ... FOR UPDATE` (`document_sequences`) untuk penomoran bulanan `4001`–`4999`, diperkuat constraint PostgreSQL `doc_seq_type_unit_class_ym_unique` dan partial unique index `uq_surat_persetujuans_nomor_surat`. Terbukti aman pada pengujian multi-proses paralel `Stage4CRealConcurrencyTest` (C1–C4, R1).
3. **Apakah preliminary PDF berhasil dibuat, disimpan, dan diverifikasi integritasnya?**  
   **YA.** PDF dirender tanpa QR token (`resources/views/surat/preliminary_pdf.blade.php`), ditulis penuh ke staging privat (`fopen('xb')`, `fwrite`, `fflush`, `fsync`, `fclose`, `filesize`, `hash_file('sha256')`), dipublikasikan atomik ke disk `local` (`storage/app/private/preliminary_pdf/`) melalui `@link()` (`O_EXCL`), dan diverifikasi kembali dengan `hash_equals()`. Tidak ada symlink `public/storage`.
4. **Apakah kegagalan proses, retry, dan rekonsiliasi tidak menyebabkan duplikasi nomor, overwrite dokumen, atau kehilangan dokumen resmi?**  
   **YA.** `LetterIssuanceService` menggunakan transaksi 1-attempt eksplisit, anti-overwrite tingkat kernel `@link()`, kebijakan preservasi dokumen final pada outer catch (`COMMIT_OUTCOME_UNKNOWN`), idempotensi State B, fail-closed State C/D dengan audit log persisten di luar transaksi gagal, serta perintah `surat:reconcile` yang 100% *report-only*.
5. **Apakah hasil Stage 4 sudah cukup stabil untuk menjadi input integrasi Infor-Arsip pada Stage 5?**  
   **YA.** Seluruh 13 Acceptance Criteria (**AC-01 s/d AC-13**) berstatus **PASS**, **0 Blocker (P1)** ditemukan, dan full PHPUnit regression lulus **149/149 test (568 assertions, 0 failures, 0 errors)**. Terdapat **3 temuan non-blocker (P2)** terkait penyelarasan payload/preview saat Stage 5 dikerjakan, yang menjadi syarat sebelum aktivasi produksi.

---

## 2. Audit Scope & Fixed Acceptance Criteria

### Scope Audit
- **Included:** Workflow Stage 3/3A (Mahasiswa → Kaprodi), Stage 4B (Penomoran & Preliminary PDF), Stage 4C–4C.3 (Concurrency, transaction safety, atomic publication, recovery, reconciliation), routes/middleware/controllers, skema & constraint PostgreSQL, konfigurasi private storage, full automated tests, Administrative Approval Gate, dan kesiapan kontrak data Stage 5.
- **Excluded:** Implementasi pengiriman API Infor-Arsip aktif, penempelan QR, final PDF dari Infor-Arsip, TTE, redesign UI/UX, refactoring arsitektur besar, fitur bisnis baru, serta uji DR infrastruktur skala enterprise.

### Fixed Acceptance Criteria Standar
Audit mengevaluasi tepat 13 kriteria tetap (`AC-01` s/d `AC-13`) tanpa perluasan cakupan sepihak.

---

## 3. Environment Safety Preflight

Pemeriksaan pra-audit langsung pada runtime Laravel dan PostgreSQL 18.4:

| Pemeriksaan | Hasil Aktual Observasi | Status |
|---|---|---|
| Testing Environment (`--env=testing`) | `ENV=testing DB=lintas_pgsql_testing GATE=false DISK=local` | **AMAN** |
| Development Environment (default `local`) | `DEV_ENV=local DEV_DB=lintas DEV_GATE=false Surat=0 Seq=0` | **AMAN (UTUH)** |
| Private Storage Disk (`config/filesystems.php:33-39`) | Driver `'local'`, root `storage_path('app/private')`, `'serve' => false` | **AMAN** |
| Public Storage Symlink (`public/storage`) | `NO_PUBLIC_STORAGE_SYMLINK` (tidak terekspos publik) | **AMAN** |
| Administrative Approval Gate (`config/surat.php:17`) | `'issuance_gate_approved' => false` (`OFFICIAL_LETTER_ISSUANCE_APPROVED=false`) | **LOCKED (AMAN)** |
| Modifikasi Production Code Selama Audit | 0 file kode produksi diubah selama audit | **READ-ONLY VERIFIED** |

---

## 4. End-to-End Workflow Evidence

1. **Step 1 — Pengajuan Surat (`Mahasiswa\SuratPermohonanController::store():87-233`, `StoreSuratPermohonanRequest.php:9-54`)**
   - Identitas `mahasiswa_id` dan `prodi_id` diambil murni dari `Auth::user()->mahasiswaProfile` (`resolveMahasiswaProfile():24-34`), bukan input request.
   - Menggunakan `MahasiswaProfile::whereKey($mahasiswa->id)->lockForUpdate()->firstOrFail()` (`line 131`) dalam `DB::transaction()`, memeriksa duplikasi instansi aktif, menetapkan `status = 'menunggu_kaprodi'`, mengisi `fillIdentitySnapshot()` (`SuratPersetujuan.php:130-150`), dan dilindungi partial unique index PostgreSQL `uq_active_surat_mitra` serta `uq_active_surat_manual`.
2. **Step 2 — Persetujuan Kaprodi (`Kaprodi\SuratPersetujuanController::approve():126-211`)**
   - Middleware `auth` + `role:kaprodi` (`routes/web.php:294`). Validasi prodi milik Kaprodi (`resolveKaprodiProdi():23-41` dan cross-prodi check `line 139-147 -> 403`).
   - Mengunci baris dengan `lockForUpdate()`, memvalidasi `status === 'menunggu_kaprodi'`, menyimpan `kaprodi_user_id`, `kaprodi_nama`, `kaprodi_nip`, `approval_ref`, `idempotency_key`, `approved_at`, mengubah status menjadi `disetujui_kaprodi`, dan memastikan `nomor_surat = null`, `preliminary_pdf_path = null`, `preliminary_pdf_hash = null` (`lines 175-177`).
3. **Step 3 — Administrative Approval Gate (`LetterIssuanceService::verifyApprovalGate():477-485`)**
   - Membaca `config('surat.issuance_gate_approved', false)`. Saat `false`, melempar `AdministrativeApprovalGateException` sebelum membuka transaksi atau menyentuh disk/sequence.
4. **Step 4 — Official Number Allocation (`DocumentNumberService::generateNomorSuratMagang():42-100`)**
   - Membentuk nomor format `4XXX/Un.17/F.VI.J.3/PP.001/{ROMAN}/{YEAR}` via `insertOrIgnore` + `lockForUpdate()`, batas atas `999` (`4001`–`4999`) per bulan, reset per pergantian bulan/tahun. Terikat unik di DB via `doc_seq_type_unit_class_ym_unique` dan `uq_surat_persetujuans_nomor_surat`.
5. **Step 5 — Preliminary PDF Generation (`LetterIssuanceService.php:182-441`, `resources/views/surat/preliminary_pdf.blade.php`)**
   - Template memakai aset logo resmi `public/assets/img/logo-uin.png` (`113,441` bytes), kop FST UIN SMH Banten, data snapshot, serta ruang steril `.qr-placeholder-box` tanpa QR token.
   - `writeAndVerifyStagingFile()` menulis eksklusif (`fopen('xb')`, loop `fwrite`, `fflush`, `@fsync`, `fclose`, `filesize`, `hash_file`), lalu `publishStagingAtomically()` melakukan `@link()` tanpa overwrite (`O_EXCL`) dan memverifikasi SHA-256 ulang.
6. **Step 6 — Retry & Failure Handling (`LetterIssuanceService.php:67-325, 446-494`)**
   - Single-attempt explicit transaction (`beginTransaction()`/`commit()`/`rollBack()` berbatas `$initialTxLevel`).
   - State B mengembalikan existing document secara idempoten (`already_issued => true`).
   - State C & D fail-closed dengan pencatatan `ActivityLog` persisten di outer catch (di luar transaksi rollback).
   - Pada exception setelah publikasi (`FINAL_PUBLISHED` / `OUTCOME_UNKNOWN`), berkas final selalu dipertahankan dan dicatat `COMMIT_OUTCOME_UNKNOWN`. `surat:reconcile` bersifat *report-only*.
7. **Step 7 — Stage 5 Handoff Readiness (`SuratPersetujuan`, `InforArsipService::sendLetter():164-310`, `SuratResmiController:18-104`)**
   - Seluruh artifak input Stage 5 tersedia pada record `SuratPersetujuan` berstatus `disetujui_kaprodi`: `id`, `nomor_surat`, `approval_ref`, `source_document_id`, `idempotency_key`, `kaprodi_nama`, `kaprodi_nip`, `approved_at`, `preliminary_pdf_path`, `preliminary_pdf_hash`, plus `verifyFileIntegrity()`. Akses unduh mahasiswa tetap diblokir (`403`) hingga status `terbit`.

---

## 5. Acceptance Criteria Matrix (AC-01 – AC-13)

| ID | Acceptance Criteria | File & Method Terkait (Baris Aktual) | Test Verifikasi Aktual | Hasil Observasi | Status |
|---|---|---|---|---|---|
| **AC-01** | Approval authorization | `routes/web.php:294-302`, `RoleMiddleware.php:9-35`, `Kaprodi\SuratPersetujuanController.php` (`resolveKaprodiProdi:23-41`, `approve:139-147`, `reject:232-239`) | `Stage3WorkflowSuratPermohonanTest` (`test_T14`, `T23`, `T24`, `T25`), `Stage3AConcurrencyAndHardeningTest::test_04` | Non-kaprodi & lintas-prodi ditolak `403`; concurrent approve vs reject dimenangkan 1 worker | **PASS** |
| **AC-02** | Approval prerequisite | `LetterIssuanceService::issue():96-99`, `validateLetterCompleteness():493-570` | `Stage4OfficialNumberingAndPreliminaryPdfTest` (`test_10`, `test_11`, `test_12`), `Stage4CFailureInjectionTest` (`test_10`-`test_14`) | Status selain `disetujui_kaprodi`, snapshot kosong, dan NIP dummy/invalid ditolak (`LetterIssuanceException`) | **PASS** |
| **AC-03** | Administrative gate | `config/surat.php:17`, `LetterIssuanceService::verifyApprovalGate():477-485` | `Stage4OfficialNumberingAndPreliminaryPdfTest::test_09_approval_gate_disabled_menolak_penerbitan` | Saat `false` melempar `AdministrativeApprovalGateException`; preflight `GATE=false` | **PASS** |
| **AC-04** | Number uniqueness | `DocumentNumberService::generateNomorSuratMagang():42-100`, migrasi `2026_11_27_000001`, `2026_11_28_000005` (`uq_surat_persetujuans_nomor_surat`) | `Stage4OfficialNumberingAndPreliminaryPdfTest` (`test_01`-`test_08`), `Stage4CRealConcurrencyTest` (`scenario_c1`, `c3`) | Format `4XXX/...`, reset bulanan, batas `4999`, unik pada race initialization | **PASS** |
| **AC-05** | Concurrent issuance | `LetterIssuanceService::issue():88-92` (`lockForUpdate()`) | `Stage4CRealConcurrencyTest::test_scenario_c2_same_letter_concurrent_issuance`, `Stage4OfficialNumberingAndPreliminaryPdfTest::test_18` | 2 worker paralel pada surat sama menghasilkan tepat 1 nomor (`already_issued`: `[false, true]`) | **PASS** |
| **AC-06** | Idempotency | `LetterIssuanceService::issue():102-151` (State B + `hash_equals`) | `Stage4OfficialNumberingAndPreliminaryPdfTest::test_17`, `Stage4CFailureInjectionTest::test_r2_b` | Retry mengembalikan nomor, path, dan SHA-256 existing tanpa increment sequence | **PASS** |
| **AC-07** | PDF integrity | `LetterIssuanceService` (`writeAndVerifyStagingFile:331-389`, `publishStagingAtomically:396-441`, `verifyFileIntegrity:575-589`) | `Stage4OfficialNumberingAndPreliminaryPdfTest` (`test_15`, `test_16`, `test_24`, `test_25`), `Stage4CFailureInjectionTest` (`test_01`, `test_02`, `test_r3_d`) | File privat tersimpan di disk `local`; SHA-256 sesuai byte fisik; tampering & file hilang terdeteksi (State C) | **PASS** |
| **AC-08** | No overwrite | `LetterIssuanceService::publishStagingAtomically():406-423` (`file_exists` + `@link()` POSIX/NTFS `O_EXCL`) | `Stage4CFailureInjectionTest::test_r3_a_concurrent_publication_prevents_overwrite`, `test_r2_c` | File final eksisting tidak pernah tertimpa (`Overwrite dokumen resmi dilarang`) | **PASS** |
| **AC-09** | Transaction safety | `LetterIssuanceService::issue():67-325` (`beginTransaction`/`commit`/`rollBack` bounded `$initialTxLevel`) | `Stage4CFailureInjectionTest` (`test_06`-`test_08`, `test_r2_a`, `test_r3_b`, `test_r3_c`), `Stage4OfficialNumberingAndPreliminaryPdfTest` (`test_20`, `test_21`) | Kegagalan sebelum commit melakukan rollback bersih; metadata surat tetap `null` | **PASS** |
| **AC-10** | Reconciliation safety | `ReconcileLetterDocumentsCommand::handle():37-200` (5 kategori, report-only, exit `0`/`1`/`2`) | `Stage4CFailureInjectionTest` (`test_15`, `test_r1`, `test_r5_reconciliation_idempotency`), `Stage4CRealConcurrencyTest::test_scenario_r1` | 0 file dihapus dan 0 mutasi DB pada kondisi aktif maupun berulang | **PASS** |
| **AC-11** | Failure recovery | `LetterIssuanceService.php:271-296, 446-494` (persistent audit log, preserve final PDF, recovery-aware staging cleanup) | `Stage4CFailureInjectionTest` (`test_01`-`test_05`, `test_09`, `test_r2_c`, `test_r5_recovery_aware...`) | Audit State C/D persisten pasca rollback; final & staging terverifikasi tidak hilang saat dibutuhkan | **PASS** |
| **AC-12** | Regression | Seluruh test suite (`tests/Unit`, `tests/Feature`) pada `lintas_pgsql_testing` | Eksekusi langsung `php artisan test --env=testing` | **149 passed, 568 assertions, 0 failed, 0 errors (70.17s)** | **PASS** |
| **AC-13** | Stage 5 readiness | `preliminary_pdf.blade.php:279-291`, `SuratPersetujuan.php:31-85`, `InforArsipService::sendLetter():164-289`, `SuratResmiController.php:94-101` | `Stage4OfficialNumberingAndPreliminaryPdfTest` (`test_26`, `test_28`, `test_29`, `test_30`) | PDF tanpa QR token, metadata + SHA-256 siap, status tetap `disetujui_kaprodi`, akses mahasiswa `403` | **PASS** |

**Ringkasan Matrix:** **13 PASS / 0 FAIL / 0 NOT VERIFIED**

---

## 6. Authorization & Security Verification

- **Endpoint Mahasiswa (`routes/web.php:305-315`):** Dilindungi `['auth', 'role:mahasiswa']`. `SuratPermohonanController` selalu mengambil `Auth::user()->mahasiswaProfile` (`lines 24-34`), mengabaikan parameter identitas dari form, dan menerapkan IDOR filter `where('mahasiswa_id', $mahasiswa->id)` pada `show()` (`lines 242-245`).
- **Endpoint Kaprodi (`routes/web.php:294-302`):** Dilindungi `['auth', 'role:kaprodi']`. `Kaprodi\SuratPersetujuanController` memeriksa kepemilikan prodi (`resolveKaprodiProdi()`, `prodi_id` check -> `403`) pada `show()`, `approve()`, `reject()`, dan `previewPreliminaryPdf()`.
- **Proteksi Unduhan Surat Resmi (`SuratResmiController.php:65-104`):** Memblokir unduhan jika `infor_arsip.enabled === false` (`503`), bukan pemilik (`403`), atau status belum `'terbit'` (`403`), termasuk saat masih `'disetujui_kaprodi'` (terverifikasi `test_26`).
- **Private Storage & Path Safety:** PDF disimpan di disk `'local'` (`storage/app/private/preliminary_pdf/`) dengan `'serve' => false` dan tidak ada symlink `public/storage`. Nama berkas dibentuk di server dari `Str::slug($nomorSurat)` dan `$surat->approval_ref` (bukan input pengguna).
- **Administrative Gate & Kredensial:** `config('surat.issuance_gate_approved') === false`; tidak ada endpoint publik yang mengekspos `LetterIssuanceService::issue()` atau `IssuanceFaultSeam`.

---

## 7. Database and Filesystem Integrity

Verifikasi indeks aktual pada `lintas_pgsql_testing` (`pg_indexes`):
1. **`document_sequences`:**
   - `doc_seq_type_unit_class_ym_unique`: `UNIQUE (document_type, unit_code, classification_code, year, month)`.
2. **`surat_persetujuans`:**
   - `uq_active_surat_mitra`: `UNIQUE (mahasiswa_id, mitra_id) WHERE jenis_surat = 'surat_pengantar' AND status NOT IN ('ditolak_kaprodi', 'dibatalkan') AND mitra_id IS NOT NULL`.
   - `uq_active_surat_manual`: `UNIQUE (mahasiswa_id, lower(TRIM(BOTH FROM nama_instansi_tujuan))) WHERE jenis_surat = 'surat_pengantar' AND status NOT IN ('ditolak_kaprodi', 'dibatalkan') AND mitra_id IS NULL AND nama_instansi_tujuan IS NOT NULL`.
   - `uq_surat_persetujuans_nomor_surat`: `UNIQUE (nomor_surat) WHERE nomor_surat IS NOT NULL`.
   - `surat_persetujuans_approval_ref_unique`, `surat_persetujuans_idempotency_key_unique`, serta indeks hash `preliminary_pdf_hash` & `final_pdf_hash`.
3. **`concurrency_worker_readiness`:**
   - `uq_barrier_worker`: `UNIQUE (barrier_key, worker_id)`.
4. **Integritas Filesystem Lokal:**
   - Penulisan staging eksklusif `'xb'` + `fflush` + `@fsync` + `fclose` + `filesize` + `hash_file`.
   - Publikasi atomik `@link()` tanpa overwrite pada filesystem lokal yang sama.

---

## 8. Concurrency & Recovery Evidence

- **Stage 3A Independent PDO Concurrency (`Stage3AConcurrencyAndHardeningTest`):** Dua koneksi PDO independen memblokir pengajuan duplikat instansi manual maupun mitra terdaftar (`test_02`, `test_03`), serta mengunci approval vs rejection sehingga hanya 1 keputusan menang (`test_04`).
- **Stage 4C–4C.3 Real Multi-Process Concurrency (`Stage4CRealConcurrencyTest`):**
  - `C1`: Inisialisasi atomik sekuens baru (`last_number` 1 & 2, tepat 1 row sequence).
  - `C2`: Penerbitan bersamaan surat yang sama (`already_issued`: 1 false, 1 true; nomor & PDF identik).
  - `C3`: Penerbitan bersamaan 2 surat berbeda (nomor unik berurutan, file terpisah).
  - `C4`: Retry bersamaan pada surat State D (keduanya fail-closed, sequence tidak bertambah).
  - `R1`: Worker A ditahan tepat sebelum `COMMIT` dengan final PDF sudah terpublikasi via `link()`; Worker B (`surat:reconcile`) dijalankan pada proses & koneksi PostgreSQL terpisah, melaporkan `UNREFERENCED_FINAL` (exit code `2`) tanpa menghapus berkas; setelah barrier dibuka, Worker A `COMMIT` sukses dan SHA-256 valid.
- **Fault Injection (`Stage4CFailureInjectionTest`):** 28 skenario (termasuk R2-A, R2-B, R2-C `SIMULATED`, R3-A/B/C/D, R4 isolasi tanpa static hooks + random seed `1795850638`, R5 recovery-aware staging cleanup, R5 idempotency, R6 isolation) seluruhnya PASS.

---

## 9. Stage 5 Handoff Readiness

Tabel kesiapan payload dan artifak input untuk integrasi `InforArsipService` pada Stage 5:

| Komponen Input Stage 5 | Sumber di LINTAS | Kondisi Aktual |
|---|---|---|
| ID & Identitas Unik Surat | `SuratPersetujuan::$id`, `approval_ref`, `source_document_id`, `idempotency_key` | Terisi unik dan terindeks DB |
| Nomor Surat Resmi | `SuratPersetujuan::$nomor_surat` (`4XXX/Un.17/F.VI.J.3/PP.001/{ROMAN}/{YEAR}`) | Tersimpan unik pasca Stage 4 |
| Metadata Persetujuan Kaprodi | `kaprodi_user_id`, `kaprodi_nama`, `kaprodi_nip`, `approved_at` | Tersimpan saat Stage 3 approve; NIP tervalidasi 18/10 digit saat Stage 4 |
| Snapshot Identitas & Instansi | `mahasiswa_nama_snapshot`, `mahasiswa_nim_snapshot`, `prodi_nama_snapshot`, `fakultas_nama_snapshot`, `semester_berjalan_snapshot`, `nama_instansi_tujuan`, dll. | Tersimpan di DB & dirender ke PDF (lihat catatan `P2-FG-02` untuk sinkronisasi payload Stage 5) |
| Preliminary PDF Tanpa QR | Disk `'local'` (`storage/app/private/preliminary_pdf/...`), `preliminary_pdf_path` | Tersimpan privat; bebas `qr_token` |
| Checksum SHA-256 | `SuratPersetujuan::$preliminary_pdf_hash` & `LetterIssuanceService::verifyFileIntegrity()` | Cocok 64-char SHA-256 |
| Pembacaan File Internal | `Storage::disk(config('surat.storage_disk', 'local'))` di `InforArsipService::sendLetter():210-226` | Memverifikasi eksistensi file + `hash_equals` sebelum dispatch |

---

## 10. Full Regression Test Results

Seluruh pengujian dijalankan pada environment `testing` dengan database `lintas_pgsql_testing`:

| Command | Suite | Tests | Assertions | Passed | Failed | Errors | Skipped | Duration |
|---|---|---|---|---|---|---|---|---|
| `php artisan test --env=testing tests/Feature/Stage3WorkflowSuratPermohonanTest.php` | Stage 3 Workflow | 26 | 69 | 26 | 0 | 0 | 0 | 9.50s |
| `php artisan test --env=testing tests/Feature/Stage3AConcurrencyAndHardeningTest.php` | Stage 3A Concurrency & Hardening | 7 | 41 | 7 | 0 | 0 | 0 | 12.84s |
| `php artisan test --env=testing tests/Feature/Stage4OfficialNumberingAndPreliminaryPdfTest.php` | Stage 4/4B Numbering & PDF | 30 | 75 | 30 | 0 | 0 | 0 | 19.95s |
| `php artisan test --env=testing tests/Feature/Stage4CFailureInjectionTest.php` | Stage 4C–4C.3 Failure Injection | 28 | 121 | 28 | 0 | 0 | 0 | 17.97s |
| `php artisan test --env=testing --order-by=random --filter="Stage4CFailureInjectionTest"` | Stage 4C.3 Random Order (Seed `1795850638`) | 28 | 121 | 28 | 0 | 0 | 0 | 18.94s |
| `php artisan test --env=testing tests/Feature/Stage4CRealConcurrencyTest.php` | Stage 4C–4C.3 Real Concurrency | 5 | 52 | 5 | 0 | 0 | 0 | 12.75s |
| `php artisan test --env=testing` | **Full PHPUnit Regression Suite** (Unit + Security + Stage 2B–4C.3) | **149** | **568** | **149** | **0** | **0** | **0** | **70.17s** |

*(Catatan: File pengujian Stage 3A di repositori bernama `Stage3AConcurrencyAndHardeningTest.php`, bukan `Stage3AWorkflowAuditTest.php`; seluruh 7 test Stage 3A dieksekusi dan lulus 100%).*

---

## 11. Findings (P1 / P2 / P3)

### BLOCKER (P1): **0 Temuan**
Tidak ditemukan celah P1 yang menggagalkan AC-01 sampai AC-13 (tidak ada persetujuan tanpa otorisasi, tidak ada nomor duplikat, tidak ada overwrite/kehilangan dokumen pada alur normal, tidak ada bypass administrative gate, dan tidak ada kebocoran berkas privat).

### NON-BLOCKER (P2): **3 Temuan**

1. **`P2-FG-01` — Validasi Dini NIP Kaprodi saat Stage 3 Approval & Unused Dependency Injection**
   - **Lokasi:** `app/Http/Controllers/Kaprodi/SuratPersetujuanController.php:126, 154-155`
   - **Dampak:** Jika master `Prodi` belum memiliki `kaprodi_nip` dan relasi `dosen` kosong, `approve()` menyimpan `'-'`. `LetterIssuanceService::validateLetterCompleteness()` akan menolak penerbitan pada tahap berikutnya (aman/fail-closed), namun menyebabkan penundaan alur administratif sampai data master dilengkapi. Selain itu, parameter `InforArsipService $inforArsipService` pada `approve()` tidak digunakan.
   - **Tindakan (Owner: Backend Engineer, sebelum aktivasi produksi / Stage 5):** Validasi keberadaan NIP 18/10 digit pada profil Prodi sebelum `approve()`, dan bersihkan parameter tak terpakai pada `approve()`.

2. **`P2-FG-02` — `InforArsipService::sendLetter()` Masih Membaca Relasi Live Mahasiswa/Prodi untuk Sebagian Metadata Payload**
   - **Lokasi:** `app/Services/InforArsipService.php:212-214, 265-281`
   - **Dampak:** Payload Stage 5 (`applicant_name`, `applicant_reference`, `mahasiswa_nim`, `mahasiswa_nama`, `prodi_nama`) saat ini mengambil `$surat->mahasiswa?->nama_lengkap` / `$surat->prodi?->nama_prodi` alih-alih snapshot historis (`resolvedMahasiswaNama()`, `resolvedMahasiswaNim()`, `resolvedProdiNama()`). Juga terdapat fallback ke disk `'public'` warisan Stage 2A (`lines 212-214`).
   - **Tindakan (Owner: Backend Engineer, pada implementasi Stage 5):** Ganti field payload menjadi snapshot helpers `SuratPersetujuan` agar metadata API Infor-Arsip 100% konsisten dengan isi preliminary PDF, dan batasi disk hanya ke private storage.

3. **`P2-FG-03` — Pratinjau Kaprodi Belum Memverifikasi SHA-256 Pra-Stream & Belum Ada Trigger Terorkestrasi ke Stage 5**
   - **Lokasi:** `app/Http/Controllers/Kaprodi/SuratPersetujuanController.php:286-308`
   - **Dampak:** Endpoint pratinjau Kaprodi (`previewPreliminaryPdf`) memvalidasi otorisasi prodi dan keberadaan berkas privat, tetapi belum memanggil `LetterIssuanceService::verifyFileIntegrity()` sebelum mengembalikan respons PDF. Selain itu, `LetterIssuanceService::issue()` belum dipanggil dari controller/job mana pun (memang dikunci sampai Stage 5 & pembukaan gate).
   - **Tindakan (Owner: Backend Engineer, pada implementasi Stage 5):** Panggil `verifyFileIntegrity()` sebelum streaming preview Kaprodi dan hubungkan `LetterIssuanceService::issue()` ke job/orchestrator Stage 5 dengan tetap menjaga gate administratif.

---

## 12. Residual Risk Register (P3)

| ID | Risiko Sisa (P3) | Penjelasan & Mitigasi |
|---|---|---|
| **P3-01** | Portabilitas Hard Link (`link()`) | Publikasi atomik mensyaratkan `preliminary_pdf/staging` dan `preliminary_pdf` berada pada filesystem/mount point yang sama dan mendukung hard link (POSIX / NTFS). Migrasi ke object storage (S3) di masa depan harus mengganti mekanisme publikasi dengan *conditional PutObject*. |
| **P3-02** | Cakupan Simulasi `COMMIT` Ambigu | `R2-C` diuji melalui simulasi seam pada `onCommitBoundary` (`SIMULATED`), bukan pemutusan soket TCP fisik di tengah wire-protocol PostgreSQL. Kebijakan preservasi dan State B tetap valid menghadapi kedua kemungkinan hasil transaksi. |
| **P3-03** | Ketergantungan Write-Cache Host pada `fsync()` | `writeAndVerifyStagingFile()` memanggil `@fsync()`, tetapi ketahanan crash hardware (*power-loss*) bergantung pada konfigurasi write-back cache disk OS/hypervisor. |
| **P3-04** | Pertumbuhan Kandidat Audit (`UNREFERENCED_FINAL` / `ORPHAN_STAGING_CANDIDATE`) | Karena file pada outcome ambigu / error I/O publikasi dipertahankan demi *zero data loss*, operator wajib menjalankan `php artisan surat:reconcile` secara terjadwal (exit code `2` menandai kandidat audit). |

---

## 13. Final Decision

### **KEPUTUSAN FINAL GATE: CONDITIONAL GO — READY FOR STAGE 5**

**Ketentuan Keputusan:**
1. **Stage 5 (Integrasi API Infor-Arsip pada environment `development` / `testing`) DIIZINKAN untuk dimulai**, karena seluruh **13/13 Acceptance Criteria PASS**, **0 P1 Blocker**, full regression lulus **149 passed (568 assertions)**, dan gerbang administratif tetap dinonaktifkan (`false`).
2. **Penerbitan resmi di lingkungan `production` tetap DILARANG diaktifkan** (`OFFICIAL_LETTER_ISSUANCE_APPROVED=false`) hingga:
   - Seluruh 3 temuan `P2` (`P2-FG-01`, `P2-FG-02`, `P2-FG-03`) diselesaikan bersama implementasi/verifikasi Stage 5.
   - Pimpinan fakultas/dekanat memberikan persetujuan administratif tertulis untuk mengaktifkan gerbang penomoran resmi.
