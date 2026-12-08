# AUDIT ULANG STAGE 2A & 2B — POSTGRESQL-ONLY ARCHITECTURE & DATABASE VERIFICATION

**Target Audit:** Repository LINTAS / MBKM Fakultas (`C:\Users\subag\Documents\mbkm\mbkm_fakultas`)  
**Tanggal Audit:** 27 November 2026  
**Peran Auditor:** Senior Laravel Architect, PostgreSQL Database Engineer, & Application Security Auditor  
**Sifat Audit:** Read-Only terhadap source code, konfigurasi, dan database utama (`mbkm_fakultas`); pengujian destruktif & migrasi hanya dijalankan pada database PostgreSQL `18.4` testing terisolasi (`lintas_pgsql_testing`).

**Dokumen Acuan yang Dipelajari:**
1. [01_AUDIT_FONDASI_LINTAS.md](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/docs/audit/01_AUDIT_FONDASI_LINTAS.md) — **FOUND**
2. [02_AUDIT_WORKFLOW_SURAT_MANDIRI.md](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/docs/audit/02_AUDIT_WORKFLOW_SURAT_MANDIRI.md) — **FOUND**
3. [03_STAGE_2A_SECURITY_HARDENING.md](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/docs/implementation/03_STAGE_2A_SECURITY_HARDENING.md) — **FOUND**
4. [04_STAGE_2B_DATABASE_FOUNDATION.md](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/docs/implementation/04_STAGE_2B_DATABASE_FOUNDATION.md) — **FOUND**
5. [DOKUMENTASI_API_INFOR_ARSIP.md](file:///c:/Users/subag/Documents/mbkm/DOKUMENTASI_API_INFOR_ARSIP.md) — **FOUND**
6. [pondasi_integrasi.md](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/pondasi_integrasi.md) — **FOUND**

---

## 1. Executive Summary

Audit ini memverifikasi kesiapan LINTAS menggunakan **PostgreSQL sebagai satu-satunya database** (development, testing, dan production) serta menguji ulang fondasi Stage 2A dan Stage 2B secara empiris di **PostgreSQL 18.4** (`lintas_pgsql_testing`).

**Kesimpulan Utama:**
- **Fondasi Stage 2B & Keamanan Stage 2A secara desain kompatibel dengan PostgreSQL:** Seluruh 3 migrasi Stage 2B (`2026_11_28_000001`–`000003`), model `SuratPersetujuan` / `PengajuanMagang` / `InforArsipWebhookEvent`, `9/9` feature test Stage 2B (`52 assertions`), serta **5/5 skenario concurrency nyata pada PostgreSQL 18.4** (termasuk 2 proses OS paralel pada `infor_arsip_webhook_events`) **LULUS**.
- **Namun, LINTAS secara keseluruhan BELUM LULUS arsitektur PostgreSQL-only (BLOCKED untuk masuk Stage 3):**
  1. **[P0] Konfigurasi `.env` masih mengarah ke MySQL (`DB_CONNECTION=mysql`, port `3306`)**, `.env.testing` belum tersedia, dan `phpunit.xml` masih memakai SQLite `:memory:`.
  2. **[P0] `php artisan migrate:fresh` GAGAL di PostgreSQL 18.4 pada migrasi #23 (`2026_06_01_000001_update_dokumens_enum`)**: total **11 migrasi historis gagal syntax** (`9` akibat `ALTER TABLE ... MODIFY`, `2` akibat `UPDATE ... JOIN ... SET`).
  3. **[P0] 2 migrasi yang mem-bypass dengan `if (DB::getDriverName() === 'mysql')` merusak constraint PostgreSQL**: `users_role_check` di PostgreSQL **tetap menolak role `'kaprodi'` dan `'pembimbing_lapangan'`** (`SQLSTATE[23514]`), dan kolom `mahasiswa_profiles.user_id`, `dosens.user_id`, serta `pembimbing_lapangans.pengajuan_id` tetap `NOT NULL`.
  4. **[P1] `DocumentNumberServiceTest` (`4 failed`) dan `SecurityAndIntegrationTest` (`23 failed`) gagal ketika dijalankan di PostgreSQL nyata**, karena `test_05` memicu `users_role_check` (`'kaprodi'`), tes lain mengirim `mahasiswa_id = null` yang hanya lolos di skema tiruan SQLite `setUp()`, serta ketiadaan isolasi/cleanup antar-test di database persisten.

---

## 2. Database Architecture Verification

| Komponen | Ketentuan Arsitektur | Kondisi Aktual di Repository | Status |
|---|---|---|---|
| Database utama LINTAS | PostgreSQL tunggal (dev, test, prod) | `.env` mengarah ke `mysql` (`127.0.0.1:3306`, `mbkm_fakultas`); `phpunit.xml` mengarah ke `sqlite :memory:` | **MISMATCH (P0)** |
| Runtime PHP & driver PostgreSQL | Ekstensi `pdo_pgsql` & `pgsql` aktif, PostgreSQL server tersedia | `pdo_pgsql=YES`, `pgsql=YES`; PostgreSQL `18.4` (`5432`) & `13` (`5433`) aktif di host lokal | **READY** |
| Komunikasi LINTAS ↔ Infor-Arsip | Eksklusif melalui REST API (`IA-01..03`, `MB-01..03`), tanpa koneksi DB silang | Tidak ada koneksi silang ke `infor_arsip_dev` / `infor_arsip_testing` di kode maupun `config/database.php` | **MATCH** |
| Pengujian berbasis database nyata | Wajib diverifikasi di PostgreSQL terisolasi (bukan hanya SQLite/MySQL) | Stage 2B sebelumnya hanya diuji pada SQLite & MySQL `8.4.3`; audit ini menjalankan uji nyata pada `lintas_pgsql_testing` (PostgreSQL `18.4`) | **VERIFIED WITH BLOCKERS** |

---

## 3. PostgreSQL Configuration Audit

| File / Lokasi (`file:baris`) | Konfigurasi Aktual | Kesesuaian PostgreSQL-Only | Temuan / Catatan |
|---|---|---|---|
| `.env:2,24-27` | `DB_CONNECTION=mysql`, `DB_HOST=127.0.0.1`, `DB_PORT=3306`, `DB_DATABASE=mbkm_fakultas` | **MISMATCH (P0)** | Masih memakai MySQL; belum diubah ke `pgsql` (audit tidak mengubah `.env` secara otomatis). |
| `.env:31,39,41` | `SESSION_DRIVER=database`, `QUEUE_CONNECTION=database`, `CACHE_STORE=database` | **MATCH (mengikuti default DB)** | Mengikuti `DB_CONNECTION` selama `SESSION_CONNECTION`, `DB_QUEUE_CONNECTION`, dan `DB_CACHE_CONNECTION` tidak di-override. |
| `.env.testing` | Tidak ditemukan (`False`) | **MISSING (P1)** | Tidak ada konfigurasi terpisah untuk database testing PostgreSQL terisolasi (berbeda dengan `infor-arsip/.env.testing`). |
| `.env.example:24-29` | `DB_CONNECTION=sqlite`, komentar `# DB_PORT=3306` | **MISMATCH (P1)** | Template environment belum mencerminkan standar PostgreSQL (`pgsql`, port `5432`). |
| [phpunit.xml:26-32](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/phpunit.xml#L26-L32) | `CACHE_STORE=array`, `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:` | **MISMATCH (P0)** | Menjadikan SQLite `:memory:` sebagai default testing sehingga bug `NOT NULL`, `CHECK` constraint, dan `ALTER MODIFY` tersembunyi. |
| [config/database.php:20,87-100](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/config/database.php#L87-L100) | Koneksi `pgsql` tersedia (`port 5432`, `search_path => 'public'`, `sslmode => env('DB_SSLMODE', 'prefer')`); default fallback `'sqlite'` | **PARTIAL** | Koneksi `pgsql` sudah siap dipakai; `sslmode` di production sebaiknya disetel `require`/`verify-full` via `DB_SSLMODE`. |
| [config/queue.php:16,38-45,105-127](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/config/queue.php#L16-L127) | `default => database`, `batching.database` & `failed.database` memakai `env('DB_CONNECTION', 'sqlite')` | **MATCH** | Otomatis mengikuti `DB_CONNECTION=pgsql` saat `.env` beralih ke PostgreSQL; tabel `jobs`, `job_batches`, `failed_jobs`, `cache`, `cache_locks`, `sessions` lulus di PostgreSQL 18.4. |
| [routes/console.php:1-12](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/routes/console.php#L1-L12) | 3 Artisan command (`ClearDemoData`, `SyncPembimbingLapangan`, `ForceKelayakanSeminarReupload`) | **MATCH** | Tidak ada scheduler khusus DB; seluruh query pada command menggunakan Query Builder/`LOWER()`. |
| Model, Service, & Controller (`app/`) | `DocumentNumberService::generateNomorSuratMagang()` (`L53,60`) & `InforArsipVerificationController` (`L251,340,532`) memakai `DB::transaction` + `lockForUpdate()`; `SyncPembimbingLapangan` & `SkKolektifController` memakai `LOWER(email)`. Namun 8 controller memakai operator `'like'` (case-sensitive di PostgreSQL). | **PARTIAL (P2 pada `'like'`)** | Transaksi dan `lockForUpdate()` berjalan identik di PostgreSQL. Operator `'like'` pada pencarian Admin/Mitra/Pembimbing berubah menjadi *case-sensitive* di PostgreSQL kecuali memakai `ilike` atau `LOWER()`. |

---

## 4. Migration Compatibility Matrix (Seluruh 68 Migrasi)

Pengujian empiris pada `lintas_pgsql_testing` (PostgreSQL `18.4`) terhadap seluruh **68 file migrasi** menghasilkan rincian berikut:

| Kelompok / File Migrasi (`file:baris`) | Pola SQL / DDL | Hasil di PostgreSQL 18.4 | Masalah & Dampak | Klasifikasi |
|---|---|---|---|---|
| `0001_01_01_000000` s.d. `2026_04_30_063639` (22 migrasi awal) | Blueprint standar Laravel (`$table->enum()` → `varchar + CHECK`, FK `onDelete('cascade')`) | **PASS** (22/22) | Terbentuk 13 `CHECK` constraint berbasis daftar nilai awal (mis. `users_role_check`, `dokumens_jenis_dokumen_check`, `mitras_status_mou_check`, `pengajuan_magangs_status_pengajuan_check`). | Aman saat `up()`, berisiko saat diubah di migrasi berikutnya |
| [2026_06_01_000001_update_dokumens_enum.php:9,13](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/database/migrations/2026_06_01_000001_update_dokumens_enum.php#L9-L13) | `ALTER TABLE dokumens MODIFY jenis_dokumen ENUM(...)` | **FAIL** (`SQLSTATE[42601]`) | Syntax error di dekat `MODIFY`; menghentikan `migrate:fresh` sepenuhnya di migrasi #23. | **P0** |
| [2026_06_04_000001_update_mitras_status_mou_enum.php:9,14](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/database/migrations/2026_06_04_000001_update_mitras_status_mou_enum.php#L9-L14) | `ALTER TABLE mitras MODIFY status_mou ENUM(...)` | **FAIL** (`SQLSTATE[42601]`) | `mitras_status_mou_check` di PostgreSQL gagal menerima nilai `'expired'`. | **P0** |
| [2026_06_04_000002_update_pengajuan_dokumen_notifikasi_flow.php:35-36,59-60](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/database/migrations/2026_06_04_000002_update_pengajuan_dokumen_notifikasi_flow.php#L35-L60) | `ALTER TABLE pengajuan_magangs MODIFY ...` & `dokumens MODIFY ...` | **FAIL** (`SQLSTATE[42601]`) | Kolom pada `pengajuan_magangs` (`L11-33`) sempat bertambah sebelum gagal di `L35`, menyebabkan `notifikasis.target_url` (`L38-42`) terlewati dan status `'revisi'` ditolak `CHECK`. | **P0** |
| [2026_06_05_000001_update_dokumens_add_proposal_magang.php:9,14](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/database/migrations/2026_06_05_000001_update_dokumens_add_proposal_magang.php#L9-L14) | `ALTER TABLE dokumens MODIFY jenis_dokumen ENUM(...)` | **FAIL** (`SQLSTATE[42601]`) | Syntax error di PostgreSQL; `'proposal_magang'` gagal dimasukkan. | **P0** |
| [2026_06_07_000004_add_dibatalkan_status_to_pengajuan_magangs.php:10,15](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/database/migrations/2026_06_07_000004_add_dibatalkan_status_to_pengajuan_magangs.php#L10-L15) | `ALTER TABLE pengajuan_magangs MODIFY status_pengajuan ENUM(...)` | **FAIL** (`SQLSTATE[42601]`) | Status `'dibatalkan'` ditolak `pengajuan_magangs_status_pengajuan_check`. | **P0** |
| [2026_06_10_000001_phase1_master_data_foundation.php:72-77](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/database/migrations/2026_06_10_000001_phase1_master_data_foundation.php#L72-L77) | `if (DB::getDriverName() === 'mysql') { DB::statement("ALTER TABLE ... MODIFY ..."); }` | **SILENT MISMATCH (PASS palsu)** | Melewati perubahan di PostgreSQL: `users_role_check` tidak memuat `'pembimbing_lapangan'`, serta `mahasiswa_profiles.user_id`, `dosens.user_id`, dan `pembimbing_lapangans.pengajuan_id` tetap `NOT NULL`. | **P0** |
| [2026_06_10_000002_phase2_pembimbing_lapangan_login.php:42-58](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/database/migrations/2026_06_10_000002_phase2_pembimbing_lapangan_login.php#L42-L58) | `UPDATE tbl JOIN ... SET ...` | **FAIL** (`SQLSTATE[42601]`) | PostgreSQL tidak mendukung `UPDATE t JOIN ...`; wajib syntax ANSI/PG `UPDATE t SET ... FROM ...`. | **P0** |
| [2026_06_14_000001_extend_dokumens_for_kelayakan_kukerta.php:10,15](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/database/migrations/2026_06_14_000001_extend_dokumens_for_kelayakan_kukerta.php#L10-L15) | `ALTER TABLE dokumens MODIFY jenis_dokumen ENUM(...)` | **FAIL** (`SQLSTATE[42601]`) | Syntax error `MODIFY` di PostgreSQL. | **P0** |
| [2026_06_14_000002_add_pembimbing_target_to_bimbingan_formals.php:13,48](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/database/migrations/2026_06_14_000002_add_pembimbing_target_to_bimbingan_formals.php#L13-L48) | `ALTER TABLE bimbingan_formals MODIFY dosen_id BIGINT UNSIGNED NULL` | **FAIL** (`SQLSTATE[42601]`) | Syntax error `MODIFY` + `UNSIGNED` di PostgreSQL; `bimbingan_formals.dosen_id` tetap `NOT NULL`. | **P0** |
| [2026_06_16_000001_add_kukerta_jurnal_penilaian_files.php:39,44](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/database/migrations/2026_06_16_000001_add_kukerta_jurnal_penilaian_files.php#L39-L44) | `ALTER TABLE dokumens MODIFY jenis_dokumen ENUM(...)` | **FAIL** (`SQLSTATE[42601]`) | Kolom di `laporan_kukertas`/`kelayakan_seminars`/`penilaians` ter-alter, lalu gagal di `L39`. | **P0** |
| [2026_06_25_000003_backfill_kelayakan_seminar_relations.php:21-51](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/database/migrations/2026_06_25_000003_backfill_kelayakan_seminar_relations.php#L21-L51) | `UPDATE kelayakan_seminars ks JOIN ... SET ...` | **FAIL** (`SQLSTATE[42601]`) | Syntax `UPDATE ... JOIN` tidak valid di PostgreSQL. | **P0** |
| [2026_06_26_235900_relax_kelayakan_seminar_submission_columns.php:17,21](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/database/migrations/2026_06_26_235900_relax_kelayakan_seminar_submission_columns.php#L17-L21) | `ALTER TABLE kelayakan_seminars MODIFY ...` | **FAIL** (`SQLSTATE[42601]`) | Gagal sebelum menambahkan kolom `submitted_at` (`L26`). | **P0** |
| [2026_11_22_000003_add_kaprodi_role_to_users_table.php:10-18](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/database/migrations/2026_11_22_000003_add_kaprodi_role_to_users_table.php#L10-L18) | `if (DB::getDriverName() === 'mysql') { DB::statement("ALTER TABLE users MODIFY role ENUM(...,'kaprodi') ..."); }` | **SILENT MISMATCH (PASS palsu)** | Melewati PostgreSQL sehingga **`users_role_check` menolak insert `role = 'kaprodi'`** (`SQLSTATE[23514]`), memblokir total akun Kaprodi dan `DocumentNumberServiceTest::test_05`. | **P0** |
| 30 migrasi lain (`2026_06_01_000001_update_mitras...` s.d. `2026_11_27_000001`, termasuk `2026_11_22_000001`, `000002`, `2026_11_27_000001`) | Schema Builder Laravel standar (`Schema::create`, `Schema::table`, `foreignId`, `unique`) | **PASS** | Seluruhnya berjalan sukses di PostgreSQL 18.4; pada `2026_11_22_000002`, `jenis_surat`/`status`/`sync_status` menjadi `varchar` + `CHECK`. | Aman (perhatikan `after()` diabaikan oleh PostgreSQL) |
| **3 migrasi Stage 2B** (`2026_11_28_000001`, `000002`, `000003`) | Schema Builder standar + `->change()` + `Schema::getForeignKeys()` + `nullOnDelete()` | **PASS** (3/3 `up()` & `down()`) | Terverifikasi di PostgreSQL 18.4: `UNIQUE(event_id)`, `pengajuan_id`/`approval_ref`/`idempotency_key` nullable dengan `UNIQUE` tetap utuh, FK `ON DELETE SET NULL`. | **PASS** |

*Catatan teknis `Schema` PostgreSQL:* Clause `->after(...)` pada 15+ migrasi otomatis diabaikan oleh grammar PostgreSQL (posisi kolom di akhir tabel) tanpa error fungsional, kecuali bila ada kode yang bergantung pada urutan kolom fisik (`SELECT *`).

---

## 5. Stage 2B Schema & Model Audit (PostgreSQL 18.4)

Verifikasi langsung pada tabel hasil migrasi di `lintas_pgsql_testing`:

| Area | Kriteria Audit | Bukti Verifikasi PostgreSQL (`lintas_pgsql_testing`) | Status |
|---|---|---|---|
| **A. `SuratPersetujuan`** | Berdiri sendiri tanpa `pengajuan_id` | `pengajuan_id` (`bigint nullable=YES`), FK `surat_persetujuans_pengajuan_id_foreign` → `ON DELETE SET NULL` | **PASS** |
| | `approval_ref` & `idempotency_key` nullable sebelum approval | Keduanya `character varying nullable=YES` dengan `CONSTRAINT [u] surat_persetujuans_approval_ref_unique` dan `surat_persetujuans_idempotency_key_unique` (PostgreSQL membolehkan multi-`NULL` dan tetap menegakkan unik non-`NULL`). | **PASS** |
| | `jenis_surat = surat_pengantar`, tanpa enum baru | `CHECK (((jenis_surat)::text = ANY ((ARRAY['surat_pengantar','surat_keterangan','sk_magang','sk_seminar'])::text[])))` | **PASS** |
| | Snapshot mahasiswa, semester berjalan, instansi, penerima | 20 kolom baru hadir di PG (`nama_instansi_tujuan`, `alamat_instansi_tujuan`, `kota_instansi_tujuan`, `bidang_divisi`, `posisi_magang`, `kontak_instansi`, `email_instansi`, `nama_penerima_surat`, `jabatan_penerima_surat`, `tanggal_mulai`, `tanggal_selesai`, `deskripsi_kegiatan`, `mahasiswa_nim_snapshot`, `mahasiswa_nama_snapshot`, `prodi_nama_snapshot`, `fakultas_nama_snapshot`, `semester_berjalan_snapshot` `smallint`, `tahun_akademik_snapshot`), serta `fillIdentitySnapshot()` & `resolved*()` di `SuratPersetujuan.php:130-194`. | **PASS** |
| | Relasi historis tidak rusak | Menghapus `PengajuanMagang` mengeset `pengajuan_id = NULL` tanpa menghapus baris `SuratPersetujuan`. | **PASS** |
| **B. `PengajuanMagang`** | `surat_persetujuan_id` tersedia & FK aman | `surat_persetujuan_id` (`bigint nullable=YES`), FK `ON DELETE SET NULL`, relasi `suratPersetujuan()` (`PengajuanMagang.php:22`). | **PASS** |
| | `pengajuan_awal_id` tetap dipertahankan | `pengajuan_awal_id` (`bigint nullable=YES`), FK `ON DELETE SET NULL` tidak berubah. | **PASS** |
| **C. `InforArsipWebhookEvent`** | `event_id` UNIQUE di PostgreSQL | `CONSTRAINT [u] infor_arsip_webhook_events_event_id_unique: UNIQUE (event_id)` + test `SQLSTATE[23505]` lulus. | **PASS** |
| | Deduplikasi persisten via PostgreSQL (tanpa cache) | `claimWebhookEvent()` memakai `DB::transaction()` + `lockForUpdate()` langsung ke `infor_arsip_webhook_events`. | **PASS** |
| | Event identik `processed` → `200`, payload beda → `409`, retry aman | Terverifikasi di PostgreSQL 18.4 (`test_05`, `test_06`, `test_07`). | **PASS** |

*Catatan kecil P2 pada `claimWebhookEvent()` (`InforArsipVerificationController.php:625`):* Blok fallback `catch (QueryException)` memeriksa `$sqlState === '23000'` (kode MySQL/SQLite), sedangkan PostgreSQL memakai `23505`. Laravel 12 memetakan `23505` ke `UniqueConstraintViolationException` sehingga `catch (UniqueConstraintViolationException)` (`L620`) sudah menangani PostgreSQL dengan benar, namun menyertakan `'23505'` di `L625` disarankan untuk pertahanan berlapis.

---

## 6. Stage 2A Security Regression Audit (Konteks PostgreSQL)

Seluruh kontrol keamanan Stage 2A pada [InforArsipVerificationController.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/app/Http/Controllers/API/InforArsipVerificationController.php) dan [InforArsipService.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/app/Services/InforArsipService.php) tetap konsisten saat beralih ke PostgreSQL:
- **HMAC wajib & tanpa fallback Bearer:** `authorizeWebhookRequest()` (`L470-504`) hanya menerima `X-Infor-Arsip-Signature` (`HMAC-SHA256(rawBody)`) dan `X-Infor-Arsip-Timestamp` (±300 detik). Catatan: peningkatan ke `HMAC(timestamp . "." . rawBody)` tetap memerlukan kesepakatan kontrak lintas repo dengan Infor-Arsip ([DOKUMENTASI_API_INFOR_ARSIP.md:214,353](file:///c:/Users/subag/Documents/mbkm/DOKUMENTASI_API_INFOR_ARSIP.md#L214)).
- **SSRF & Kebocoran API Key:** `download_url` ditolak `422` (`L115-126`), `downloadFinalPdf()` + `validateTrustedUrl()` mengunci ke `{INFOR_ARSIP_ORIGIN}/api/v1/documents/{id}/download`, dan `allow_redirects => false` memblokir `3xx` lintas origin.
- **Retry & Penanganan Status:** `retry(..., throw: false)` hanya me-retry `ConnectionException`, `429`, dan `5xx` dengan `Idempotency-Key` tetap; timeout/`429`/`503`/hash mismatch IA-03 menjaga status `dikirim_ke_arsip` (`timeout`/`unknown`/`pending_delivery`) tanpa memicu penerbitan ulang atau `gagal_terbit` palsu.
- **Catatan Regresi Uji Stage 2A di PostgreSQL:** Ketika `SecurityAndIntegrationTest` dijalankan langsung terhadap skema migrasi nyata PostgreSQL, **23/36 tes gagal** karena `surat_persetujuans.mahasiswa_id` pada migrasi nyata bersifat `NOT NULL`, sedangkan fixture `SecurityAndIntegrationTest` mengisinya `null` (lolos di SQLite karena skema `setUp()` tiruan menulis `mahasiswa_id->nullable()`). Selain itu `DocumentNumberServiceTest` belum membersihkan tabel `document_sequences` antar-tes di DB persisten dan `test_05` gagal karena `users_role_check` menolak `'kaprodi'`.

---

## 7. PostgreSQL Migration Test Results

- **Database Testing Terisolasi:** `lintas_pgsql_testing` pada PostgreSQL `18.4` (`127.0.0.1:5432`), dibuat baru khusus audit (`EXISTED_BEFORE=NO`, terpisah dari `infor_arsip_dev`, `infor_arsip_testing`, `lab_data_sains`, dan `mbkm_fakultas` MySQL).
- **Full `migrate:fresh --force` (dari awal):** **FAIL** di migrasi #23 (`2026_06_01_000001_update_dokumens_enum`) dengan `SQLSTATE[42601]`.
- **Probe seluruh 68 file migrasi:** `22` migrasi awal + `35` migrasi lanjutan lulus (`2` di antaranya bypass tidak aman via `if (driver === 'mysql')`), **`11` migrasi gagal syntax** (`9` `ALTER TABLE ... MODIFY`, `2` `UPDATE ... JOIN`).
- **Migrasi Stage 2B (`2026_11_28_000001`–`000003`) & Rollback + Re-run:**
  - `up()` ketiga migrasi: **PASS**; struktur tabel, `UNIQUE`, `nullable`, dan FK `ON DELETE SET NULL` terverifikasi via `information_schema.columns` dan `pg_constraint`.
  - `Stage2BDatabaseAndDeduplicationTest` (`test_01`–`test_09`, termasuk `test_09` rollback `down()` lalu `up()` di PostgreSQL `18.4`): **`9 passed (52 assertions)`**, durasi `4.19s`.
- **Suite Lain pada PostgreSQL `18.4`:**
  - `DocumentNumberServiceTest`: **`1 passed, 4 failed`** (`test_02`–`04` akibat sisa data `document_sequences` tanpa reset antar-tes; `test_05` akibat `SQLSTATE[23514]` `users_role_check` menolak `'kaprodi'`).
  - `SecurityAndIntegrationTest`: **`13 passed, 23 failed`** (seluruh `test_07`, `15`, `23`, `25`, `26`, `27`, `34` dll. tanpa insert `surat_persetujuans` lulus; 23 test gagal karena `SQLSTATE[23502]` `mahasiswa_id` `NOT NULL` pada skema nyata dan ketidakadaan cleanup antar-test).

---

## 8. PostgreSQL Concurrency Test Results

Dijalankan menggunakan script terpisah terhadap **PostgreSQL 18.4 nyata (`lintas_pgsql_testing`)** dengan 2 proses OS paralel (`Start-Job`) serta manipulasi state DB nyata:

| Skenario Concurrency PostgreSQL 18.4 | Eksekusi & Mekanisme | Hasil Empiris Aktual | Status |
|---|---|---|---|
| **1. Dua webhook paralel `event_id` sama** | 2 proses PHP paralel (`parallel_1`, `parallel_2`) mengirim `POST /api/v1/infor-arsip/webhook/document-failed` bersamaan (`evt-pg-parallel-01`) | `parallel_1`: `200` (`Status kegagalan dicatat.`); `parallel_2`: `200` (`idempotent: true`). Hanya **1 baris** tercatat di `infor_arsip_webhook_events`, zero double processing. | **PASS** |
| **2. Dua webhook `event_id` sama, payload berbeda** | Request kedua memakai `evt-pg-parallel-01` dengan `failure_code` berbeda | `CASE2_CONFLICT: status=409 conflicts=1 proc_status=processed` (ditolak `409 Conflict`, status asli tetap `'processed'`). | **PASS** |
| **3. Worker berhenti sebelum finalisasi (<120s)** | Baris `'processing'` berusia 10 detik (`evt-pg-crash-01`), lalu request kedua masuk | `CASE3_CRASH_INFLIGHT: status=503 surat_status=dikirim_ke_arsip` (tidak terjadi eksekusi ganda). | **PASS** |
| **4. Worker berjalan > 120 detik (stale takeover)** | Baris `'processing'` dengan `updated_at` 130 detik lalu (`evt-pg-stale-01`), lalu webhook masuk | `CASE4_STALE_TAKEOVER: status=200 attempts=2 proc_status=processed surat_status=gagal_terbit` (recovery otomatis aman). | **PASS** |
| **5. Pemrosesan ulang setelah timeout / `failed_transient`** | Baris `failed_transient` (`503`, `attempt_count=1`) di-retry dengan `evt-pg-timeout-01` identik | `CASE5_TRANSIENT_RETRY: status=200 attempts=2 proc_status=processed` | **PASS** |

---

## 9. Data Preservation & Rollback Risks

1. **Rollback Migrasi Stage 2B (`2026_11_28_000001`–`000003`):**
   - `2026_11_28_000002::down()` hanya mengembalikan `NOT NULL` pada `pengajuan_id`, `approval_ref`, dan `idempotency_key` apabila tidak ada baris bernilai `NULL`. Namun, `down()` tetap **menghapus 20 kolom tujuan/snapshot** (`nama_instansi_tujuan`, `mahasiswa_nim_snapshot`, `semester_berjalan_snapshot`, dll.) jika dieksekusi setelah ada data mandiri!
   - `2026_11_28_000001::down()` melakukan `Schema::dropIfExists('infor_arsip_webhook_events')` yang akan **menghapus seluruh riwayat deduplikasi webhook** jika di-rollback di production.
   - `2026_11_28_000003::down()` menghapus kolom `pengajuan_magangs.surat_persetujuan_id` (memutus tautan SK Magang baru ke surat resmi).
   - **Rekomendasi:** Terapkan kebijakan **forward-only migration** di staging/production serta wajib `pg_dump` sebelum menjalankan migrasi atau rollback apa pun.
2. **Risiko `down()` pada Migrasi Historis:**
   - `2026_06_14_000002:48` (`ALTER TABLE bimbingan_formals MODIFY dosen_id ... NOT NULL`) dan migrasi pengurangan nilai `ENUM` (`2026_06_01_000001:13`, `2026_06_04_000001:14`, `2026_06_04_000002:59-60`, `2026_06_07_000004:15`, `2026_06_14_000001:15`, `2026_06_16_000001:44`) akan gagal atau merusak data jika ada baris dengan nilai baru (`'kaprodi'`, `'dibatalkan'`, `'expired'`, `dosen_id = NULL`).
3. **Risiko `cascadeOnDelete` Historis:**
   - `surat_persetujuans.mahasiswa_id` (`2026_11_22_000002:15`), `status_histories`, `dokumens`, `logbooks`, `penilaians`, `kelayakan_seminars`, dan `activity_logs` masih memakai `cascadeOnDelete` terhadap `users` / `mahasiswa_profiles` / `pengajuan_magangs`. Penghapusan permanen user/mahasiswa akan menghapus arsip surat dan audit log.

---

## 10. Temuan P0 / P1 / P2

| ID | Severity | Temuan | Bukti `file:baris` | Dampak |
|---|---|---|---|---|
| **PG-P0-01** | **P0** | **11 Migrasi Memakai Raw SQL MySQL (`MODIFY ENUM` / `MODIFY NULL` / `UPDATE JOIN`):** Gagal dengan `SQLSTATE[42601]` saat dijalankan di PostgreSQL 18.4. | `2026_06_01_000001:9,13`; `2026_06_04_000001:9,14`; `2026_06_04_000002:35-36,59-60`; `2026_06_05_000001:9,14`; `2026_06_07_000004:10,15`; `2026_06_10_000002:42-58`; `2026_06_14_000001:10,15`; `2026_06_14_000002:13,48`; `2026_06_16_000001:39,44`; `2026_06_25_000003:21-51`; `2026_06_26_235900:17,21` | `php artisan migrate:fresh` berhenti di migrasi #23; database PostgreSQL tidak dapat dibangun dari nol. |
| **PG-P0-02** | **P0** | **Silent Bypass MySQL-Only pada `users.role` & Kolom Nullable:** `if (DB::getDriverName() === 'mysql')` melompati update `CHECK` constraint `users_role_check` dan nullability di PostgreSQL. | `2026_06_10_000001:72-77`; `2026_11_22_000003:10-18` | Role `'kaprodi'` dan `'pembimbing_lapangan'` **ditolak PostgreSQL** (`SQLSTATE[23514]`); `mahasiswa_profiles.user_id`, `dosens.user_id`, `pembimbing_lapangans.pengajuan_id` tetap `NOT NULL`. |
| **PG-P0-03** | **P0** | **Konfigurasi Lingkungan & Test Suite Masih MySQL/SQLite:** `.env` mengarah ke `mysql` (`3306`), `phpunit.xml` mengarah ke `sqlite :memory:`, dan `.env.testing` belum ada. | `.env:24-27`; `phpunit.xml:27-28`; `.env.example:24-29` | Mengaburkan inkompatibilitas PostgreSQL saat development dan CI/testing. |
| **PG-P1-01** | **P1** | **Test Suite `SecurityAndIntegrationTest` & `DocumentNumberServiceTest` Tidak Kompatibel dengan Skema Migrasi Nyata PostgreSQL:** `setUp()` tiruan mengizinkan `surat_persetujuans.mahasiswa_id = NULL` (nyatanya `NOT NULL`) dan tidak membersihkan data antar-tes pada DB persisten (`23 failed` & `4 failed` di PG). | `tests/Feature/SecurityAndIntegrationTest.php:110`; `database/migrations/2026_11_22_000002_create_surat_persetujuans_table.php:15`; `tests/Feature/DocumentNumberServiceTest.php:16-91` | Test hijau di SQLite `:memory:`, tetapi gagal di PostgreSQL nyata. |
| **PG-P1-02** | **P1** | **Migrasi Parsial Tanpa Transaksi DDL Aman pada Migrasi Lama:** Migrasi `2026_06_04_000002`, `2026_06_10_000002`, dan `2026_06_16_000001` melakukan sebagian `Schema::table` sebelum gagal di `DB::statement`, meninggalkan skema setengah jalan bila diulang. | `2026_06_04_000002:11-42`; `2026_06_10_000002:12-58`; `2026_06_16_000001:12-40` | Risiko skema tidak konsisten saat migrasi gagal di tengah. |
| **PG-P2-01** | **P2** | **Operator `like` Bersifat Case-Sensitive di PostgreSQL:** Pencarian nama/email/instansi pada 8 controller memakai `'like'` biasa, berbeda dengan perilaku `utf8mb4_unicode_ci` di MySQL. | `MasterDosenController.php:21`; `MasterMahasiswaController.php:25`; `MasterPembimbingLapanganController.php:18`; `MitraController.php:18-21`; `RekapitulasiNilaiController.php:90-99`; `UserController.php:26-29`; `Mahasiswa/MitraController.php:16-18`; `Pembimbing/MahasiswaController.php:17-18` | Pencarian huruf kecil tidak menemukan teks berhuruf kapital di PostgreSQL. |
| **PG-P2-02** | **P2** | **Fallback SQLSTATE & `cascadeOnDelete` Historis:** `claimWebhookEvent()` fallback `catch (QueryException)` hanya mengecek `'23000'` (belum `'23505'` PG), serta FK `surat_persetujuans.mahasiswa_id` & `activity_logs.user_id` memakai `cascadeOnDelete`. | `app/Http/Controllers/API/InforArsipVerificationController.php:625`; `2026_11_22_000002:15`; `2026_04_30_063639:10` | Risiko penangkapan error non-standard jika driver berubah; penghapusan akun dapat menghapus arsip surat/audit log. |

---

## 11. Rekomendasi Perbaikan Berurutan (Sebelum Stage 3)

1. **Langkah 1 — Perbaikan Migrasi Kompatibel PostgreSQL (P0):**
   - Buat/perbaiki mekanisme migrasi agar 100% berjalan di PostgreSQL (tanpa mengubah kontrak bisnis):
     - Ganti seluruh `ALTER TABLE ... MODIFY ... ENUM(...)` dengan migrasi lintas-driver: pada `pgsql`, drop constraint `CHECK` lama (`ALTER TABLE ... DROP CONSTRAINT IF EXISTS ..._check`) lalu tambahkan `CHECK` constraint baru atau konversi ke `varchar` tervalidasi di aplikasi.
     - Ganti `ALTER TABLE ... MODIFY col ... NULL` dengan `Schema::table(..., fn($t) => $t->...->nullable()->change())`.
     - Ganti `UPDATE t JOIN ... SET ...` (`2026_06_10_000002` & `2026_06_25_000003`) dengan syntax query builder atau `UPDATE ... SET ... FROM ...` khusus `pgsql` vs `mysql` (atau Query Builder standar yang portabel).
     - Pastikan `users_role_check`, `dokumens_jenis_dokumen_check`, `mitras_status_mou_check`, `pengajuan_magangs_status_pengajuan_check`, `mahasiswa_profiles.user_id`, `dosens.user_id`, `pembimbing_lapangans.pengajuan_id`, dan `bimbingan_formals.dosen_id` benar-benar ter-update di PostgreSQL!
2. **Langkah 2 — Penyelarasan Konfigurasi PostgreSQL-Only (P0):**
   - Setelah skema PostgreSQL diverifikasi clean, arahkan `.env`, `.env.example`, `.env.testing` (memakai database PostgreSQL testing terisolasi `lintas_pgsql_testing`), dan `phpunit.xml` ke `pgsql` (port `5432`).
3. **Langkah 3 — Refactor Test Suite untuk PostgreSQL Nyata (P1):**
   - Gunakan `RefreshDatabase` / migrasi nyata PostgreSQL pada seluruh feature test (`DocumentNumberServiceTest`, `SecurityAndIntegrationTest`, `Stage2BDatabaseAndDeduplicationTest`) dan lengkapi fixture wajib seperti `mahasiswa_id` agar skema uji 100% identik dengan production PostgreSQL.
4. **Langkah 4 — Perbaikan Pencarian `ilike` & Pertahanan Berlapis (P2):**
   - Gunakan helper pencarian *case-insensitive* (`ilike` di PostgreSQL atau `LOWER(col) LIKE LOWER(?)`) pada 8 controller terkait, tambahkan `'23505'` di `claimWebhookEvent()`, dan evaluasi kebijakan retensi (`restrictOnDelete`/`softDeletes`) untuk arsip surat & audit log.
5. **Langkah 5 — Evaluasi Ulang Sebelum Stage 3:**
   - Jalankan ulang `php artisan migrate:fresh --force` dan seluruh test suite di `lintas_pgsql_testing` hingga **100% PASS**, baru mulai implementasi workflow Stage 3.

---

## 12. Bukti `file:baris` dan Command Pengujian

- **Pemeriksaan Konfigurasi & Ekstensi:**
  - `.env:2,24-27,31,39,41`, `phpunit.xml:26-32`, `config/database.php:20,87-100`, `config/queue.php:16,38-45,105-127`, `config/session.php:21,76,89`
  - `php -r "echo 'pdo_pgsql='.(extension_loaded('pdo_pgsql')?'YES':'NO')..."` → `pdo_pgsql=YES`, `pgsql=YES`, PostgreSQL `18.4` (`5432`).
- **Migrasi PostgreSQL Terisolasi (`lintas_pgsql_testing`):**
  - `php artisan migrate:fresh --force` (`DB_CONNECTION=pgsql`, `DB_DATABASE=lintas_pgsql_testing`) → `22` migrasi lulus, lalu **FAIL** pada `database/migrations/2026_06_01_000001_update_dokumens_enum.php:9` (`SQLSTATE[42601]`).
  - Probe 46 migrasi tersisa → `11 FAIL`, `35 PASS` (`2` silent mismatch di `2026_06_10_000001:72-77` & `2026_11_22_000003:10-18`; `3/3` migrasi Stage 2B `2026_11_28_000001`–`000003` **PASS**).
- **Feature Tests pada PostgreSQL `18.4` (`lintas_pgsql_testing`):**
  - `php artisan test tests/Feature/Stage2BDatabaseAndDeduplicationTest.php` → **`9 passed (52 assertions)`** (`4.19s`).
  - `php artisan test tests/Feature/DocumentNumberServiceTest.php` → **`4 failed, 1 passed (6 assertions)`** (`1.61s`, `users_role_check` menolak `'kaprodi'` + ketiadaan reset tabel).
  - `php artisan test tests/Feature/SecurityAndIntegrationTest.php` → **`23 failed, 13 passed (35 assertions)`** (`7.69s`, `SQLSTATE[23502]` `mahasiswa_id NOT NULL`).
- **Concurrency Tests pada PostgreSQL `18.4` (`lintas_pgsql_testing`):**
  - Eksekusi paralel 2 job OS (`Start-Job`) pada `POST /api/v1/infor-arsip/webhook/document-failed` (`evt-pg-parallel-01`) → `parallel_1: 200`, `parallel_2: 200 (idempotent: true)`.
  - Skenario konflik (`409`), crash in-flight (`503`), stale >120s takeover (`200`, `attempts=2`), dan retry pasca-`failed_transient` (`200`, `attempts=2`) → **5/5 PASS**.

---

## 13. Kesimpulan

**Status Kesimpulan: BLOCKED** *(untuk transisi penuh ke arsitektur PostgreSQL-only & memulai Stage 3).*

- **Sudah Terbukti Aman di PostgreSQL 18.4:** Fondasi **Stage 2B** (`infor_arsip_webhook_events`, `surat_persetujuans` mandiri & snapshot, `pengajuan_magangs.surat_persetujuan_id`), **Stage 2A** security controls, serta **5/5 skenario concurrency nyata** berjalan penuh dan konsisten di PostgreSQL `18.4`.
- **Alasan Status BLOCKED:** Terdapat **3 blocker P0** pada konfigurasi dan migrasi historis (`migrate:fresh` gagal di 11 migrasi, `users_role_check` menolak `'kaprodi'` & `'pembimbing_lapangan'`, `.env` & `phpunit.xml` masih MySQL/SQLite) serta kegagalan regresi `DocumentNumberServiceTest` / `SecurityAndIntegrationTest` pada skema PostgreSQL nyata. **Stage 3 tidak boleh dimulai sebelum seluruh temuan P0/P1 PostgreSQL pada Bagian 10–11 diselesaikan dan diverifikasi lulus penuh di `lintas_pgsql_testing`.**
