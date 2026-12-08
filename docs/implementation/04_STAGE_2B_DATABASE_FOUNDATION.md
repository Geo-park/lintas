# STAGE 2B — DATABASE FOUNDATION & WEBHOOK DEDUPLICATION (LINTAS)

**Repository:** LINTAS / MBKM Fakultas (`C:\Users\subag\Documents\mbkm\mbkm_fakultas`)  
**Tanggal:** 27 November 2026  
**Peran:** Senior Laravel Architect & Security Engineer  
**Baseline:**  
- [01_AUDIT_FONDASI_LINTAS.md](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/docs/audit/01_AUDIT_FONDASI_LINTAS.md)  
- [02_AUDIT_WORKFLOW_SURAT_MANDIRI.md](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/docs/audit/02_AUDIT_WORKFLOW_SURAT_MANDIRI.md)  
- [03_STAGE_2A_SECURITY_HARDENING.md](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/docs/implementation/03_STAGE_2A_SECURITY_HARDENING.md)  
- [DOKUMENTASI_API_INFOR_ARSIP.md](file:///c:/Users/subag/Documents/mbkm/DOKUMENTASI_API_INFOR_ARSIP.md)  

---

## 1. Ringkasan Implementasi

Stage 2B menyelesaikan dua fondasi utama sebelum implementasi workflow mandiri pada Stage 3:

1. **Deduplikasi Webhook Persisten Berbasis Database (`infor_arsip_webhook_events`):**
   - Menutup blocker Stage 2A dengan membuat tabel `infor_arsip_webhook_events` ber-constraint `UNIQUE(event_id)` dan model `InforArsipWebhookEvent`.
   - Mengganti mekanisme deduplikasi berbasis cache di `InforArsipVerificationController` menjadi klaim transaksi database atomik (`DB::transaction()` + `lockForUpdate()` + pemulihan `UniqueConstraintViolationException`).
   - Membedakan secara tegas: event identik sudah diproses → **HTTP `200 OK` idempoten** (tanpa unduh ulang IA-03); `event_id` sama dengan payload berbeda → **HTTP `409 Conflict`** + pencatatan `conflict_count`; pemrosesan bersamaan *in-flight* atau kegagalan sementara IA-03 → **HTTP `503`** agar retry aman tanpa duplikasi penerbitan.
   - Memperbaiki penanganan hash mismatch unduhan PDF final agar tidak langsung memvonis `gagal_terbit`, melainkan menjaga status `dikirim_ke_arsip` dengan `sync_status = 'pending_delivery'` untuk rekonsiliasi IA-02.
2. **Fondasi Skema Surat Permohonan Magang Mandiri & Jembatan SK Magang:**
   - Membuat migrasi non-destruktif pada `surat_persetujuans` untuk menjadikan `pengajuan_id`, `approval_ref`, dan `idempotency_key` nullable (mempertahankan `UNIQUE` index dan mengubah FK `pengajuan_id` dari `cascadeOnDelete` menjadi `nullOnDelete`), mempertahankan `jenis_surat = 'surat_pengantar'` tanpa enum baru, serta menambahkan atribut tujuan/penerima dan kolom snapshot identitas mahasiswa & semester berjalan.
   - Menambahkan kolom `surat_persetujuan_id` nullable (`nullOnDelete`) pada `pengajuan_magangs` untuk rujukan SK Magang (`surat_keterangan`) terhadap surat resmi berstatus `terbit`.
   - Memperbarui model `SuratPersetujuan`, `PengajuanMagang`, `MahasiswaProfile`, `Mitra`, `Periode`, dan menambahkan model `InforArsipWebhookEvent`.
3. **Verifikasi SQLite + MySQL 8.4.3 Testing Terisolasi:**
   - Seluruh 67 migrasi (termasuk 3 migrasi Stage 2B) dijalankan pada database testing terisolasi `mbkm_fakultas_testing` (MySQL 8.4.3), termasuk uji rollback non-destruktif dan uji konkurensi paralel 2 proses InnoDB nyata. Database produksi/lokal `mbkm_fakultas` tidak disentuh (`2026_11_28_*` tetap `Pending`).

---

## 2. Daftar Migration dan Model yang Diubah

| Kategori | File | Keterangan |
|---|---|---|
| **Migration Baru** | [2026_11_28_000001_create_infor_arsip_webhook_events_table.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/database/migrations/2026_11_28_000001_create_infor_arsip_webhook_events_table.php) | Membuat tabel `infor_arsip_webhook_events` dengan `UNIQUE(event_id)` dan FK `nullOnDelete` ke `surat_persetujuans`. |
| **Migration Baru** | [2026_11_28_000002_make_surat_persetujuans_standalone.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/database/migrations/2026_11_28_000002_make_surat_persetujuans_standalone.php) | Mengubah `pengajuan_id` (`nullOnDelete`), `approval_ref`, `idempotency_key` menjadi nullable serta menambah relasi/atribut tujuan surat & snapshot identitas. |
| **Migration Baru** | [2026_11_28_000003_add_surat_persetujuan_id_to_pengajuan_magangs_table.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/database/migrations/2026_11_28_000003_add_surat_persetujuan_id_to_pengajuan_magangs_table.php) | Menambahkan `surat_persetujuan_id` nullable (`nullOnDelete`) pada `pengajuan_magangs`. |
| **Model Baru** | [InforArsipWebhookEvent.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/app/Models/InforArsipWebhookEvent.php) | Model Eloquent untuk log dan deduplikasi persisten event webhook Infor-Arsip. |
| **Model Diubah** | [SuratPersetujuan.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/app/Models/SuratPersetujuan.php) | Menambahkan `STANDALONE_SUBMISSION_FIELDS`, `$fillable`/`$casts` atribut mandiri & snapshot, relasi `periode()`, `mitra()`, `pengajuanMagangs()`, `webhookEvents()`, serta helper `fillIdentitySnapshot()` & `resolved*()`. |
| **Model Diubah** | [PengajuanMagang.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/app/Models/PengajuanMagang.php) | Menambahkan `surat_persetujuan_id` ke `$fillable` dan relasi `suratPersetujuan()`. |
| **Model Diubah** | [MahasiswaProfile.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/app/Models/MahasiswaProfile.php) | Menambahkan relasi `suratPersetujuans()`. |
| **Model Diubah** | [Mitra.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/app/Models/Mitra.php) | Menambahkan relasi `suratPersetujuans()`. |
| **Model Diubah** | [Periode.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/app/Models/Periode.php) | Menambahkan relasi `suratPersetujuans()`. |
| **Controller & Service** | [InforArsipVerificationController.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/app/Http/Controllers/API/InforArsipVerificationController.php), [InforArsipService.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/app/Services/InforArsipService.php) | Migrasi deduplikasi webhook ke tabel DB persisten + `lockForUpdate()`, respons `200` idempoten, dan penanganan non-destruktif `pending_delivery` saat hash mismatch unduhan IA-03. |
| **Pengujian** | [Stage2BDatabaseAndDeduplicationTest.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/tests/Feature/Stage2BDatabaseAndDeduplicationTest.php), [SecurityAndIntegrationTest.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/tests/Feature/SecurityAndIntegrationTest.php) | 9 pengujian Stage 2B + pembaruan test `test_08`, `test_11`, `test_28` sesuai kontrak idempotensi & `pending_delivery`. |

*Catatan:* Seluruh file migrasi historis sebelumnya tidak diubah; workflow Mahasiswa/Kaprodi/Admin, view Blade/PDF, dan scheduler tidak diubah.

---

## 3. Skema Database Sebelum dan Sesudah

### 3.1 Tabel `infor_arsip_webhook_events`
- **Sebelum:** Tidak ada (deduplikasi mengandalkan cache sementara).
- **Sesudah (terverifikasi `SHOW CREATE TABLE` pada MySQL 8.4.3 `mbkm_fakultas_testing`):**
  - `id` (`bigint unsigned AUTO_INCREMENT PK`)
  - `event_id` (`varchar(128) NOT NULL`, `UNIQUE KEY infor_arsip_webhook_events_event_id_unique`)
  - `event_type` (`varchar(64) NOT NULL`, `INDEX`)
  - `payload_sha256` (`varchar(64) NOT NULL`)
  - `processing_status` (`varchar(32) NOT NULL DEFAULT 'processing'`, `INDEX`)
  - `surat_persetujuan_id` (`bigint unsigned NULL`, FK → `surat_persetujuans.id ON DELETE SET NULL`)
  - `source_document_id`, `approval_ref`, `idempotency_key` (`varchar(64) NULL`, masing-masing terindeks)
  - `infor_arsip_doc_id` (`varchar(128) NULL`, `INDEX`)
  - `response_status_code` (`smallint unsigned NULL`), `failure_message` (`text NULL`)
  - `attempt_count` (`int unsigned NOT NULL DEFAULT 1`), `conflict_count` (`int unsigned NOT NULL DEFAULT 0`)
  - `received_at` (`timestamp NOT NULL`), `processed_at` (`timestamp NULL`), `last_conflict_at` (`timestamp NULL`), `created_at`/`updated_at`

### 3.2 Tabel `surat_persetujuans`
| Aspek / Kolom | Sebelum Stage 2B | Sesudah Stage 2B |
|---|---|---|
| `pengajuan_id` | `NOT NULL`, FK `ON DELETE CASCADE` | `NULL` (`DEFAULT NULL`), FK `ON DELETE SET NULL` |
| `approval_ref` | `varchar(64) NOT NULL`, `UNIQUE` | `varchar(64) NULL`, **`UNIQUE` tetap dipertahankan** |
| `idempotency_key` | `varchar(64) NOT NULL`, `UNIQUE` | `varchar(64) NULL`, **`UNIQUE` tetap dipertahankan** |
| `jenis_surat` | `enum('surat_pengantar','surat_keterangan','sk_magang','sk_seminar') DEFAULT 'surat_pengantar'` | **Tidak diubah** (tetap memakai `'surat_pengantar'`) |
| Relasi tujuan | Tidak ada | `periode_id` (`NULL`, FK `nullOnDelete`), `mitra_id` (`NULL`, FK `nullOnDelete`) |
| Atribut surat mandiri | Tidak ada (bergantung pada `$surat->pengajuan`) | `nama_instansi_tujuan`, `alamat_instansi_tujuan`, `kota_instansi_tujuan`, `bidang_divisi`, `posisi_magang`, `kontak_instansi`, `email_instansi`, `nama_penerima_surat` (opsional), `jabatan_penerima_surat` (wajib pada form Stage 3, nullable di DB untuk kompatibilitas baris lama), `tanggal_mulai`, `tanggal_selesai`, `deskripsi_kegiatan` |
| Atribut snapshot identitas | Tidak ada | `mahasiswa_nim_snapshot`, `mahasiswa_nama_snapshot`, `prodi_nama_snapshot`, `fakultas_nama_snapshot`, `semester_berjalan_snapshot` (`tinyint unsigned NULL`), `tahun_akademik_snapshot` |

**Evaluasi Snapshot Identitas & Semester Berjalan:**
Snapshot identitas mahasiswa (`NIM`, `nama`, `prodi`, `fakultas`) dan `semester_berjalan_snapshot` + `tahun_akademik_snapshot` disimpan langsung pada `surat_persetujuans` karena profil mahasiswa bersifat *mutable* lintas semester (mis. mahasiswa naik dari semester 6 ke semester 7 atau lulus), sedangkan dokumen resmi yang disetujui Kaprodi dan dicatat oleh Infor-Arsip bersifat *immutable*. Dengan menyimpan snapshot dan memakai accessor `resolved*()` pada `SuratPersetujuan`, surat historis lama yang bersnapshot `NULL` tetap terlayani melalui relasi `mahasiswa`/`prodi`/`pengajuan`, sedangkan permohonan mandiri baru membekukan kondisi akademik saat pengajuan.

### 3.3 Tabel `pengajuan_magangs`
- **Sebelum:** Hanya memiliki `pengajuan_awal_id` (`self FK`) untuk merujuk `PengajuanMagang` jenis `surat_pengantar`.
- **Sesudah:** Ditambahkan kolom `surat_persetujuan_id` (`bigint unsigned NULL`, `INDEX`, FK → `surat_persetujuans.id ON DELETE SET NULL`) tepat setelah `pengajuan_awal_id`, tanpa mengubah data maupun FK historis `pengajuan_awal_id`.

---

## 4. Strategi Webhook Deduplication & Evaluasi Risiko Audit Stage 2A

### 4.1 Alur Deduplikasi Persisten (`claimWebhookEvent`)
1. `authorizeWebhookRequest()` memvalidasi `X-Infor-Arsip-Timestamp` (±300 detik), `X-Infor-Arsip-Signature` (`HMAC-SHA256(rawBody)`), `event_id` wajib, serta menghitung `payload_sha256 = hash('sha256', $rawPayload)`. **Cache tidak lagi digunakan.**
2. `claimWebhookEvent()` mengeksekusi `DB::transaction()` + `InforArsipWebhookEvent::where('event_id', $eventId)->lockForUpdate()->first()`:
   - Jika belum ada: melakukan `INSERT` dengan `processing_status = 'processing'`. Jika dua proses paralel menabrak constraint `UNIQUE(event_id)` (`UniqueConstraintViolationException` / SQLSTATE `23000`), transaksi kedua melakukan retry pembacaan baris dengan `lockForUpdate()`.
   - Jika `payload_sha256` berbeda untuk `event_id` yang sama: menaikkan `conflict_count`, mencatat `last_conflict_at` & log `CRITICAL`, lalu mengembalikan **HTTP `409 Conflict`** tanpa merusak status event asli.
   - Jika `processing_status === 'processed'` dan payload identik: mengembalikan **HTTP `200 OK`** (`idempotent: true`) tanpa memanggil IA-03 maupun memutasi `SuratPersetujuan`.
   - Jika `processing_status === 'failed_permanent'`: mengembalikan kode penolakan tersimpan (`422`/`404`) tanpa memproses ulang.
   - Jika `processing_status === 'processing'` dalam jendela aktif (<120 detik): mengembalikan **HTTP `503`** agar worker duplikat tidak melakukan unduhan/penerbitan paralel.
   - Jika `processing_status === 'failed_transient'` (atau `'processing'` stale >120 detik): menaikkan `attempt_count`, mengembalikan status ke `'processing'`, dan mengizinkan retry aman.
3. Saat finalisasi di `webhookPublished` / `webhookFailed`, `SuratPersetujuan::whereKey($surat->id)->lockForUpdate()` dikunci di dalam transaksi bersama pembaruan `infor_arsip_webhook_events` menjadi `'processed'`.

### 4.2 Evaluasi 3 Risiko Review Stage 2A (Bagian E)

1. **Signature HMAC masih menggunakan `rawBody` tanpa mengikat timestamp:**
   - **Status:** Kontrak tidak diubah sepihak (sesuai aturan proyek dan [DOKUMENTASI_API_INFOR_ARSIP.md](file:///c:/Users/subag/Documents/mbkm/DOKUMENTASI_API_INFOR_ARSIP.md#L214,L353), Infor-Arsip `WebhookDispatcherService.php:50` masih menandatangani `rawBody`).
   - **Mitigasi saat ini:** Karena `event_id` berada di dalam `rawBody` yang ditandatangani HMAC dan tersimpan persisten di DB, replay dengan mengganti header `X-Infor-Arsip-Timestamp` ke waktu baru tetap terdeteksi sebagai duplikat `event_id` (`200` idempoten tanpa efek samping).
   - **Perubahan lintas repository yang diperlukan:** Sepakati versi header baru (mis. `X-Infor-Arsip-Signature-Version: v2`) agar kedua repo (`WebhookDispatcherService` di Infor-Arsip dan `InforArsipService::verifyWebhookSignature` di LINTAS) mendukung masa transisi *dual-verify* `HMAC-SHA256("{$timestamp}.{$rawBody}", secret)` sebelum menonaktifkan v1.
2. **HTTP `409` pada webhook duplikat dapat memicu retry berulang:**
   - **Perbaikan:** Duplikat `event_id` dengan payload identik yang berstatus `'processed'` kini mengembalikan **HTTP `200 OK`** (`idempotent: true`), bukan `409`. Kode `409 Conflict` hanya dikembalikan apabila `event_id` sama datang dengan payload berbeda (*payload tampering/conflict*).
3. **Hash mismatch PDF final tidak boleh otomatis dianggap kegagalan penerbitan di Infor-Arsip:**
   - **Perbaikan:** Pada `InforArsipVerificationController::webhookPublished()` dan `InforArsipService::reconcileStatus()`, apabila unduhan IA-03 mengalami `hash_mismatch`, file sementara dihapus dan `SuratPersetujuan` **tidak** ditandai `gagal_terbit`; status dipertahankan `dikirim_ke_arsip` dengan `sync_status = 'pending_delivery'`, log `CRITICAL` dicatat, dan event dicatat `failed_transient` (`503`) sehingga rekonsiliasi IA-02 / pengiriman ulang IA-03 dapat memulihkan dokumen yang sudah sah terbit di Infor-Arsip.

---

## 5. Strategi Kompatibilitas Data Lama

1. **Kolom baru bersifat `nullable()` di level DDL:** Menjamin seluruh baris `surat_persetujuans` dan `pengajuan_magangs` yang sudah ada tetap valid tanpa mengisi nilai fiktif (`jabatan_penerima_surat` diwajibkan pada form request Stage 3, bukan `NOT NULL` pada `ALTER TABLE`).
2. **Pemeliharaan `pengajuan_awal_id` & `pengajuan_id`:** Baris `PengajuanMagang` lama tetap memakai `pengajuan_awal_id`; baris `SuratPersetujuan` lama tetap terhubung melalui `pengajuan_id` (kini terlindungi `nullOnDelete` agar penghapusan draf pengajuan tidak menghapus arsip surat resmi).
3. **Accessor Fallback `resolved*()` pada `SuratPersetujuan`:** `resolvedInstansiNama()`, `resolvedInstansiAlamat()`, `resolvedBidangDivisi()`, `resolvedMahasiswaNama()`, `resolvedMahasiswaNim()`, `resolvedProdiNama()` membaca kolom mandiri/snapshot lebih dulu lalu fallback ke relasi `$this->mitra`, `$this->pengajuan`, `$this->mahasiswa`, dan `$this->prodi`.

---

## 6. Hasil Pengujian dan Environment

### 6.1 Suite Lengkap pada SQLite `:memory:`
- **Command:** `php artisan test`
- **Environment:** SQLite `:memory:`, `CACHE_STORE=array`, `Http::fake()`, `Storage::fake('local')`, menjalankan 3 file migrasi Stage 2B nyata secara programatik pada `Stage2BDatabaseAndDeduplicationTest`.
- **Hasil:** **`52 passed (206 assertions)`**, durasi **`11.32s`**, `0 failed`, `0 skipped`.

### 6.2 Migrasi Penuh, Pengujian Stage 2B, & Konkurensi Paralel pada MySQL 8.4.3 Terisolasi
- **Database Testing Terisolasi:** `mbkm_fakultas_testing` (MySQL `8.4.3`, terpisah total dari `mbkm_fakultas`).
- **Pemeriksaan status DB default (`mbkm_fakultas`):** `php artisan migrate:status` menunjukkan 3 migrasi `2026_11_28_*` tetap `Pending` (tidak pernah dijalankan ke produksi/lokal).
- **Migrasi penuh pada `mbkm_fakultas_testing`:** `php artisan migrate:fresh --force` (dengan `DB_CONNECTION=mysql`, `DB_DATABASE=mbkm_fakultas_testing`) menjalankan seluruh **67 migrasi** sukses (`DONE`) dan diverifikasi lewat `SHOW CREATE TABLE`.
- **Test Suite Stage 2B pada MySQL 8.4.3:** `php artisan test tests/Feature/Stage2BDatabaseAndDeduplicationTest.php` (dengan `DB_CONNECTION=mysql`, `DB_DATABASE=mbkm_fakultas_testing`) → **`9 passed (52 assertions)`**, durasi **`5.87s`** (termasuk `test_09` rollback `down()` + `up()` nyata di MySQL 8.4.3).
- **Uji Konkurensi Paralel 2 Proses OS Nyata pada MySQL InnoDB:** Dua proses PHP paralel (`worker1` dan `worker2` via `Start-Job`) mengirim `POST /api/v1/infor-arsip/webhook/document-failed` dengan `event_id` identik secara bersamaan ke `mbkm_fakultas_testing`:
  - `worker1` → `200:{"message":"Status kegagalan dicatat."}`
  - `worker2` → `503:{"message":"Webhook event sedang diproses secara bersamaan. Coba lagi sesaat.","event_id":"evt-mysql-parallel-01"}`
  - Verifikasi DB: `count=1`, `status=processed`, `attempts=1`, `conflicts=0`.

| Skenario Uji Wajib Stage 2B | Metode Uji | SQLite `:memory:` | MySQL `8.4.3` (`mbkm_fakultas_testing`) |
|---|---|---|---|
| Insert surat mandiri tanpa `pengajuan_id` + snapshot | `test_01_insert_standalone_surat_without_pengajuan_id_and_capture_snapshot` | **PASS** | **PASS** |
| Nullable `approval_ref` & `idempotency_key` (multi pending) | `test_02_nullable_approval_ref_and_idempotency_key_allow_multiple_pending_letters` | **PASS** | **PASS** |
| Kompatibilitas record historis & `nullOnDelete` arsip | `test_03_historical_records_remain_compatible_and_archive_survives_pengajuan_delete` | **PASS** | **PASS** |
| `UNIQUE(event_id)` pada level database | `test_04_unique_event_id_enforced_at_database_level` | **PASS** | **PASS** |
| Concurrent webhook delivery (`processing` & `processed`) | `test_05_concurrent_webhook_delivery_...` + 2-worker parallel MySQL InnoDB run | **PASS** | **PASS** |
| Retry setelah kegagalan sementara IA-03 (`503` → `200`) | `test_06_retry_after_transient_ia03_failure_succeeds_without_duplicate_issuance` | **PASS** | **PASS** |
| `event_id` sama dengan payload berbeda (`409` + conflict count) | `test_07_same_event_id_with_different_payload_is_rejected_and_recorded_as_conflict` | **PASS** | **PASS** |
| Relasi SK Magang (`surat_keterangan`) ke surat resmi | `test_08_sk_magang_can_reference_official_published_surat_persetujuan` | **PASS** | **PASS** |
| Rollback migrasi tanpa kehilangan data | `test_09_stage_2b_migration_rollback_preserves_existing_and_nullable_records` | **PASS** | **PASS** |

---

## 7. Risiko Migrasi dan Rollback

1. **Keterkaitan FK saat `down()` pada `2026_11_28_000002`:**
   - Jika data mandiri (`pengajuan_id IS NULL`, `approval_ref IS NULL`, atau `idempotency_key IS NULL`) sudah tercipta sebelum rollback, method `down()` sengaja memeriksa `whereNull(...)->doesntExist()` sebelum mengembalikan constraint `NOT NULL` agar rollback **tidak gagal** dan **tidak menghapus baris data**.
   - Konsekuensi: kolom-kolom baru & tabel `infor_arsip_webhook_events` terhapus bersih saat rollback, sementara constraint nullable dipertahankan apabila sudah ada data mandiri.
2. **Migrasi Historis Non-Portabel ke SQLite:**
   - Migrasi lama `2026_06_01_000001_update_dokumens_enum.php:9` dan `2026_06_04_000002:35-36` memakai raw `ALTER TABLE ... MODIFY ... ENUM(...)` MySQL tanpa guard `DB::getDriverName() === 'mysql'`. Seluruh migrasi Stage 2B menghindari raw SQL MySQL agar portabel di MySQL dan SQLite.
3. **Timeout Worker pada `processing_status = 'processing'`:**
   - Jika proses PHP worker mati mendadak saat mengunduh IA-03, baris event tetap berstatus `'processing'` hingga melewati batas stale 120 detik (`InforArsipVerificationController.php:599`), setelah itu retry berikutnya diizinkan mengambil alih secara otomatis.

---

## 8. Bukti `file:baris`

- **Migrasi Stage 2B:**
  - `database/migrations/2026_11_28_000001_create_infor_arsip_webhook_events_table.php:12-34` (`UNIQUE(event_id)`, FK `nullOnDelete`, kolom audit/konflik)
  - `database/migrations/2026_11_28_000002_make_surat_persetujuans_standalone.php:18-99,105-169` (nullable + `nullOnDelete`, 20 kolom mandiri/snapshot, `down()` aman tanpa hilang data)
  - `database/migrations/2026_11_28_000003_add_surat_persetujuan_id_to_pengajuan_magangs_table.php:15-34` (`surat_persetujuan_id` nullable + rollback)
- **Model & Relasi:**
  - `app/Models/InforArsipWebhookEvent.php:7-38`
  - `app/Models/SuratPersetujuan.php:14-195` (`STANDALONE_SUBMISSION_FIELDS`, `$fillable`, `$casts`, relasi, `fillIdentitySnapshot()`, `resolved*()`)
  - `app/Models/PengajuanMagang.php:10,22`, `app/Models/MahasiswaProfile.php:22`, `app/Models/Mitra.php:19`, `app/Models/Periode.php:11`
- **Deduplikasi Persisten & Penanganan Hash Mismatch:**
  - `app/Http/Controllers/API/InforArsipVerificationController.php:100-346,352-427` (`webhookPublished()`, `webhookFailed()`)
  - `app/Http/Controllers/API/InforArsipVerificationController.php:470-667` (`authorizeWebhookRequest()`, `claimWebhookEvent()`, `attachDocumentMetadataToEvent()`, `finalizeWebhookEvent()`)
  - `app/Services/InforArsipService.php:729-741` (penanganan `hash_mismatch` pada `reconcileStatus()` tetap `pending_delivery`)
- **Pengujian:**
  - `tests/Feature/Stage2BDatabaseAndDeduplicationTest.php:1-462` (`test_01`–`test_09`)
  - `tests/Feature/SecurityAndIntegrationTest.php:118-163,453-478,579-585,1229-1275`

---

## 9. Blocker Tersisa

1. **Implementasi Workflow & UI Stage 3:** Controller/rute/UI pengajuan surat mandiri mahasiswa (`Mahasiswa\SuratPermohonanController`), pengetatan state machine `Kaprodi\SuratPersetujuanController` (`lockForUpdate`, blokir `ditolak_kaprodi`, notifikasi), pembekuan otoritas Admin pada `surat_pengantar`, pembaruan `preliminary_pdf.blade.php` (membaca atribut mandiri & kop resmi UIN SMH Banten), dan penjadwalan command rekonsiliasi IA-02 belum termasuk dalam Stage 2B.
2. **Peningkatan Kontrak HMAC Lintas Repository (`v2`):** Penandatanganan `timestamp . "." . rawBody` masih menunggu kesepakatan dan rilis sinkron dengan repository Infor-Arsip (`WebhookDispatcherService`).

---

## 10. Status

**PASS** — Fondasi database Surat Permohonan Magang mandiri, relasi `pengajuan_magangs.surat_persetujuan_id`, serta deduplikasi webhook persisten berbasis transaksi DB & constraint `UNIQUE(event_id)` telah terimplementasi dan terverifikasi lulus penuh pada **SQLite (`52 passed, 206 assertions`)** maupun **MySQL 8.4.3 testing terisolasi (`mbkm_fakultas_testing`: 67 migrasi sukses, 9/9 test Stage 2B lulus, rollback teruji tanpa kehilangan data, dan uji konkurensi paralel 2 proses InnoDB terbukti aman)**.
