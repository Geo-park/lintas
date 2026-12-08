# LINTAS — STAGE 2D: POSTGRESQL CLEAN SEEDING, SAFE CUTOVER & RUNTIME VERIFICATION

**Tanggal:** 27 November 2026  
**Repository:** LINTAS / MBKM Fakultas (`c:\Users\subag\Documents\mbkm\mbkm_fakultas`)  
**Keputusan Strategi:** **Opsi A — Clean Seeding PostgreSQL**  
**Acuan:**
- [05_AUDIT_POSTGRESQL_COMPATIBILITY.md](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/docs/audit/05_AUDIT_POSTGRESQL_COMPATIBILITY.md)
- [06_STAGE_2C_POSTGRESQL_REMEDIATION.md](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/docs/implementation/06_STAGE_2C_POSTGRESQL_REMEDIATION.md)
- [07_RUNTIME_POSTGRESQL_VERIFICATION.md](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/docs/audit/07_RUNTIME_POSTGRESQL_VERIFICATION.md)

---

## 1. Executive Summary

Stage 2D berhasil mengeksekusi transisi bersih LINTAS ke database PostgreSQL development **`lintas`** pada **PostgreSQL `18.4`** (`127.0.0.1:5432`) dengan Opsi A (*Clean Seeding*):
- Database MySQL lama (`mbkm_fakultas`) dan konfigurasi `.env` pra-cutover telah di-backup secara aman di luar direktori publik/Git Laravel dan tidak diubah/dihapus.
- Role PostgreSQL berhak minimum **`lintas_app`** dan database baru **`lintas`** telah dibuat terpisah dari `lintas_pgsql_testing` maupun database Infor-Arsip.
- Seluruh **68 migrasi** berjalan sukses melalui `php artisan migrate --force` pada `lintas` kosong (tanpa `migrate:fresh` atau `db:wipe`), dilanjutkan clean seeding **idempoten** yang menyertakan akun **Kaprodi** (`role=kaprodi`) terhubung ke Prodi `Informatika` tanpa password lemah maupun hardcode di repository.
- Cutover `.env` ke `pgsql` + `php artisan config:clear` berhasil diverifikasi melalui runtime Laravel, queue/cache/session, login & otorisasi HTTP Kaprodi (`200` vs `403` ke `/admin/dashboard`), serta regresi **53/53 PHPUnit tests (209 assertions)** dan uji concurrency 2-worker di `lintas_pgsql_testing` tanpa mengubah satu baris pun data pada `lintas`.

---

## 2. Preflight Safety Results

