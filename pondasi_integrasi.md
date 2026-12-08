# PONDASI INTEGRASI MBKM–INFOR-ARSIP

**Versi:** 1.0 — dokumen acuan arsitektur dan audit kesesuaian  
**Tanggal:** 22 November 2026  
**Status:** keputusan bisnis disepakati; kontrak teknis memerlukan validasi saat implementasi  
**Penggunaan:** sumber acuan bersama untuk developer/agent MBKM dan Infor-Arsip. **Tidak** menyatakan endpoint Infor-Arsip sudah tersedia atau integrasi produksi telah diuji.

## 1. Tujuan dan sumber

Dokumen ini menyatukan keputusan proyek mengenai penerbitan surat magang resmi, peran MBKM, tanggung jawab Infor-Arsip, keamanan, kegagalan, dan kriteria pengujian. Gunakan sebagai dasar audit ketidaksesuaian source code, perencanaan implementasi, serta kontrak antar-aplikasi. Jika ada perbedaan antara dokumen audit lama dan keputusan di sini, **keputusan produk pada dokumen ini diutamakan**, tetapi jangan mengubah kode tanpa memeriksa implementasi aktual dan dampaknya.

**Referensi lokal yang telah diterima:** `CATATAN_ARSITEKTUR_MBKM.md`, `CATATAN_KEAMANAN_MBKM.md`, `01_AUDIT_AWAL.md`, `02_CHANGELOG_PERBAIKAN.md`, `03_LAPORAN_TESTING.md`, `04_RENCANA_INTEGRASI_INFOR_ARSIP.md`, `05_RINGKASAN_FINAL.md`. Kelima laporan audit yang diunggah kembali dengan sufiks `(1)` identik dengan set awal, **bukan** hasil audit tahap 2.

## 2. Batas sistem dan kewenangan

| Area | MBKM | Infor-Arsip |
|---|---|---|
| Teknologi | Laravel 12, PHP 8.2+, MySQL, DomPDF (berdasarkan dokumentasi MBKM) | Laravel, PostgreSQL (rancangan) |
| Proses mahasiswa | Pengajuan, kelayakan, verifikasi Prodi | Tidak menangani pengajuan mahasiswa |
| Persetujuan | Kaprodi memberi persetujuan final di MBKM | Mengecek keabsahan persetujuan melalui backend MBKM |
| PDF awal | Render surat **tanpa QR dan tanpa tanda tangan gambar** | Terima dan cek PDF awal |
| QR | Tidak memasang QR | Buat token URL QR acak kuat dan tempel di area tanda tangan Kaprodi |
| PDF final | Ambil, cek hash, simpan privat, sediakan unduh untuk pemilik | Buat, hitung SHA-256, simpan permanen privat, sediakan pengambilan aman |
| Validasi publik | Dapat menaut ke halaman verifikasi | Sumber kebenaran untuk status registrasi dan verifikasi publik |
| Database | MySQL milik MBKM | PostgreSQL milik Infor-Arsip; **tidak ada cross-database langsung** |

**QR menggantikan sepenuhnya tanda tangan visual Kaprodi** pada blok pengesahan. Nama dan jabatan Kaprodi tetap tertulis. QR adalah **tautan pemeriksaan registrasi dan persetujuan**, bukan otomatis tanda tangan elektronik kriptografis atau tersertifikasi. Jangan mendeskripsikannya sebagai sertifikat digital atau bukti non-repudiation kriptografis.

**Nomor surat:** mengikuti sistem penomoran resmi yang berwenang. Jangan menganggap Infor-Arsip berwenang membuat nomor surat baru; dokumen MBKM lama tidak konsisten dalam hal ini. Untuk MVP diasumsikan nomor surat telah ditetapkan dan dikirim MBKM, hingga pemilik proses penomoran mengonfirmasi kebijakan final.

## 3. Alur terbit: keputusan wajib

