# LINTAS — STAGE 2C: POSTGRESQL REMEDIATION

**Repository:** LINTAS / MBKM Fakultas (`c:\Users\subag\Documents\mbkm\mbkm_fakultas`)  
**Tanggal:** 27 November 2026  
**Acuan Utama:** [05_AUDIT_POSTGRESQL_COMPATIBILITY.md](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/docs/audit/05_AUDIT_POSTGRESQL_COMPATIBILITY.md)  
**Target Runtime Teruji:** PostgreSQL `18.4` (`127.0.0.1:5432`, database testing terisolasi `lintas_pgsql_testing`)

---

## 1. Perubahan File

### A. Helper & Application Layer
1. **Baru:** [MigrationSchemaHelper.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/app/Support/MigrationSchemaHelper.php) (`L1-L124`)
   - `transactional()` (`L12-L20`): Membungkus DDL+DML dalam `DB::transaction(...)` saat driver `pgsql` sehingga kegagalan migrasi tidak meninggalkan skema parsial.
   - `updateEnumColumn()` (`L27-L84`): Memperbarui `CHECK` constraint dan tipe kolom di PostgreSQL (`DROP CONSTRAINT`, `ALTER COLUMN ... TYPE VARCHAR(255)`, `SET/DROP NOT NULL`, `SET DEFAULT`, `ADD CONSTRAINT ... CHECK`) serta tetap mendukung `ALTER TABLE ... MODIFY ... ENUM(...)` pada driver `mysql`.
   - `setColumnNullable()` (`L89-L106`): Mengubah nullability via `ALTER TABLE ... ALTER COLUMN ... DROP/SET NOT NULL` di PostgreSQL.
   - `updateWithJoin()` (`L111-L123`): Menjalankan sintaks `UPDATE ... FROM ...` di PostgreSQL/SQLite vs `UPDATE ... JOIN ...` di MySQL.
