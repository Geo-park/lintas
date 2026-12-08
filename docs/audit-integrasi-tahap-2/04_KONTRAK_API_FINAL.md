# KONTRAK API FINAL: INTEGRASI MBKM FAKULTAS – INFOR-ARSIP

**Sistem Terlibat:**  
1. **MBKM Fakultas** (Consumer & Provider — MySQL)  
2. **Infor-Arsip** (Consumer & Provider — PostgreSQL)  
**Versi Protokol:** v1.2 (Final Hardened Specification)  
**Tipe Komunikasi:** REST API over HTTPS + Webhook Callback  

---

## 1. PRINSIP DASAR & KEBIJAKAN KEAMANAN

1. **Terdistribusi & Terisolasi:** MBKM tetap menggunakan MySQL; Infor-Arsip menggunakan PostgreSQL. Tidak ada akses basis data silang.
2. **HTTPS Mandatori:** Pada lingkungan `production`, seluruh URL endpoint wajib menggunakan skema `https://`.
3. **Autentikasi Service-to-Service:**
   - Permintaan dari MBKM ke Infor-Arsip menggunakan header `Authorization: Bearer <INFOR_ARSIP_API_KEY>`.
   - Permintaan verifikasi dari Infor-Arsip ke MBKM menggunakan header `Authorization: Bearer <MBKM_SERVICE_TOKEN>`.
4. **Verifikasi Integritas Webhook:**
   - Infor-Arsip menandatangani payload mentah (*raw request body*) menggunakan HMAC-SHA256 dengan secret bersama (`INFOR_ARSIP_WEBHOOK_SECRET`). Tanda tangan dikirimkan via header `X-Infor-Arsip-Signature`.
   - Header waktu pembuatan `X-Infor-Arsip-Timestamp` wajib disertakan. Permintaan dengan selisih waktu > 300 detik akan ditolak.
5. **Idempotency Key:** Setiap dokumen memiliki UUIDv4 unik yang dikirimkan via header `X-Idempotency-Key` untuk mencegah duplikasi penerbitan.
6. **Integritas Berkas Fisik:** Status surat **TIDAK AKAN PERNAH** berubah menjadi `terbit` sebelum berkas fisik PDF final bertanda QR diterima, diverifikasi hash SHA-256-nya, dan tersimpan di penyimpanan privat (`app/private`).

---

## 2. SPESIFIKASI ENDPOINT OUTBOUND (MBKM -> INFOR-ARSIP)

### Endpoint A.1: Pendaftaran Draf Dokumen untuk Pembubuhan Stempel QR
Endpoint ini dipanggil oleh MBKM setelah Kaprodi menyetujui surat.

- **URL:** `{INFOR_ARSIP_BASE_URL}/documents/register-qr`
- **Metode:** `POST`
- **Enctype:** `multipart/form-data`
- **Headers:**
  ```http
  Authorization: Bearer <INFOR_ARSIP_API_KEY>
  X-Idempotency-Key: <surat.idempotency_key>
  Accept: application/json
  ```
- **Form Data Payload:**
  - `file_pdf` (Binary File, Wajib): Berkas fisik PDF awal tanpa gambar tanda tangan dan tanpa QR code.
  - `approval_ref` (String, Wajib): Referensi unik persetujuan Kaprodi (contoh: `APV-MBKM-2026-X8K1M9Q4`).
  - `idempotency_key` (String, Wajib): UUIDv4 transaksi.
  - `preliminary_pdf_hash` (String, 64 kar, Wajib): Hash SHA-256 berkas PDF awal.
  - `jenis_surat` (String, Wajib): `surat_pengantar` | `surat_keterangan`.
  - `nomor_surat` (String, Wajib): Nomor surat resmi dinas.
  - `mahasiswa_nim` (String, Wajib): NIM mahasiswa pemohon.
  - `mahasiswa_nama` (String, Wajib): Nama lengkap mahasiswa.
  - `prodi_nama` (String, Wajib): Nama program studi mahasiswa.
  - `kaprodi_nama` (String, Wajib): Nama lengkap dan gelar Kaprodi yang menyetujui.
  - `kaprodi_nip` (String, Opsional): NIP Kaprodi.
  - `approved_at` (String ISO8601, Wajib): Waktu persetujuan resmi.