1. Mahasiswa mengajukan surat dalam MBKM; Prodi memeriksa berkas.
2. Kaprodi yang berwenang untuk prodi tersebut memberi persetujuan final yang tercatat di backend MBKM.
3. MBKM memastikan isi surat sudah dibekukan, menghasilkan PDF awal **tanpa QR**, mengikat approval unik ke identitas penerbitan dan **SHA-256 PDF awal**.
4. MBKM mengirim PDF awal dan metadata minimum melalui API server-to-server terautentikasi dengan `Idempotency-Key` stabil.
5. Infor-Arsip meminta validasi silang ke backend MBKM: approval ada, benar-benar disetujui Kaprodi berwenang, belum invalid, terkait penerbitan yang sama, dan hash PDF awal cocok.
6. Infor-Arsip membuat token verifikasi acak, menempelkan QR pada **area tanda tangan Kaprodi yang disiapkan**; jangan menutupi nama/jabatan atau teks penting.
7. Infor-Arsip menghitung **SHA-256 byte PDF final sesudah QR ditempel**, menyimpan PDF final di storage privat, lalu menandai registrasi `issued` hanya setelah penyimpanan berhasil.
8. Infor-Arsip memberi notifikasi hasil atau MBKM melakukan polling status; **webhook berisi metadata saja bukan bukti bahwa MBKM sudah memegang file final**.
9. MBKM mengunduh PDF final melalui endpoint privat terautentikasi, menghitung hash file yang diterima dan mencocokkannya dengan hash final resmi yang didapat melalui jalur tepercaya, menyimpan file ke storage privat.
10. **Hanya setelah tahap 9 sukses**, MBKM menandai surat `terbit` dan memungkinkan mahasiswa yang berhak mengunduh file tersebut.

**UI mahasiswa:** sederhana: `Menunggu Persetujuan Kaprodi`, `Surat sedang disiapkan`, `Surat Magang Sudah Terbit`. Status teknis pengiriman dan QR tidak perlu diekspos kepada mahasiswa. Prodi memiliki antrean tindakan saat terjadi kegagalan.

## 4. Model status dan aturan kegagalan

Pisahkan **status approval** dari **status penerbitan/sinkronisasi**. Usulan state machine (sesuaikan ke skema nyata setelah audit):

```text
menunggu_kaprodi -> disetujui_kaprodi -> processing -> pending_delivery -> terbit
                 \-> ditolak_kaprodi
processing/pending_delivery -> unknown (timeout: wajib reconcile)
processing/pending_delivery -> gagal_terbit (hanya kegagalan definitif)
gagal_terbit -> pengajuan kembali ke Prodi -> approval BARU
```

- **Kegagalan definitif:** jangan terbitkan surat; hapus file PDF staging, token QR sementara dan data registrasi pending yang belum resmi. Simpan audit kegagalan secukupnya. Persetujuan lama dianggap gagal digunakan, tidak dapat dipakai ulang. Prodi harus membawa pengajuan ke **persetujuan Kaprodi baru**, dengan `approval_ref` dan idempotency key baru.
- **Timeout/hasil belum pasti:** jangan hapus, batalkan, atau meminta approval ulang dahulu. Cek status menggunakan idempotency key dan identitas registrasi. Bisa saja Infor-Arsip berhasil, hanya responsnya yang terputus.
- **Sudah issued di Infor-Arsip tetapi pengambilan ke MBKM gagal:** jangan hapus arsip resmi; tetap `pending_delivery`/perlu rekonsiliasi hingga PDF sah diterima MBKM. Jangan tampilkan unduhan parsial. Jangan ulang registrasi dengan approval baru sebelum status resmi direkonsiliasi.
- **PDF sudah issued:** immutable; tidak boleh overwrite. Surat mahasiswa lain maupun surat kedua untuk mahasiswa sama merupakan penerbitan tersendiri, tidak otomatis mencabut surat lama. Pencabutan hanya melalui proses resmi, berizin, dan diaudit.
- **Duplikasi/replay:** permintaan sama dan idempotency key sama harus mengembalikan hasil yang sama. Payload berbeda dengan key yang sama -> `409 Conflict`. Gunakan unique constraint dan lock/transaction untuk permintaan paralel.