2. **Diperbarui:** [InforArsipVerificationController.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/app/Http/Controllers/API/InforArsipVerificationController.php#L622-L628) (`L622-L628`)
   - Menutup temuan P2 pada `claimWebhookEvent()`: blok fallback `catch (QueryException $e)` kini memeriksa `in_array($sqlState, ['23000', '23505'], true)` untuk melindungi race condition `UNIQUE(event_id)` di PostgreSQL (`23505`) maupun MySQL (`23000`).

### B. 13 Migrasi yang Diremediasi
Seluruh 11 migrasi bersintaks MySQL + 2 migrasi yang sebelumnya melewati PostgreSQL dengan `if (DB::getDriverName() === 'mysql')` telah diperbarui memakai `MigrationSchemaHelper` (tanpa menghapus nilai enum historis atau mengubah aturan bisnis). Rincian lengkap pada Bagian 2.

### C. Konfigurasi PostgreSQL & Testing Terisolasi
1. **Diperbarui:** [.gitignore](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/.gitignore#L4) (`L4`) — Menambahkan `.env.testing` agar konfigurasi testing lokal tidak ter-commit.
2. **Baru (lokal, gitignored):** `.env.testing` — Dikonfigurasi ke PostgreSQL testing terisolasi (`DB_CONNECTION=pgsql`, `DB_HOST=127.0.0.1`, `DB_PORT=5432`, `DB_DATABASE=lintas_pgsql_testing`, `CACHE_STORE=array`, `QUEUE_CONNECTION=sync`, `SESSION_DRIVER=array`, `MAIL_MAILER=array`).
3. **Diperbarui:** [.env.example](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/.env.example#L24-L30) (`L24-L30`) — Distandarkan ke `DB_CONNECTION=pgsql`, `DB_HOST=127.0.0.1`, `DB_PORT=5432`, `DB_DATABASE=lintas`, `DB_USERNAME=postgres`, `DB_SSLMODE=prefer`.
4. **Diperbarui:** [phpunit.xml](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/phpunit.xml#L27-L31) (`L27-L31`) — Mengganti SQLite `:memory:` ke `DB_CONNECTION=pgsql`, `DB_HOST=127.0.0.1`, `DB_PORT=5432`, `DB_DATABASE=lintas_pgsql_testing` tanpa menyimpan password di file ter-track Git.
5. **`.env` utama tidak diubah:** Mematuhi batasan Stage 2C B.5, `.env` utama (`DB_CONNECTION=mysql`, `DB_DATABASE=mbkm_fakultas`) tetap dipertahankan sampai database target PostgreSQL production/development disiapkan dan mendapat persetujuan cutover. Audit terhadap [config/database.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/config/database.php#L87-L100), [config/queue.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/config/queue.php#L16-L127), [config/cache.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/config/cache.php), [config/session.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/config/session.php), dan [routes/console.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/routes/console.php#L1-L12) mengonfirmasi bahwa queue, cache, session (`database`), batching, dan `failed_jobs` otomatis mengikuti `DB_CONNECTION` ketika diset ke `pgsql`.

### D. Perbaikan Test Suite
1. **Diperbarui:** [DocumentNumberServiceTest.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/tests/Feature/DocumentNumberServiceTest.php#L1-L148)
   - Memakai `RefreshDatabase` terhadap 68 migrasi PostgreSQL nyata, menghapus schema builder tiruan di `setUp()`, dan menjamin isolasi tabel `document_sequences` antar-tes.
2. **Diperbarui:** [SecurityAndIntegrationTest.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/tests/Feature/SecurityAndIntegrationTest.php#L19-L80)
   - Memakai `RefreshDatabase` terhadap 68 migrasi PostgreSQL nyata, menambahkan helper `createTestMahasiswaProfile()` dan `createTestSurat()` (`L33-L68`) sehingga seluruh 22 fixture `SuratPersetujuan` kini menyediakan `mahasiswa_id` valid (`NOT NULL`) dan `prodi_id` valid (menggantikan nilai dummy sebelumnya).
3. **Diperbarui:** [Stage2BDatabaseAndDeduplicationTest.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/tests/Feature/Stage2BDatabaseAndDeduplicationTest.php)
   - Memakai `RefreshDatabase` terhadap 68 migrasi PostgreSQL nyata dan menambahkan `test_10_kaprodi_and_pembimbing_lapangan_roles_and_postgresql_constraints_work` untuk memverifikasi role `kaprodi`, `pembimbing_lapangan`, penolakan role tidak sah oleh `CHECK` constraint PostgreSQL, serta relasi `nullable` pada tabel historis.

---

## 2. Migrasi yang Diperbaiki & Dampak Checksum / Deployment

### Daftar 13 Migrasi yang Diperbaiki

| No | File Migrasi | Jenis Masalah Awal | Perbaikan Stage 2C |
|---|---|---|---|
| 1 | [2026_06_01_000001_update_dokumens_enum.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/database/migrations/2026_06_01_000001_update_dokumens_enum.php) | `ALTER TABLE dokumens MODIFY jenis_dokumen ENUM(...)` | Memakai `MigrationSchemaHelper::transactional()` + `updateEnumColumn()` (menambah `'sk_magang'`). |
| 2 | [2026_06_04_000001_update_mitras_status_mou_enum.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/database/migrations/2026_06_04_000001_update_mitras_status_mou_enum.php) | `ALTER TABLE mitras MODIFY status_mou ENUM(...)` | Memakai `MigrationSchemaHelper::transactional()` + `updateEnumColumn()` (`aktif`, `tidak`, `expired`). |
| 3 | [2026_06_04_000002_update_pengajuan_dokumen_notifikasi_flow.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/database/migrations/2026_06_04_000002_update_pengajuan_dokumen_notifikasi_flow.php) | `MODIFY` pada `pengajuan_magangs` & `dokumens` (berisiko skema parsial) | Seluruh perubahan kolom + enum dibungkus `MigrationSchemaHelper::transactional()` + `updateEnumColumn()`. |
| 4 | [2026_06_05_000001_update_dokumens_add_proposal_magang.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/database/migrations/2026_06_05_000001_update_dokumens_add_proposal_magang.php) | `ALTER TABLE dokumens MODIFY jenis_dokumen ENUM(...)` | Memakai `MigrationSchemaHelper::transactional()` + `updateEnumColumn()`. |
| 5 | [2026_06_07_000004_add_dibatalkan_status_to_pengajuan_magangs.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/database/migrations/2026_06_07_000004_add_dibatalkan_status_to_pengajuan_magangs.php) | `ALTER TABLE pengajuan_magangs MODIFY status_pengajuan ENUM(...)` | Memakai `MigrationSchemaHelper::transactional()` + `updateEnumColumn()`. |
| 6 | [2026_06_10_000001_phase1_master_data_foundation.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/database/migrations/2026_06_10_000001_phase1_master_data_foundation.php) | Guard `if (mysql)` melewati `users.role` (`pembimbing_lapangan`) & `DROP NOT NULL` | Memakai `MigrationSchemaHelper::transactional()`, `updateEnumColumn()` untuk `users.role`, dan `setColumnNullable()` untuk `mahasiswa_profiles.user_id`, `dosens.user_id`, serta `pembimbing_lapangans.pengajuan_id`. |
| 7 | [2026_06_10_000002_phase2_pembimbing_lapangan_login.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/database/migrations/2026_06_10_000002_phase2_pembimbing_lapangan_login.php) | `UPDATE tbl JOIN ... SET ...` | Memakai `MigrationSchemaHelper::transactional()` + `updateWithJoin()` (`UPDATE ... FROM` pada `pgsql`, `UPDATE ... JOIN` pada `mysql`). |
| 8 | [2026_06_14_000001_extend_dokumens_for_kelayakan_kukerta.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/database/migrations/2026_06_14_000001_extend_dokumens_for_kelayakan_kukerta.php) | `ALTER TABLE dokumens MODIFY jenis_dokumen ENUM(...)` | Memakai `MigrationSchemaHelper::transactional()` + `updateEnumColumn()`. |
| 9 | [2026_06_14_000002_add_pembimbing_target_to_bimbingan_formals.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/database/migrations/2026_06_14_000002_add_pembimbing_target_to_bimbingan_formals.php) | `ALTER TABLE bimbingan_formals MODIFY dosen_id BIGINT UNSIGNED NULL` | Memakai `MigrationSchemaHelper::transactional()` + `setColumnNullable('bimbingan_formals', 'dosen_id', true, ...)`. |
| 10 | [2026_06_16_000001_add_kukerta_jurnal_penilaian_files.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/database/migrations/2026_06_16_000001_add_kukerta_jurnal_penilaian_files.php) | `ALTER TABLE dokumens MODIFY jenis_dokumen ENUM(...)` | Seluruh DDL + `updateEnumColumn()` dibungkus `MigrationSchemaHelper::transactional()`. |
| 11 | [2026_06_25_000003_backfill_kelayakan_seminar_relations.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/database/migrations/2026_06_25_000003_backfill_kelayakan_seminar_relations.php) | `UPDATE kelayakan_seminars ks JOIN ... SET ...` | Memakai `MigrationSchemaHelper::transactional()` + `updateWithJoin()`. |
| 12 | [2026_06_26_235900_relax_kelayakan_seminar_submission_columns.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/database/migrations/2026_06_26_235900_relax_kelayakan_seminar_submission_columns.php) | `ALTER TABLE kelayakan_seminars MODIFY ...` + `ADD COLUMN` terpisah | Dibungkus `transactional()` + `setColumnNullable()` untuk `laporan_hasil_magang` dan `output_magang`. |
| 13 | [2026_11_22_000003_add_kaprodi_role_to_users_table.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/database/migrations/2026_11_22_000003_add_kaprodi_role_to_users_table.php) | Guard `if (mysql)` melewati `'kaprodi'` pada `users.role` | Memakai `MigrationSchemaHelper::transactional()` + `updateEnumColumn()` (`superadmin`, `admin`, `mahasiswa`, `dosen`, `mitra`, `pembimbing_lapangan`, `kaprodi`). |

### Dampak terhadap Checksum, Riwayat Migrasi, & Deployment Existing
- Laravel melacak migrasi hanya berdasarkan nama file pada tabel `migrations` (**bukan checksum isi file**). Mengubah isi 13 file migrasi di atas **tidak memicu re-run otomatis** pada database yang sudah mencatat nama migrasi tersebut di tabel `migrations`.
- **Untuk database PostgreSQL baru / bersih (`lintas`):** `php artisan migrate` menjalankan seluruh 68 migrasi secara berurutan dan transaksional tanpa error maupun skema parsial.
- **Untuk database existing yang sudah terlanjur menjalankan `up()` lama sebelumnya:**
  - Bila berasal dari lingkungan MySQL existing (`mbkm_fakultas`) yang dimigrasikan datanya (`pgloader`/ETL), pastikan proses transformasi skema tidak membawa batasan lama dan memverifikasi ulang seluruh `CHECK` constraint serta nullability pada Bagian 3.
  - Bila ada database PostgreSQL pra-Stage 2C yang sebelumnya sempat melewati guard `if (mysql)` pada migrasi `2026_06_10_000001` atau `2026_11_22_000003` dan sudah tercatat di tabel `migrations`, jangan mengedit tabel `migrations` secara manual; buat satu migrasi sinkronisasi idempoten baru sebelum cutover atau verifikasi `pg_constraint` terlebih dahulu.
  - Seluruh migrasi historis yang mungkin pernah dijalankan di lingkungan lain tidak di-`rollback` di production.

---

## 3. Constraint PostgreSQL Sebelum vs Sesudah (`lintas_pgsql_testing`)

Verifikasi empiris terhadap `pg_constraint` dan `information_schema.columns` pada PostgreSQL `18.4` (`lintas_pgsql_testing`):

| Objek / Kolom | Sebelum Stage 2C (Audit 05) | Sesudah Stage 2C (Terverifikasi `pg_constraint` & `information_schema`) |
|---|---|---|
| `users.role` (`users_role_check`) | Hanya nilai awal (`superadmin`, `admin`, `mahasiswa`, `dosen`, `mitra`); insert `'pembimbing_lapangan'` dan `'kaprodi'` **GAGAL (`23514`)**. | `CHECK (((role)::text = ANY (ARRAY['superadmin','admin','mahasiswa','dosen','mitra','pembimbing_lapangan','kaprodi']::text[])))` — `kaprodi` & `pembimbing_lapangan` **DITERIMA**. |
| `dokumens.jenis_dokumen` (`dokumens_jenis_dokumen_check`) | Migrasi #23 (`2026_06_01_000001`) gagal syntax `MODIFY`. | `CHECK` mencakup 15 nilai lengkap termasuk `sk_magang`, `proposal_magang`, `laporan_kukerta`, `draft_jurnal`, `output_kukerta`, `file_penilaian_formal_dosen`, `file_penilaian_formal_pembimbing`. |
| `mitras.status_mou` (`mitras_status_mou_check`) | Gagal syntax `MODIFY`; `'expired'` ditolak. | `CHECK (((status_mou)::text = ANY (ARRAY['aktif','tidak','expired']::text[])))`. |
| `pengajuan_magangs.status_pengajuan` (`pengajuan_magangs_status_pengajuan_check`) | Gagal syntax `MODIFY`; `'revisi'` & `'dibatalkan'` ditolak. | `CHECK` mencakup `pending`, `disetujui`, `revisi`, `ditolak`, `berjalan`, `selesai`, `dibatalkan`. |
| `mahasiswa_profiles.user_id` | Tetap `NOT NULL` akibat guard `if (mysql)`. | `is_nullable = YES`, FK `ON DELETE CASCADE`. |
| `dosens.user_id` | Tetap `NOT NULL` akibat guard `if (mysql)`. | `is_nullable = YES`, FK `ON DELETE CASCADE`. |
| `pembimbing_lapangans.pengajuan_id` | Tetap `NOT NULL` akibat guard `if (mysql)`. | `is_nullable = YES`, FK `ON DELETE CASCADE`. |
| `bimbingan_formals.dosen_id` | Gagal syntax `MODIFY`; tetap `NOT NULL`. | `is_nullable = YES`, FK `ON DELETE CASCADE`. |
| `kelayakan_seminars.laporan_hasil_magang` & `output_magang` | Gagal syntax `MODIFY`; `submitted_at` tidak terbentuk. | Keduanya `is_nullable = YES`, plus `mahasiswa_id` & `pengajuan_id` tetap `NOT NULL` + `UNIQUE(pengajuan_id)`. |
| `surat_persetujuans` | Tidak teruji menyeluruh dengan `RefreshDatabase` PostgreSQL. | `pengajuan_id` (`nullable=YES`, `ON DELETE SET NULL`), `approval_ref` (`nullable=YES`, `UNIQUE`), `idempotency_key` (`nullable=YES`, `UNIQUE`), `jenis_surat` & `status` & `sync_status` `CHECK` utuh. |
| `pengajuan_magangs.surat_persetujuan_id` | Belum diuji via full fresh PostgreSQL test suite. | `nullable=YES`, FK `pengajuan_magangs_surat_persetujuan_id_foreign` → `REFERENCES surat_persetujuans(id) ON DELETE SET NULL`. |
| `infor_arsip_webhook_events` | `UNIQUE(event_id)` ada; fallback `QueryException` hanya mengecek `'23000'`. | `UNIQUE(event_id)` (`infor_arsip_webhook_events_event_id_unique`), FK `surat_persetujuan_id` `ON DELETE SET NULL`, serta fallback `QueryException` mendukung `['23000', '23505']`. |

---

## 4. Hasil Seluruh Pengujian pada PostgreSQL 18.4 (`lintas_pgsql_testing`)

| Pengujian | Perintah / Mekanisme | Hasil Terakhir |
|---|---|---|
| **Full migration dari database kosong** | `php artisan migrate:fresh --env=testing --force` | **PASS** — Seluruh **68/68** migrasi selesai tanpa error (`0` partial schema). |
| **Seluruh test suite (PostgreSQL nyata)** | `php artisan test` (`phpunit.xml` → `pgsql` `lintas_pgsql_testing`) | **PASS** — **53 passed (209 assertions)** dalam `18.67s`:<br>- `Unit\ExampleTest`: 1 passed<br>- `Feature\DocumentNumberServiceTest`: 5 passed<br>- `Feature\ExampleTest`: 1 passed<br>- `Feature\SecurityAndIntegrationTest`: 36 passed<br>- `Feature\Stage2BDatabaseAndDeduplicationTest`: 10 passed |
| **Unique constraint & Foreign key** | `Stage2BDatabaseAndDeduplicationTest` (`test_01`, `test_02`, `test_03`, `test_04`, `test_08`) & `pg_constraint` inspection | **PASS** — `SQLSTATE[23505]` terverifikasi pada duplikat `event_id`; multi-`NULL` untuk `approval_ref`/`idempotency_key` diizinkan; penghapusan `PengajuanMagang` mengeset `pengajuan_id = NULL` tanpa menghapus arsip surat. |
| **Webhook deduplication** | `Stage2BDatabaseAndDeduplicationTest` (`test_05`, `test_06`, `test_07`) & `SecurityAndIntegrationTest` (`test_08`, `test_28`) | **PASS** — Event identik mengembalikan `200` idempoten, payload berbeda mengembalikan `409 Conflict` dengan `conflict_count = 1`, retry pasca `failed_transient` berhasil `200`. |
| **Concurrency 2 worker OS paralel nyata** | 2 proses OS `Start-Job` menjalankan `POST /api/v1/infor-arsip/webhook/document-failed` bersamaan ke PostgreSQL `18.4` | **PASS**:<br>- `parallel_w1` → `200 {"message":"Status kegagalan dicatat."}`<br>- `parallel_w2` → `200 {"message":"Webhook event sudah diproses sebelumnya (idempotent).","event_id":"evt-pg-parallel-01","idempotent":true}`<br>- Payload conflict → `409` (`conflicts=1`)<br>- Worker in-flight `<120s` → `503` (`surat_status=dikirim_ke_arsip`)<br>- Stale takeover `>120s` → `200` (`attempts=2`, `proc_status=processed`)<br>- Transient retry → `200` (`attempts=2`, `proc_status=processed`) |
| **Role `kaprodi` & `pembimbing_lapangan`** | `DocumentNumberServiceTest::test_05` & `Stage2BDatabaseAndDeduplicationTest::test_10` | **PASS** — Kedua role diterima `users_role_check`, role ilegal ditolak `SQLSTATE[23514]`. |
| **Kompatibilitas surat historis & SK Magang** | `Stage2BDatabaseAndDeduplicationTest::test_03`, `test_08` | **PASS** — Record historis `SuratPersetujuan` berelasi `pengajuan_id` bekerja penuh dan relasi `PengajuanMagang::suratPersetujuan()` mengarah ke surat `terbit`. |
| **Disposable rollback test** | `php artisan migrate:rollback --env=testing --step=3 --force` lalu `php artisan migrate --env=testing --force` pada `lintas_pgsql_testing`, diakhiri `migrate:fresh` bersih | **PASS** — 3 migrasi Stage 2B berhasil rollback bersih dan re-migrate bersih (`[2] Ran`), diikuti `migrate:fresh` (`68/68 DONE`). Database utama `mbkm_fakultas` tidak disentuh. |

---

## 5. Bukti `file:baris`

- Helper transaksional & DDL lintas driver: [MigrationSchemaHelper.php:12-123](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/app/Support/MigrationSchemaHelper.php#L12-L123)
- Guard SQLSTATE PostgreSQL `23505` pada deduplikasi webhook: [InforArsipVerificationController.php:622-628](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/app/Http/Controllers/API/InforArsipVerificationController.php#L622-L628)
- Migrasi enum `dokumens`: [2026_06_01_000001_update_dokumens_enum.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/database/migrations/2026_06_01_000001_update_dokumens_enum.php), [2026_06_05_000001_update_dokumens_add_proposal_magang.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/database/migrations/2026_06_05_000001_update_dokumens_add_proposal_magang.php), [2026_06_14_000001_extend_dokumens_for_kelayakan_kukerta.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/database/migrations/2026_06_14_000001_extend_dokumens_for_kelayakan_kukerta.php), [2026_06_16_000001_add_kukerta_jurnal_penilaian_files.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/database/migrations/2026_06_16_000001_add_kukerta_jurnal_penilaian_files.php)
- Migrasi role & nullability yang sebelumnya terlewat oleh guard `mysql`: [2026_06_10_000001_phase1_master_data_foundation.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/database/migrations/2026_06_10_000001_phase1_master_data_foundation.php), [2026_11_22_000003_add_kaprodi_role_to_users_table.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/database/migrations/2026_11_22_000003_add_kaprodi_role_to_users_table.php)
- Konfigurasi PostgreSQL: [.env.example:24-30](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/.env.example#L24-L30), [phpunit.xml:27-31](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/phpunit.xml#L27-L31), [.gitignore:4](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/.gitignore#L4), [config/database.php:87-100](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/config/database.php#L87-L100)
- Test suite PostgreSQL nyata: [DocumentNumberServiceTest.php:18](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/tests/Feature/DocumentNumberServiceTest.php#L18), [SecurityAndIntegrationTest.php:21-68](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/tests/Feature/SecurityAndIntegrationTest.php#L21-L68), [Stage2BDatabaseAndDeduplicationTest.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/tests/Feature/Stage2BDatabaseAndDeduplicationTest.php)

---

## 6. Risiko Kompatibilitas Tersisa, Keamanan Data, & Strategi Forward-Only Migration

### A. Keamanan Data & Analisis Rollback
- Rollback [2026_11_28_000001_create_infor_arsip_webhook_events_table.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/database/migrations/2026_11_28_000001_create_infor_arsip_webhook_events_table.php) melakukan `Schema::dropIfExists('infor_arsip_webhook_events')` — **menghapus permanen riwayat audit & deduplikasi webhook** jika dijalankan pada database berisi data live.
- Rollback [2026_11_28_000002_make_surat_persetujuans_standalone.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/database/migrations/2026_11_28_000002_make_surat_persetujuans_standalone.php) melakukan `dropColumn` atas 20 kolom snapshot instansi/penerima/identitas mahasiswa serta berupaya mengembalikan `NOT NULL` pada `pengajuan_id`, `approval_ref`, dan `idempotency_key` (gagal atau merusak data jika sudah ada surat mandiri bernilai `NULL`).
- Rollback [2026_11_28_000003_add_surat_persetujuan_id_to_pengajuan_magangs_table.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/database/migrations/2026_11_28_000003_add_surat_persetujuan_id_to_pengajuan_magangs_table.php) menghapus kolom & FK `surat_persetujuan_id`, sehingga tautan SK Magang ke surat pengantar resmi hilang.

### B. Rekomendasi Strategi Forward-Only Migration
1. **Dilarang menjalankan `migrate:rollback` atau `migrate:fresh` pada database production / staging berisi data arsip surat.**
2. Setiap koreksi skema di production wajib menggunakan **forward-only migration baru** (misalnya `ALTER TABLE ... ADD COLUMN` atau ekspansi `CHECK` constraint non-destruktif) disertai backup `pg_dump` sebelum deploy.
3. Seluruh migrasi baru wajib memakai `MigrationSchemaHelper::transactional()` agar kegagalan DDL pada PostgreSQL ter-rollback atomik oleh database.

### C. Temuan P2 Non-Blocking (Tidak Menghalangi Stage 3)
1. **Operator `'like'` yang case-sensitive di PostgreSQL** ditemukan pada 8 controller pencarian Admin/Mahasiswa/Pembimbing (`Admin/MasterDosenController.php:21`, `Admin/MasterMahasiswaController.php:25`, `Admin/MasterPembimbingLapanganController.php:18`, `Admin/MitraController.php:18-21`, `Admin/RekapitulasiNilaiController.php:90-99`, `Admin/UserController.php:26-29`, `Mahasiswa/MitraController.php:16-18`, `Pembimbing/MahasiswaController.php:17-18`). Disarankan beralih ke helper case-insensitive (`ilike` pada `pgsql` / `LOWER(...) LIKE LOWER(...)`) pada refactor controller berikutnya tanpa mengubah workflow sekarang.
2. **Cutover `.env` utama:** `.env` utama masih diset `DB_CONNECTION=mysql` (`mbkm_fakultas`) sesuai instruksi Stage 2C. Saat siap melakukan cutover lingkungan development/production ke PostgreSQL: (a) buat database PostgreSQL kosong `lintas`, (b) jalankan migrasi + migrasi/seeding data terverifikasi, (c) ubah `.env` menjadi `DB_CONNECTION=pgsql`, `DB_PORT=5432`, `DB_DATABASE=lintas`, dan setel `DB_SSLMODE=require` di production.

---

## 7. Status Akhir Stage 2C

**VERDICT: `PASS` — SIAP LANJUT KE STAGE 3**

Seluruh temuan **P0** dan **P1** dari [05_AUDIT_POSTGRESQL_COMPATIBILITY.md](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/docs/audit/05_AUDIT_POSTGRESQL_COMPATIBILITY.md) telah ditutup dan diverifikasi secara empiris pada PostgreSQL `18.4` (`lintas_pgsql_testing`): **68/68** migrasi lulus `migrate:fresh`, **53/53** PHPUnit tests (**209 assertions**) lulus `RefreshDatabase` di PostgreSQL, pengujian concurrency 2 worker OS paralel lulus tanpa duplikasi/korupsi status, role `kaprodi` dan `pembimbing_lapangan` lulus `CHECK` constraint, dan database utama tidak tersentuh.