| Pemeriksaan Preflight | Hasil Empiris | Status |
|---|---|---|
| Acuan dokumen Stage 2C & runtime audit (`05`, `06`, `07`) | Dibaca lengkap | **PASS** |
| Proses PHP / Laravel / queue worker aktif pada MySQL lama | `Get-CimInstance Win32_Process -Filter "Name='php.exe'"` mengembalikan `0` proses | **PASS** |
| Ketersediaan instance PostgreSQL `18.4` (`127.0.0.1:5432`) | Aktif, versi `PostgreSQL 18.4 on x86_64-windows` | **PASS** |
| Status database target `lintas` sebelum eksekusi | Belum ada di `pg_database` (`0` objek) | **PASS** |
| Database terisolasi lain (`lintas_pgsql_testing`, `infor_arsip_dev`, `infor_arsip_testing`, `lab_data_sains`) | Tidak disentuh sebelum cutover | **PASS** |
| Git ignore & pencegahan kebocoran `.env` | `git check-ignore -v .env .env.testing` mengonfirmasi keduanya di-ignore oleh [.gitignore:3,6](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/.gitignore#L3-L6) | **PASS** |

---

## 3. Backup Verification

Seluruh backup ditempatkan di direktori lokal di luar root Laravel & di luar Git (`C:\Users\subag\Documents\mbkm\_backups\lintas_stage2d\`):

1. **Backup Database MySQL `mbkm_fakultas`:**
   - **Lokasi:** `C:\Users\subag\Documents\mbkm\_backups\lintas_stage2d\mbkm_fakultas_pre_cutover_20261127.sql`
   - **Ukuran:** `78.549` bytes (`1.545` baris SQL)
   - **SHA-256:** `d957e0b5314681bf2b2d2208680b84eb8f48d35cf3efd3e79db3acaab1d70d2a`
   - **Verifikasi Keterbacaan:** Header `-- MySQL dump 10.13 Distrib 8.4.3, for Win64 (x86_64)` dan marker akhir `-- Dump completed on 2026-11-27 15:37:36` terbaca lengkap (`BACKUP_COMPLETED_MARKER=YES`).
2. **Backup `.env` pra-cutover:**
   - **Lokasi:** `C:\Users\subag\Documents\mbkm\_backups\lintas_stage2d\.env.mysql_pre_cutover_20261127.bak`
   - **Ukuran:** `1.613` bytes
   - **SHA-256:** `5f26d371158d87d70eaf67b4593699f5880921fcf86b17c323413c0ebd769e11`

Database MySQL `mbkm_fakultas` tetap dibiarkan utuh sebagai recovery point.

---

## 4. PostgreSQL Database Creation

- **Instance:** PostgreSQL `18.4` (`127.0.0.1:5432`)
- **Database Aplikasi Baru:** `lintas` (`ENCODING 'UTF8'`, `OWNER lintas_app`, `REVOKE ALL ON DATABASE lintas FROM PUBLIC`)
- **Role Aplikasi Khusus:** `lintas_app` dengan atribut hak minimum terverifikasi:
  - `rolsuper = false`
  - `rolcreatedb = false`
  - `rolcreaterole = false`
  - `rolinherit = false`
  - `rolcanlogin = true`
  - Hak akses penuh diberikan hanya pada database `lintas` dan schema `public` miliknya (`ALTER SCHEMA public OWNER TO lintas_app`).
- Database `postgres`, `lintas_pgsql_testing`, `infor_arsip_dev`, `infor_arsip_testing`, dan `lab_data_sains` tidak digunakan dan tidak diubah.

---

## 5. Migration Results (`lintas`)

Dijalankan `php artisan migrate --force` ke target koneksi terverifikasi `driver=pgsql`, `db=lintas`, `role=lintas_app` (tanpa `migrate:fresh`, `db:wipe`, maupun perubahan file migrasi):
- **Status Sebelum Migrasi:** `0` tabel di schema `public`.
- **Hasil Eksekusi:** **`68/68` migrasi `DONE`** (`MIGRATE_EXIT=0`), membentuk `40` tabel (termasuk `migrations`).
- **Validasi Struktur & Constraint Stage 2C/2D pada `lintas` (`PG_CONSTRAINTS_COUNT=24`):**
  - `users.users_role_check`: `CHECK (((role)::text = ANY (ARRAY['superadmin','admin','mahasiswa','dosen','mitra','pembimbing_lapangan','kaprodi']::text[])))`
  - `infor_arsip_webhook_events.infor_arsip_webhook_events_event_id_unique`: `UNIQUE (event_id)`
  - `surat_persetujuans.surat_persetujuans_approval_ref_unique` & `surat_persetujuans_idempotency_key_unique`: `UNIQUE` (mendukung `NULL` sebelum persetujuan Kaprodi)
  - `surat_persetujuans.surat_persetujuans_pengajuan_id_foreign`: `FOREIGN KEY (pengajuan_id) REFERENCES pengajuan_magangs(id) ON DELETE SET NULL` (surat mandiri & retensi arsip)
  - `pengajuan_magangs.pengajuan_magangs_surat_persetujuan_id_foreign`: `FOREIGN KEY (surat_persetujuan_id) REFERENCES surat_persetujuans(id) ON DELETE SET NULL`

---

## 6. Seeding Results & Pembenahan Seeder

### Audit & Pembaruan Seeder
- Ditemukan pada audit awal bahwa [UserSeeder.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/database/seeders/UserSeeder.php) masih meng-hardcode `Hash::make('password')` pada 5 akun dan belum membuat akun `kaprodi`.
- **Perbaikan pada [UserSeeder.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/database/seeders/UserSeeder.php#L1-L216) dan [.env.example](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/.env.example#L31-L32):**
  1. Seluruh password hardcode dihapus dari repository; seeder membaca `DEV_SEED_PASSWORD` dari environment lokal, memvalidasi panjang minimal `12` karakter dan menolak daftar password lemah (`WEAK_PASSWORDS`), serta memakai fallback acak kriptografis `Str::password(24)` jika env belum disetel untuk user baru.
  2. Seluruh operasi dibungkus dalam `DB::transaction(...)` yang idempoten.
  3. Menambahkan akun Kaprodi development (`kaprodi.informatika@mbkm.ac.id`, nama `Dr. Hendra Wijaya, M.Kom.`, `role='kaprodi'`, `status='aktif'`) yang ditautkan langsung ke `prodis.kaprodi_user_id` untuk Prodi `Informatika` (`kaprodi_nip='198504122015041001'`).

### Hasil Uji Seeding Ganda (Idempotency Check pada PostgreSQL `lintas`)

| Entitas / Tabel | Run 1 | Run 2 | Keterangan |
|---|---|---|---|
| `fakultas` | `1` | `1` | `Fakultas Teknik` |
| `prodis` | `1` | `1` | `Informatika` (`kaprodi_user_id=1`) |
| `periodes` | `1` | `1` | `Periode Magang 2026` (`aktif`) |
| `mitras` | `2` | `2` | `PT Inovasi Digital Nusantara` & `CV Kreatif Teknologi` |
| `users` | `6` | `6` | `superadmin`, `admin`, `kaprodi`, `mahasiswa`, `dosen`, `pembimbing_lapangan` |
| `mahasiswa_profiles` | `1` | `1` | Profil mahasiswa contoh (`Ahmad Fauzi`) |
| `dosens` | `1` | `1` | Profil dosen contoh (`Dr. Budi Santoso`) |
| `pembimbing_lapangans` | `1` | `1` | `Rina Pratiwi` |
| `angkatans` / `kelas` | `7` / `6` | `7` / `6` | Referensi akademik dari migrasi |
| `surat_persetujuans`, `document_sequences`, `pengajuan_magangs`, `infor_arsip_webhook_events` | `0` | `0` | Bersih: tidak ada data uji manual MySQL maupun data surat/webhook buatan |

`IDEMPOTENT_MATCH=YES` — seluruh kredensial lokal disimpan hanya pada `.env` (gitignored) tanpa dicetak ke laporan.

---

## 7. Runtime Cutover

1. `.env` dibackup terlebih dahulu ke `.env.mysql_pre_cutover_20261127.bak` (di luar workspace).
2. Konfigurasi database pada `.env` diarahkan ke `DB_CONNECTION=pgsql`, `DB_HOST=127.0.0.1`, `DB_PORT=5432`, `DB_DATABASE=lintas`, `DB_USERNAME=lintas_app`, `DB_SSLMODE=prefer`, dan kredensial lokal terkait, sambil mempertahankan seluruh konfigurasi aplikasi dan integrasi Infor-Arsip (`enabled=true`, `base_url=http://localhost:8000`, `api_key_set=YES`, `webhook_secret_set=YES`).
3. Dijalankan `php artisan config:clear`: `RUNTIME_CONFIG_CACHED=NO`, `RUNTIME_DEFAULT_CONN=pgsql`, `RUNTIME_DRIVER=pgsql`, `RUNTIME_DB=lintas`, `RUNTIME_PG_ROLE=lintas_app`.

---

## 8. Web / Queue / Cache / Session Verification

| Area | Hasil Verifikasi Runtime Aktual pada `lintas` |
|---|---|
| **Web (`HTTP` Kernel)** | `GET /login` mengembalikan `200`. Verifikasi `Auth::once()` berhasil untuk seluruh 6 akun (`kaprodi.informatika@mbkm.ac.id`, `admin@mbkm.ac.id`, `superadmin@mbkm.ac.id`, `mahasiswa@mbkm.ac.id`, `dosen@mbkm.ac.id`, `pembimbing@mbkm.ac.id`). |
| **Otorisasi & Relasi Kaprodi** | `User::isKaprodi() === true`, `$kaprodi->kaprodiProdi->nama_prodi === 'Informatika'`, `GET /kaprodi/dashboard` → `200`, `GET /kaprodi/persetujuan` → `200`, `GET /admin/dashboard` oleh Kaprodi → `403`. |
| **Queue / Cache / Session** | `QUEUE_CONNECTION=database`, `queue.batching.database=pgsql`, `queue.failed.database=pgsql`, `CACHE_STORE=database`, `SESSION_DRIVER=database`; tabel `jobs`, `job_batches`, `failed_jobs`, `cache`, `cache_locks`, `sessions` seluruhnya `true` di `lintas`, dan `php artisan queue:failed` mengembalikan `INFO No failed jobs found.` |
| **Artisan `migrate:status`** | Seluruh `68` migrasi di `lintas` berstatus `[1] Ran`. |

---

## 9. PHPUnit & Regression Test Results (`lintas_pgsql_testing`)

Seluruh regresi dan uji concurrency dijalankan terisolasi pada **`lintas_pgsql_testing`** melalui [phpunit.xml](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/phpunit.xml#L27-L31) & `.env.testing`:
- **PHPUnit Full Suite (`php artisan test`):** **53 passed (209 assertions)** dalam `13.99s`:
  - `Unit\ExampleTest`: `1 passed`
  - `Feature\DocumentNumberServiceTest`: `5 passed` (termasuk `test_05` approval Kaprodi menetapkan nomor surat)
  - `Feature\ExampleTest`: `1 passed`
  - `Feature\SecurityAndIntegrationTest`: `36 passed` (termasuk login rate limit, RBAC Kaprodi/Admin/Mahasiswa, SSRF, HMAC, retry, IA-02 reconciliation)
  - `Feature\Stage2BDatabaseAndDeduplicationTest`: `10 passed` (termasuk unique constraint `23505`, FK `SET NULL`, webhook deduplication, rollback Stage 2B, serta `kaprodi` & `pembimbing_lapangan` `CHECK` constraint)
- **Uji Concurrency 2 Worker OS Paralel (`lintas_pgsql_testing`):**
  - `parallel_w1` → `200 {"message":"Status kegagalan dicatat."}`
  - `parallel_w2` → `200 {"message":"Webhook event sudah diproses sebelumnya (idempotent).","event_id":"evt-pg-parallel-01","idempotent":true}`
  - Payload conflict → `409` (`conflicts=1`), in-flight `<120s` → `503`, stale takeover `>120s` → `200` (`attempts=2`), transient retry → `200` (`attempts=2`).

---

## 10. Database Isolation Verification

| Target Pemeriksaan | Sebelum PHPUnit + Concurrency | Sesudah PHPUnit + Concurrency | Status |
|---|---|---|---|
| **PostgreSQL Dev `lintas`** (`20` tabel terpantau) | `fakultas=1`, `prodis=1`, `periodes=1`, `mitras=2`, `users=6`, `mahasiswa_profiles=1`, `dosens=1`, `pembimbing_lapangans=1`, `angkatans=7`, `kelas=6`, `surat_persetujuans=0`, `document_sequences=0`, `pengajuan_magangs=0`, `infor_arsip_webhook_events=0`, `migrations=68`, `jobs=0`, `cache=0`, `sessions=1` | Persis identik (`0` perubahan baris pada seluruh tabel) | **ISOLATED (PASS)** |
| **Hak Akses `lintas_app` ke DB lain** (`infor_arsip_dev`, `infor_arsip_testing`, `lintas_pgsql_testing`) | — | Query ditolak `SQLSTATE[42501]` (*insufficient privilege*) pada seluruh DB lain | **LEAST PRIVILEGE (PASS)** |
| **MySQL Lama `mbkm_fakultas`** | `migrations=65`, `users=6`, `pengajuan_magangs=1`, `surat_persetujuans=0` | Persis identik (`migrations=65`, `users=6`, `pengajuan_magangs=1`, `surat_persetujuans=0`) | **UNTOUCHED (PASS)** |

---

## 11. Remaining Risks

1. **Operator `'like'` case-sensitive pada 8 controller pencarian (P2 dari Stage 2C):** Masih menggunakan `'like'` (non-blocking untuk cutover & Stage 3), disarankan diseragamkan ke `ilike`/`LOWER()` pada refactoring berikutnya.
2. **Keamanan Password Seeding di Lingkungan Baru:** Karena `DEV_SEED_PASSWORD` tidak di-hardcode di repository, tim perlu menyetel `DEV_SEED_PASSWORD` (>= 12 karakter) di `.env` lokal sebelum menjalankan `php artisan db:seed` bila ingin login menggunakan password yang diketahui (jika kosong, seeder membuat password acak 24 karakter yang aman untuk mencegah akun lemah).
3. **Retensi Backup Lama:** Folder `C:\Users\subag\Documents\mbkm\_backups\lintas_stage2d\` menyimpan dump MySQL dan backup `.env` lama berisi kredensial lokal; jaga hak akses folder lokal tersebut dan jangan memindahkannya ke dalam repository Git.

---

## 12. Final Verdict

**VERDICT: `PASS` — STAGE 2D SELESAI & SIAP LANJUT KE STAGE 3**

Seluruh kriteria kelulusan Stage 2D terpenuhi tanpa ada blocker P0/P1: PostgreSQL development `lintas` telah tersedia dengan role `lintas_app` berhak minimum, `68` migrasi dan clean seeding idempoten (termasuk akun `kaprodi` terhubung ke `prodis`) berhasil, runtime Laravel (web, queue, cache, session, Artisan) aktif memakai PostgreSQL `lintas`, seluruh `53` test PHPUnit & uji concurrency tetap terisolasi pada `lintas_pgsql_testing` dan lulus 100%, serta MySQL lama `mbkm_fakultas` tetap utuh dengan backup terverifikasi. **Implementasi Stage 3 dapat dilanjutkan pada tahap berikutnya.**