## 5. Kontrak API usulan untuk disepakati kedua tim

**Semua URL di bagian ini contoh rancangan, BUKAN bukti endpoint Infor-Arsip sudah dibuat.** Domain diisi dari environment, bukan di-hardcode. Kontrak implementasi harus menjadi satu OpenAPI spec versi bersama. Endpoint MBKM yang *dilaporkan* sudah dibuat tercantum khusus di bawah.

| Arah | Method | Rute usulan | Fungsi |
|---|---|---|---|
| MBKM -> Arsip | `POST` | `/api/v1/documents/issue` | Terima PDF awal + metadata, mulai penerbitan; respons `202 processing` atau sukses sesuai pola implementasi |
| Arsip -> MBKM | `POST` | `/api/v1/infor-arsip/verify-approval` | Memastikan approval dan hash PDF awal sah |
| MBKM -> Arsip | `GET` | `/api/v1/documents/by-idempotency/{key}/status` | Rekonsiliasi timeout, cek `processing`, `issued`, `failed` |
| MBKM -> Arsip | `GET` | `/api/v1/documents/{document_id}/file` | Mengambil **binary PDF final** dengan autentikasi service-to-service |
| Arsip -> MBKM | `POST` | `/api/v1/infor-arsip/webhook/document-published` | Beri tahu PDF final tersedia; **jangan langsung aktifkan unduhan mahasiswa** |
| Arsip -> MBKM | `POST` | `/api/v1/infor-arsip/webhook/document-failed` | Hanya kegagalan definitif; jangan samakan dengan timeout |
| Publik -> Arsip | `GET` | `/v/{token}` | Halaman validasi publik dengan data minimal |

### 5.1 Permintaan penerbitan (multipart)

Header `Authorization: Bearer <service_credential>`, `Idempotency-Key: <uuid>`, `Accept: application/json`; multipart berisi `file` (PDF awal), `source_document_id`, `approval_ref`, `preliminary_pdf_hash`, `document_number`, `document_type`, metadata surat minimal. Jangan menaruh service token di URL. Semua data yang berasal dari request tetap diverifikasi ke API approval MBKM.

Contoh respons penerimaan (ilustratif):

```json
{"document_id":"<arsip-uuid>","status":"processing","idempotency_key":"<uuid>"}
```

### 5.2 Verifikasi persetujuan (Arsip -> MBKM)

Request `approval_ref`, `source_document_id`, dan `preliminary_pdf_hash`. MBKM memeriksa identitas aplikasi penanya, Kaprodi yang disahkan untuk prodi terkait, status approval yang valid, hash file awal yang sudah dibekukan, serta keterikatan identitas penerbitan. Berikan hanya data yang dibutuhkan Infor-Arsip. Respons tidak boleh menganggap `approved: true` dari pemanggil sebagai kebenaran.

### 5.3 Pengambilan final PDF

Unduh hanya melalui endpoint service privat yang memvalidasi identitas MBKM dan kewenangan atas document ID. Cek `Content-Type`, magic bytes PDF, ukuran maksimal, hash dari hasil unduhan terhadap nilai hash tepercaya, dan simpan secara atomik. Setelah persistensi sukses, aktifkan status unduhan mahasiswa. **Jangan memberikan `final_pdf_path` server sebagai URL publik.**

### 5.4 Webhook

Verifikasi HMAC SHA-256 atas **raw body**, gunakan timestamp dan event ID unik, batas toleransi waktu, pencegahan replay, rotasi secret, pemeriksaan hubungan `approval_ref`/`document_id`/`idempotency_key`, dan validasi transisi status. Balasan sukses duplikat dari event sama harus idempoten. Jangan log payload berisi rahasia. Status sukses webhook tidak menggantikan pengambilan file final.

