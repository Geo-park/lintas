# STAGE 1B — AUDIT DAMPAK WORKFLOW SURAT MANDIRI LINTAS (READ-ONLY)

**Target Audit:** Repository LINTAS / MBKM (`C:\Users\subag\Documents\mbkm\mbkm_fakultas`)  
**Tanggal Audit:** 27 November 2026  
**Baseline:** [01_AUDIT_FONDASI_LINTAS.md](file:///C:/Users/subag/Documents/mbkm/mbkm_fakultas/docs/audit/01_AUDIT_FONDASI_LINTAS.md)  
**Peran Auditor:** Senior Laravel Architect (Read-Only, tanpa modifikasi kode/skema/data)

---

## 1. Executive Summary

Penerapan **workflow Surat Permohonan Magang mandiri** (Mahasiswa → langsung ke Kaprodi via `SuratPersetujuan` berstatus `menunggu_kaprodi` → Infor-Arsip → PDF final untuk Mahasiswa, tanpa prasyarat `PengajuanMagang` dan tanpa kewenangan approve/reject Admin) berdampak signifikan terhadap struktur basis data, alur pengajuan SK Magang lanjutan, pengendalian status Kaprodi, serta template PDF awal.

**Temuan Kunci:**
1. **Tabel `surat_persetujuans` Belum Bisa Berdiri Sendiri:** Kolom `pengajuan_id` pada `database/migrations/2026_11_22_000002_create_surat_persetujuans_table.php:14` bersifat **NOT NULL** dengan `cascadeOnDelete()`, serta kolom `approval_ref` (`L20`) dan `idempotency_key` (`L22`) juga **NOT NULL + UNIQUE**. Selain itu, seluruh atribut tujuan magang (`mitra`/instansi tujuan, posisi, tanggal mulai/selesai) belum ada di `surat_persetujuans` dan saat ini dibaca via `$surat->pengajuan`.
2. **Dampak ke Fitur Lama (`PengajuanMagang`):** Seluruh modul kegiatan magang inti (**Dokumen, Logbook, Absensi, Bimbingan, Seminar, Penilaian, Laporan Kukerta, SK Kolektif**) bergantung pada `PengajuanMagang` berjenis `surat_keterangan` (bukan `surat_pengantar`). **Namun**, pengajuan `surat_keterangan` (SK Magang) saat ini mensyaratkan `pengajuan_awal_id` bertipe `PengajuanMagang` (`jenis_pengajuan = 'surat_pengantar'`, `status_surat_pengantar = 'valid'`) pada `Mahasiswa\PengajuanController.php:36-42,194,206-214`. Memutus `SuratPersetujuan` dari `PengajuanMagang` akan memutus alur pembuatan SK Magang mahasiswa kecuali titik hubung pada `storeSuratKeterangan` ikut disesuaikan.
3. **Kesiapan Kaprodi & Pemisahan Admin:** `Kaprodi\SuratPersetujuanController` sudah menegakkan ABAC berbasis `prodis.kaprodi_user_id`, tetapi **belum memenuhi** tiga keputusan bisnis final:
   - `reject()` (`L221-248`) belum mengirim `Notifikasi` ke mahasiswa (`Notifikasi::create`), dan `ActivityLog` (`L6`) hanya di-import tanpa pernah dipanggil.
   - `approve()` (`L136-142`) belum menolak status `ditolak_kaprodi`/`dibatalkan` dan belum memakai `lockForUpdate()`, sedangkan `reject()` tidak memblokir surat yang sudah disetujui/terbit.
   - `Admin\PengajuanController.php:61-200` masih dapat mengubah status dan mengunggah file `surat_pengantar` secara manual, serta `Admin\UserController` (`L18`) & `MasterDataController` belum menyediakan UI pengelolaan role/assignment `kaprodi`.
4. **Dampak Integrasi & P0 Stage 1:** `InforArsipService::sendLetter()` dan `InforArsipVerificationController::verifyApproval()` secara payload tidak bergantung wajib pada `$surat->pengajuan`, tetapi **`preliminary_pdf.blade.php` (`L167,172,177`) bergantung langsung pada `$surat->pengajuan`**, serta temuan P0 Stage 1 (fallback bearer webhook, SSRF `download_url`, `Http::retry` pada `503`/`429`/`404`) tetap wajib ditutup bersama.

---

## 2. Diagram Workflow Existing vs Target

### 2.1 Workflow Existing Saat Ini (Aktual di Source Code)

```mermaid
flowchart TD
    M1["Mahasiswa: Form Pengajuan (Mahasiswa/PengajuanController)"] -->|"jenis_pengajuan = surat_pengantar"| PM1["Simpan ke tabel pengajuan_magangs (pending)"]
    PM1 -->|"Notifikasi ke Admin"| ADM1["Admin: Admin/PengajuanController updateStatus()"]
    ADM1 -->|"Upload manual file ke disk public"| DOK1["Simpan ke tabel dokumens (status_surat_pengantar = valid)"]
    DOK1 -->|"Prasyarat pengajuan_awal_id"| M2["Mahasiswa: Ajukan SK Magang (surat_keterangan)"]

    SP_DEAD["Jalur Kaprodi & Infor-Arsip (SuratPersetujuan)"] -.->|"TIDAK TERSAMBUNG: hanya dibuat manual di Test"| K1["Kaprodi/SuratPersetujuanController"]
    K1 -->|"approve() -> DocumentNumberService -> PDF Awal"| IA["InforArsipService -> Infor-Arsip API"]
    IA -->|"webhookPublished -> status terbit"| SR["Mahasiswa/SuratResmiController (belum ada link di UI)"]
```

### 2.2 Workflow Target Surat Permohonan Magang Mandiri (Keputusan Bisnis Final)

```mermaid
flowchart TD
    M["Mahasiswa LINTAS"] -->|"1. Ajukan Surat Permohonan Magang langsung"| V1{"Profil prodi_id & syarat valid?"}
    V1 -->|"Ya"| SP1["Buat SuratPersetujuan (pengajuan_id = NULL, prodi_id = mahasiswa.prodi_id, status = menunggu_kaprodi)"]
    SP1 -->|"Notifikasi ke Kaprodi prodi terkait"| KQ["Antrean Kaprodi (hanya prodi_id miliknya)"]

    KQ -->|"Tolak (wajib catatan_kaprodi)"| REJ["status = ditolak_kaprodi (FINAL, tidak bisa direvisi/disetujui ulang)"]
    REJ -->|"Kirim Notifikasi + Alasan"| MN1["Mahasiswa melihat riwayat ditolak & dapat buat permohonan BARU"]

    KQ -->|"Setujui (ABAC + lockForUpdate)"| APV["DocumentNumberService (4XXX/Un.17/F.IV.J.3/PP.001/ROMAN/TAHUN)"]
    APV -->|"Generate PDF Awal (tanpa QR/TTD visual) + SHA-256"| SAVE["status = disetujui_kaprodi (approval_ref & idempotency_key terkunci)"]
    SAVE -->|"POST /api/v1/documents/issue (IA-01)"| SENT["status = dikirim_ke_arsip"]
    SENT -->|"Infor-Arsip verify-approval -> stamp QR -> webhook HMAC"| DL["LINTAS unduh PDF final via IA-03 & verifikasi SHA-256"]
    DL -->|"Valid & tersimpan di private storage"| PUB["status = terbit + Notifikasi Mahasiswa"]
    PUB -->|"Mahasiswa unduh via SuratResmiController"| END["Selesai (Admin tidak memiliki akses approve/reject surat)"]
```

---

## 3. Matriks Dependensi Tabel, Model, Controller, Route, dan View

| Lapisan | Artefak (`file:baris`) | Ketergantungan Existing | Dampak Workflow Surat Mandiri | Keputusan / Tindakan |
|---|---|---|---|---|
| **Database** | `surat_persetujuans` (`database/migrations/2026_11_22_000002_create_surat_persetujuans_table.php:14,16-17,20,22`) | `pengajuan_id` NOT NULL (`cascadeOnDelete`), `approval_ref` NOT NULL `unique`, `idempotency_key` NOT NULL `unique`, `jenis_surat` enum `['surat_pengantar','surat_keterangan','sk_magang','sk_seminar']`, tanpa kolom tujuan/mitra/tanggal mandiri. | **BLOCKING:** Insert tanpa `PengajuanMagang` dan tanpa `approval_ref`/`idempotency_key` gagal di MySQL (meski lolos di SQLite test mock `SecurityAndIntegrationTest.php:109,120`). | Migrasi `ALTER TABLE` non-destruktif: ubah `pengajuan_id`, `approval_ref`, `idempotency_key` menjadi `nullable()`, tambah kolom tujuan magang mandiri & perluas `jenis_surat` atau tetapkan pemetaan `'surat_permohonan'`/`'surat_pengantar'`. |
| **Database** | `pengajuan_magangs` (`2026_04_30_063620`, `2026_06_04_000002`, `2026_06_06_000003`) | Menyimpan `pengajuan_awal_id` (`surat_pengantar`), `status_surat_pengantar`, `jenis_pengajuan` (`surat_pengantar`/`surat_keterangan`), dan menjadi induk `logbooks`, `bimbingans`, `absensis`, `kelayakan_seminars`, `penilaians`. | Tetap dibutuhkan untuk fase pelaksanaan magang (`surat_keterangan`), **namun** prasyarat `pengajuan_awal_id` akan putus jika surat permohonan pindah ke `surat_persetujuans`. | Pertahankan tabel & kolom lama. Tambahkan opsi relasi `surat_persetujuan_id` (nullable FK) pada `pengajuan_magangs` atau izinkan pengajuan `surat_keterangan` merujuk `SuratPersetujuan` berstatus `terbit` (atau berdiri mandiri). |
| **Database** | `document_sequences` (`2026_11_27_000001_create_document_sequences_table.php:12-26`) | Independen dari `pengajuan_magangs`. | Tidak terdampak secara skema. | Dipertahankan; pastikan tetap dipanggil eksklusif di dalam transaksi persetujuan Kaprodi. |
| **Model** | `SuratPersetujuan` (`app/Models/SuratPersetujuan.php:10-61`) | Relasi `pengajuan()`, `mahasiswa()`, `prodi()`, `kaprodiUser()`. | Perlu relasi `mitra()`, `periode()`, helper akses atribut instansi/posisi/tanggal (mandiri dengan fallback `$this->pengajuan`), dan relasi balik di `MahasiswaProfile::suratPersetujuans()`. | Tambah kolom di `$fillable`, `$casts` tanggal, relasi `mitra()`/`periode()`, serta method/accessor penyatu atribut surat. |
| **Model** | `MahasiswaProfile` (`app/Models/MahasiswaProfile.php:21,44-52,119-126`) | `activePengajuanExists()` mengecek `PengajuanMagang` jenis `surat_pengantar`; `pengajuanMagangAktif()` mengecek jenis `surat_keterangan`. | `pengajuanMagangAktif()` tidak terdampak; `activePengajuanExists()` hanya relevan untuk alur `PengajuanMagang` lama. | Pertahankan `pengajuanMagangAktif()`; evaluasi pencabutan/penggantian check `activePengajuanExists()` saat `surat_pengantar` pindah ke `SuratPersetujuan`. |
| **Controller** | `Mahasiswa\PengajuanController` (`app/Http/Controllers/Mahasiswa/PengajuanController.php:36-42,63-180,182-280`) | `storeSuratPengantar()` membuat `PengajuanMagang`; `create()` & `storeSuratKeterangan()` memaksa `pengajuan_awal_id` dari `PengajuanMagang`. | Form pengajuan surat permohonan lama berbenturan dengan workflow mandiri baru, dan `storeSuratKeterangan()` akan memblokir pengajuan SK Magang jika tidak ada `PengajuanMagang` berjenis `surat_pengantar`. | Pisahkan/buat controller khusus surat mandiri mahasiswa (`Mahasiswa\SuratPermohonanController` / perluas `SuratResmiController`), serta perbarui prasyarat `storeSuratKeterangan()`. |
| **Controller** | `Mahasiswa\SuratResmiController` (`app/Http/Controllers/Mahasiswa/SuratResmiController.php:18-104`) | Hanya memiliki `download($id)` dan `preview($id)` dengan proteksi IDOR & `status === 'terbit'`. | Belum ada `index()`, `create()`, `store()`, `show()` untuk pengajuan dan pemantauan status surat mandiri. | Lengkapi fitur mahasiswa untuk melihat daftar riwayat surat (termasuk yang `ditolak_kaprodi` beserta alasannya), mengajukan baru, dan mengunduh PDF final saat `terbit`. |
| **Controller** | `Admin\PengajuanController` (`app/Http/Controllers/Admin/PengajuanController.php:61-200`) & `Admin\SuratController` (`L15-108`) | Admin masih bisa memverifikasi/menyetujui `surat_pengantar` dan mengunggah `surat_pengantar_file` ke disk `public`. | **Bertentangan dengan Keputusan #10** ("Admin tidak memiliki kewenangan menyetujui atau menolak permohonan surat"). | Nonaktifkan/hentikan otoritas Admin menyetujui, menolak, atau menerbitkan `surat_pengantar` baru; pertahankan wewenang Admin untuk administrasi penempatan/SK Magang (`surat_keterangan`), seminar, dan SK kolektif. |
| **Controller** | `Kaprodi\SuratPersetujuanController` (`app/Http/Controllers/Kaprodi/SuratPersetujuanController.php:42-275`) | Antrean `['draft','menunggu_kaprodi']`; `approve()` tanpa lock & tanpa blokir `ditolak_kaprodi`; `reject()` tanpa blokir status terbit & tanpa `Notifikasi`; `ActivityLog` tidak dipakai. | Perlu pengetatan state machine (`status === 'menunggu_kaprodi'` saja), `lockForUpdate()`, notifikasi mahasiswa pada approve/reject, dan pencatatan `ActivityLog`. | Sesuaikan `index()`, `approve()`, `reject()`, dan hilangkan override manual `nomor_surat` bila disepakati. |
| **Service & API** | `InforArsipService` (`app/Services/InforArsipService.php:146-295`), `InforArsipVerificationController` (`app/Http/Controllers/API/InforArsipVerificationController.php:19-407`) | Menggunakan `$surat->mahasiswa`, `$surat->prodi`, `$surat->kaprodi_nama` (tidak wajib `$surat->pengajuan`). Namun masih memiliki bug P0 Stage 1 (`retry()`, SSRF `download_url`, fallback bearer webhook, timestamp opsional). | Secara relasi siap mendukung `pengajuan_id = NULL`, namun wajib menutup celah P0 Stage 1 dan menambahkan notifikasi mahasiswa saat webhook `document-published` / `document-failed`. | Tambah `Notifikasi::create` di `webhookPublished` & `webhookFailed`, serta terapkan perbaikan P0 dari Stage 1. |
| **Route** | `routes/web.php:203,293-307` | `mahasiswa.surat.info` hanya placeholder `needsActivePengajuan`; `kaprodi.*` lengkap; `mahasiswa.surat-resmi.{download,preview}` belum ada UI index/create/store. | Perlu grup route surat permohonan mahasiswa (index, create, store, show, download, preview). | Tambahkan route mahasiswa untuk surat permohonan mandiri tanpa merusak route `surat-resmi.download/preview`. |
| **View** | `resources/views/layouts/sidebar.blade.php:63-79`, `resources/views/surat/preliminary_pdf.blade.php:167-177`, `resources/views/kaprodi/*` | Sidebar mahasiswa belum menautkan menu surat mandiri; `preliminary_pdf.blade.php` & 3 view Kaprodi membaca detail instansi/posisi/tanggal dari `$surat->pengajuan`. | Jika `pengajuan_id = NULL`, seluruh view dan PDF akan menampilkan `-` untuk instansi, posisi, dan periode kegiatan! | Perbarui `preliminary_pdf.blade.php` dan view Kaprodi agar membaca atribut instansi/posisi/periode langsung dari `SuratPersetujuan` (dengan fallback `pengajuan`). Perbarui label badge `dikirim_ke_arsip`. |

---

## 4. Perubahan yang Diperlukan (Dengan Bukti `file:baris`)

### 4.1 Lapisan Basis Data & Model
1. **`database/migrations/2026_11_22_000002_create_surat_persetujuans_table.php:14,17,20,22` → Migrasi Baru Non-Destruktif:**
   - Buat migrasi baru (mis. `2026_11_28_000001_make_surat_persetujuans_standalone.php`) untuk:
     - Mengubah `pengajuan_id` menjadi `nullable()` (dengan `dropForeign(['pengajuan_id'])` lalu re-attach `nullOnDelete()` agar surat resmi tidak ikut terhapus oleh `cascadeOnDelete()` bila draf `pengajuan_magangs` dihapus).
     - Mengubah `approval_ref` dan `idempotency_key` menjadi `nullable()` sementara status masih `menunggu_kaprodi` / `ditolak_kaprodi` (karena keputusan & key transaksi baru dibentuk saat Kaprodi menyetujui, sekaligus menghilangkan ketidaksesuaian dengan `tests/Feature/SecurityAndIntegrationTest.php:120`).
     - Menambahkan kolom data pengajuan surat mandiri pada `surat_persetujuans`: `periode_id` (`nullable`, FK `periodes`), `mitra_id` (`nullable`, FK `mitras`), `nama_instansi_tujuan` (`nullable`), `alamat_instansi_tujuan` (`nullable`), `kota_instansi_tujuan` (`nullable`), `posisi_magang` (`nullable`), `tanggal_mulai` (`date nullable`), `tanggal_selesai` (`date nullable`), `deskripsi_kegiatan` (`text nullable`).
     - Menetapkan nilai enum `jenis_surat`: mempertahankan `'surat_pengantar'` untuk kompatibilitas data lama dan menambah `'surat_permohonan'` (atau menyepakati penggunaan `'surat_permohonan'` dengan driver guard `if (DB::getDriverName() === 'mysql')`).
2. **`database/migrations/..._pengajuan_magangs` (Opsional/Jembatan SK Magang):**
   - Menambahkan kolom nullable `surat_persetujuan_id` (FK ke `surat_persetujuans`, `nullOnDelete`) pada `pengajuan_magangs` agar pengajuan SK Magang (`jenis_pengajuan = 'surat_keterangan'`) dapat menaut ke Surat Permohonan Magang resmi yang telah `terbit`.
3. **`app/Models/SuratPersetujuan.php:10-46` & `app/Models/MahasiswaProfile.php:21`:**
   - Tambahkan kolom baru ke `$fillable` dan `$casts` (`tanggal_mulai` => `'date'`, `tanggal_selesai` => `'date'`).
   - Tambahkan relasi `mitra()`, `periode()`, dan helper baca aman (mis. `resolvedInstansiNama()`, `resolvedPosisiMagang()`, `resolvedTanggalMulai()`, `resolvedTanggalSelesai()`) dengan fallback ke `$this->pengajuan`.
   - Tambahkan relasi `suratPersetujuans()` pada `MahasiswaProfile`.

### 4.2 Lapisan Workflow Mahasiswa
1. **Controller & Route Surat Permohonan Mandiri (`routes/web.php:203,303-307`):**
   - Ganti route placeholder `mahasiswa.surat.info` (`routes/web.php:203`) atau tambahkan grup rute di `middleware(['auth', 'role:mahasiswa'])`:
     - `GET /mahasiswa/surat-permohonan` (daftar permohonan surat milik mahasiswa, status sederhana, alasan penolakan, tombol unduh jika `terbit`, tombol ajukan baru).
     - `GET /mahasiswa/surat-permohonan/create` (form pengajuan langsung — hanya untuk **Surat Permohonan Magang**).
     - `POST /mahasiswa/surat-permohonan` (validasi profil mahasiswa lengkap & `prodi_id` terisi, `prodi` memiliki Kaprodi aktif atau validasi yang disepakati, buat `SuratPersetujuan` dengan `status = 'menunggu_kaprodi'`, `prodi_id = $mahasiswa->prodi_id`, `source_document_id` unik stabil, serta kirim `Notifikasi` ke Kaprodi prodi tersebut).
     - `GET /mahasiswa/surat-permohonan/{id}` (detail readonly; **tidak menyediakan rute `edit`/`update` untuk permohonan yang ditolak**, sesuai Keputusan #7).
2. **Penyesuaian Ketergantungan `PengajuanMagang` (`app/Http/Controllers/Mahasiswa/PengajuanController.php:36-42,182-214` & `resources/views/mahasiswa/pengajuan/create.blade.php:21-82`):**
   - `Mahasiswa\PengajuanController::create()` (`L36-42`) dan `storeSuratKeterangan()` (`L194,206-214`) harus diperbarui agar SK Magang (`surat_keterangan`) **tidak lagi wajib mencari `PengajuanMagang` berjenis `surat_pengantar`**, melainkan dapat memilih dari `SuratPersetujuan` milik mahasiswa yang berstatus `'terbit'` (atau fallback data legacy `PengajuanMagang` `surat_pengantar` yang sudah terbit sebelumnya).
   - Hilangkan kartu/rute pembuatan `PengajuanMagang` berjenis `surat_pengantar` dari `create.blade.php:21-32` dan `storeSuratPengantar()` (`PengajuanController.php:63-180`) agar tidak ada jalur ganda pengajuan surat permohonan (kecuali dipertahankan sementara sebagai read-only history di `pengajuan/index.blade.php`).
   - Pastikan **tidak mengubah** fitur `surat_keterangan`, `LogbookController`, `AbsensiController`, `BimbinganController`, `SeminarController`, `PenilaianController`, `LaporanKukertaController`, maupun `SkKolektifController`.
3. **Sidebar & Dokumen Mahasiswa (`resources/views/layouts/sidebar.blade.php:63-79` & `resources/views/mahasiswa/dokumen/index.blade.php`):**
   - Tambahkan menu `"Surat Permohonan Magang"` yang langsung dapat diakses mahasiswa di sidebar meskipun `$pengajuanAktif` (SK Magang) belum ada!
   - Opsional: tampilkan kartu/tabel Surat Permohonan Magang resmi yang berstatus `terbit` (dengan tombol menuju `mahasiswa.surat-resmi.preview` dan `mahasiswa.surat-resmi.download`) pada halaman Surat & Dokumen Mahasiswa.

### 4.3 Lapisan Workflow Kaprodi & Pembatasan Admin
1. **State Machine Ketat di `app/Http/Controllers/Kaprodi/SuratPersetujuanController.php`:**
   - **`index()` (`L76`):** Saring antrean ke `where('status', 'menunggu_kaprodi')` (atau putuskan apakah `draft` legacy masih dipertahankan).
   - **`approve()` (`L119-216`):**
     - Gunakan `DB::transaction()` + `SuratPersetujuan::with(['mahasiswa.user', 'prodi', 'pengajuan.mitra', 'mitra'])->whereKey($id)->lockForUpdate()->firstOrFail()`.
     - Tolak seluruh status selain `'menunggu_kaprodi'` (`if ($surat->status !== 'menunggu_kaprodi') { ... }`), sehingga permohonan `ditolak_kaprodi`, `dibatalkan`, `disetujui_kaprodi`, `dikirim_ke_arsip`, `terbit`, atau `gagal_terbit` **tidak pernah bisa disetujui ulang**.
     - Hapus override input `$request->input('nomor_surat')` (`L160-161`) dan hapus silent fallback `'B/YYYY/...'` (`L167-169`) agar penomoran 100% mematuhi `DocumentNumberService` dan berhenti jika kuota 999 habis.
     - Catat keputusan ke `ActivityLog::create(...)` selain `Log::info`.
     - Kirim `Notifikasi::create(...)` ke mahasiswa bila perlu atau saat status `terbit` di webhook.
   - **`reject()` (`L221-248`):**
     - Bungkus dengan `lockForUpdate()` dan wajibkan `$surat->status === 'menunggu_kaprodi'` sebelum menolak (mencegah penolakan atas surat yang sudah disetujui/terbit atau sudah ditolak).
     - Pertahankan validasi wajib alasan (`catatan_kaprodi => 'required|string|min:5|max:1000'`).
     - **Wajib tambahkan `Notifikasi::create(...)` ke `$surat->mahasiswa?->user_id`** berisi alasan penolakan (`catatan_kaprodi`) dan `target_url` ke halaman surat mahasiswa.
     - Catat keputusan penolakan ke `ActivityLog::create(...)`.
2. **Penegakan Larangan Kewenangan Admin (`Keputusan #10`):**
   - Pastikan tidak ada rute admin untuk `SuratPersetujuan` (`approve`/`reject`).
   - Pada `Admin\PengajuanController.php:61-200` dan `resources/views/admin/pengajuan/show.blade.php:184-228`, bekukan aksi admin mengubah status/mengunggah surat pengantar pada `PengajuanMagang` baru (tetap pertahankan tampilan read-only untuk data historis lama agar data existing tidak rusak).
   - Tambahkan dukungan pembuatan role `kaprodi` dan assignment `prodis.kaprodi_user_id`, `kaprodi_nama`, `kaprodi_nip` pada `Admin\UserController` (`L18`) / `Admin\MasterDataController` (`L54-81`) agar Admin hanya mengelola master data akun & jabatan Kaprodi, **bukan** menyetujui/menolak surat.

### 4.4 Lapisan Template PDF Awal, Integrasi Infor-Arsip, & Keamanan P0
1. **`resources/views/surat/preliminary_pdf.blade.php:131-133,140-141,167,172,177`:**
   - Ganti pembacaan `$surat->pengajuan?->...` menjadi helper atribut mandiri (`nama_instansi_tujuan` / `$surat->mitra?->nama_instansi`, `posisi_magang`, `tanggal_mulai`–`tanggal_selesai`) dengan fallback ke `$surat->pengajuan`.
   - Perbaiki judul (`L5,140`) agar mendukung jenis `'surat_permohonan'`/`'surat_pengantar'` dan sinkronkan kop alamat resmi (`L131-133`, saat ini tertulis alamat Pekanbaru).
2. **`app/Services/InforArsipService.php` & `app/Http/Controllers/API/InforArsipVerificationController.php`:**
   - Perbaiki temuan P0 Stage 1 (`SEC-01`, `SEC-02`, `retry(..., throw: false)` untuk `503`/`429`/`404`, timestamp wajib webhook, hapus fallback bearer di webhook, hapus `download_url` arbitrer agar hanya memakai IA-03, serta tambahkan `Notifikasi::create` ke mahasiswa saat `webhookPublished()` dan `webhookFailed()` selesai memproses).
   - Tambahkan pemetaan eksplisit `jenis_surat` (`surat_permohonan`/`surat_pengantar` → `'surat_magang'`) pada `InforArsipService::sendLetter():151` dan tolak jenis surat lain yang di luar scope Infor-Arsip.
   - Implementasikan mekanisme rekonsiliasi IA-02 (`checkStatus()`) untuk status `timeout`/`processing`.

---

## 5. Risiko Migrasi dan Kompatibilitas

| Risiko | Tingkat | Penjelasan Dampak | Strategi Mitigasi |
|---|---|---|---|
| **Putusnya Alur Pengajuan SK Magang (`surat_keterangan`)** | **KRITIS** | `Mahasiswa\PengajuanController::create()` (`L36-42`) dan `storeSuratKeterangan()` (`L194,206-214`) mensyaratkan `pengajuan_awal_id` bertipe `PengajuanMagang` (`surat_pengantar`). Jika mahasiswa mengajukan surat mandiri tanpa `PengajuanMagang`, mahasiswa tidak akan bisa mengajukan SK Magang setelah diterima instansi. | Perbarui `create()` dan `storeSuratKeterangan()` agar dapat memilih `SuratPersetujuan` berstatus `'terbit'` (via kolom opsional `surat_persetujuan_id` di `pengajuan_magangs`) sekaligus tetap mendukung `pengajuan_awal_id` lama dari data historis. |
| **Kegagalan `INSERT` MySQL karena Kolom `NOT NULL` Eksisting** | **TINGGI** | Migrasi `2026_11_22_000002` menetapkan `pengajuan_id`, `approval_ref`, dan `idempotency_key` sebagai `NOT NULL`. Pengajuan langsung oleh mahasiswa tidak memiliki `pengajuan_id` dan belum disetujui Kaprodi (`approval_ref`/`idempotency_key`). | Jalankan migrasi non-destruktif untuk mengubah ketiga kolom tersebut menjadi `nullable()`, dan isi `source_document_id` unik saat pengajuan dibuat. |
| **Mahasiswa Belum Terhubung ke `prodi_id` atau Prodi Tanpa Kaprodi** | **TINGGI** | ABAC `Kaprodi\SuratPersetujuanController::resolveKaprodiProdi()` (`L29-37`) memaksa `prodis.kaprodi_user_id` cocok dengan Kaprodi login. Jika `mahasiswa_profiles.prodi_id` kosong atau `prodis.kaprodi_user_id` NULL, surat mahasiswa tidak akan muncul di antrean Kaprodi mana pun. | Validasi ketat saat mahasiswa membuka/mengirim form surat mandiri (`prodi_id` wajib ada dan Prodi terkait memiliki `kaprodi_user_id`), serta lengkapi UI Admin untuk assignment Kaprodi di Master Data Prodi. |
| **Konflik dengan Pengaturan `angkatan_khusus_sk_kolektif`** | **SEDANG** | `config/mbkm.php:13` dan `Mahasiswa\PengajuanController.php:66` memblokir `surat_pengantar` untuk angkatan tertentu jika env `MBKM_ANGKATAN_KHUSUS_SK_KOLEKTIF` terisi (default `'2023'`). | Pastikan perilaku aturan angkatan khusus terhadap surat permohonan mandiri diputuskan secara eksplisit pada form/controller baru dan konsisten dengan `MBKM_ANGKATAN_KHUSUS_SK_KOLEKTIF`. |
| **Perbedaan Perilaku SQLite (Test) vs MySQL (Produksi)** | **SEDANG** | Migrasi `2026_06_01_000001_update_dokumens_enum.php:9` menggunakan raw SQL `ALTER TABLE ... MODIFY` khusus MySQL, sehingga seluruh test memakai skema tiruan SQLite di `setUp()`. Skema tiruan test bisa berbeda dari skema MySQL nyata (terbukti pada kolom `idempotency_key` dan `pengajuan_id`). | Seluruh migrasi baru wajib dibungkus guard `if (DB::getDriverName() === 'mysql')` untuk raw statement, dan uji integrasi harus diverifikasi ulang pada database MySQL testing terisolasi. |
| **Kompatibilitas Modul Existing (Logbook, Absensi, Bimbingan, Seminar, Penilaian)** | **RENDAH** (Jika sesuai rancangan) | Modul-modul tersebut membaca `$pengajuanAktif` (`PengajuanMagang` jenis `surat_keterangan` status `berjalan`/`selesai`, lihat `sidebar.blade.php:53-58` dan `MahasiswaProfile.php:119-126`). Modul-modul ini **tidak** bergantung pada `surat_pengantar` selama alur `surat_keterangan` tetap berjalan normal. | Pertahankan seluruh controller, route, model, dan tabel `pengajuan_magangs` (untuk `surat_keterangan`), `dokumens`, `logbooks`, `absensi_magangs`, `bimbingans`, `bimbingan_formals`, `kelayakan_seminars`, `penilaians`, `laporan_kukertas`. |
| **Rollback Plan** | — | Penambahan kolom baru yang nullable dan migrasi `nullable()` pada `pengajuan_id` tidak menghapus data historis. Jika terjadi masalah, kode rute/UI baru dapat dinonaktifkan melalui feature flag/route switch tanpa menghapus tabel `surat_persetujuans`, dan rollback migrasi hanya menyentuh kolom tambahan terbaru (dengan catatan `down()` wajib memeriksa tidak ada baris `pengajuan_id IS NULL` sebelum mengembalikan constraint NOT NULL). | Sediakan guard pengecekan data di method `down()` atau pertahankan `nullable()` saat rollback untuk menjaga zero data loss. |

---

## 6. Rencana Implementasi Bertahap (Tahap Lanjutan Pasca-Audit)

1. **Fase A — Penutupan Security P0 & Perbaikan Skema Non-Destruktif (Pondasi Aman)**
   - Buat migrasi non-destruktif untuk membuat `pengajuan_id`, `approval_ref`, dan `idempotency_key` nullable pada `surat_persetujuans`, menambahkan atribut tujuan magang mandiri, serta kolom `surat_persetujuan_id` nullable pada `pengajuan_magangs`.
   - Perbarui model `SuratPersetujuan`, `MahasiswaProfile`, dan `PengajuanMagang`.
   - Tutup seluruh celah **P0 Stage 1**: hapus fallback bearer pada webhook, wajibkan timestamp webhook, hapus `download_url` arbitrer (SSRF), perbaiki `Http::retry(..., throw: false)` + penanganan `503`/`429`, perketat `approve()`/`reject()` hanya untuk status `menunggu_kaprodi` dengan `lockForUpdate()`, dan hapus fallback nomor `'B/YYYY/...'`.
2. **Fase B — Implementasi Workflow Mahasiswa & Admin UI Master Kaprodi**
   - Bangun `Mahasiswa\SuratPermohonanController` (index, create, store, show), views, route, dan tautan menu sidebar `"Surat Permohonan Magang"`.
   - Integrasikan `Notifikasi` ke Kaprodi prodi terkait saat pengajuan dibuat, dan ke Mahasiswa saat disetujui/ditolak/terbit/gagal.
   - Tambahkan dukungan role `kaprodi` di `Admin\UserController` serta form assignment `kaprodi_user_id`/`kaprodi_nama`/`kaprodi_nip` di Master Data Prodi (`Admin\MasterDataController`), sekaligus nonaktifkan wewenang Admin menyetujui/menolak surat permohonan.
   - Sesuaikan `Mahasiswa\PengajuanController::storeSuratKeterangan()` agar dapat menggunakan `SuratPersetujuan` berstatus `terbit` sebagai rujukan pengajuan SK Magang.
3. **Fase C — Pembaruan Template PDF, View Kaprodi, & Rekonsiliasi IA-02**
   - Perbarui `resources/views/surat/preliminary_pdf.blade.php` (atribut mandiri + kop resmi final) dan perbaiki badge UI Kaprodi (`dikirim_ke_arsip`).
   - Tambahkan scheduler/command dan mekanisme rekonsiliasi `InforArsipService::checkStatus()` untuk status `timeout`/`processing`.
4. **Fase D — Pengujian Menyeluruh (Unit, Feature, MySQL Parity, Kontrak, & Regresi)**
   - Jalankan test suite khusus workflow mandiri, test ABAC/keamanan P0, test sinkronisasi skema MySQL lokal terisolasi, test mocking kontrak E2E ke Infor-Arsip, serta uji regresi seluruh modul existing (Pengajuan SK Magang, Logbook, Absensi, Bimbingan, Seminar, Kelayakan, Penilaian, SK Kolektif).

---

## 7. Acceptance Criteria

Implementasi Stage 2 baru dapat diterima apabila seluruh kriteria berikut terbukti lulus melalui pemeriksaan kode dan pengujian otomatis:
- [ ] Mahasiswa dapat mengajukan **Surat Permohonan Magang** langsung tanpa harus membuat `PengajuanMagang` terlebih dahulu (`surat_persetujuans.pengajuan_id = NULL`), dan status awal tercatat sebagai `menunggu_kaprodi` dengan `prodi_id` sesuai profil mahasiswa.
- [ ] Permohonan masuk **hanya** ke antrean Kaprodi Program Studi yang sesuai; Kaprodi prodi lain, Admin, dan Superadmin mendapat `403 Forbidden` atau tidak memiliki rute untuk menyetujui/menolak surat.
- [ ] Penolakan Kaprodi **wajib** menyertakan alasan (`catatan_kaprodi`), memicu record `Notifikasi` ke mahasiswa pemilik surat, dan mengunci status `ditolak_kaprodi` sehingga **tidak dapat direvisi maupun disetujui ulang**.
- [ ] Mahasiswa dapat melihat riwayat permohonan ditolak beserta alasannya dan membuat permohonan surat baru yang independen tanpa menimpa/menghapus riwayat lama.
- [ ] Persetujuan Kaprodi berjalan atomik (`lockForUpdate()`), mengalokasikan nomor resmi `4XXX/Un.17/F.IV.J.3/PP.001/{ROMAN_MONTH}/{YEAR}` via `DocumentNumberService`, menghentikan proses jika kuota 999 tercapai, menghasilkan PDF awal tanpa QR/TTD visual beserta hash SHA-256, dan mengirim ke Infor-Arsip (`IA-01`).
- [ ] Seluruh celah P0 Stage 1 tertutup: webhook hanya lolos melalui HMAC + timestamp wajib, tidak ada fetch URL arbitrer, `503`/`429` tidak langsung mematikan approval, dan `IA-02` dapat merekonsiliasi `timeout`.
- [ ] Mahasiswa **hanya** dapat mengunduh PDF final melalui `Mahasiswa\SuratResmiController` setelah berkas final diverifikasi SHA-256 dan berstatus `terbit` (IDOR & pra-terbit ditolak `403`).
- [ ] Alur pengajuan SK Magang (`surat_keterangan`), Logbook, Absensi, Bimbingan, Seminar, Penilaian, Laporan Kukerta, dan SK Kolektif tetap berfungsi tanpa regresi.

---

## 8. Pertanyaan Bisnis atau Teknis yang Belum Dapat Diputuskan (NOT VERIFIED / Open Decisions)

1. **Syarat Kelayakan Akademik Surat Permohonan Mandiri:** Apakah syarat kelayakan pada `Mahasiswa\PengajuanController::checkEligibility()` (`L497-531`: profil lengkap, minimal semester 5 / cuti semester 7, minimal 90 SKS, periode aktif) **tetap diberlakukan** saat mahasiswa mengajukan Surat Permohonan Magang mandiri, atau syarat `profileComplete()` + `prodi_id` saja yang wajib?
2. **Aturan Pemilihan Mitra & Periode pada Surat Mandiri:** Saat mahasiswa mengajukan Surat Permohonan Magang langsung ke Kaprodi, apakah mahasiswa memilih dari master `mitras` (atau input manual instansi tujuan baru bila belum terdaftar di master `mitras`, serta apakah pilihan Mitra Baru otomatis membuat baris di tabel `mitras` dengan status `menunggu_verifikasi` seperti `PengajuanController.php:111-126`)?
3. **Keterkaitan ke Pengajuan SK Magang (`surat_keterangan`):** Setelah mahasiswa menerima balasan diterima dari instansi menggunakan Surat Permohonan Magang ber-QR dari `SuratPersetujuan`, apakah pada form Pengajuan SK Magang (`surat_keterangan`) mahasiswa **wajib memilih `SuratPersetujuan` yang berstatus `terbit`**, atau pengajuan SK Magang (`surat_keterangan`) dibuka langsung dengan syarat mengunggah bukti diterima instansi + proposal tanpa mengunci pada `SuratPersetujuan`?
4. **Identitas Kop Surat & Koordinat Stempel QR:** Pada `resources/views/surat/preliminary_pdf.blade.php:131-133` masih tertulis alamat Pekanbaru sedangkan `InforArsipService.php:156` mengirim `UIN Sultan Maulana Hasanuddin Banten`. Konten resmi kop surat (instansi, fakultas, alamat, logo) serta koordinat pasti kotak QR (untuk sinkronisasi FPDI Infor-Arsip) perlu ditetapkan oleh pemilik proyek. (**NOT VERIFIED** di source code saat ini karena kedua teks bertentangan).
5. **Penggunaan Input Manual Nomor Surat & Jenis Surat:** Apakah input opsional `nomor_surat` oleh Kaprodi di `kaprodi/persetujuan/show.blade.php:129` harus dihapus total agar penomoran murni dikendalikan `DocumentNumberService`? Serta apakah nilai enum `jenis_surat` pada `surat_persetujuans` cukup memakai `'surat_pengantar'` atau perlu ditambah nilai `'surat_permohonan'`?
6. **Batasan Pengajuan Ganda Aktif:** Apakah seorang mahasiswa diperbolehkan memiliki lebih dari satu pengajuan `SuratPersetujuan` berstatus `menunggu_kaprodi` secara bersamaan (misal mendaftar ke beberapa instansi sekaligus), atau dibatasi jumlah pengajuan pending pada instansi yang sama?
7. **Ketersediaan Kaprodi Terdaftar per Prodi di Produksi:** Status kelengkapan pemetaan `prodis.kaprodi_user_id` di database produksi saat ini berstatus **NOT VERIFIED** (audit bersifat read-only pada lingkungan lokal tanpa menyentuh server/data produksi).
