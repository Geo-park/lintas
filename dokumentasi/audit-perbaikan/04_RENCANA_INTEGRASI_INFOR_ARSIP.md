# RENCANA TEKNIS INTEGRASI MBKM DAN INFOR-ARSIP

**Dokumen:** Spesifikasi Arsitektur & Kontrak Integrasi  
**Sistem Terlibat:** 
1. **MBKM Fakultas** (PHP 8.2+, Laravel 12, MySQL)
2. **Infor-Arsip** (Aplikasi Terpisah, PostgreSQL, Engine Stempel Dokumen Digital)  
**Status:** **READY FOR INTEGRATION (KONTRAK RESMI DITETAPKAN)**  

---

## 1. ANALISIS KOMPATIBILITAS ARSITEKTUR

### Desain Sistem Terdistribusi (Decoupled Services)
Sesuai arahan arsitektur, **database MBKM tetap menggunakan MySQL** dan **TIDAK diubah ke PostgreSQL**. PostgreSQL adalah basis data eksklusif milik sistem Infor-Arsip.

Keuntungan arsitektur ini:
1. **Separation of Concerns (SoC):** MBKM fokus pada siklus akademik mahasiswa, logbook, penilaian, dan bimbingan. Infor-Arsip fokus pada penomoran surat universitas, penyematan stempel QR digital, dan retensi arsip statis.
2. **Keamanan & Isolasi Data:** Kerusakan atau kegagalan pada salah satu aplikasi tidak menyebabkan kegagalan berantai (*cascading failure*). Tidak ada koneksi database langsung (*cross-database query*) antarsistem.
3. **Komunikasi REST API Terstandarisasi:** Seluruh pertukaran data dilakukan melalui HTTP REST API terotentikasi, dienkripsi TLS/HTTPS, serta dilindungi verifikasi tanda tangan kriptografis.

---

## 2. SKEMA PERUBAHAN DATABASE MBKM

Untuk mendukung persetujuan Kaprodi dan pelacakan dokumen Infor-Arsip tanpa merusak tabel operasional yang sudah berjalan, dilakukan penambahan skema berikut:

### A. Tabel `prodis` (Perubahan Tambahan Kolom)
```sql
ALTER TABLE prodis ADD COLUMN kaprodi_user_id BIGINT UNSIGNED NULL;
ALTER TABLE prodis ADD COLUMN kaprodi_nama VARCHAR(255) NULL;
ALTER TABLE prodis ADD COLUMN kaprodi_nip VARCHAR(50) NULL;
ALTER TABLE prodis ADD CONSTRAINT fk_prodis_kaprodi FOREIGN KEY (kaprodi_user_id) REFERENCES users(id) ON DELETE SET NULL;
```

### B. Tabel `surat_persetujuans` (Tabel Baru)
Tabel ini bertindak sebagai buku induk persetujuan surat resmi MBKM:
- `id`: Primary key.
- `pengajuan_id`: Relasi ke `pengajuan_magangs`.
- `mahasiswa_id`: Relasi ke `mahasiswa_profiles`.
- `prodi_id`: Relasi ke `prodis`.
- `jenis_surat`: Enum (`surat_pengantar`, `surat_keterangan`, `sk_magang`, `sk_seminar`).
- `nomor_surat`: Nomor surat resmi yang disetujui.
- `nomor_agenda`: Nomor agenda fakultas/prodi.
- `approval_ref`: String unik indeks (contoh: `APV-MBKM-2026-X8K1M9Q4`).
- `idempotency_key`: UUIDv4 string unik (mencegah duplikasi transaksi).
- `kaprodi_user_id`, `kaprodi_nama`, `kaprodi_nip`: Data pejabat yang menyetujui.
- `status`: Enum (`draft`, `menunggu_kaprodi`, `disetujui_kaprodi`, `ditolak_kaprodi`, `dikirim_ke_arsip`, `terbit`, `gagal_terbit`, `dibatalkan`).
- `preliminary_pdf_path`: Path berkas fisik PDF awal pada private storage.
- `preliminary_pdf_hash`: String 64-karakter SHA-256 berkas awal (pra-QR).
- `qr_token`: Token acak unik QR code dari Infor-Arsip.
- `qr_verification_url`: URL tujuan validasi saat QR code dipindai.
- `final_pdf_path`: Path berkas fisik PDF final yang telah memiliki QR code.
- `final_pdf_hash`: String 64-karakter SHA-256 berkas final (pasca-QR).
- `infor_arsip_doc_id`: ID unik dokumen yang teregistrasi di database Infor-Arsip.
- `infor_arsip_response`: Payload JSON lengkap balasan Infor-Arsip untuk audit trail.
- `failure_reason`: Catatan audit jika terjadi kegagalan penerbitan.
- `sync_status`: Enum (`idle`, `processing`, `synced`, `failed`, `timeout`).

