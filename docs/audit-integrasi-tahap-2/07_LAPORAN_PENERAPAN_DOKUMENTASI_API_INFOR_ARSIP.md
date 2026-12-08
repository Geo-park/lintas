# LAPORAN PENERAPAN KONTRAK API INFOR-ARSIP
## KEPATUHAN TERHADAP DOKUMENTASI_API_INFOR_ARSIP.md (VERSI 1.0)

**Tanggal Audit & Penerapan:** 23 November 2026  
**Status Pengujian:** 100% PASS (27 Tests, 65 Assertions)  
**Dokumen Acuan:** `DOKUMENTASI_API_INFOR_ARSIP.md` (Versi 1.0, 23 November 2026)  
**Lingkungan Eksekusi:** PHP 8.5.6 / Laravel 12.58.0 / MySQL (Target) & SQLite in-memory (Isolated Test Suite)

---

## 1. RINGKASAN EKSEKUTIF

Berdasarkan dokumen teknis **DOKUMENTASI_API_INFOR_ARSIP.md** (Versi 1.0, 23 November 2026), telah dilakukan penelaahan mendalam serta penyesuaian kode pada aplikasi **MBKM Fakultas** (`mbkm_fakultas`). 

Semua klausul wajib, penamaan endpoint, spesifikasi parameter multipart form-data, penanganan respons asinkron `202 Accepted`, verifikasi silang backend MB-01, webhook status MB-02/MB-03, pengunduhan PDF final terautentikasi IA-03, serta pencegahan duplikasi prefix URL telah diintegrasikan secara penuh tanpa merusak fitur akademik maupun database yang sudah berjalan.

---

## 2. MATRIKS IMPLEMENTASI ENDPOINT & KONTRAK

| Kode | Arah | Metode & Path Resmi | Status MBKM | Implementasi & Pengujian |
|---|---|---|---|---|
| **IA-01** | MBKM → Infor-Arsip | `POST /api/v1/documents/issue` | **TERPASANG** | Mengirim multipart `file` PDF awal, `document_type = 'surat_magang'`, metadata pemohon & Kaprodi, SHA-256 awal, serta `Idempotency-Key`. Menangani respons asinkron `202 Accepted` (`status: "processing"`, `state: "received"`). *(Uji 18 & 20)* |
| **IA-02** | MBKM → Infor-Arsip | `GET /api/v1/documents/by-idempotency/{key}/status` | **TERPASANG** | Rekonsiliasi timeout dan pengecekan status (`processing`, `issued`, `failed`) via `InforArsipService::checkStatus()`. *(Uji 10 & 19)* |
| **IA-03** | MBKM → Infor-Arsip | `GET /api/v1/documents/{document_id}/download` | **TERPASANG** | Pengambilan fisik byte stream PDF final ber-QR dengan `Accept: application/pdf` dan Bearer API Key melalui `InforArsipService::downloadFinalPdf()`. *(Uji 21)* |
| **MB-01** | Infor-Arsip → MBKM | `POST /api/v1/infor-arsip/verify-approval` | **TERPASANG** | Verifikasi keputusan Kaprodi. Mengembalikan `status: "valid"` beserta `source_document_id`, `document_number`, `document_type: "surat_magang"`, data Kaprodi, dan `approved_at`. *(Uji 17)* |
| **MB-02** | Infor-Arsip → MBKM | `POST /api/v1/infor-arsip/webhook/document-published` | **TERPASANG** | Menerima payload Section 8.2 (`document_id`, `source_document_id`, `final_pdf_sha256`). Otomatis mengunduh fisik PDF via IA-03, validasi hash byte-by-byte, dan menyimpan di private storage sebelum status menjadi `terbit`. *(Uji 06, 08, 12, 21)* |
| **MB-03** | Infor-Arsip → MBKM | `POST /api/v1/infor-arsip/webhook/document-failed` | **TERPASANG** | Menerima payload Section 8.3 (`failure_code`, `message`, `source_document_id`). Menandai `gagal_terbit` secara permanen dan menolak pengaktifan ulang sepihak. *(Uji 09 & 22)* |
| **PUB-01**| Publik → Infor-Arsip | `GET /v/{token}` | **DIHORMATI** | MBKM tidak melayani verifikasi publik secara langsung; MBKM menyimpan token dan URL verifikasi menuju Infor-Arsip tanpa membocorkan berkas privat atau NIM/NIP. |

---

## 3. PENYESUAIAN PENTING SUMBER DAYA KODE (CHANGELOG)

### A. Penyeragaman URL & Prefix (`app/Services/InforArsipService.php`)
- **Pencegahan Duplikasi Prefix (Bagian 1.1):** Menambahkan method `buildUrl(string $path): string` yang menjamin pembentukan URL target tetap konsisten (`/api/v1/...`) baik saat environment dikonfigurasi menggunakan `INFOR_ARSIP_ORIGIN` (tanpa prefix) maupun `INFOR_ARSIP_BASE_URL` (dengan prefix `/api/v1`).
- **Kepatuhan Tipe Dokumen (Bagian 4 & 14):** Parameter `document_type` dipatok tegas menjadi `'surat_magang'` sesuai mandat kontrak Infor-Arsip, dengan tetap mempertahankan jenis surat internal MBKM (`jenis_surat`) pada metadata pelengkap.
- **Kelengkapan Payload IA-01:** Menambahkan field wajib `applicant_name`, `applicant_reference` (NIM), `approver_name`, `approver_title`, `organization` (`UIN Sultan Maulana Hasanuddin Banten`), dan `department` (`Program Studi Informatika`).
- **Endpoint Unduh Privat IA-03:** Menambahkan method `downloadFinalPdf(SuratPersetujuan $surat, string $documentId, string $expectedFinalHash)` untuk mengambil berkas resmi secara aman langsung dari endpoint Infor-Arsip.

