# DOKUMENTASI LENGKAP SISTEM INFORMASI MBKM / MAGANG
## Fakultas Sains dan Teknologi — UIN Sultan Maulana Hasanuddin Banten

> **Dokumen Gabungan:** PRD (Product Requirements Document), ERD (Entity Relationship Diagram), Workflow & Business Logic, Matriks Fitur, Arsitektur Teknis, dan Panduan Esensial Developer.  
> **Lokasi Project:** `c:\Users\subag\Documents\mbkm\mbkm_fakultas`  
> **Framework & Stack:** Laravel 12 (PHP 8.2+), MySQL, Bootstrap 5.3, Bootstrap Icons, Barryvdh DomPDF, Maatwebsite Excel.

---

## DAFTAR ISI
1. [1. PRD (Product Requirements Document)](#1-prd-product-requirements-document)
   - 1.1 Latar Belakang & Tujuan Sistem
   - 1.2 User Personas & 6 Hak Akses (Roles)
   - 1.3 Mekanisme Multi-Role & Role Switching
   - 1.4 Syarat Kelayakan Akademik Mahasiswa
2. [2. ERD & ARSITEKTUR BASIS DATA](#2-erd--arsitektur-basis-data)
   - 2.1 Diagram Relasi Entitas (Mermaid ERD)
   - 2.2 Rincian Tabel Utama & Skema Relasi
   - 2.3 Status Enums & State Machine Penting
3. [3. END-TO-END BUSINESS FLOW & WORKFLOW](#3-end-to-end-business-flow--workflow)
   - 3.1 Alur 1: Pra-Magang & Pengajuan Surat Pengantar
   - 3.2 Alur 2: Penerimaan Mitra & Penerbitan SK Magang (Individual & Kolektif)
   - 3.3 Alur 3: Pelaksanaan Magang (Logbook Dual-Validation, Absensi, Bimbingan Formal)
   - 3.4 Alur 4: Validasi Kelayakan Seminar Magang (3 Dokumen Wajib & Re-upload Archive)
   - 3.5 Alur 5: Penjadwalan & Pelaksanaan Seminar Magang
   - 3.6 Alur 6: Penilaian Dua Tahap (Two-Stage Rubric Assessment) & Rumus Nilai
   - 3.7 Alur 7: Integrasi Laporan Kukerta & Penutupan
4. [4. MATRIKS FITUR & APA SAJA YANG DITERAPKAN](#4-matriks-fitur--apa-saja-yang-diterapkan)
   - 4.1 Fitur Mahasiswa
   - 4.2 Fitur Dosen Pembimbing
   - 4.3 Fitur Pembimbing Lapangan
   - 4.4 Fitur Mitra
   - 4.5 Fitur Admin & Superadmin
   - 4.6 Fitur Lintas Role (Notifikasi, Profil, Panduan, View Transitions)
5. [5. ARSITEKTUR TEKNIS & PATTERN IMPLEMENTASI](#5-arsitektur-teknis--pattern-implementasi)
   - 5.1 Struktur Direktori & Pola Namespace
   - 5.2 Middleware & Role Authorization
   - 5.3 Traits & Reusable Concerns
   - 5.4 Layout, Design System, & Aset Frontend
   - 5.5 File Storage & Keamanan Dokumen
6. [6. PANDUAN WAJIB DEVELOPER (DEVELOPER GOTCHAS & RULES)](#6-panduan-wajib-developer-developer-gotchas--rules)
   - 6.1 Batasan Frontend-Only & Security Guidelines (DESIGN.md)
   - 6.2 Aturan Khusus Angkatan MBKM (`config/mbkm.php`)
   - 6.3 Aturan Upload & Exception Handling (50 MB PostTooLarge)
   - 6.4 Aturan Perhitungan Nilai (Rumus Baku 40-40-20)
   - 6.5 Konvensi Form, CSRF, & State Validation

---

## 1. PRD (Product Requirements Document)

### 1.1 Latar Belakang & Tujuan Sistem
Aplikasi ini adalah **Sistem Informasi Manajemen MBKM / Magang / PKL / Kukerta Integrasi** untuk Fakultas Sains dan Teknologi, UIN Sultan Maulana Hasanuddin Banten.  
Tujuan utama aplikasi ini adalah:
1. **Digitalisasi Penuh Siklus Magang:** Menggantikan proses manual persuratan, pengumpulan logbook kertas, bimbingan tatap muka tak tercatat, dan formulir nilai fisik.
2. **Akuntabilitas & Validasi Ganda:** Memastikan aktivitas mahasiswa di tempat magang dipantau secara langsung oleh Pembimbing Lapangan (industri) sekaligus Dosen Pembimbing (akademik).
3. **Standarisasi Kelayakan Seminar:** Memastikan mahasiswa hanya dapat mendaftar seminar jika 3 luaran wajib (Laporan Hasil Magang, Draft Jurnal Ilmiah, dan Produk Magang) telah divalidasi dan disetujui oleh kedua pembimbing.
4. **Objektivitas Penilaian 2 Tahap:** Menilai kinerja lapangan dan ujian seminar dengan rubrik terstandarisasi berbasis bobot persentase.
5. **Efisiensi Administrasi Fakultas:** Memfasilitasi penerbitan SK Magang kolektif, penempatan massal berbasis file Excel/CSV, dan rekapitulasi nilai akhir untuk pelaporan akademik/PDDikti.

### 1.2 User Personas & 6 Hak Akses (Roles)
Sistem melayani 6 peran pengguna:
1. **Mahasiswa:** Mengajukan magang, mengunggah dokumen/surat balasan, mencatat logbook harian, mengisi absensi, melakukan bimbingan formal online, mengajukan kelayakan seminar, melihat nilai, dan mengunggah laporan Kukerta.
2. **Dosen Pembimbing:** Membimbing mahasiswa secara akademik, memvalidasi logbook, merespons bimbingan formal, memvalidasi dokumen kelayakan seminar, menguji seminar, dan mengisi penilaian (Tahap 1 Kinerja & Tahap 2 Seminar).
3. **Pembimbing Lapangan (Mentor Industri):** Memantau mahasiswa di lokasi mitra, memvalidasi absensi harian dan logbook, memvalidasi dokumen kelayakan seminar, dan mengisi penilaian lapangan serta seminar.
4. **Mitra (Perusahaan/Instansi):** Mengelola profil institusi, mengelola daftar mahasiswa magang yang diterima, menetapkan PIC/Pembimbing Lapangan, memantau absensi dan logbook, serta mengisi penilaian jika akun bertindak sebagai perwakilan industri.
5. **Admin:** Mengelola master data, memverifikasi pengajuan magang, menetapkan Dosen Pembimbing dan Mitra/Pembimbing Lapangan, menjadwalkan seminar, menerbitkan SK individual & kolektif, mengimpor/ekspor data massal, dan merekapitulasi nilai.
6. **Superadmin:** Memiliki hak penuh admin ditambah hak manajemen akun pengguna (User Management CRUD), reset status akun, dan pemeliharaan sistem.

### 1.3 Mekanisme Multi-Role & Role Switching
Sistem mendukung **satu akun memiliki banyak peran** (contoh: seorang Admin atau Dosen juga memiliki persona lain, atau Pembimbing Lapangan terafiliasi dengan Mitra):
- Model `User` memiliki relasi `mahasiswaProfile()`, `dosen()`, `pembimbingLapangan()`, dan `mitraUser()`.
- Metode `$user->availableRoles()` secara dinamis mendeteksi semua profil yang terhubung.
- Session `active_role` menyimpan mode aktif saat ini.
- Endpoint `POST /mode/switch` memungkinkan pengguna berpindah peran tanpa logout.
- `RoleMiddleware` mengecek `$user->hasRoleAccess($role)` dan mengunci akun jika statusnya `nonaktif`.

### 1.4 Syarat Kelayakan Akademik Mahasiswa
Sebelum mahasiswa dapat mengajukan permohonan magang (`PengajuanController@checkEligibility`):
1. **Kelengkapan Profil:** Profil mahasiswa harus berstatus lengkap (`profile_status === 'lengkap'`), mencakup NIM, Nama, Jenis Kelamin, Tanggal Lahir, Fakultas, Prodi, Angkatan, Semester, SKS Lulus, dan IPK.
2. **Batas Semester:** Minimal berada pada **Semester 5**. Mahasiswa yang pernah cuti akademik diizinkan mengajukan pada **Semester 7**.
3. **Minimal SKS Lulus:** Mahasiswa wajib telah menyelesaikan minimal **90 SKS**.
4. **Periode Aktif:** Wajib ada periode magang yang berstatus `aktif` di sistem.

---

## 2. ERD & ARSITEKTUR BASIS DATA

### 2.1 Diagram Relasi Entitas (Mermaid ERD)

```mermaid
erDiagram
    USERS ||--o| MAHASISWA_PROFILES : "has one"
    USERS ||--o| DOSENS : "has one"
    USERS ||--o| PEMBIMBING_LAPANGANS : "has one"
    USERS ||--o| MITRA_USERS : "has one"
    USERS ||--o{ NOTIFIKASIS : "receives"
    
    FAKULTAS ||--o{ PRODIS : "contains"
    PRODIS ||--o{ MAHASISWA_PROFILES : "enrolled"
    PRODIS ||--o{ DOSENS : "department"
    ANGKATANS ||--o{ MAHASISWA_PROFILES : "cohort"
    KELAS ||--o{ MAHASISWA_PROFILES : "class"
    
    MITRAS ||--o{ MITRA_USERS : "belongs to"
    MITRAS ||--o{ PEMBIMBING_LAPANGANS : "employs"
    MITRAS ||--o{ PENGAJUAN_MAGANGS : "partner of"
    MITRAS ||--o{ ABSENSI_MAGANGS : "attendance"
    
    PERIODES ||--o{ PENGAJUAN_MAGANGS : "scheduled in"
    
    MAHASISWA_PROFILES ||--o{ PENGAJUAN_MAGANGS : "applies"
    MAHASISWA_PROFILES ||--o{ ABSENSI_MAGANGS : "records"
    MAHASISWA_PROFILES ||--o{ LAPORAN_KUKERTAS : "submits"
    
    PENGAJUAN_MAGANGS ||--o| PENGAJUAN_MAGANGS : "pengajuan_awal (surat_pengantar -> surat_keterangan)"
    PENGAJUAN_MAGANGS ||--o{ DOKUMENS : "attachments"
    PENGAJUAN_MAGANGS ||--o{ BIMBINGANS : "assigned dosen"
    PENGAJUAN_MAGANGS ||--o{ BIMBINGAN_FORMALS : "consultations"
    PENGAJUAN_MAGANGS ||--o{ LOGBOOKS : "daily entries"
    PENGAJUAN_MAGANGS ||--o{ ABSENSI_MAGANGS : "attendance logs"
    PENGAJUAN_MAGANGS ||--o| KELAYAKAN_SEMINARS : "seminar qualification"
    PENGAJUAN_MAGANGS ||--o| PENILAIANS : "evaluations"
    PENGAJUAN_MAGANGS ||--o| LAPORAN_KUKERTAS : "kukerta report"
    PENGAJUAN_MAGANGS ||--o{ STATUS_HISTORIES : "audit log"
    
    KELAYAKAN_SEMINARS ||--o{ KELAYAKAN_SEMINAR_DOCUMENT_VALIDATIONS : "validations"
    KELAYAKAN_SEMINARS ||--o{ KELAYAKAN_SEMINAR_CATATAN_HISTORIES : "notes history"
    KELAYAKAN_SEMINARS ||--o{ KELAYAKAN_SEMINAR_ARCHIVES : "re-upload revisions"
    
    PENILAIANS ||--o{ PENILAIAN_DETAILS : "rubric items"
```

### 2.2 Rincian Tabel Utama & Skema Relasi

| Nama Tabel | Peran & Deskripsi Entitas | Foreign Keys Penting |
|---|---|---|
| `users` | Akun autentikasi global (email, password hash, role default, status aktif/nonaktif). | - |
| `fakultas` & `prodis` | Struktur hierarki akademik fakultas dan program studi. | `prodis.fakultas_id` -> `fakultas.id` |
| `angkatans` & `kelas` | Master data angkatan tahun masuk dan kelas paralel mahasiswa. | - |
| `periodes` | Kalender periode MBKM/Magang (tahun, tanggal mulai, tanggal selesai, status). | - |
| `mahasiswa_profiles` | Profil lengkap mahasiswa: NIM, SKS, IPK, semester, status cuti, profile_status. | `user_id`, `prodi_id`, `fakultas_id`, `angkatan_id`, `kelas_id` |
| `dosens` | Profil dosen pembimbing: NIDN, nomor kontak, status keaktifan, prodi. | `user_id`, `prodi_id` |
| `mitras` | Data perusahaan/institusi mitra, status MOU (ber_mou/non_mou), nomor MOU, tanggal berlaku MOU. | - |
| `mitra_users` | Relasi tabel perantara antara akun pengguna dengan institusi mitra. | `user_id`, `mitra_id` |
| `pembimbing_lapangans`| Profil mentor lapangan dari mitra industri. Memiliki user_id untuk login. | `user_id`, `mitra_id`, `pengajuan_id` |
| `pengajuan_magangs` | **Jantung entitas sistem.** Menyimpan permohonan magang, relasi surat pengantar ke surat keterangan, penempatan, tanggal magang, dan jadwal seminar. | `mahasiswa_id`, `pengajuan_awal_id`, `periode_id`, `mitra_id`, `pembimbing_lapangan_id` |
| `dokumens` | Berkas terlampir pengajuan: surat pengantar, surat diterima mitra, proposal, SK magang. | `pengajuan_id` |
| `status_histories` | Jejak audit riwayat perubahan status pengajuan magang dan seminar. | `pengajuan_id`, `user_id` |
| `bimbingans` | Penugasan resmi dosen pembimbing akademik ke pengajuan mahasiswa. | `pengajuan_id`, `dosen_id` |
| `bimbingan_formals` | Catatan konsultasi/bimbingan dua arah (mahasiswa ke dosen atau pembimbing lapangan) berlampiran file dan berstatus balasan. | `pengajuan_id`, `mahasiswa_id`, `dosen_id`, `pembimbing_lapangan_id` |
| `logbooks` | Catatan aktivitas harian mahasiswa: jam, output, kendala, solusi, foto bukti, PDF, serta status validasi ganda (dosen & mitra). | `pengajuan_id` |
| `absensi_magangs` | Catatan absensi harian: jam masuk, jam pulang, swafoto/bukti kehadiran, verifikator. | `pengajuan_magang_id`, `mahasiswa_id`, `mitra_id`, `pembimbing_lapangan_id`, `validated_by` |
| `kelayakan_seminars` | Pintu gerbang seminar. Menyimpan berkas 3 dokumen wajib: Laporan Hasil, Draft Jurnal, dan Produk Magang. | `pengajuan_id`, `mahasiswa_id`, `dosen_id`, `pembimbing_lapangan_id` |
| `kelayakan_seminar_document_validations` | Pencatatan status persetujuan terpisah per dokumen (laporan, jurnal, produk) dari masing-masing reviewer (Dosen & Pembimbing Lapangan). | `kelayakan_seminar_id` |
| `kelayakan_seminar_catatan_histories` | Riwayat revisi dan catatan feedback dari pembimbing terkait dokumen seminar. | `kelayakan_seminar_id`, `user_id` |
| `kelayakan_seminar_archives` | Arsip versi dokumen sebelumnya saat mahasiswa melakukan re-upload setelah revisi. | `kelayakan_seminar_id` |
| `penilaians` | Penilaian menyeluruh: 10 kriteria lapangan dosen, 10 kriteria lapangan pembimbing, 10 rubrik laporan, 6 rubrik presentasi, nilai akhir, dan grade. | `pengajuan_id` |
| `laporan_kukertas` | Berkas laporan pengabdian/Kukerta integrasi: lokasi, target, tanggal, dokumentasi foto, link luaran. | `pengajuan_id`, `mahasiswa_id` |
| `notifikasis` | Pusat notifikasi in-app untuk pengguna (judul, pesan, URL target, status baca). | `user_id` |
| `template_surats` & `pedoman_sops` | Master dokumen cetak dan file buku panduan/SOP yang dapat diunduh pengguna. | `uploaded_by` |

### 2.3 Status Enums & State Machine Penting

#### A. Status Pengajuan Magang (`pengajuan_magangs.status_pengajuan`)
- `pending`: Pengajuan baru dibuat, menunggu verifikasi berkas oleh admin.
- `revisi`: Admin meminta perbaikan data atau berkas.
- `disetujui`: Surat Pengantar disetujui, mahasiswa siap melamar ke mitra.
- `berjalan`: SK Magang telah terbit, penempatan aktif, mahasiswa sedang magang.
- `selesai`: Kegiatan magang dan seminar telah selesai, nilai sudah keluar.
- `ditolak`: Pengajuan ditolak oleh admin.
- `dibatalkan`: Dibatalkan oleh mahasiswa atau admin.

#### B. Status Validasi Dokumen Kelayakan Seminar (`kelayakan_seminar_document_validations.status`)
- `menunggu`: Belum diperiksa oleh reviewer terkait.
- `revisi`: Reviewer meminta perbaikan dokumen.
- `disetujui`: Reviewer menyetujui dokumen tersebut.

#### C. Status Nilai Akhir (`penilaians.status_nilai`)
- `belum_lengkap`: Evaluasi Tahap 1 belum lengkap dari kedua penilai (Dosen & Pembimbing).
- `sementara`: Evaluasi Tahap 1 sudah lengkap dari kedua pihak, namun nilai seminar belum diisi.
- `akhir_saat_ini`: Salah satu penguji seminar sudah memasukkan nilai, menunggu penilai kedua.
- `final`: Seluruh komponen Tahap 1 dan Tahap 2 telah lengkap diisi oleh Dosen dan Pembimbing Lapangan.

---

## 3. END-TO-END BUSINESS FLOW & WORKFLOW

```
+----------------------------------------------------------------------------------------------------+
|                                    SIKLUS UTAMA SISTEM MBKM                                        |
+----------------------------------------------------------------------------------------------------+
  [1. Pra-Magang]       --> Mahasiswa cek SKS (>=90) & Semester (>=5) -> Ajukan Surat Pengantar
         |
  [2. Seleksi Mitra]    --> Terima Surat Balasan Mitra / Jalur SK Kolektif Admin
         |
  [3. Penerbitan SK]    --> Terbit SK Magang (Individual / Kolektif) -> Penempatan Dosen & Pembimbing
         |
  [4. Masa Magang]      --> Logbook Harian (Dual Validation) + Absensi + Bimbingan Formal Dua Arah
         |
  [5. Uji Kelayakan]    --> Upload 3 Dokumen Wajib (Laporan, Jurnal, Produk) -> Disetujui 2 Pembimbing
         |
  [6. Seminar Magang]   --> Penjadwalan Seminar -> Pelaksanaan Ujian Presentasi
         |
  [7. Penilaian 2-Tahap]--> Evaluasi Kinerja (40% Dosen + 40% Pembimbing) + Seminar (20%) -> Grade (A-E)
         |
  [8. Pasca-Magang]     --> Upload Laporan Kukerta Integrasi -> Rekapitulasi Nilai -> Selesai
+----------------------------------------------------------------------------------------------------+
```

### 3.1 Alur 1: Pra-Magang & Pengajuan Surat Pengantar
1. Mahasiswa login dan memastikan profil akademik telah lengkap.
2. Mahasiswa memilih jenis pengajuan:
   - **Mitra Ber-MOU:** Memilih dari daftar mitra aktif yang sudah memiliki kerja sama resmi.
   - **Mitra Non-MOU:** Memilih dari daftar mitra tanpa MOU.
   - **Mitra Baru:** Mahasiswa menginput nama instansi baru, kontak, alamat, dan calon pembimbing lapangan. Sistem secara otomatis mencatat mitra baru dengan status `menunggu_verifikasi` dan mengirimkan notifikasi kepada Admin.
   - **Mandiri:** Mahasiswa mendaftar magang mandiri.
3. Admin memverifikasi permohonan di menu Admin > Pengajuan.
4. Jika disetujui, Admin menerbitkan Surat Pengantar Magang.

### 3.2 Alur 2: Penerimaan Mitra & Penerbitan SK Magang
1. **Jalur Normal (Mandiri/Mitra):**
   - Mahasiswa menerima surat penerimaan (surat balasan) dari instansi mitra.
   - Mahasiswa mengajukan permohonan **Surat Keterangan Magang (SK Magang)** dengan mengunggah scan Surat Balasan dan Proposal Magang, serta mengisi data PIC/Pembimbing Lapangan.
   - Admin memvalidasi berkas, menetapkan Dosen Pembimbing (`bimbingans`), mengonfirmasi Pembimbing Lapangan, dan menerbitkan SK Magang Individual (PDF DomPDF).
2. **Jalur Khusus SK Kolektif (Contoh: Angkatan 2023):**
   - Diatur melalui `config/mbkm.php` (`angkatan_khusus_sk_kolektif`).
   - Mahasiswa angkatan ini tidak perlu mengajukan permohonan surat balasan mandiri.
   - Admin membuka menu **SK Magang Kolektif > Penempatan**, lalu mengunggah file spreadsheet Excel/CSV template penugasan yang memetakan NIM mahasiswa, Mitra, Dosen Pembimbing, dan Pembimbing Lapangan.
   - Sistem secara otomatis meng-generate pengajuan aktif berstatus `berjalan`.

### 3.3 Alur 3: Pelaksanaan Magang (Logbook, Absensi, Bimbingan)
1. **Logbook Harian (Dual-Validation):**
   - Mahasiswa mencatat aktivitas harian: tanggal, jam mulai/selesai, uraian kegiatan, output, kendala, solusi, foto dokumentasi, dan lampiran PDF pendukung.
   - Logbook memiliki status validasi independen: `status_dosen` dan `status_mitra`.
   - Dosen Pembimbing dan Pembimbing Lapangan/Mitra dapat menyetujui (`valid`), meminta perbaikan (`revisi`), atau menolak (`tidak_valid`) disertai catatan feedback.
2. **Absensi Kehadiran:**
   - Mahasiswa menginput jam hadir dan jam pulang beserta foto bukti kehadiran.
   - Pembimbing Lapangan / Mitra melakukan validasi absensi harian mahasiswa binaannya.
   - Fitur absensi dapat dinonaktifkan per angkatan via `config('mbkm.absensi_nonaktif_angkatan')`.
3. **Bimbingan Formal Dua Arah:**
   - Mahasiswa membuat agenda bimbingan resmi di menu Bimbingan, memilih target reviewer (`dosen` atau `pembimbing_lapangan`), topik, catatan, dan lampiran draf laporan.
   - Reviewer membuka tiket bimbingan dan memberikan catatan balasan/persetujuan secara formal.

### 3.4 Alur 4: Validasi Kelayakan Seminar Magang (Pendaftaran Seminar)
Untuk dapat mengajukan seminar hasil magang, mahasiswa wajib melewati skrining ketat:
1. Mahasiswa membuka menu **Seminar Magang > Kelayakan Seminar**.
2. Mahasiswa wajib mengunggah **3 Dokumen Wajib**:
   - `laporan_hasil_magang`: Berkas PDF Laporan Akhir Magang.
   - `draft_jurnal`: Berkas draf artikel ilmiah untuk publikasi jurnal.
   - `produk_magang`: Berkas hasil produk (aplikasi/desain/dokumen SOP) atau link URL repository/demo produk (`produk_magang_link`).
3. **Pemeriksaan Paralel (Cross-Review):**
   - Dosen Pembimbing dan Pembimbing Lapangan masing-masing memiliki panel validasi untuk memeriksa ketiga berkas tersebut.
   - Setiap dokumen memiliki status independen: `menunggu`, `revisi`, atau `disetujui`.
4. **Mekanisme Revisi & Re-Upload Archive:**
   - Jika salah satu pembimbing memberi status `revisi`, mahasiswa wajib mengunggah ulang dokumen revisi.
   - Dokumen lama disimpan secara otomatis ke dalam tabel `kelayakan_seminar_archives`, dan catatan pembimbing diarsipkan ke `kelayakan_seminar_catatan_histories`.
5. **Siap Ajukan Seminar:**
   - Hanya ketika **ketiga dokumen disetujui oleh kedua pembimbing**, sistem mengubah status kelayakan menjadi `Siap Ajukan Seminar`.

### 3.5 Alur 5: Penjadwalan & Pelaksanaan Seminar Magang
1. Mahasiswa mengajukan permohonan jadwal seminar dengan mencantumkan usulan tanggal seminar dan ringkasan.
2. Admin memverifikasi dan menetapkan:
   - Tanggal & jam seminar (`seminar_tanggal`, `seminar_jam`).
   - Ruangan seminar offline atau tautan online (`seminar_ruangan`).
   - Dosen Penguji / Tim Penguji seminar.
3. Sistem menerbitkan Surat Keterangan / Undangan Seminar Magang (PDF) dan mengirim notifikasi ke mahasiswa serta dosen.
4. Seminar hasil magang dilaksanakan sesuai jadwal.

### 3.6 Alur 6: Penilaian Dua Tahap & Rumus Nilai Baku
Penilaian dirancang dengan model evaluasi bertahap (**Two-Stage Rubric Assessment**) pada tabel `penilaians`:

#### Tahap 1: Evaluasi Kinerja Lapangan (Bobot 80% dari Nilai Akhir Total)
Terdiri dari **10 Kriteria Kinerja** (skala 0–100 per kriteria):
1. Inisiatif
2. Disiplin
3. Ketekunan
4. Berpikir kritis, kreatif, dan analitis
5. Kemampuan beradaptasi
6. Kemampuan komunikasi lisan maupun tulisan
7. Penampilan
8. Kemampuan teknikal
9. Kemampuan bekerja sama dalam tim
10. Hasil pekerjaan atau kontribusi

- **Nilai Kinerja Dosen:** Rata-rata dari 10 kriteria yang diisi Dosen Pembimbing (`nilai_tahap1_dosen`).
- **Nilai Kinerja Pembimbing:** Rata-rata dari 10 kriteria yang diisi Pembimbing Lapangan (`nilai_tahap1_pembimbing`).
- **Nilai Sementara:**
  $$\text{Nilai Sementara} = (0.50 \times \text{Nilai Kinerja Dosen}) + (0.50 \times \text{Nilai Kinerja Pembimbing})$$

#### Tahap 2: Evaluasi Seminar Hasil Magang (Bobot 20% dari Nilai Akhir Total)
Dinilai oleh Dosen dan Pembimbing Lapangan saat seminar hasil, terbagi atas 2 rubrik berbobot:
1. **Rubrik Laporan Magang (10 Indikator, Total 100%):**
   - Gambaran umum instansi (5%)
   - Uraian tugas relevan dengan prodi (10%)
   - Pendahuluan & rumusan masalah (20%)
   - Analisis masalah teoritis & bukti kuat (25%)
   - Kesimpulan hasil analisis (10%)
   - Refleksi diri pembelajaran (10%)
   - Rekomendasi solusi (5%)
   - Kepatuhan panduan FST (5%)
   - Logika penyajian runtun (5%)
   - Bahasa baku & ilmiah (5%)
2. **Rubrik Presentasi Seminar (6 Indikator, Total 100%):**
   - Logika dalam analisis presentasi (15%)
   - Substansi isi presentasi (15%)
   - Kualitas slides presentasi (15%)
   - Sistematika slides (15%)
   - Kemampuan menjelaskan isi laporan (15%)
   - Kemampuan menjawab pertanyaan penguji (25%)

- **Nilai Seminar per Penilai:**
  $$\text{Nilai Seminar Penilai} = (0.50 \times \text{Nilai Laporan}) + (0.50 \times \text{Nilai Presentasi})$$
- **Nilai Seminar Gabungan:** Rata-rata nilai seminar dari Dosen dan Pembimbing Lapangan.

#### Perhitungan Nilai Akhir & Konversi Huruf Mutu
$$\text{Nilai Akhir} = (0.40 \times \text{Nilai Kinerja Dosen}) + (0.40 \times \text{Nilai Kinerja Pembimbing}) + (0.20 \times \text{Nilai Seminar})$$

**Tabel Konversi Grade:**
| Rentang Skor Angka | Huruf Mutu (Grade) |
|---|---|
| $\ge 80.00$ | **A** |
| $75.00 - 79.99$ | **B+** |
| $70.00 - 74.99$ | **B** |
| $65.00 - 69.99$ | **C+** |
| $60.00 - 64.99$ | **C** |
| $45.00 - 59.99$ | **D** |
| $< 45.00$ | **E** |

### 3.7 Alur 7: Integrasi Laporan Kukerta
Bagi program magang yang terintegrasi dengan Kuliah Kerja Nyata (Kukerta / Pengabdian Masyarakat):
- Mahasiswa mengunggah data pada menu **Laporan Magang / Kukerta**: lokasi pengabdian, kelompok sasaran, tanggal pelaksanaan, multi-file foto dokumentasi (disimpan dalam format JSON array), file laporan PDF, serta berkas/link produk luaran pengabdian.
- Dosen Pembimbing dapat memverifikasi berkas laporan Kukerta mahasiswa bimbingannya.

---

## 4. MATRIKS FITUR & APA SAJA YANG DITERAPKAN

### 4.1 Fitur Mahasiswa
- **Adaptive Dashboard:** Menampilkan banner status progres tahapan magang secara real-time, status pengajuan, widget aktivitas terbaru (scroll internal maksimal 3 entri), dan tombol aksi cepat (CTA) adaptif.
- **Pengajuan Magang:** Form terpandu pemilihan mitra ber-MOU, usulan mitra baru, atau magang mandiri; upload surat balasan dan proposal.
- **Dokumen Magang:** Daftar berkas resmi, preview PDF di peramban, unduh surat keterangan, dan riwayat status verifikasi dokumen.
- **Daftar Mitra:** Eksplorasi katalog mitra industri yang terdaftar di fakultas beserta status MOU dan kuota.
- **Logbook Harian:** Input logbook multi-field (jam, kegiatan, capaian output, kendala, solusi, foto bukti, lampiran dokumen PDF), filter tanggal, rekap status validasi dosen & mitra, ekspor logbook ke format cetak.
- **Absensi Kehadiran:** Check-in jam masuk & check-out jam pulang dengan bukti swafoto/dokumen.
- **Bimbingan Formal:** Form konsultasi tiket bimbingan dengan dosen atau mentor industri, lampiran berkas draft, dan riwayat balasan pembimbing.
- **Kelayakan & Pendaftaran Seminar:** Form upload 3 berkas syarat seminar (laporan, jurnal, produk), tracker status validasi per reviewer, panel riwayat catatan revisi, dan pengajuan jadwal seminar.
- **Transkrip Penilaian:** Visualisasi rincian skor kinerja lapangan dosen, skor pembimbing lapangan, skor seminar, nilai akhir, dan grade mutu.
- **Laporan Kukerta:** Pelaporan luaran pengabdian masyarakat terintegrasi magang.

### 4.2 Fitur Dosen Pembimbing
- **Dashboard Dosen:** Statistik mahasiswa bimbingan, antrean review logbook yang tertunda, antrean validasi dokumen kelayakan seminar, dan widget daftar bimbingan (scroll internal maksimal 4 mahasiswa).
- **Review Logbook:** Tinjau entri aktivitas harian mahasiswa bimbingan, berikan status validasi (`valid`/`revisi`/`tidak_valid`) disertai pesan koreksi.
- **Bimbingan Formal:** Tinjau draf laporan yang dikirimkan mahasiswa, beri catatan bimbingan atau persetujuan revisi draf.
- **Validasi Kelayakan Seminar:** Periksa berkas Laporan Akhir, Draft Jurnal, dan Produk Magang mahasiswa; berikan status persetujuan atau catatan revisi per dokumen.
- **Input Penilaian Kinerja (Tahap 1):** Form 10 kriteria evaluasi kinerja lapangan mahasiswa berbasis slider/input skor 0–100.
- **Input Penilaian Seminar (Tahap 2):** Form 10 indikator rubrik laporan dan 6 indikator rubrik presentasi seminar.

### 4.3 Fitur Pembimbing Lapangan (Mentor Industri)
- **Dashboard Mentor:** Informasi ringkas jumlah mahasiswa binaan di tempat kerja, antrean absensi hari ini, dan logbook pending.
- **Daftar Mahasiswa Binaan:** Melihat daftar mahasiswa yang ditugaskan ke instansi mitra bersangkutan.
- **Validasi Absensi:** Verifikasi kehadiran harian (jam masuk/pulang dan bukti kehadiran).
- **Validasi Logbook:** Meninjau dan menyetujui aktivitas kerja harian mahasiswa di perusahaan/kantor.
- **Bimbingan & Arahan Kerja:** Memberikan feedback bimbingan profesional lapangan.
- **Validasi Kelayakan Seminar:** Memeriksa dan memvalidasi laporan akhir, jurnal, dan produk kerja magang.
- **Penilaian Lapangan & Seminar:** Memberikan penilaian 10 kriteria kinerja lapangan dan rubrik seminar magang.

### 4.4 Fitur Mitra (Institusi Perusahaan)
- **Dashboard Mitra:** Tinjauan menyeluruh kegiatan kemitraan magang dengan universitas.
- **Manajemen Mahasiswa Magang:** Melihat profil mahasiswa magang yang sedang aktif di perusahaan.
- **Manajemen PIC / Pembimbing Lapangan:** Memetakan staf/karyawan yang ditunjuk sebagai pembimbing lapangan resmi bagi mahasiswa.
- **Monitoring Aktivitas:** Memantau ringkasan logbook dan kehadiran mahasiswa binaan perusahaan.
- **Penilaian Kinerja Industri:** Otoritas untuk memberikan evaluasi performa kerja mahasiswa di lingkungan industri.

### 4.5 Fitur Admin & Superadmin
- **Dashboard Eksekutif:** KPI lengkap jumlah mahasiswa aktif, mitra MOU, periode berjalan, seminar terjadwal, dan rekap antrean verifikasi.
- **Verifikasi Pengajuan:** Menyetujui atau menolak permohonan magang, verifikasi usulan mitra baru mahasiswa, dan verifikasi berkas surat balasan.
- **SK Magang Kolektif & Penempatan Massal:**
  - Unduh template penugasan Excel/CSV (`.xlsx`/`.csv`).
  - Impor penugasan massal: otomatis memetakan mahasiswa, mitra, dosen pembimbing, dan pembimbing lapangan.
  - Generate SK Magang Kolektif otomatis (DomPDF).
- **Manajemen Periode Magang:** Buka/tutup periode magang, tanggal aktif, dan periode pendaftaran.
- **Manajemen Seminar:** Jadwalkan seminar hasil (tanggal, jam, ruangan, penugasan penguji), unduh berita acara & SK seminar.
- **Rekapitulasi Nilai:** Filter berdasarkan periode, prodi, dan status nilai; ekspor nilai lengkap ke format CSV dan XLSX.
- **Manajemen Data Master:**
  - Master Mahasiswa (CRUD, Ekspor, Impor Excel).
  - Master Dosen (CRUD, Ekspor, Impor Excel).
  - Master Pembimbing Lapangan (CRUD, Buat Akun Login Otomatis, Kirim Akses).
  - Master Mitra & Status MOU (CRUD, unggah dokumen MOU, cek masa berlaku aktif/expired).
  - Master Fakultas, Prodi, Kelas, dan Angkatan.
- **Manajemen Pengguna (Superadmin):** CRUD akun user, aktivasi/nonaktivasi akun, reset password, dan audit role.
- **Dokumen & Panduan:** Kelola file pedoman SOP fakultas dan template surat resmi.

### 4.6 Fitur Lintas Role
- **Notifikasi In-App Real-time:** Notifikasi lonceng dengan penghitung pesan belum dibaca (`unread count`), popover notifikasi, status tandai dibaca, dan direct jump ke halaman aksi terkait.
- **Profil Pengguna:** Halaman profil akun, status kelengkapan data diri, dan tombol tur interaktif fitur.
- **View Transitions & Anti-Flicker:** Menggunakan CSS `@view-transition { navigation: auto; }` dan skrip preload aset untuk transisi antar halaman yang mulus tanpa kedip putih.
- **Pusat Unduhan Pedoman & SOP:** Semua role dapat melihat dan mengunduh buku panduan dan template resmi fakultas.

---

## 5. ARSITEKTUR TEKNIS & PATTERN IMPLEMENTASI

### 5.1 Struktur Direktori & Pola Namespace
Aplikasi mengikuti arsitektur **Modular Role-Based MVC** khas Laravel:

```
app/
├── Http/
│   ├── Controllers/
│   │   ├── Admin/                  # Controller khusus fungsionalitas admin/superadmin
│   │   │   ├── Concerns/
│   │   │   │   └── ImportsTabularData.php  # Trait helper impor data CSV/Excel
│   │   │   ├── DashboardController.php
│   │   │   ├── MasterMahasiswaController.php
│   │   │   ├── PengajuanController.php
│   │   │   ├── SkKolektifController.php
│   │   │   └── SuratController.php
│   │   ├── Dosen/                  # Controller panel dosen pembimbing
│   │   ├── Mahasiswa/              # Controller panel mahasiswa
│   │   ├── Mitra/                  # Controller panel perwakilan mitra
│   │   ├── Pembimbing/             # Controller panel pembimbing lapangan
│   │   ├── Concerns/
│   │   │   └── HandlesSecurePublicFiles.php # Trait validasi kepemilikan file & streaming
│   │   └── Auth/                   # Login, register, password reset controller
│   └── Middleware/
│       └── RoleMiddleware.php      # Filter akses berbasis role & status aktif
├── Models/                         # Eloquent Model lengkap relasi & kalkulasi bisnis
└── bootstrap/app.php               # Konfigurasi middleware & exception handling global
```

### 5.2 Middleware & Role Authorization
Konfigurasi pada `bootstrap/app.php`:
```php
$middleware->alias([
    'role' => \App\Http\Middleware\RoleMiddleware::class,
]);
```
Di dalam `RoleMiddleware.php`:
1. Memeriksa apakah user terotentikasi.
2. Memeriksa apakah `$user->status === 'nonaktif'` (jika nonaktif, logout paksa dengan pesan kesalahan).
3. Mengecek kecocokan hak akses menggunakan `$user->hasRoleAccess($role)`.
4. Jika role yang diminta valid namun belum menjadi role aktif di session, otomatis disinkronkan ke `session(['active_role' => $matchedRole])`.

### 5.3 Traits & Reusable Concerns
1. `HandlesSecurePublicFiles.php`:
   - Digunakan oleh controller mahasiswa, dosen, dan pembimbing.
   - Mengamankan akses unduh dan pratinjau dokumen private/public, memvalidasi apakah user memiliki hak atas dokumen tersebut sebelum di-stream.
2. `ImportsTabularData.php`:
   - Digunakan di controller admin (`SkKolektifController`, `MasterMahasiswaController`, `MasterDosenController`).
   - Melakukan parsing file CSV dan XLSX (via Maatwebsite Excel), membersihkan format baris, dan memetakan header ke kolom basis data secara fleksibel.

### 5.4 Layout, Design System, & Aset Frontend
Sesuai rancangan pada `DESIGN.md`:
- **Tema Utama:** *Soft Blue & Warm Yellow*
  - Primary Blue: `#315A86` (hover: `#244568`)
  - Warm Yellow: `#E8C66A` (soft: `#FFF2C9`)
  - Background Halaman: `#F7F9FC` (body anti-flicker: `#F3EDE2`)
  - Teks: `#27374B` (muted: `#65758A`)
- **Tipografi:** Google Font *Plus Jakarta Sans* (400, 500, 600, 700, 800).
- **Struktur Tampilan:**
  - Sidebar: Menu utama dikelompokkan dengan tag `<details class="menu-group">` yang rapi.
  - Topbar: Menampilkan breadcrumb, bel notifikasi dengan popup dialog, serta profil pengguna dengan tombol ganti peran (*mode switch*).
  - Tombol Aksi: Menggunakan kelas `.mbkm-action` dengan elevasi ringan dan hover transform `-2px`.
  - Aturan Scroll Internal Dashboard:
    - Widget aktivitas terbaru: maksimal **3 item terlihat**, selebihnya scroll vertikal internal.
    - Widget daftar mahasiswa di dashboard dosen/pembimbing/mitra: maksimal **4 baris terlihat**, selebihnya scroll internal.

### 5.5 File Storage & Keamanan Dokumen
- Berkas diunggah ke storage disk `public` (`storage/app/public/...`).
- Direktori berkas terorganisir:
  - `documents/surat-balasan/`
  - `documents/proposal/`
  - `documents/sk-kolektif/`
  - `documents/kelayakan-seminar/`
  - `documents/logbook-bukti/`
  - `documents/absensi/`
  - `documents/laporan-kukerta/`
- Symlink public storage diaktifkan via `php artisan storage:link`.
- Preview file PDF dan gambar menggunakan route controller terlindungi untuk mencegah sniffing path sembarangan.

---

## 6. PANDUAN WAJIB DEVELOPER (DEVELOPER GOTCHAS & RULES)

### 6.1 Batasan Frontend-Only & Security Guidelines (DESIGN.md)
Jika developer bekerja pada tugas peremajaan UI/UX (Redesign):
1. **DILARANG MENGUBAH BACKEND:** Dilarang memodifikasi controller, model, migration, database schema, routing, authorization policies, middleware, formula penilaian, maupun business logic status pengajuan.
2. **DILARANG MEMBUKA SERVER / PORT SEMBARANGAN:** Jangan menjalankan `php artisan serve`, Vite dev server, ngrok, atau port forwarding tanpa izin eksplisit pengguna.
3. **Pertahankan Seluruh Elemen Form:** Wajib mempertahankan atribut form HTML:
   - `@csrf` dan `@method('PUT'/'DELETE')`
   - Atribut `name` dan `id` input
   - Variabel `old('nama_field')`
   - Blok penampil `$errors` bawaan Laravel
   - Komponen modal delete konfirmasi

### 6.2 Aturan Khusus Angkatan MBKM (`config/mbkm.php`)
Sistem memiliki logika kondisional khusus berdasarkan angkatan mahasiswa:
```php
// config/mbkm.php
'angkatan_khusus_sk_kolektif' => ['2023'],
'absensi_nonaktif_angkatan' => ['2023'],
'deadline_laporan_magang_angkatan' => [
    '2023' => '2026-06-26 23:59:00',
],
```
**Dampaknya bagi kode:**
- Mahasiswa Angkatan 2023 tidak mengajukan permohonan Surat Pengantar atau SK mandiri; mereka langsung ditempatkan melalui fitur SK Kolektif Admin.
- Tombol input absensi disembunyikan/dinonaktifkan jika angkatan mahasiswa terdaftar di `absensi_nonaktif_angkatan`.
- Pengunggahan Laporan Kukerta memiliki validasi deadline otomatis berdasarkan konfigurasi tersebut.
- **Developer tidak boleh menghapus helper method di model `MahasiswaProfile`:**
  - `isAngkatanKhususSkKolektif()`
  - `isAbsensiNonaktif()`
  - `absensiAktif()`
  - `deadlineLaporanMagang()`

### 6.3 Aturan Upload & Exception Handling
- Batas maksimal upload file adalah **50 MB**.
- File upload ditangani secara terpusat di `bootstrap/app.php` untuk menangkap `PostTooLargeException`.
- Jika form mengunggah berkas lebih dari 50 MB, sistem tidak akan crash (HTTP 500/413), melainkan redirect kembali dengan flash message:
  *"Ukuran file melebihi batas maksimal 50 MB. Jika mengunggah beberapa dokumen sekaligus, kurangi ukuran file lalu coba kembali."*

### 6.4 Aturan Perhitungan Nilai (Rumus Baku 40-40-20)
- Jangan pernah mengotak-atik method `calculateFinalScore()` di `app/Models/Penilaian.php`.
- Nilai akhir harus selalu dihitung dengan proporsi:
  - **40% Kinerja Lapangan Dosen**
  - **40% Kinerja Lapangan Pembimbing Industri**
  - **20% Ujian Seminar Hasil Magang**
- Nilai huruf mutu (Grade) terikat pada batas bawah baku ($80=\text{A}$, $75=\text{B+}$, $70=\text{B}$, dst.).

### 6.5 Konvensi State Machine Kelayakan Seminar
- Validasi dokumen kelayakan seminar bersifat **multi-level approval**:
  - Dosen Pembimbing menyetujui Laporan, Jurnal, dan Produk.
  - Pembimbing Lapangan juga menyetujui Laporan, Jurnal, dan Produk.
- Jika satu saja dokumen berstatus `revisi`, seminar TIDAK BISA diajukan.
- Setiap kali mahasiswa mengunggah ulang setelah revisi (`requires_reupload_after_revision`), catatan terdahulu harus tetap tersimpan di riwayat catatan (`KelayakanSeminarCatatanHistory`) dan berkas lama diarsipkan ke `KelayakanSeminarArchive`.

---

## RINGKASAN CHECKLIST DEPLOYMENT & MAINTENANCE

1. **Dependensi Utama:**
   - PHP `>= 8.2`
   - Ekstensi PHP: `pdo_mysql`, `gd` / `imagick` (untuk DomPDF), `zip`, `xml`, `mbstring`
   - Composer v2
   - Node.js & NPM
2. **Perintah Pemeliharaan:**
   ```bash
   composer install --optimize-autoloader --no-dev
   php artisan migrate --force
   php artisan storage:link
   php artisan config:cache
   php artisan route:cache
   php artisan view:cache
   ```
3. **Penyimpanan Berkas:**
   Pastikan folder `storage/` dan `bootstrap/cache/` memiliki izin baca-tulis (*write permission*) bagi web server (`chmod -R 775 storage bootstrap/cache`).

---
*Dokumen ini disusun untuk menjadi acuan standar pengembangan, pemeliharaan, serta refaktor UI/UX Sistem Informasi MBKM Fakultas Sains dan Teknologi.*
