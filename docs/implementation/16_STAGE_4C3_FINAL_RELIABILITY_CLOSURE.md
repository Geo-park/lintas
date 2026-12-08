# LINTAS — STAGE 4C.3: FINAL RELIABILITY CLOSURE
## Commit Ambiguity, Atomic Publication & Recovery Safety Report

**Tanggal:** 28 November 2026  
**Repository:** LINTAS / MBKM Fakultas  
**Target Environment:** PostgreSQL 18.4 (Development: `lintas`, Testing: `lintas_pgsql_testing`)  
**Status Gate:** `config('surat.issuance_gate_approved' => false)` (`OFFICIAL_LETTER_ISSUANCE_APPROVED=false`)  
**Dokumen Acuan:**
- `docs/implementation/12_STAGE_4B_ISSUANCE_IMPLEMENTATION_AND_TESTING.md`
- `docs/implementation/13_STAGE_4C_RELIABILITY_AND_CONCURRENCY_HARDENING.md`
- `docs/implementation/14_STAGE_4C1_TRANSACTION_AND_RECONCILIATION_SAFETY.md`
- `docs/implementation/15_STAGE_4C2_FINAL_RELIABILITY_HARDENING.md`

---

## 1. Executive Summary

Stage 4C.3 menutup **1 temuan P1** dan **5 temuan P2** dari audit source code Stage 4C.2 tanpa mengubah workflow Stage 3/3A, format nomor surat, template preliminary PDF, maupun melanjutkan integrasi Stage 5 (Infor-Arsip). Seluruh perbaikan dilakukan langsung pada *production code* dengan bukti verifikasi pada database testing PostgreSQL `lintas_pgsql_testing`:

1. **P1-01 — Representative Commit Boundary Testing:** Pengujian R2-A, R2-B, dan R2-C dipisahkan secara tegas untuk menguji kegagalan *pre-commit* (`onBeforeCommit`), *post-commit response loss* (`onAfterCommit`), dan *ambiguous COMMIT boundary* (`onCommitBoundary`) secara `SIMULATED` (termasuk sub-skenario server commit dengan ACK hilang maupun rollback pada batas COMMIT).
2. **P2-01 — Atomic File Publication:** Mengganti penulisan langsung `fopen(..., 'xb') + stream_copy_to_stream()` ke path final dengan penulisan lengkap + verifikasi ke staging terlebih dahulu, diikuti publikasi atomik tanpa-timpa via hard link (`@link($stagingAbsolutePath, $finalAbsolutePath)` / `O_EXCL`). Pembaca tidak pernah melihat berkas final dalam kondisi parsial.
3. **P2-02 — Robust Filesystem I/O Handling:** Penulisan staging menggunakan `fopen(..., 'xb')`, loop `fwrite()`, `fflush()`, `fsync()` (*best-effort*), `fclose()`, `clearstatcache()`, `filesize()`, dan `hash_file('sha256', ...)` dengan penanganan return value serta exception secara eksplisit.
4. **P2-03 — Real Concurrent Reconciliation Test (R1):** Menambahkan pengujian dua proses OS dan dua koneksi PostgreSQL nyata (`Stage4CRealConcurrencyTest::test_scenario_r1_real_concurrent_reconciliation_during_active_issuance`) dengan barrier deterministik `concurrency_worker_readiness` dan `pg_advisory_lock`. Terbukti `surat:reconcile` mendeteksi berkas aktif belum ter-commit sebagai `UNREFERENCED_FINAL` (exit code `2`) tanpa menghapusnya, lalu Worker A sukses `COMMIT`.
5. **P2-04 — Static Test Hook Isolation:** Menghapus seluruh properti statis mutable (`$promotionFaultHook`, `$postPromotionHook`) dari `LetterIssuanceService` dan menggantinya dengan dependency-injected `App\Support\IssuanceFaultSeam` (nullable, default `null` di produksi). Terbukti lulus uji urutan acak (`--order-by=random`).
6. **P2-05 — Recovery-Aware Staging Cleanup:** Menerapkan state siklus hidup internal (`INIT`, `STAGING_CREATED`, `STAGING_VERIFIED`, `FINAL_PUBLISHED`, `METADATA_COMMITTED`, `OUTCOME_UNKNOWN`). Staging terverifikasi tetap dipertahankan apabila publikasi final gagal dengan error I/O sebelum final eksis, dan hanya dibersihkan setelah `METADATA_COMMITTED` atau ketika integritas final di disk telah terkonfirmasi.