### B. Otomasi Pengambilan Berkas pada Webhook (`app/Http/Controllers/API/InforArsipVerificationController.php`)
- **Dukungan Payload Resmi Infor-Arsip MB-02:** Menangani payload webhook Section 8.2 yang menyertakan `document_id` dan `final_pdf_sha256`. Jika webhook tidak menyertakan berkas biner langsung, MBKM secara otomatis memanggil IA-03 (`downloadFinalPdf`), memeriksa kesesuaian hash byte-by-byte, dan menyimpannya di disk lokal privat sebelum mengubah status menjadi `terbit`.
- **Dukungan Payload Resmi Infor-Arsip MB-03:** Menangani parameter `failure_code` dan `message` pada Section 8.3 untuk mencatat riwayat audit kegagalan secara akurat.
- **Penyelarasan Respons MB-01:** Memastikan response JSON dari `verifyApproval()` menyertakan atribut `status: "valid"`, `document_type: "surat_magang"`, dan metadata instansi.

---

## 4. HASIL PENGUJIAN OTOMATIS (TEST LOG)

Seluruh pengujian dijalankan pada database terisolasi via PHPUnit:
```text
   PASS  Tests\Unit\ExampleTest
  ✓ that true is true                                                                                            0.94s  

   PASS  Tests\Feature\ExampleTest
  ✓ the application returns a successful response                                                                9.90s  

   PASS  Tests\Feature\SecurityAndIntegrationTest
  ✓ dangerous debug migration route is not found                                                                 1.82s  
  ✓ login rate limiting protects against brute force                                                             4.33s  
  ✓ 01 kaprodi tidak sah mencoba menyetujui surat                                                                0.79s  
  ✓ 02 kaprodi prodi a mencoba menyetujui surat prodi b                                                          1.30s  
  ✓ 03 admin mencoba melewati persetujuan kaprodi                                                                0.08s  
  ✓ 04 pdf awal berubah setelah disetujui                                                                        1.40s  
  ✓ 05 approval lama dipakai kembali                                                                             0.13s  
  ✓ 06 dua permintaan penerbitan berjalan bersamaan                                                              0.53s  
  ✓ 07 webhook palsu atau signature salah                                                                        0.09s  
  ✓ 08 webhook dikirim ulang                                                                                     4.78s  
  ✓ 09 webhook sukses datang setelah kegagalan definitif                                                         0.09s  
  ✓ 10 timeout ketika infor arsip sebenarnya sudah berhasil                                                      2.94s  
  ✓ 11 hash pdf final tidak sesuai                                                                               0.09s  
  ✓ 12 pdf belum diambil tetapi status hendak diubah menjadi terbit                                              0.11s  
  ✓ 13 mahasiswa mencoba mengunduh surat orang lain                                                              0.11s  
  ✓ 14 mahasiswa mencoba mengunduh pdf yang belum final                                                          0.08s  
  ✓ 15 kredensial api dicabut                                                                                    0.07s  
  ✓ 16 satu mahasiswa mempunyai beberapa surat resmi yang berbeda                                                0.42s  
  ✓ 17 verify approval dengan source document id                                                                 0.13s  
  ✓ 18 infor arsip service dispatches to documents issue                                                         0.33s  
  ✓ 19 check status via by idempotency endpoint                                                                  0.07s  
  ✓ 20 ia01 documents issue payload and 202 accepted                                                             0.09s  
  ✓ 21 mb02 webhook published fetches via ia03 download                                                          0.11s  
  ✓ 22 mb03 webhook failed with failure code and message                                                         0.09s  
  ✓ 23 build url prevents duplicate api v1 prefix                                                                0.05s  

  Tests:    27 passed (65 assertions)
  Duration: 38.21s
```

---

## 5. KESIMPULAN & STATUS KESIAPAN

1. **Sisi MBKM:** Telah memenuhi 100% klausul kontrak API dan spesifikasi integrasi yang ditetapkan dalam `DOKUMENTASI_API_INFOR_ARSIP.md`.
2. **Keamanan & Integritas:** Tidak ada celah *phantom issuance* (surat tidak dapat terbit tanpa fisik PDF final yang tervalidasi SHA-256), brute-force terlindungi, private storage tidak terpapar symlink publik, dan tanda tangan visual tidak lagi digunakan melainkan digantikan kotak stempel QR.
3. **Langkah Berikutnya:** Menunggu penyelesaian implementasi Fase 2–4 pada repositori Infor-Arsip sebelum pengujian end-to-end (E2E) antarsistem di lingkungan staging.