- **Respon Sukses Langsung (200 OK - Synchronous Stamping):**
  ```json
  {
    "status": "success",
    "document_id": "DOC-ARSIP-2026-9921",
    "qr_token": "QR-TOKEN-FASILKOM-99812",
    "qr_verification_url": "https://arsip-resmi.univ.ac.id/verify/QR-TOKEN-FASILKOM-99812",
    "final_pdf_hash": "e9f8d7c6b5a43210fedcba9876543210abcdef0123456789abcdef0123456789",
    "final_pdf_base64": "JVBERi0xLjQKJcTl8uXr...[base64 berkas final bertanda QR]..."
  }
  ```

- **Respon Antrean (202 Accepted - Asynchronous Background Job):**
  ```json
  {
    "status": "processing",
    "document_id": "DOC-ARSIP-2026-9921",
    "message": "Dokumen masuk antrean pembubuhan stempel QR. Hasil akan dikirimkan via webhook.",
    "check_status_url": "/documents/status/APV-MBKM-2026-X8K1M9Q4"
  }
  ```

---

### Endpoint A.2: Pemeriksaan Status Dokumen (Rekonsiliasi Timeout)
Dipanggil oleh MBKM jika terjadi *network timeout* saat pengiriman dokumen awal.

- **URL:** `{INFOR_ARSIP_BASE_URL}/documents/status/{approval_ref}`
- **Metode:** `GET`
- **Headers:**
  ```http
  Authorization: Bearer <INFOR_ARSIP_API_KEY>
  Accept: application/json
  ```
- **Query Parameter:** `idempotency_key=<uuid>`
- **Respon Sukses (200 OK):**
  ```json
  {
    "status": "completed",
    "document_id": "DOC-ARSIP-2026-9921",
    "qr_token": "QR-TOKEN-FASILKOM-99812",
    "final_pdf_hash": "e9f8d7c6b5a4...64karakter...",
    "download_url": "/documents/DOC-ARSIP-2026-9921/download"
  }
  ```

---

## 3. SPESIFIKASI ENDPOINT INBOUND (INFOR-ARSIP -> MBKM)

### Endpoint B.1: Verifikasi Silang Persetujuan Kaprodi
Infor-Arsip wajib memanggil endpoint ini sebelum menempelkan stempel QR pada dokumen fisik.

- **URL:** `/api/v1/infor-arsip/verify-approval`
- **Metode:** `POST`
- **Headers:**
  ```http
  Authorization: Bearer <MBKM_SERVICE_TOKEN>
  Content-Type: application/json
  Accept: application/json
  ```
- **Request Body:**
  ```json
  {
    "approval_ref": "APV-MBKM-2026-X8K1M9Q4",
    "preliminary_pdf_hash": "a1b2c3d4e5f60718293a4b5c6d7e8f90123456789abcdef0123456789abcdef0"
  }
  ```
- **Respon Sukses (200 OK):**
  ```json
  {
    "valid": true,
    "approval_ref": "APV-MBKM-2026-X8K1M9Q4",
    "idempotency_key": "c3e5d0a2-b2d9-4b9b-9c2f-e8b417c805a4",
    "jenis_surat": "surat_pengantar",
    "nomor_surat": "B/124/UN19.5.1.1/KM.01.00/2026",
    "mahasiswa": {
      "nim": "2104111001",
      "nama": "Ahmad Subagyo",
      "prodi": "Teknik Informatika"
    },
    "kaprodi": {
      "nama": "Dr. Ir. Fulan, M.T.",
      "nip": "197501012000031001",
      "approved_at": "2026-11-22T14:30:00+07:00"
    }
  }
  ```
- **Respon Error:**
  - `401 Unauthorized`: Service token salah atau telah dicabut.
  - `404 Not Found`: Referensi approval tidak terdaftar.
  - `422 Unprocessable Entity`: Surat belum disetujui sah atau hash SHA-256 berkas fisik tidak identik.

---

### Endpoint B.2: Webhook Penerbitan Dokumen Resmi (Document Published)
Infor-Arsip mengonfirmasi bahwa stempel QR telah dibubuhkan dan mengirimkan berkas final.

- **URL:** `/api/v1/infor-arsip/webhook/document-published`
- **Metode:** `POST`
- **Headers:**
  ```http
  X-Infor-Arsip-Signature: <HMAC-SHA256 signature atas raw request body>
  X-Infor-Arsip-Timestamp: <UNIX timestamp, e.g. 1763827200>
  Content-Type: application/json (atau multipart/form-data)
  Accept: application/json
  ```