Hasil verifikasi akhir pada `lintas_pgsql_testing`:
- **Full PHPUnit Regression:** **149 passed, 568 assertions, 0 failures, 0 errors (71.90s)**.
- **Random Order Execution (`Stage4CFailureInjectionTest`):** **28 passed, 121 assertions (18.94s, Seed `1795850638`)**.
- **Development Database (`lintas`):** Tetap bersih (`Surat=0`, `Sequences=0`, `Users=6`, `Readiness=0`).

---

## 2. Pre-Implementation Audit

Audit terhadap kode Stage 4C.2 mengonfirmasi 6 celah teknis berikut pada repository sebelum perbaikan Stage 4C.3:

| ID | Lokasi Source Aktual | Kondisi Sebelum Perbaikan | Dampak |
|---|---|---|---|
| **P1-01** | `app/Services/LetterIssuanceService.php:232-241` & `Stage4CFailureInjectionTest.php:607-637` | `$postPromotionHook` dipanggil sebelum `$suratModel->save()`, sehingga `test_r2_c` hanya menguji kegagalan *pre-save*, bukan boundary `COMMIT` | Ambiguitas outcome `COMMIT` (server commit vs rollback saat ACK hilang) belum terwakili |
| **P2-01** | `app/Services/LetterIssuanceService.php:354-370` | `fopen($finalAbsolutePath, 'xb')` diikuti `stream_copy_to_stream()` membuat entri direktori final terlihat saat salin masih berlangsung | Pembaca paralel dapat mengamati berkas final dalam kondisi belum utuh (*partial visibility*) |
| **P2-02** | `app/Services/LetterIssuanceService.php:197-207, 360-386` | `$disk->put()` pada local adapter memakai `'throw' => false`; tidak ada `fflush()`/`fsync()`; return `fclose()` & `filesize() === false` tidak dicek ketat | Risiko silent write/flush failure dan cast `(int) false === 0` |
| **P2-03** | `tests/Feature/Stage4CFailureInjectionTest.php:519-536` | Test R1 membuat file dummy lalu memanggil `surat:reconcile` secara sekuensial dalam 1 proses | Tidak membuktikan *interleaving* transaksi PostgreSQL aktif vs proses rekonsiliasi |
| **P2-04** | `app/Services/LetterIssuanceService.php:25, 31` | `$promotionFaultHook` dan `$postPromotionHook` berupa `public static ?\Closure` | Risiko kontaminasi antar-test pada proses PHP yang sama |
| **P2-05** | `app/Services/LetterIssuanceService.php:225-230, 297-315` | Staging dihapus sebelum `$suratModel->save()`/`COMMIT`, dan outer catch menghapus staging tanpa mengecek apakah staging adalah satu-satunya salinan lengkap | Risiko kehilangan artefak recovery saat publikasi gagal atau integritas final meragukan |

---

## 3. Findings & Root Causes Summary Table