### 5.5 Temuan mismatch kontrak dalam dokumen audit lama

- `config/infor_arsip.php` pada changelog pernah berisi default `https://arsip.unri.ac.id/api/v1` — **domain instansi lain; harus dihilangkan**. Default aman adalah `null`/string kosong dan integrasi tidak aktif sampai konfigurasi benar.
- Rencana lama memakai `/documents/register` serta webhook `document-published` yang membawa metadata tetapi **tidak mendefinisikan endpoint unduh PDF final**.
- Rencana lama menyebut status `terbit` sesudah webhook, padahal MBKM belum tentu menerima dan memverifikasi file final.
- Rencana lama mencetak NIP di PDF awal; identitas internal dapat disimpan sesuai kebutuhan, tetapi **NIP tidak boleh tampil di halaman verifikasi publik**.
- Dokumentasi lama menyebut posisi QR `halaman terakhir/margin bawah-kanan`, sedangkan keputusan final adalah **blok tanda tangan Kaprodi pada setiap surat yang diterbitkan**. Untuk batch PDF multi-surat, tentukan halaman dan blok pengesahan per dokumen; jangan berasumsi satu QR cukup untuk seluruh batch.
- Laporan sebelumnya menyebut `95% siap` dan `LOW RISK` tanpa pengujian E2E atau server Infor-Arsip nyata: **bukan klaim kesiapan produksi yang dapat diterima**.

## 6. Security Policy v1.0 yang disepakati

### URL QR publik

- HTTPS, token acak kriptografis minimal 128-bit (direkomendasikan 256-bit), URL sulit ditebak, dan penyimpanan **hash token** di database. Jangan menggunakan ID berurutan, NIM, nomor surat atau hash PDF sebagai token QR.
- URL QR hanya mengakses halaman registrasi/validasi, **bukan PDF penuh atau data privat**.
- Gunakan `Referrer-Policy: no-referrer`, cache policy yang sesuai untuk halaman sensitif, keamanan template, pembatasan pencobaan penebakan token dan monitoring.
- Pemindaian berulang bukan alasan membatalkan keabsahan QR/surat.

### API internal

- TLS/HTTPS, service credentials berbeda untuk dua arah komunikasi; scope akses minimum, validasi identitas aplikasi, otorisasi objek, pembatasan request/ukuran PDF, idempotency, proteksi replay, logging yang disanitasi dan rotasi kredensial.
- Bila kredensial **terbukti bocor**, cabut/nonaktifkan kredensial terdampak dan hentikan penerbitan menggunakan kredensial itu hingga rotasi. Jangan mengunci seluruh situs atau surat yang sudah issued karena percobaan gagal dari satu sumber.
- Gunakan rate limiting/cooldown/IP abuse mitigation untuk aktivitas mencurigakan; IP bukan satu-satunya identitas pengamanan. Verifikasi false positive dan siapkan mekanisme pemulihan admin.
- File PDF awal/final di **private storage** dengan kontrol kepemilikan dan otorisasi saat unduh. Jangan menganggap setting `serve=false` otomatis menjamin semua route aman.
- SHA-256 adalah integritas byte file, bukan autentikasi penandatangan. Ikatan pada approval harus dibuktikan melalui backend yang berwenang.

## 7. Halaman verifikasi publik

Tampilkan hanya:
- Status `Dokumen Terdaftar dan Berlaku` / dicabut / tidak valid seperlunya.
- Nama pengaju, nomor surat, jenis surat.
- Nama dan jabatan Kaprodi, program studi/fakultas/institusi, tanggal persetujuan (bukan waktu), sesuai catatan approval yang sah.
- Header institusi: **KEMENTERIAN AGAMA REPUBLIK INDONESIA**, **Infor-Arsip — Program Studi Informatika — UIN Sultan Maulana Hasanuddin Banten**.
- Aksi `Cek Dokumenmu` untuk memeriksa kode lain.