---

## 3. PERAN KAPRODI & ALUR KERJA PENERBITAN (WORKFLOW)

### Konsep Peran Kaprodi
1. Kaprodi adalah pengguna dengan akun Dosen yang ditugaskan memimpin program studi.
2. Menggunakan mekanisme *dynamic role switching* (`/mode/switch`). Dosen yang ditunjuk dapat berpindah peran antara **Dosen Pembimbing** dan **Ketua Program Studi (Kaprodi)** secara mandiri.
3. Hak istimewa Kaprodi:
   - Melihat daftar permohonan surat mahasiswa pada program studinya.
   - Memberikan persetujuan (*approval*) atau penolakan (*rejection*) beserta catatan evaluasi.

### Alur 12 Langkah Penerbitan Surat
```mermaid
sequenceDiagram
    autonumber
    actor M as Mahasiswa
    actor P as Staf / Prodi
    actor K as Kaprodi
    participant MBKM as MBKM Backend (MySQL)
    participant IA as Infor-Arsip (PostgreSQL)

    M->>MBKM: 1. Ajukan permohonan surat magang
    P->>MBKM: 2. Verifikasi berkas & kelayakan akademik
    K->>MBKM: 3. Berikan persetujuan final (Approval)
    MBKM->>MBKM: 4. Generate PDF Awal (Format resmi, tanpa QR, tanpa TTD gambar)
    MBKM->>MBKM: 5. Hitung SHA-256 PDF Awal & Generate Approval Ref
    MBKM->>IA: 6. Kirim PDF Awal + Metadata (REST API multipart POST)
    IA->>MBKM: 7. Validasi silang persetujuan via POST /api/v1/infor-arsip/verify-approval
    MBKM-->>IA: Konfirmasi sah (200 OK + hash match)
    IA->>IA: 8. Generate QR Token & Tempelkan QR pada blok tanda tangan Kaprodi
    IA->>IA: 9. Hitung SHA-256 PDF Final & Simpan di private storage arsip
    IA->>MBKM: 10. Kirim notifikasi sukses via Webhook document-published
    MBKM->>MBKM: 11. Simpan PDF Final & Ubah status surat menjadi "terbit"
    M->>MBKM: 12. Unduh PDF Surat Resmi ber-QR code
```

---

## 4. PEMBUATAN PDF AWAL & PERHITUNGAN SHA-256

1. **Tata Letak PDF Awal:**
   - Kop surat resmi Fakultas Sains dan Teknologi.
   - Nomor surat dan nomor agenda terisi.
   - Metadata mahasiswa (Nama, NIM, Program Studi, Lokasi Magang, Periode).
   - Teks nama dan NIP Kaprodi tercetak jelas.
   - **TIDAK MENCETAK GAMBAR TANDA TANGAN VISUAL** (sejalan dengan kebijakan penolakan pemalsuan tanda tangan gambar).
   - **AREA TANDA TANGAN DIBERI RUANG KOSONG (WHITESPACE)** standar ukuran 3x3 cm untuk penempatan stempel QR code oleh Infor-Arsip.
2. **Kalkulasi Kriptografis:**
   - Begitu PDF awal berhasil di-render oleh DomPDF dan disimpan di disk privat (`storage/app/private/preliminary_letters/...`), MBKM langsung menjalankan fungsi `hash_file('sha256', $path)`.
   - Nilai hash disimpan secara permanen pada kolom `surat_persetujuans.preliminary_pdf_hash`.

---

## 5. SPESIFIKASI KONTRAK REST API

### A. Endpoint Outbound (MBKM -> Infor-Arsip): Pendaftaran Dokumen
- **URL:** `{INFOR_ARSIP_BASE_URL}/documents/register`
- **Method:** `POST`
- **Headers:**
  - `Authorization: Bearer <INFOR_ARSIP_API_KEY>`
  - `X-Idempotency-Key: <surat.idempotency_key>` (Format: UUIDv4)
  - `Accept: application/json`
- **Body (Multipart/form-data):**
  - `approval_ref`: String (`APV-MBKM-2026-XXXXX`)
  - `preliminary_pdf_hash`: String 64 karakter heksadesimal
  - `jenis_surat`: `surat_pengantar` | `surat_keterangan`
  - `nomor_surat`: String
  - `mahasiswa_nim`: String
  - `mahasiswa_nama`: String
  - `prodi_kode`: String
  - `kaprodi_nama`: String
  - `kaprodi_nip`: String
  - `approved_at`: ISO 8601 string
  - `file`: File binary PDF awal
- **Respon Sukses (202 Accepted / 201 Created):**
  ```json
  {
    "status": "processing",
    "document_id": "DOC-ARSIP-2026-9921",
    "message": "Dokumen diterima untuk antrean penyematan QR code."
  }
  ```