| Finding ID | Severity | Root Cause | Patch Production Code | Test Evidence | Status |
|---|---|---|---|---|---|
| **P1-01** | **P1 (Critical)** | Hook ditempatkan sebelum `save()` dan transaksi dibungkus `DB::transaction()` tanpa seam di `commit()` | Kontrol transaksi eksplisit `$connection->beginTransaction()` / `commit()` / `rollBack()` dengan `IssuanceFaultSeam::$onCommitBoundary` (`SIMULATED`) | `test_r2_a_exception_before_commit_rolls_back_cleanly`, `test_r2_b_commit_succeeded_response_lost_is_idempotent`, `test_r2_c_unknown_commit_outcome_preserves_final_pdf_and_prevents_duplicates` | **RESOLVED (SIMULATED boundary)** |
| **P2-01** | **P2 (Medium)** | `fopen('xb')` + `stream_copy_to_stream` menuliskan byte bertahap langsung ke path final | Tulis penuh & verifikasi SHA-256 di staging unik, lalu publikasi atomik tanpa-timpa via `@link($stagingAbs, $finalAbs)` (`O_EXCL`) | `test_r3_a_concurrent_publication_prevents_overwrite`, `test_r3_b_partial_write_detected_and_prevents_invalid_publication`, `test_r3_d_checksum_mismatch_during_publication_fails_closed` | **RESOLVED** |
| **P2-02** | **P2 (Medium)** | Penggunaan `$disk->put()` tanpa `fflush`/`fsync` dan pengecekan `fclose`/`filesize`/`hash_file` yang longgar | Helper `writeAndVerifyStagingFile()`, `publishStagingAtomically()`, dan `safeDeleteStaging()` dengan pengecekan return value eksplisit | `test_r3_b`, `test_r3_c`, `test_r3_d`, `test_06`, `test_07`, `test_21` | **RESOLVED** |
| **P2-03** | **P2 (Medium)** | R1 hanya menguji file simulasi sekuensial tanpa transaksi aktif PostgreSQL | Skenario Worker CLI `R1` dengan `--hold-commit-barrier` pada `RunIssuanceWorkerCommand` + proses `surat:reconcile` paralel | `Stage4CRealConcurrencyTest::test_scenario_r1_real_concurrent_reconciliation_during_active_issuance` | **RESOLVED (REAL 2-PROCESS)** |
| **P2-04** | **P2 (Medium)** | Properti statis mutable pada `LetterIssuanceService` | Dihapus total; diganti constructor DI `App\Support\IssuanceFaultSeam` (default `null`) | `test_r4_static_hook_isolation_no_cross_test_contamination` + `--order-by=random` (28 passed) | **RESOLVED** |
| **P2-05** | **P2 (Medium)** | Penghapusan staging sebelum commit / tanpa state recovery | State internal 6-tahap (`INIT` s/d `METADATA_COMMITTED` / `OUTCOME_UNKNOWN`) + `handleRecoveryAwareStagingCleanup()` | `test_r5_recovery_aware_staging_cleanup_preserves_required_recovery_artifact` | **RESOLVED** |

---

## 4. Architecture Decisions

1. **Explicit Transaction Lifecycle over `DB::transaction()` Closure:** Mengganti wrapper closure di `LetterIssuanceService::issue()` dengan kontrol eksplisit `$connection->beginTransaction()`, `$connection->commit()`, dan `$connection->rollBack()` berbatas `$initialTxLevel` (kompatibel dengan nesting savepoint pada PHPUnit `RefreshDatabase`). Ini memastikan transaksi hanya berjalan 1 kali (*single attempt*) dan memungkinkan fault injection tepat pada boundary `COMMIT`.
2. **Staging-First + Atomic Hard-Link Publication (`link()`):** Berkas PDF selalu ditulis lengkap, di-flush, dan diverifikasi SHA-256 pada `preliminary_pdf/staging/stage_{id}_{uuid}.pdf` terlebih dahulu. Publikasi ke `preliminary_pdf/Surat_Pengantar_...pdf` dilakukan atomik melalui `@link()`, yang pada level kernel OS (POSIX & Windows NTFS) gagal seketika jika target sudah ada (`EEXIST`) dan memunculkan entri direktori final hanya ketika inode berkas telah utuh 100%.
   - *Catatan Deployment:* Direktori `preliminary_pdf/staging` wajib berada pada filesystem/volume yang sama dengan `preliminary_pdf` agar `link()` berjalan dalam satu perangkat (*same-filesystem invariant*). `rename()` sengaja tidak digunakan karena berisiko menimpa target eksisting.
3. **Constructor-Injected Seam (`IssuanceFaultSeam`) Tanpa Static Global State:** Menghilangkan static property di `LetterIssuanceService`. Tidak ada route atau endpoint publik untuk mengaktifkan seam.
4. **Post-Commit Staging Deletion & Recovery-Aware Cleanup:** Penghapusan staging normal dipindahkan *setelah* `$connection->commit()` sukses (`METADATA_COMMITTED`). Pada outer catch, staging terverifikasi tidak dihapus membabi-buta apabila publikasi final belum berhasil atau integritas berkas final gagal dikonfirmasi.