Jangan tampilkan NIP, NIM, tujuan dan alamat perusahaan, semester, periode magang, tanggal surat, PDF/isi surat, hash internal, token layanan, atau data internal lain. Jangan hanya menyembunyikan di frontend: **API publik tidak boleh mengirim kolom terlarang**.

Desain visual yang disepakati: mobile-first, sederhana-institusional, abu lembut `#E5E7EB` (±50%), navy `#173E65` (±30%), golden `#E6B443` (±20%), kartu putih dan indikator status hijau. Ini panduan visual, bukan rasio yang harus dihitung presisi.

## 8. Skema data minimum

**MBKM (MySQL)** — `pengajuan_magangs` dan relasi existing dipertahankan, tabel `surat_persetujuans` menampung `approval_ref`, `source_document_id`, `idempotency_key`, Kaprodi, `approved_at`, status approval/penerbitan, `preliminary_pdf_path/hash`, `infor_arsip_doc_id`, `final_pdf_path/hash`, `failure_reason`, dan `sync_status`. Role Kaprodi harus benar-benar ditopang skema DB, middleware, controller, route dan UI, tidak cukup menambah helper model.

**Infor-Arsip (PostgreSQL)** — usulan minimal `integrated_applications`, `documents`, `document_approvals`, `issuance_attempts`, `audit_logs`, `users`. Tambahkan constraint unik aplikasi + ID penerbitan, token QR hash dan idempotency key. Dokumentasikan status gagal/unknown serta audit meskipun staging dibersihkan. Dokumentasi skema Infor-Arsip masih **rancangan**, bukan database yang telah dimigrasikan.

Catatan: jangan simpan token mentah QR di respons API publik atau log; tidak perlu mengirimnya ke MBKM jika MBKM hanya memerlukan `verification_url` dan PDF final. Batasi dan sanitasi penyimpanan `infor_arsip_response`, jangan mengarsipkan seluruh payload tanpa kebutuhan.

## 9. Daftar audit source code MBKM yang wajib dilakukan

| Item audit | Bukti minimal yang diperlukan |
|---|---|
| Hak akses Kaprodi | Migrasi enum/role nyata, pemeriksaan Prodi ID, controller, route, antarmuka, test lintas prodi |
| Approval ke PDF awal | Urutan pembuatan PDF dan approval jelas, snapshot immutable, SHA-256 cocok dengan file dikirim |
| Kontrak API | Path/method/headers konsisten dengan kontrak bersama dan service mock |
| Domain API | Tidak ada domain instansi lain sebagai default; HTTPS production fail closed |
| Webhook | HMAC raw body, timestamp, replay, status transition dan double callback |
| Unduh PDF final | Endpoint privat, checksum verified, atomic private storage, baru status `terbit` |
| Kegagalan | `failed` definitif vs `unknown` timeout, approval baru jika gagal, rekonsiliasi bila issued |
| Keamanan unduh | Mahasiswa hanya dapat membaca PDF final miliknya sendiri |
| Migrasi | Non-destruktif, dijalankan di DB terisolasi, tidak menyentuh production |
| Regression | Modul pengajuan/logbook/absensi/seminar/penilaian tetap berfungsi pada test yang relevan |

**Status audit sebelumnya:** 10 test / 29 assertion dilaporkan lulus menggunakan SQLite in-memory; tes itu tidak mencakup seluruh alur Kaprodi–Infor-Arsip dan bukan bukti integrasi staging/production. Jangan klaim sudah `READY FOR PRODUCTION` tanpa pengujian baru.

## 10. Acceptance criteria untuk staging