---

### B. Endpoint Inbound (Infor-Arsip -> MBKM): Verifikasi Silang Persetujuan
- **URL:** `/api/v1/infor-arsip/verify-approval`
- **Method:** `POST`
- **Headers:**
  - `Authorization: Bearer <MBKM_SERVICE_TOKEN>`
  - `Content-Type: application/json`
  - `Accept: application/json`
- **Request Payload:**
  ```json
  {
    "approval_ref": "APV-MBKM-2026-X8K1M9Q4",
    "preliminary_pdf_hash": "a1b2c3d4e5f6...64karakter..."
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
  - `401 Unauthorized`: Service token tidak cocok.
  - `404 Not Found`: Referensi persetujuan tidak ditemukan.
  - `422 Unprocessable Entity`: Status belum disetujui atau hash SHA-256 tidak identik.

---

### C. Endpoint Webhook (Infor-Arsip -> MBKM): Dokumen Telah Diterbitkan
- **URL:** `/api/v1/infor-arsip/webhook/document-published`
- **Method:** `POST`
- **Headers:**
  - `X-Infor-Arsip-Signature: <HMAC-SHA256 signature payload>`
  - `Content-Type: application/json`
- **Request Payload:**
  ```json
  {
    "approval_ref": "APV-MBKM-2026-X8K1M9Q4",
    "qr_token": "QR-TOKEN-FASILKOM-99812",
    "qr_verification_url": "https://arsip.unri.ac.id/verify/QR-TOKEN-FASILKOM-99812",
    "final_pdf_hash": "e9f8d7c6b5a4...64karakter...",
    "document_id": "DOC-ARSIP-2026-9921"
  }
  ```
- **Respon (200 OK):**
  ```json
  {
    "message": "Dokumen final berhasil disinkronisasi dan status surat resmi aktif.",
    "surat_id": 1
  }
  ```

---

### D. Endpoint Webhook (Infor-Arsip -> MBKM): Dokumen Gagal Diterbitkan
- **URL:** `/api/v1/infor-arsip/webhook/document-failed`
- **Method:** `POST`
- **Headers:**
  - `X-Infor-Arsip-Signature: <HMAC-SHA256 signature payload>`
  - `Content-Type: application/json`
- **Request Payload:**
  ```json
  {
    "approval_ref": "APV-MBKM-2026-X8K1M9Q4",
    "reason": "Gagal menempatkan stempel digital: koordinat halaman tidak valid."
  }
  ```
- **Respon (200 OK):**
  ```json
  {
    "message": "Status kegagalan dicatat."
  }
  ```

---

## 6. ATURAN PENANGANAN KEGAGALAN & TIMEOUT

1. **Prinsip Nol Dokumen Parsial:**
   Jika proses penerbitan gagal:
   - Mahasiswa **tidak boleh** melihat atau mengunduh PDF yang belum dibubuhi QR atau berstatus gagal.
   - Referensi persetujuan sebelumnya dikunci dan ditandai `gagal_terbit`.
   - Permohonan dikembalikan ke status antrean program studi untuk persetujuan ulang oleh Kaprodi (menghasilkan `approval_ref` baru).
2. **Penanganan Timeout Jaringan:**
   - Komunikasi HTTP MBKM ke Infor-Arsip menggunakan timeout 15 detik.
   - Jika timeout tercapai, MBKM menandai `sync_status = 'timeout'`.
   - Sistem **tidak membatalkan surat**, melainkan melakukan query rekonsiliasi status ke Infor-Arsip menggunakan `idempotency_key`.

---

## 7. HAL-HAL YANG HARUS DISIAPKAN TIM INFOR-ARSIP

Sebelum integrasi produksi dinyalakan (`INFOR_ARSIP_ENABLED=true`), tim Infor-Arsip wajib menyediakan:
1. **Endpoint Registrasi Dokumen:** URL pendaftaran dokumen yang menerima payload multipart dan header `X-Idempotency-Key`.
2. **Kredensial API:**
   - `INFOR_ARSIP_API_KEY`: API Key untuk MBKM mengakses Infor-Arsip.
   - `INFOR_ARSIP_WEBHOOK_SECRET`: Secret key bersama untuk menandatangani HMAC-SHA256 webhook.
   - `MBKM_SERVICE_TOKEN`: Bearer token yang digunakan Infor-Arsip saat memanggil endpoint verifikasi MBKM.
3. **Spesifikasi Penempatan QR Code:** Standarisasi posisi stempel QR (misalnya: halaman terakhir, margin bawah-kanan) agar tidak menimpa teks nama pejabat.
4. **Portal Verifikasi Publik:** Halaman publik `https://arsip.unri.ac.id/verify/{token}` yang dapat diakses siapa saja saat memindai kode QR.