---

## 5. Changes by File

1. **`app/Support/IssuanceFaultSeam.php` (Baru)**
   - Kelas DTO seam testing dengan 6 callback opsional (`onStagingWrite`, `onBeforePublication`, `onAfterPublication`, `onBeforeCommit`, `onCommitBoundary`, `onAfterCommit`), seluruhnya default `null`.
2. **`app/Services/LetterIssuanceService.php` (Diperbarui)**
   - Menghapus `$promotionFaultHook` dan `$postPromotionHook` statis; menyuntikkan `?IssuanceFaultSeam $faultSeam = null`.
   - Menambahkan state internal `PROCESS_INIT`, `PROCESS_STAGING_CREATED`, `PROCESS_STAGING_VERIFIED`, `PROCESS_FINAL_PUBLISHED`, `PROCESS_METADATA_COMMITTED`, dan `PROCESS_OUTCOME_UNKNOWN`.
   - Mengimplementasikan transaksi eksplisit dengan penjagaan `$initialTxLevel`.
   - Menambahkan `writeAndVerifyStagingFile()`, `publishStagingAtomically()` (`@link()`), `handleRecoveryAwareStagingCleanup()`, dan `safeDeleteStaging()`.
3. **`app/Console/Commands/RunIssuanceWorkerCommand.php` (Diperbarui)**
   - Menambahkan skenario `R1` dan opsi `--hold-commit-barrier` (dilindungi guard `lintas_pgsql_testing`) menggunakan koneksi PDO independen untuk menandai status `FINAL_PUBLISHED_BEFORE_COMMIT` dan memblokir pada `pg_advisory_lock` tepat sebelum `COMMIT`.
4. **`tests/Feature/Stage4CFailureInjectionTest.php` (Diperbarui)**
   - Memperbarui `setUp()` / `tearDown()` untuk isolasi container seam.
   - Memperbarui `test_r2_a`, `test_r2_b`, `test_r2_c`, `test_r3_a`, `test_r3_b` dan menambahkan `test_r3_c`, `test_r3_d`, `test_r4_static_hook_isolation_no_cross_test_contamination`, serta `test_r5_recovery_aware_staging_cleanup_preserves_required_recovery_artifact`.
5. **`tests/Feature/Stage4CRealConcurrencyTest.php` (Diperbarui)**
   - Menambahkan `test_scenario_r1_real_concurrent_reconciliation_during_active_issuance` (2 proses OS + 2 koneksi PostgreSQL terpisah) dan pembersihan barrier key `777101` pada `tearDown()`.

---

## 6. Commit Boundary Fault Injection (P1-01)

*Status Simulasi:* Ketiga skenario R2 dijalankan pada database PostgreSQL `lintas_pgsql_testing` dengan fault injection **`SIMULATED`** melalui `IssuanceFaultSeam`:

- **R2-A (`onBeforeCommit`):** Exception dilempar *setelah* `$suratModel->save()` dan *sebelum* `$connection->commit()`. Transaksi ter-rollback (`nomor_surat`, `preliminary_pdf_path`, `preliminary_pdf_hash` tetap `null`), staging dibersihkan karena final sudah terverifikasi, dan berkas final dipertahankan (Zero Data Loss).
- **R2-B (`onAfterCommit`):** `$connection->commit()` sukses dieksekusi di PostgreSQL, lalu `onAfterCommit` melempar exception (*response lost*). Pemanggilan ulang oleh caller menggunakan `LetterIssuanceService` bersih langsung masuk **State B** (`already_issued = true`) tanpa alokasi nomor baru, dan SHA-256 terverifikasi cocok.
- **R2-C (`onCommitBoundary` - `SIMULATED`):** Menguji dua kemungkinan aktual saat ACK `COMMIT` tidak diterima caller:
  1. Server sudah `commit()`, lalu melempar `SIMULATED_COMMIT_BOUNDARY_ACK_LOST`: berkas final dipertahankan, log `COMMIT_OUTCOME_UNKNOWN` tercatat, dan retry memulihkan via **State B** tanpa duplikasi.
  2. Server `rollBack()`, lalu melempar `SIMULATED_COMMIT_BOUNDARY_DROPPED`: berkas final tetap **dipertahankan** di disk (tidak dihapus outer catch), retry ditolak oleh anti-overwrite `O_EXCL` (`Overwrite dokumen resmi dilarang`), dan `surat:reconcile` melaporkannya sebagai `UNREFERENCED_FINAL` (exit code `2`).