- **Request Body (Format A — Menyertakan Base64):**
  ```json
  {
    "approval_ref": "APV-MBKM-2026-X8K1M9Q4",
    "qr_token": "QR-TOKEN-FASILKOM-99812",
    "qr_verification_url": "https://arsip-resmi.univ.ac.id/verify/QR-TOKEN-FASILKOM-99812",
    "final_pdf_hash": "e9f8d7c6b5a43210fedcba9876543210abcdef0123456789abcdef0123456789",
    "document_id": "DOC-ARSIP-2026-9921",
    "final_pdf_base64": "JVBERi0xLjQKJcTl8uXr...[base64 PDF final ber-QR]..."
  }
  ```
- **Request Body (Format B — Menyertakan Download URL):**
  ```json
  {
    "approval_ref": "APV-MBKM-2026-X8K1M9Q4",
    "qr_token": "QR-TOKEN-FASILKOM-99812",
    "qr_verification_url": "https://arsip-resmi.univ.ac.id/verify/QR-TOKEN-FASILKOM-99812",
    "final_pdf_hash": "e9f8d7c6b5a43210fedcba9876543210abcdef0123456789abcdef0123456789",
    "document_id": "DOC-ARSIP-2026-9921",
    "download_url": "https://arsip-resmi.univ.ac.id/api/v1/documents/DOC-ARSIP-2026-9921/download"
  }
  ```
- **Respon Sukses (200 OK):**
  ```json
  {
    "message": "Dokumen resmi berhasil diverifikasi, disimpan di private storage, dan berstatus terbit."
  }
  ```
- **Respon Error:**
  - `401 Unauthorized`: HMAC signature salah, timestamp kedaluwarsa (> 300 detik), atau token dicabut.
  - `409 Conflict`: Replay attack terdeteksi (signature payload pernah diproses dalam 10 menit terakhir).
  - `422 Unprocessable Entity`: Dokumen sudah berstatus gagal definitif, berkas fisik tidak disertakan, atau hash SHA-256 berkas fisik yang diunduh tidak cocok dengan `final_pdf_hash`.

---

### Endpoint B.3: Webhook Kegagalan Penerbitan (Document Failed)
Infor-Arsip melaporkan bahwa dokumen gagal dibubuhi QR atau registrasi ditolak.

- **URL:** `/api/v1/infor-arsip/webhook/document-failed`
- **Metode:** `POST`
- **Headers:**
  ```http
  X-Infor-Arsip-Signature: <HMAC-SHA256 signature>
  X-Infor-Arsip-Timestamp: <UNIX timestamp>
  Content-Type: application/json
  ```
- **Request Body:**
  ```json
  {
    "approval_ref": "APV-MBKM-2026-X8K1M9Q4",
    "reason": "Gagal menyematkan stempel digital: metadata koordinat tanda tangan tidak valid."
  }
  ```
- **Respon (200 OK):**
  ```json
  {
    "message": "Status kegagalan dicatat."
  }
  ```

---

## 4. ATURAN PENANGANAN KEGAGALAN (FAILURE RECOVERY MATRIX)

| Kondisi | Respon Sistem MBKM | Tindakan Lanjutan |
|---|---|---|
| **Kegagalan Definitif (Format Rusak / Ditolak)** | Status surat diubah ke `gagal_terbit`. Hapus berkas sementara. Approval ref dikunci secara permanen. | Permohonan dikembalikan ke status program studi. Kaprodi harus melakukan persetujuan baru (*approval_ref* baru). |
| **Koneksi Jaringan Timeout** | Status surat disetel ke `sync_status = 'timeout'`. Status surat **TIDAK** dibatalkan. | Sistem melakukan query berkala via `checkStatus()` menggunakan `idempotency_key` untuk memverifikasi apakah dokumen sebenarnya berhasil di Infor-Arsip. |
| **Hash Final Mismatch** | Berkas final yang diunduh langsung dihapus seketika dari storage. Surat ditandai `gagal_terbit`. Catat alert keamanan kritis. | Menolak publikasi berkas yang terindikasi rusak atau dimanipulasi di perjalanan. |
| **Penerbitan Ganda (Webhook Berulang)** | Sistem mendeteksi `surat->isPublished() === true`. Langsung mengembalikan respon 200 OK. | Tidak ada penulisan ulang ke storage, tidak ada duplikasi data (*idempotent safe*). |
| **Pencabutan Kredensial** | Sistem memeriksa `config('infor_arsip.revoked_tokens')`. Langsung melempar HTTP 401. | Mencegah token yang terkompromi mengakses endpoint verifikasi. |
