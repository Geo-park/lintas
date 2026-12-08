# STAGE 2A — SECURITY HARDENING (LINTAS ↔ INFOR-ARSIP)

**Repository:** LINTAS / MBKM Fakultas (`C:\Users\subag\Documents\mbkm\mbkm_fakultas`)  
**Tanggal:** 27 November 2026  
**Peran:** Senior Laravel Security Engineer  
**Acuan:**  
- [01_AUDIT_FONDASI_LINTAS.md](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/docs/audit/01_AUDIT_FONDASI_LINTAS.md)  
- [02_AUDIT_WORKFLOW_SURAT_MANDIRI.md](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/docs/audit/02_AUDIT_WORKFLOW_SURAT_MANDIRI.md)  
- [DOKUMENTASI_API_INFOR_ARSIP.md](file:///c:/Users/subag/Documents/mbkm/DOKUMENTASI_API_INFOR_ARSIP.md)  
- [pondasi_integrasi.md](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/pondasi_integrasi.md)  

---

## 1. Ringkasan Perubahan

Stage 2A memfokuskan pengamanan integrasi LINTAS ↔ Infor-Arsip tanpa mengubah alur kerja Mahasiswa/Kaprodi/Admin, tanpa mengubah UI maupun template PDF, dan tanpa membuat atau menjalankan migrasi database baru:

1. **Hardening Autentikasi Webhook (`MB-02` & `MB-03`):**
   - Menghapus total fallback autentikasi `Bearer` (`service_token`) pada endpoint webhook.
   - Mewajibkan header `X-Infor-Arsip-Timestamp` (format *unix seconds* dalam batas toleransi ±300 detik) dan header `X-Infor-Arsip-Signature` (`HMAC-SHA256(rawBody, webhook_secret)` dengan `hash_equals()`).
   - Mewajibkan `event_id` pada payload webhook dan menerapkan guard anti-replay sementara dalam cache window (`409 Conflict`), serta mencatat kebutuhan tabel deduplikasi persisten sebagai **BLOCKER Stage 2B**.
2. **Penutupan SSRF, Kebocoran API Key, dan Redirect Lintas Origin:**
   - Menghapus seluruh penggunaan `download_url`, `final_pdf_base64`, dan `final_pdf_file` dari webhook `document-published` (serta `download_url` dari respons `sendLetter`), sehingga pengunduhan PDF final hanya dilakukan melalui endpoint privat IA-03 (`GET /api/v1/documents/{document_id}/download`) berbasis origin tepercaya dan `document_id` tervalidasi (`^[A-Za-z0-9_-]{1,128}$`).
   - Memvalidasi skema HTTPS (wajib pada `production` atau saat `require_https` aktif), kecocokan skema, host, dan port terhadap konfigurasi origin Infor-Arsip, serta menolak kredensial *userinfo* (`user:pass@`) dan URL non-IA-03.
   - Menonaktifkan pengikutan redirect (`allow_redirects => false`) pada seluruh request HTTP keluar yang membawa API key (`IA-01`, `IA-02`, `IA-03`) dan memblokir respons `3xx`.
3. **Perbaikan Retry, Penanganan Status Sementara, & Kesiapan Rekonsiliasi IA-02:**
   - Mengubah `Http::retry()` pada `sendLetter()` menggunakan `throw: false` dan filter `$when` agar retry hanya berjalan pada `ConnectionException` serta status HTTP sementara (`429`, `500`, `502`, `503`, `504`) dengan mempertahankan header `Idempotency-Key` yang sama persis.
   - Memastikan timeout, HTTP `429`, HTTP `503`, redirect yang diblokir, dan kegagalan transmisi tidak menandai `SuratPersetujuan` sebagai `gagal_terbit`, melainkan mempertahankan `status = 'dikirim_ke_arsip'` dengan `sync_status = 'timeout'` atau `'unknown'`.
   - Memblokir `sendLetter()` agar tidak mengirim ulang permintaan penerbitan baru ketika `sync_status` masih `timeout`/`unknown`/`pending_delivery`, serta menambahkan method kesiapan rekonsiliasi IA-02 (`SuratPersetujuan::needsReconciliation()`, `scopePendingReconciliation()`, `markSyncUncertain()`, dan `InforArsipService::reconcileStatus()`) tanpa menambahkan scheduler baru.
4. **Pengujian Keamanan Otomatis (Mock HTTP & Fixture Aman):**
   - Memperbarui 7 test webhook yang sebelumnya memakai fallback Bearer/base64 dan menambahkan 10 test keamanan baru (`test_25` s.d. `test_34`) pada `SecurityAndIntegrationTest`.

---

## 2. Daftar File yang Dimodifikasi

| No | File | Jenis Perubahan | Ringkasan |
|---|---|---|---|
| 1 | [config/infor_arsip.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/config/infor_arsip.php) | Modifikasi | Menambahkan dukungan `INFOR_ARSIP_ORIGIN`, opsi `require_https`, dan batas ukuran PDF `max_pdf_bytes`. |
| 2 | [app/Models/SuratPersetujuan.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/app/Models/SuratPersetujuan.php) | Modifikasi | Menambahkan `needsReconciliation()`, `scopePendingReconciliation()`, dan `markSyncUncertain()` untuk kesiapan IA-02 tanpa perubahan skema DB. |
| 3 | [app/Services/InforArsipService.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/app/Services/InforArsipService.php) | Modifikasi | Menambahkan `validateTrustedUrl()`, `isValidDocumentId()`, `buildPublicUrl()`, `reconcileStatus()`, penonaktifan redirect, perbaikan `Http::retry(..., throw: false)`, pemisahan status sementara vs definitif, serta penghapusan konsumsi `download_url`. |
| 4 | [app/Http/Controllers/API/InforArsipVerificationController.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/app/Http/Controllers/API/InforArsipVerificationController.php) | Modifikasi | Menghapus fallback Bearer webhook, mewajibkan `X-Infor-Arsip-Timestamp`, `X-Infor-Arsip-Signature`, dan `event_id`, memblokir `download_url`, mengunci unduhan final ke IA-03, serta sanitasi log & metadata. |
| 5 | [tests/Feature/SecurityAndIntegrationTest.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/tests/Feature/SecurityAndIntegrationTest.php) | Modifikasi | Menyelaraskan uji webhook terhadap kontrak HMAC + IA-03 dan menambahkan 10 skenario uji keamanan baru (`test_25`–`test_34`). |
| 6 | [docs/implementation/03_STAGE_2A_SECURITY_HARDENING.md](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/docs/implementation/03_STAGE_2A_SECURITY_HARDENING.md) | Baru | Laporan implementasi dan verifikasi Stage 2A. |

*Catatan cakupan:* Tidak ada perubahan pada migrasi database, workflow Mahasiswa/Kaprodi/Admin, view Blade/PDF, maupun `routes/console.php`.

---

## 3. Temuan Keamanan Sebelum dan Sesudah

| ID Audit | Masalah Sebelum Hardening | Kondisi Sesudah Stage 2A | Status |
|---|---|---|---|
| **SEC-01** | Webhook mengizinkan fallback Bearer `service_token` ketika HMAC gagal (bahkan di production) dan menganggap header `X-Infor-Arsip-Timestamp` opsional. | Fallback Bearer dihapus total. Header `X-Infor-Arsip-Timestamp` (unix seconds dalam batas toleransi ±300 detik) dan `X-Infor-Arsip-Signature` (`HMAC-SHA256(rawBody)`) wajib valid; selain itu ditolak `401`. | **FIXED** |
| **SEC-02** | Webhook `document-published` dan `sendLetter` menerima `download_url` arbitrer serta `fetchAndStoreFinalPdf()` mengirim `Authorization: Bearer <INFOR_ARSIP_API_KEY>` ke URL eksternal dan mengikuti redirect. | `download_url` ditolak (`422`) di webhook dan dihapus dari `sendLetter`. Pengunduhan PDF final hanya melalui IA-03 berbasis origin konfigurasi + `document_id` tervalidasi, `validateTrustedUrl()`, serta `allow_redirects => false`. | **FIXED** |
| **Retry & Status** | `Http::retry(2, 500)` memakai `throw = true` sehingga `429`, `503`, dan `404` melempar `RequestException` ke `catch (\Throwable)` dan menandai surat `gagal_terbit` secara permanen. | `retry(..., throw: false)` hanya me-retry `ConnectionException` dan HTTP `429`/`500`/`502`/`503`/`504` dengan `Idempotency-Key` yang sama; kegagalan sementara/timeout/redirect mempertahankan `dikirim_ke_arsip` + `sync_status` `unknown`/`timeout` dan memblokir pengiriman ulang sebelum rekonsiliasi IA-02. | **FIXED** |
| **SEC-04 (Replay)** | Anti-replay memakai `Cache::has('webhook_replay_' . $signature)` berdurasi 10 menit tanpa kewajiban `event_id` dan tanpa tabel persisten. | `event_id` diwajibkan dan dicek bersama hash signature untuk mencegah replay dalam jendela aktif (`409 Conflict`). Namun **deduplikasi persisten lintas restart / `cache:clear` belum dapat ditegakkan tanpa tabel DB baru**. | **PARTIAL / BLOCKER (Stage 2B)** |
| **Fallback URL QR** | `buildUrl('/v/' . $qrToken)` menghasilkan prefix ganda `/api/v1/v/{token}`. | Diganti dengan `buildPublicUrl('/v/' . $qrToken)` berbasis origin tepercaya tanpa `/api/v1`. | **FIXED** |
| **Log Leakage** | `InforArsipService::sendLetter()` mencatat `$e->getTraceAsString()` dan `verifyApproval()` mencatat hash expected/received ke log. | Stack trace dan nilai expected/received hash tidak lagi dicatat ke log. | **FIXED** |

---

## 4. Detail Keputusan Autentikasi Webhook

1. **Penghapusan Fallback Bearer Token:**
   - Pada `InforArsipVerificationController::authorizeWebhookRequest()`, seluruh cabang pengecekan `$request->bearerToken()` dihapus. Endpoint `MB-02` (`document-published`) dan `MB-03` (`document-failed`) hanya menerima autentikasi HMAC webhook.
2. **Kewajiban Timestamp & Toleransi Waktu:**
   - Header `X-Infor-Arsip-Timestamp` wajib hadir, bertipe string digit unix seconds (`^\d{1,13}$`, bernilai positif), dan memenuhi `abs(time() - $parsedTimestamp) <= config('infor_arsip.webhook_tolerance_seconds', 300)`. Permintaan tanpa timestamp, format tidak valid, lampau (>300 detik), atau terlalu jauh di masa depan (>300 detik) ditolak dengan HTTP `401`.
3. **Algoritma HMAC Sesuai Kontrak yang Disepakati:**
   - Berdasarkan [DOKUMENTASI_API_INFOR_ARSIP.md](file:///c:/Users/subag/Documents/mbkm/DOKUMENTASI_API_INFOR_ARSIP.md#L214) dan [DOKUMENTASI_API_INFOR_ARSIP.md](file:///c:/Users/subag/Documents/mbkm/DOKUMENTASI_API_INFOR_ARSIP.md#L353), kontrak aktif antara LINTAS dan Infor-Arsip menandatangani `HMAC-SHA256(raw JSON body, shared secret)` (terverifikasi juga pada `WebhookDispatcherService` Infor-Arsip yang belum mengikat timestamp ke dalam string HMAC).
   - Sesuai aturan agar tidak mengubah kontrak sepihak, `InforArsipService::verifyWebhookSignature()` memverifikasi `hash_hmac('sha256', $rawPayload, $this->webhookSecret)` menggunakan `hash_equals()`, menolak payload kosong, header kosong, atau secret yang belum dikonfigurasi.
   - **Catatan Kontrak Terbuka:** Peningkatan ke `HMAC-SHA256(timestamp . "." . rawBody, secret)` tetap menjadi item penyelarasan lintas repository pada tahap berikutnya agar timestamp ikut terikat kriptografis.
4. **Deduplikasi Event & Guard Replay:**
   - Setiap webhook wajib menyertakan `event_id` (`string`, non-blank, maksimal 128 karakter; selain itu ditolak `422`).
   - Setelah validasi dan pemrosesan berhasil (atau status terminal idempoten terkonfirmasi), `recordWebhookEventProcessed()` mencatat hash `event_id` dan hash `signature` ke cache store aplikasi dengan TTL `max(600, $tolerance * 2)`. Pengiriman ulang event yang sama ditolak dengan HTTP `409 Conflict`.
   - Pencatatan dilakukan setelah proses sukses agar kegagalan sementara unduhan IA-03 (`503`) tetap dapat di-retry oleh outbox Infor-Arsip tanpa terkunci palsu sebagai replay attack.
   - **Batasan Stage 2A:** Guard cache **bukan** pengganti deduplikasi persisten; karena pembuatan migrasi DB dilarang pada Stage 2A, kebutuhan tabel permanen `infor_arsip_webhook_events` dicatat sebagai **BLOCKER** di Bagian 8.

---

## 5. Penanganan SSRF dan Redirect

1. **Penghapusan Input URL Eksternal (`download_url`):**
   - `InforArsipVerificationController::webhookPublished()` secara eksplisit menolak request yang menyertakan `download_url` (`422 Unprocessable Entity` + log `CRITICAL`) dan menghapus dukungan `final_pdf_file` serta `final_pdf_base64`.
   - `InforArsipService::sendLetter()` tidak lagi memproses field `download_url` maupun `final_pdf_base64` dari respons IA-01.
2. **Penguncian ke Endpoint Privat IA-03:**
   - `webhookPublished()` mewajibkan `document_id` dengan pola ketat `^[A-Za-z0-9_-]{1,128}$` (mencegah path traversal, query injection, dan authority confusion).
   - `InforArsipService::downloadFinalPdf()` memvalidasi ulang `isValidDocumentId($documentId)` lalu menyusun URL secara deterministik dari origin terkonfigurasi: `{INFOR_ARSIP_ORIGIN}/api/v1/documents/{document_id}/download`.
3. **Validasi Origin, Skema HTTPS, dan Host (`validateTrustedUrl`):**
   - Menolak URL dengan `user`/`pass` (*userinfo*).
   - Memeriksa skema hanya `http` atau `https`. Pada `app()->isProduction()` atau `config('infor_arsip.require_https') === true`, hanya `https` yang diizinkan.
   - Menyamakan skema, host (*case-insensitive*), dan port secara eksak terhadap konfigurasi `infor_arsip.base_url` / `infor_arsip.origin`.
   - `fetchAndStoreFinalPdf()` membatasi path yang boleh diunduh hanya pola `#^/api/v1/documents/[A-Za-z0-9_-]{1,128}/download$#`, memvalidasi magic bytes `%PDF-`, batas ukuran `max_pdf_bytes`, dan kecocokan SHA-256 (`hash_equals()`).
4. **Penonaktifan Redirect Lintas Origin:**
   - Seluruh pemanggilan HTTP keluar ber-API key (`newIssuePendingRequest()`, `fetchAndStoreFinalPdf()`, `checkStatus()`) menyertakan `->withOptions(['allow_redirects' => false])`.
   - Jika server tujuan mengembalikan status `3xx` (`$response->redirect()`), LINTAS memblokir respons, tidak mengikuti header `Location`, tidak pernah mengirim ulang `Authorization: Bearer <api_key>`, dan tidak menandai surat sebagai `gagal_terbit`.

---

## 6. Matriks Status HTTP dan Retry

| Operasi / Kondisi | Kode / Exception | Retry Otomatis? | Idempotency-Key | Perubahan `SuratPersetujuan.status` & `sync_status` | Aksi Lanjutan / Rekonsiliasi |
|---|---|---|---|---|---|
| **IA-01** `POST /documents/issue` sukses | `200`, `201`, `202` | Tidak | Tetap sama | `status = 'dikirim_ke_arsip'`, `sync_status = 'processing'` | Menunggu webhook `MB-02`/`MB-03` atau rekonsiliasi IA-02 |
| **IA-01** Gangguan rate limit / layanan sementara | `429`, `503`, `500`, `502`, `504` | Ya (hingga `retry_times`, filter `$when`, `throw: false`) | **Identik di setiap retry** | Tetap `status = 'dikirim_ke_arsip'`, `sync_status = 'unknown'` (**tidak** `gagal_terbit`) | Siap direkonsiliasi via IA-02 (`needsReconciliation() === true`) |
| **IA-01** Timeout / jaringan terputus | `ConnectionException` | Ya (hingga `retry_times`) | **Identik di setiap retry** | Tetap `status = 'dikirim_ke_arsip'`, `sync_status = 'timeout'` (**tidak** `gagal_terbit`) | Siap direkonsiliasi via IA-02 (`needsReconciliation() === true`) |
| **IA-01** Redirect terdeteksi | `301`, `302`, `307`, `308` | Tidak (diblokir `allow_redirects => false`) | Tetap sama | Tetap `status = 'dikirim_ke_arsip'`, `sync_status = 'unknown'` | Audit keamanan & rekonsiliasi IA-02 |
| **IA-01** Error tak terduga saat transmisi | `\Throwable` lain | Tidak | Tetap sama | Tetap `status = 'dikirim_ke_arsip'`, `sync_status = 'unknown'` | Rekonsiliasi IA-02 |
| **IA-01** Penolakan klien / payload definitif | `400`, `401`, `403`, `404` (setelah fallback), `409`, `413`, `422` | Tidak | Tetap sama | `status = 'gagal_terbit'`, `sync_status = 'failed'` | Perlu alur approval Kaprodi baru |
| **IA-01** Dipanggil ulang saat `sync_status` belum pasti | Guard sebelum HTTP (`timeout`, `unknown`, `pending_delivery`) | Tidak mengirim HTTP | Dipertahankan tanpa perubahan | Tidak berubah (`dikirim_ke_arsip`) | Mengembalikan `requires_reconciliation => true` untuk diarahkan ke IA-02 |
| **IA-03** Unduh PDF final dari webhook `MB-02` | `429`, `5xx`, `409`, timeout, redirect | Tidak | `X-Idempotency-Key` sama | Tetap `status = 'dikirim_ke_arsip'`, `sync_status = 'pending_delivery'`; webhook merespons `503` | Outbox Infor-Arsip dapat mengirim ulang atau diselesaikan via `reconcileStatus()` (IA-02) |
| **IA-03** Hash PDF final tidak cocok | `200` dengan hash mismatch | Tidak | Tetap sama | `status = 'gagal_terbit'`, `sync_status = 'failed'`; file dihapus | Webhook merespons `422`; perlu approval baru |

---

## 7. Hasil Pengujian Beserta Command dan Jumlah Tes

- **Command:** `php artisan test` (dijalankan di `c:\Users\subag\Documents\mbkm\mbkm_fakultas`)
- **Lingkungan Uji:** SQLite `:memory:`, `CACHE_STORE=array`, `Http::fake()` / `Http::fakeSequence()`, `Storage::fake('local')` (tanpa koneksi ke server Infor-Arsip produksi dan tanpa mengklaim kompatibilitas MySQL dari driver SQLite).
- **Hasil Akhir:** **`43 passed (148 assertions)`**, durasi **`12.31s`**, `0 failed`, `0 skipped`.

| Kelompok / Kasus Uji Keamanan | Metode Uji di `SecurityAndIntegrationTest` | Hasil |
|---|---|---|
| Webhook tanpa signature (termasuk dengan Bearer token) | `test_25_webhook_without_signature_is_rejected_even_with_bearer_token` | **PASS** (`401`) |
| Signature tidak valid (termasuk dengan Bearer token) | `test_07_webhook_palsu_atau_signature_salah`, `test_26_webhook_with_invalid_signature_is_rejected_even_with_bearer_token` | **PASS** (`401`) |
| Timestamp hilang, format salah, atau kedaluwarsa (±300s) | `test_27_webhook_with_missing_or_expired_timestamp_is_rejected` | **PASS** (`401`) |
| Replay event (`event_id` & signature duplikat) | `test_08_webhook_dikirim_ulang`, `test_28_webhook_replay_event_is_rejected` | **PASS** (`409`) |
| Payload `download_url` menuju domain eksternal / metadata IP | `test_29_webhook_download_url_to_external_domain_is_blocked_without_api_key_leak` | **PASS** (`422` & `Http::assertNothingSent()`) |
| Redirect `302` ke domain eksternal (IA-03 & IA-01) | `test_30_redirect_to_external_domain_is_blocked_without_leaking_credentials` | **PASS** (redirect diblokir, tidak membocorkan API key) |
| HTTP `429` / `503` dan timeout (`ConnectionException`) | `test_31_transient_429_503_and_timeout_do_not_mark_gagal_terbit` | **PASS** (tetap `dikirim_ke_arsip`, `sync_status` `unknown`/`timeout`) |
| Retry dengan `Idempotency-Key` tetap (`503` → `429` → `202`) | `test_32_retry_uses_same_idempotency_key_across_transient_failures` | **PASS** (3 percobaan, header identik) |
| Respons tidak diketahui tidak menyebabkan penerbitan ganda + IA-02 | `test_33_unknown_or_timeout_response_prevents_duplicate_issuance_and_reconciles_via_ia02` | **PASS** (blokir re-issue, rekonsiliasi IA-02 → IA-03 → `terbit`) |
| Penegakan skema HTTPS saat `require_https` aktif | `test_34_https_scheme_is_enforced_when_require_https_enabled` | **PASS** |
| Suite fondasi & penomoran surat existing | `ExampleTest` (2), `DocumentNumberServiceTest` (5), `SecurityAndIntegrationTest` (`test_01`–`test_24` + route/login) | **PASS** |

---

## 8. Risiko atau Blocker Tersisa

### BLOCKER #1 — Deduplikasi Event Webhook Persisten Membutuhkan Skema DB Baru (Stage 2B)
- **Alasan Blocker:** Sesuai batasan Stage 2A (*"Jangan membuat atau menjalankan migrasi database"* dan *"Jangan membuat penyimpanan sementara yang tidak tahan restart sebagai pengganti deduplikasi persisten"*), LINTAS belum memiliki tabel persisten dengan constraint `UNIQUE(event_id)`. Guard `Cache` saat ini bergantung pada `CACHE_STORE` (di `phpunit.xml` memakai `array`, dan pada MySQL `cache` dapat terhapus oleh `php artisan cache:clear` / kedaluwarsa TTL).
- **Rancangan Migrasi Stage 2B (Usulan):**
  Buat migrasi non-destruktif `create_infor_arsip_webhook_events_table.php` pada Stage 2B:
  - `id` (`bigIncrements`)
  - `event_id` (`string(128)->unique()`)
  - `event_type` (`string(64)->index()`)
  - `surat_persetujuan_id` (`foreignId('surat_persetujuan_id')->nullable()->constrained('surat_persetujuans')->nullOnDelete()`)
  - `source_document_id` (`string(64)->nullable()->index()`)
  - `idempotency_key` (`string(64)->nullable()->index()`)
  - `payload_sha256` (`string(64)`)
  - `processing_status` (`enum('processed', 'rejected')` atau `string(32)`)
  - `received_at` (`timestamp`)
  - `created_at` / `updated_at` (`timestamps`)
  - Catatan kompatibilitas MySQL: gunakan tipe kolom standar `Blueprint` Laravel tanpa raw `ALTER TABLE ... MODIFY` khusus MySQL, sehingga konsisten pada MySQL produksi maupun pengujian.

### Risiko / Item Lanjutan Non-Blocker Stage 2A
1. **Pengikatan Timestamp ke dalam Signature HMAC (Kontrak Lintas Repo):** Saat ini HMAC menandatangani `rawBody` sesuai kontrak `DOKUMENTASI_API_INFOR_ARSIP.md:214,353`. Pada Stage 2B/Sinkronisasi Infor-Arsip, kedua repository perlu menyepakati transisi ke `HMAC-SHA256(timestamp . "." . rawBody, secret)` agar `X-Infor-Arsip-Timestamp` tidak dapat diubah secara terpisah oleh perantara sebelum `event_id` kedaluwarsa.
2. **Penjadwalan Rekonsiliasi IA-02:** Method `reconcileStatus()` dan `scopePendingReconciliation()` telah siap di Stage 2A, namun belum dipanggil oleh command/scheduler karena pembuatan scheduler baru di luar cakupan Stage 2A (direncanakan di Stage 2B).
3. **Verifikasi Driver MySQL Nyata & E2E Staging:** Seluruh tes Stage 2A dijalankan pada SQLite `:memory:` dengan `Http::fake()`. Pengujian pada MySQL + PostgreSQL staging terhubung tetap diperlukan sebelum produksi.

---

## 9. Bukti `file:baris`

- **Konfigurasi origin, HTTPS, dan batas ukuran PDF:**
  - `config/infor_arsip.php:18-31` (`origin`, `base_url`, `require_https`, `max_pdf_bytes`)
- **Penghapusan fallback Bearer, kewajiban timestamp, HMAC, dan guard replay:**
  - `app/Http/Controllers/API/InforArsipVerificationController.php:381-460` (`authorizeWebhookRequest()`, `recordWebhookEventProcessed()`)
  - `app/Services/InforArsipService.php:775-783` (`verifyWebhookSignature()`)
- **Penutupan SSRF `download_url`, penguncian IA-03, validasi HTTPS/host/ID, & blokir redirect:**
  - `app/Http/Controllers/API/InforArsipVerificationController.php:103-112` (penolakan `download_url` di `webhookPublished`)
  - `app/Http/Controllers/API/InforArsipVerificationController.php:119,165-187` (validasi `document_id` dan pengambilan eksklusif via `downloadFinalPdf()`)
  - `app/Http/Controllers/API/InforArsipVerificationController.php:210-211` (`buildPublicUrl('/v/' . $qrToken)`)
  - `app/Services/InforArsipService.php:95-159` (`validateTrustedUrl()`, `isValidDocumentId()`)
  - `app/Services/InforArsipService.php:436-595` (`downloadFinalPdf()`, `fetchAndStoreFinalPdf()` dengan `allow_redirects => false`, pengecekan `$response->redirect()`, magic bytes `%PDF-`, dan SHA-256)
- **Perbaikan `Http::retry()`, pemisahan kondisi sementara vs definitif, & kesiapan IA-02:**
  - `app/Services/InforArsipService.php:194-200` (blokir pengiriman ulang saat `sync_status` `timeout`/`unknown`/`pending_delivery`)
  - `app/Services/InforArsipService.php:251-431,785-816` (`sendLetter()`, `newIssuePendingRequest()` dengan `retry(..., throw: false)`, `isTransientHttpStatus()`)
  - `app/Services/InforArsipService.php:601-769` (`checkStatus()` dengan `allow_redirects => false` dan `reconcileStatus()`)
  - `app/Models/SuratPersetujuan.php:106-143` (`needsReconciliation()`, `scopePendingReconciliation()`, `markSyncUncertain()`)
- **Pengujian keamanan otomatis:**
  - `tests/Feature/SecurityAndIntegrationTest.php:159-174` (`postSignedWebhook`)
  - `tests/Feature/SecurityAndIntegrationTest.php:364-563,932-999` (pembaruan `test_06`–`test_12`, `test_21`–`test_22`)
  - `tests/Feature/SecurityAndIntegrationTest.php:1102-1551` (`test_25`–`test_34`)

---

## 10. Kesimpulan

**Status Kesimpulan: PARTIAL** *(Lulus pada seluruh hardening kode Stage 2A yang diizinkan tanpa migrasi DB; terdapat 1 **BLOCKER** tersisa untuk Stage 2B).*

- **Lulus / Selesai (PASS):**
  - Autentikasi webhook ketat (HMAC-SHA256 `rawBody` + timestamp wajib ±300 detik, fallback Bearer token dihapus).
  - Penutupan SSRF `download_url`, penguncian ke endpoint privat IA-03 + validasi origin/HTTPS/host/`document_id`, serta penonaktifan redirect lintas origin saat membawa API key.
  - Perbaikan `Http::retry(..., throw: false)`, pelestarian `Idempotency-Key`, pemisahan kegagalan sementara (`429`/`503`/timeout/`unknown`) dari `gagal_terbit`, pencegahan penerbitan ganda, dan kesiapan rekonsiliasi IA-02 tanpa scheduler baru.
  - Seluruh **43 automated tests (148 assertions)** lulus setelah perubahan terakhir.
- **Tertahan / Blocker ke Stage 2B (BLOCKED):**
  - Deduplikasi `event_id` webhook yang persisten dan tahan restart/`cache:clear` membutuhkan tabel database baru (`infor_arsip_webhook_events` dengan constraint unik `event_id`), yang berada di luar batas Stage 2A karena larangan migrasi database pada tahap ini.