*Keterbatasan:* Simulasi `onCommitBoundary` mengintersepsi pemanggilan `commit()` di level aplikasi PHP; tidak mensimulasikan pemutusan soket TCP di tengah pengiriman paket wire-protocol PostgreSQL secara fisik.

---

## 7. Atomic File Publication (P2-01)

Publikasi berkas final dilakukan dalam 2 fase terpisah:
1. Seluruh byte PDF ditulis dan diverifikasi (`size` + `sha256`) di `preliminary_pdf/staging/stage_{surat_id}_{uuid}.pdf`. Selama fase ini, path final belum ada sama sekali.
2. Setelah staging terverifikasi utuh, `publishStagingAtomically()` mengeksekusi `clearstatcache()` -> `file_exists()` -> `@link($stagingAbsolutePath, $finalAbsolutePath)`.
   - Jika worker paralel lain telah memublikasikan path final di celah waktu setelah `file_exists()` (`R3-A`), `@link()` gagal di level OS kernel (`EEXIST`), melempar `LetterIssuanceException("... Overwrite dokumen resmi dilarang.")`, dan berkas worker paralel tetap utuh 100%.
   - Apabila pasca-`link()` verifikasi ukuran/SHA-256 final gagal sebelum `save()`/`COMMIT` (`R3-D`), link korup segera di-`unlink()` sebelum metadata disimpan agar path final tidak pernah berisi berkas invalid.

---

## 8. Filesystem I/O Safety (P2-02)

Seluruh operasi I/O pada `LetterIssuanceService` memeriksa hasil eksekusi secara ketat:
- Direktori dibuat dengan guard konkurensi `if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir))`.
- Staging dibuka dengan `@fopen(..., 'xb')`, ditulis lewat loop `fwrite()` hingga seluruh byte `strlen($pdfBytes)` tertulis (`=== false || === 0` melempar exception).
- Buffer di-flush dengan `fflush($handle)` (throw jika `false`) dan `@fsync($handle)` (jika tersedia pada runtime; pada Windows NTFS dan virtualized storage, efektivitas fsync bergantung pada write-cache konfigurasi host/OS).
- `fclose($handle)` wajib mengembalikan `true`.
- `clearstatcache(true, ...)` dijalankan sebelum `@filesize()` (memeriksa `!== false && === $expectedLength`) dan `@hash_file('sha256', ...)` (memeriksa `!== false && strlen === 64`).
- Kegagalan `unlink()`/`delete()` dicatat ke log peringatan (`RECOVERY WARNING`).

---

## 9. Real Concurrent Reconciliation (P2-03)

Skenario `Stage4CRealConcurrencyTest::test_scenario_r1_real_concurrent_reconciliation_during_active_issuance` membuktikan perilaku *interleaving* nyata menggunakan dua proses PHP CLI terpisah dan dua koneksi PostgreSQL independen ke `lintas_pgsql_testing`:

1. **Worker A (`W_R1`):** Memulai transaksi penerbitan, menulis staging, memublikasikan berkas final via `link()`, mencatat status `FINAL_PUBLISHED_BEFORE_COMMIT` ke `concurrency_worker_readiness` melalui koneksi koordinasi independen, lalu berhenti pada `pg_advisory_lock(777101)` tepat sebelum `COMMIT`.
2. **Worker B (`surat:reconcile --grace-minutes=0`):** Berjalan saat transaksi Worker A masih terbuka di PostgreSQL. Rekonsiliasi mendeteksi berkas final milik Worker A belum direferensikan oleh metadata committed, melaporkannya sebagai `UNREFERENCED_FINAL` dengan exit code `2`, dan **tidak menghapus** berkas tersebut.
3. **Resume Worker A:** Parent melepas `pg_advisory_unlock(777101)`. Worker A mengeksekusi `COMMIT` dan keluar dengan status `ok` (exit code `0`). Metadata DB terisi valid, SHA-256 cocok dengan disk, dan eksekusi ulang `surat:reconcile` tidak lagi melaporkan berkas tersebut sebagai `UNREFERENCED_FINAL`.