- [ ] User non-Kaprodi, Kaprodi lintas prodi, atau approval palsu **tidak** bisa menerbitkan surat.
- [ ] PDF awal berubah satu byte sesudah persetujuan -> ditolak.
- [ ] QR muncul tepat pada area pengesahan Kaprodi, menggantikan tanda tangan visual; nama/jabatan tidak tertutup.
- [ ] Hash final di Infor-Arsip cocok dengan file final yang diunduh dan disimpan MBKM.
- [ ] Status `terbit` di MBKM hanya tercapai setelah file final diverifikasi dan tersimpan privat.
- [ ] Dua permintaan paralel atau replay dengan key sama tidak menerbitkan dua surat.
- [ ] Gagal definitif membersihkan staging dan mensyaratkan **approval baru**.
- [ ] Timeout tidak menyebabkan penghapusan surat yang ternyata telah issued.
- [ ] Surat kedua milik mahasiswa yang sama tidak otomatis membatalkan surat pertama.
- [ ] Verifikasi publik tidak membocorkan NIM, NIP, PDF atau tujuan magang.
- [ ] Token/API bocor dapat dicabut tanpa mengubah status dokumen resmi lain.
- [ ] Pengujian database MySQL MBKM dan PostgreSQL Infor-Arsip pada staging dilakukan, bersama tes auth, replay, jaringan, PDF dan regresi.

## 11. Status aktual dan hal yang belum diputuskan

**Telah disetujui:** pembagian peran, QR menggantikan tanda tangan visual, dual SHA-256, fail-closed pada gagal definitif dengan approval ulang, rekonsiliasi timeout, minimal public disclosure, Security Policy v1.0.

**Dilaporkan ada di MBKM dari changelog audit pertama (belum diverifikasi langsung dengan kode terbaru):** tabel/model `SuratPersetujuan`, tambahan data Kaprodi di `prodis`, `InforArsipService`, API `verify-approval`, webhook published/failed, konfigurasi layanan, 10 test/29 assertions.

**Belum dapat diklaim selesai:** workflow Kaprodi penuh, skema role nyata di MySQL, endpoint ambil PDF final, validasi file sebelum status terbit, keamanan webhook replay menyeluruh, implementasi Infor-Arsip PostgreSQL, dan integrasi E2E staging.

**Perlu dikonfirmasi antar-tim:** domain resmi Infor-Arsip, siapa otoritas nomor surat, skema versi dan path endpoint final, ukuran/posisi QR per template dan PDF multipage, maximum upload size, periode retensi, konfigurasi sertifikat TLS/secret rotation, pilihan polling vs webhook, serta definisi bukti/sertifikasi bila suatu saat diwajibkan regulasi. Jangan mengarang keputusan ini.

## 12. Instruksi untuk AI coding agent

1. Baca dokumen ini dan audit source code aktual; **jangan langsung berasumsi semua rancangan sudah diimplementasikan**.
2. Bandingkan kontrak/API/status/state machine/UI dengan implementasi; keluarkan daftar `MATCH`, `MISMATCH`, `MISSING`, `BLOCKED` dengan path file dan bukti.
3. Lakukan perbaikan bertahap dan minimal; cek Git diff serta file pengguna yang belum di-commit. Jangan menyentuh database produksi atau menjalankan migrasi destruktif.
4. **Jangan membuka dev server/port, binding `0.0.0.0`, tunnel, atau expose layanan tanpa persetujuan eksplisit.** Jalankan static checks/CLI tests offline bila memungkinkan.
5. Jangan mengaktifkan integrasi riil, menaruh kredensial dalam source, atau melakukan push tanpa izin.
6. Buat laporan perubahan per file (sebelum/sesudah, alasan, dampak, testing, rollback), laporan hasil uji `PASS/FAIL/NOT TESTED`, dan daftar risiko yang tersisa.
7. Gunakan dokumen ini sebagai **pondasi kontrak**, kemudian sepakati versi OpenAPI antar-tim sebelum menyatakan fitur siap staging.