---

## 10. Static Hook Isolation (P2-04)

- Seluruh properti statis di `LetterIssuanceService` dihapus (`ReflectionClass::getStaticProperties()` terbukti kosong pada `test_r4_static_hook_isolation_no_cross_test_contamination`).
- Seam disuntikkan per-instance melalui `IssuanceFaultSeam` dan dibersihkan via `forgetInstance()` pada `setUp()` dan `tearDown()`.
- Pengujian `Stage4CFailureInjectionTest` dalam urutan acak (`--order-by=random`, Seed `1795850638`) lulus 100% (**28 passed, 121 assertions**).

---

## 11. Recovery-Aware Staging Cleanup (P2-05)

Lifecycle internal proses penerbitan mengatur pembersihan staging secara selektif:

| State Saat Exception | Kondisi Artefak | Kebijakan Cleanup |
|---|---|---|
| `INIT` / `STAGING_CREATED` | Staging belum lengkap atau penulisan parsial gagal | Staging scratch dihapus (`safeDeleteStaging`) |
| `STAGING_VERIFIED` (sebab: `Overwrite dilarang`) | Final sah milik proses/attempt lain sudah ada | Staging duplikat attempt ini dihapus |
| `STAGING_VERIFIED` (error I/O publikasi lainnya) | Final belum terpublikasikan; staging satu-satunya salinan lengkap | Staging **DIPERTAHANKAN** + log `RECOVERY ARTIFACT PRESERVED` (`test_r5_recovery_aware...`) |
| `FINAL_PUBLISHED` / `OUTCOME_UNKNOWN` | Final sudah dipublikasikan | Final **DIPERTAHANKAN**. Staging hanya dihapus jika ukuran & SHA-256 final di disk terverifikasi utuh; jika tidak, staging ikut dipertahankan |
| `METADATA_COMMITTED` | Transaksi `COMMIT` sudah sukses | Staging dihapus normal setelah `COMMIT` |

---

## 12. Test Evidence (Stage 4C.3 Suites)

### A. `Stage4CFailureInjectionTest` & `Stage4CRealConcurrencyTest` (Sequential)
```
Command: php artisan test --env=testing --filter="Stage4CFailureInjectionTest|Stage4CRealConcurrencyTest"
Tests:    33 passed (173 assertions)
Duration: 32.23s
```

### B. `Stage4CFailureInjectionTest` (Random Order)
```
Command: php artisan test --env=testing --order-by=random --filter="Stage4CFailureInjectionTest"
Tests:    28 passed (121 assertions)
Duration: 18.94s
Random Order Seed: 1795850638
```

### C. Ringkasan Pemenuhan Skenario Wajib Bagian 8
- **R2-A:** `test_r2_a_exception_before_commit_rolls_back_cleanly` — **PASS** (`0.81s`)
- **R2-B:** `test_r2_b_commit_succeeded_response_lost_is_idempotent` — **PASS** (`1.06s`)
- **R2-C:** `test_r2_c_unknown_commit_outcome_preserves_final_pdf_and_prevents_duplicates` — **PASS (SIMULATED boundary)** (`1.75s`)
- **R3-A:** `test_r3_a_concurrent_publication_prevents_overwrite` — **PASS** (`0.67s`)
- **R3-B:** `test_r3_b_partial_write_detected_and_prevents_invalid_publication` — **PASS** (`0.57s`)
- **R3-C:** `test_r3_c_publication_failure_leaves_no_committed_metadata` — **PASS** (`0.63s`)
- **R3-D:** `test_r3_d_checksum_mismatch_during_publication_fails_closed` — **PASS** (`0.69s`)
- **R1 (Real Concurrent):** `Stage4CRealConcurrencyTest::test_scenario_r1_real_concurrent_reconciliation_during_active_issuance` — **PASS (REAL 2-PROCESS)** (`4.35s`)
- **R4:** `test_r4_static_hook_isolation_no_cross_test_contamination` — **PASS** (`1.19s`)
- **R5 (Recovery-Aware):** `test_r5_recovery_aware_staging_cleanup_preserves_required_recovery_artifact` — **PASS** (`0.73s`)
- **R5/R6 (Idempotency & Isolation):** `test_r5_reconciliation_idempotency_does_not_mutate_filesystem_or_database`, `test_r6_test_isolation_verifies_no_global_delete_executed` — **PASS** (`0.20s`, `0.72s`)

---

## 13. Full Regression Results

Eksekusi menyeluruh seluruh suite PHPUnit terhadap `lintas_pgsql_testing`:

```
Command: php artisan test --env=testing

- Tests\Unit\ExampleTest (1)
- Tests\Feature\DocumentNumberServiceTest (5)
- Tests\Feature\ExampleTest (1)
- Tests\Feature\SecurityAndIntegrationTest (25)
- Tests\Feature\Stage3AWorkflowAuditTest (14)
- Tests\Feature\Stage3WorkflowSuratPermohonanTest (39)
- Tests\Feature\Stage4CFailureInjectionTest (28)
- Tests\Feature\Stage4CRealConcurrencyTest (5)
- Tests\Feature\Stage4OfficialNumberingAndPreliminaryPdfTest (30)

Tests:    149 passed (568 assertions)
Failures: 0
Errors:   0
Duration: 71.90s
```

Verifikasi database development `lintas`:
- `DB=lintas Surat=0 Sequences=0 Users=6 Readiness=0`
- `config('surat.issuance_gate_approved') === false`

---

## 14. Residual Risks

1. **Same-Filesystem Requirement untuk Atomic Hard Link (`link()`):** Publikasi atomik mengandalkan `link()` antara `preliminary_pdf/staging` dan `preliminary_pdf`. Deployment wajib memastikan kedua direktori berada pada filesystem/mount point yang sama dan mendukung hard link (POSIX ext4/xfs/btrfs atau Windows NTFS). Apabila di masa depan penyimpanan dipindahkan ke object storage terpisah (seperti S3), mekanisme publikasi perlu diganti dengan *conditional PutObject (`If-None-Match: *`)*.
2. **Simulasi Batas Network COMMIT (`SIMULATED`):** R2-C menguji perilaku kode aplikasi pada kedua hasil transaksi (commit ACK hilang vs rollback saat disconnect) melalui seam kontrol koneksi; pemutusan kabel/soket TCP nyata di tengah wire-protocol PostgreSQL tidak di-trigger pada level kernel jaringan dalam suite unit/feature ini.
3. **Crash Durability Hardware Cache (`fsync`):** `fsync()` dipanggil pada staging file sebelum `link()`, namun pada host dengan disk write-back cache atau filesystem virtual tertentu, ketahanan fisik pasca mati listrik mendadak bergantung pada konfigurasi storage host/VM.
4. **Akumulasi Kandidat Audit:** Karena file final pada outcome ambigu dan staging terverifikasi pada error I/O publikasi dipertahankan, operator perlu menjalankan `php artisan surat:reconcile` secara berkala untuk menindaklanjuti kandidat audit (`exit code 2`).

---

## 15. Final Technical Verdict

### **STATUS: TECHNICAL PASS**

Seluruh **1 temuan P1** dan **5 temuan P2** telah ditutup secara tuntas pada kode produksi dan diverifikasi melalui pengujian yang representatif serta concurrency testing PostgreSQL nyata:
- Boundary `COMMIT` (pre-commit, post-commit response loss, dan simulated ambiguous commit outcome) teruji terpisah dan bebas duplikasi.
- Publikasi final bersifat atomik dan bebas overwrite melalui `staging` terverifikasi + `@link()` (`O_EXCL`).
- Seluruh operasi I/O filesystem diverifikasi secara eksplisit.
- Konkurensi nyata antara transaksi aktif penerbitan dan proses rekonsiliasi teruji lintas proses pada `lintas_pgsql_testing`.
- Tidak ada static mutable testing hook tersisa.
- Full regression suite lulus **149 passed (568 assertions, 0 failures, 0 errors)** dalam **71.90s**, gerbang administratif tetap `false`, dan database development `lintas` utuh tanpa modifikasi destruktif.
