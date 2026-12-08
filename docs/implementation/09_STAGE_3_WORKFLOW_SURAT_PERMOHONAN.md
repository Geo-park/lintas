# LINTAS — LAPORAN IMPLEMENTASI STAGE 3
## Workflow Surat Permohonan Magang Mandiri (Mahasiswa → Kaprodi → Disetujui/Ditolak)

**Repository:** LINTAS / MBKM Fakultas (`mbkm_fakultas`)  
**Tanggal:** 28 November 2026  
**Peran:** Senior Laravel Architect, Backend Engineer, Application Security Engineer, dan QA Engineer  
**Database Runtime (Development):** PostgreSQL 18.4 (`lintas`)  
**Database Testing:** PostgreSQL 18.4 (`lintas_pgsql_testing`)  

---

## 1. Executive Summary

Stage 3 bertujuan mengimplementasikan **alur workflow Surat Permohonan Magang secara mandiri**:
$$\text{Mahasiswa} \longrightarrow \text{Kaprodi} \longrightarrow \text{Disetujui / Ditolak}$$

Berdasarkan batasan Stage 3, implementasi difokuskan murni pada siklus hidup permohonan (*application lifecycle*), validasi kepemilikan, integritas snapshot identitas, server-side ABAC berbasis Program Studi, dan proteksi konkurensi (BR-04). Fitur pencetakan PDF final, stempel QR digital, dan integrasi API ke Infor-Arsip belum diaktifkan pada tahap ini dan dipersiapkan untuk Stage 4.

**Hasil Utama:**
1. **Modul Mahasiswa Mandiri**: Mahasiswa dapat membuat permohonan langsung via model `SuratPersetujuan` (`jenis_surat = 'surat_pengantar'`, `pengajuan_id = NULL`) tanpa prasyarat tabel legacy `pengajuan_magangs`.
2. **Hardening Evaluasi Kaprodi**: Kaprodi mengevaluasi antrean spesifik Program Studi miliknya, didukung transaksi atomik dan pessimistic row-level locking (`lockForUpdate()`) guna mencegah race condition pada persetujuan/penolakan ganda.
3. **Pemberitahuan & Audit Trail**: Penolakan mewajibkan alasan (`catatan_kaprodi`), memicu [Notifikasi](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/app/Models/Notifikasi.php) status `belum` ke mahasiswa pemohon, dan dicatat pada [ActivityLog](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/app/Models/ActivityLog.php).
4. **Verifikasi Test Suite**: **79 dari 79 test PASS (276 assertions)** pada database PostgreSQL terisolasi `lintas_pgsql_testing` (termasuk 26 test cases baru untuk Stage 3 dan 53 test regresi eksisting).
5. **Integritas Lingkungan Dev**: Database development `lintas` tetap bersih dan terisolasi tanpa migrasi destruktif (`migrate:fresh`).

---

## 2. Analisis Kode Existing

Sebelum Stage 3, alur pengajuan surat terbagi dua dan terputus:
1. **Alur Mahasiswa Legacy**: Mahasiswa mengajukan surat via `Mahasiswa\PengajuanController` yang membuat record di tabel `pengajuan_magangs`. Pengajuan tersebut mensyaratkan verifikasi dan upload manual oleh Admin.
2. **Alur Kaprodi Standalone**: Rute Kaprodi telah memiliki controller awal `Kaprodi\SuratPersetujuanController`, namun membaca data instansi tujuan dari relasi legacy `$surat->pengajuan->mitra`. Jika surat berdiri mandiri (`pengajuan_id = NULL`), controller dan view mengalami *null-pointer dereference*.
3. **Enum & Schema Constraints PostgreSQL**:
   - Kolom `notifikasis.status` bertipe ENUM/CHECK `['dibaca', 'belum']` (default: `'belum'`).
   - Kolom `mitras.status_mitra` bertipe ENUM/CHECK `['terdaftar', 'tidak']` (default: `'terdaftar'`) dengan status operasional berada pada `mitras.status_mitra_detail` (`'aktif'`).
   - Kolom `mahasiswa_profiles.nim` bersifat `NOT NULL`, sedangkan `sks_lulus`, `ipk`, dan `semester` bersifat `nullable` untuk pengecekan `profileComplete()`.

---

## 3. Business Rules yang Diimplementasikan

| Kode | Nama Aturan | Realisasi Teknis |
|---|---|---|
| **BR-01** | Surat Mandiri | Mahasiswa membuat permohonan langsung ke `SuratPersetujuan` dengan `jenis_surat = 'surat_pengantar'` dan `pengajuan_id = NULL`. Label UI ditampilkan sebagai **Surat Permohonan Magang**. |
| **BR-02** | Data Mahasiswa Terverifikasi | Identitas pemohon (`nim`, `nama_lengkap`, `prodi_id`, `fakultas_id`, `semester`) diambil dari user login dan disimpan ke kolom snapshot (`fillIdentitySnapshot()`). Input `mahasiswa_id`, `prodi_id`, NIM, atau nama dari request body ditolak. |
| **BR-03** | Model Hybrid Instansi Tujuan | Mendukung instansi dari master `Mitra` (diambil langsung dari database) atau input manual. Instansi manual tidak otomatis disisipkan ke master `mitras`. |
| **BR-04** | Proteksi Duplikasi Aktif | Mahasiswa diperbolehkan mengajukan ke beberapa instansi berbeda, tetapi dilarang mengajukan dua permohonan aktif ke instansi yang sama. Dicek atomik di dalam `DB::transaction()` dengan `lockForUpdate()` secara case-insensitive (`LOWER(TRIM(nama_instansi_tujuan))`). |
| **BR-05** | Otorisasi ABAC Kaprodi | Kaprodi dibatasi hanya untuk mengakses dan memutuskan permohonan mahasiswa dari `prodi_id` yang terikat pada `prodis.kaprodi_user_id`. Akses lintas prodi diblokir dengan `403 Forbidden`. Admin dilarang menyetujui via endpoint Kaprodi. |
| **BR-06** | State Machine Ketat | Transisi status yang valid: `draft` / baru $\rightarrow$ `menunggu_kaprodi` $\rightarrow$ `disetujui_kaprodi` atau `ditolak_kaprodi`. Status yang sudah disetujui atau ditolak terkunci dan tidak dapat ditimpa ulang (*idempotent rejection*). |
| **BR-07** | Audit Trail & Notifikasi | Keputusan Kaprodi dicatat ke tabel `activity_logs` (user ID, waktu, deskripsi keputusan) dan mengirim record `notifikasis` (status `'belum'`) ke akun mahasiswa terkait. |

---

## 4. Daftar File yang Dibuat dan Diubah

### File Baru:
1. [app/Http/Controllers/Mahasiswa/SuratPermohonanController.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/app/Http/Controllers/Mahasiswa/SuratPermohonanController.php) — Controller permohonan surat mandiri mahasiswa.
2. [app/Http/Requests/Mahasiswa/StoreSuratPermohonanRequest.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/app/Http/Requests/Mahasiswa/StoreSuratPermohonanRequest.php) — FormRequest validasi input permohonan.
3. [resources/views/mahasiswa/surat-permohonan/index.blade.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/resources/views/mahasiswa/surat-permohonan/index.blade.php) — Antarmuka daftar surat pemohon.
4. [resources/views/mahasiswa/surat-permohonan/create.blade.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/resources/views/mahasiswa/surat-permohonan/create.blade.php) — Formulir pengajuan hybrid (mitra/manual).
5. [resources/views/mahasiswa/surat-permohonan/show.blade.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/resources/views/mahasiswa/surat-permohonan/show.blade.php) — Tampilan detail permohonan dan catatan penolakan.
6. [tests/Feature/Stage3WorkflowSuratPermohonanTest.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/tests/Feature/Stage3WorkflowSuratPermohonanTest.php) — Test suite komprehensif 26 test case.

### File Diubah:
1. [app/Http/Controllers/Kaprodi/SuratPersetujuanController.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/app/Http/Controllers/Kaprodi/SuratPersetujuanController.php) — Pengetatan state machine, lockForUpdate, notifikasi, dan audit log.
2. [routes/web.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/routes/web.php) — Penambahan route group `/mahasiswa/surat-permohonan`.
3. [resources/views/layouts/sidebar.blade.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/resources/views/layouts/sidebar.blade.php) — Penambahan tautan menu surat permohonan pada role mahasiswa.
4. [resources/views/kaprodi/persetujuan/index.blade.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/resources/views/kaprodi/persetujuan/index.blade.php) — Dukungan atribut mandiri `resolvedInstansiNama()`.
5. [resources/views/kaprodi/persetujuan/show.blade.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/resources/views/kaprodi/persetujuan/show.blade.php) — Dukungan pembacaan detail instansi mandiri dan perlindungan nullable.
6. [resources/views/kaprodi/persetujuan/history.blade.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/resources/views/kaprodi/persetujuan/history.blade.php) — Null-safety pada kolom `approval_ref`.

---

## 5. Route dan Authorization Matrix

| Method | URI | Route Name | Middleware | Otorisasi / Policy |
|---|---|---|---|---|
| `GET` | `/mahasiswa/surat-permohonan` | `mahasiswa.surat-permohonan.index` | `auth, role:mahasiswa` | Hanya data dengan `mahasiswa_id` pemohon login |
| `GET` | `/mahasiswa/surat-permohonan/create` | `mahasiswa.surat-permohonan.create` | `auth, role:mahasiswa` | Wajib `profileComplete()`, `prodi_id` aktif & Kaprodi terdaftar |
| `POST` | `/mahasiswa/surat-permohonan` | `mahasiswa.surat-permohonan.store` | `auth, role:mahasiswa` | FormRequest validasi, proteksi duplikasi aktif (BR-04) |
| `GET` | `/mahasiswa/surat-permohonan/{id}` | `mahasiswa.surat-permohonan.show` | `auth, role:mahasiswa` | IDOR Check: `404` jika bukan milik mahasiswa bersangkutan |
| `GET` | `/kaprodi/persetujuan` | `kaprodi.persetujuan.index` | `auth, role:kaprodi` | Saring antrean berdasarkan `prodi_id` Kaprodi login |
| `GET` | `/kaprodi/persetujuan/{id}` | `kaprodi.persetujuan.show` | `auth, role:kaprodi` | ABAC: `403` jika `surat->prodi_id !== kaprodi->prodi_id` |
| `POST` | `/kaprodi/persetujuan/{id}/approve` | `kaprodi.persetujuan.approve` | `auth, role:kaprodi` | ABAC + Concurrency Lock, status wajib `menunggu_kaprodi` |
| `POST` | `/kaprodi/persetujuan/{id}/reject` | `kaprodi.persetujuan.reject` | `auth, role:kaprodi` | ABAC + Concurrency Lock, wajib `catatan_kaprodi` (min 10 char) |
| `GET` | `/kaprodi/persetujuan/riwayat` | `kaprodi.persetujuan.history` | `auth, role:kaprodi` | Menampilkan riwayat keputusan Program Studi terkait |

---

## 6. State Machine Transisi Status

```
[ Form Pengajuan Mahasiswa ]
           │
           ▼ (store())
   [ menunggu_kaprodi ]
      │             │
      │             │ (Kaprodi Reject + wajib alasan)
      │             ▼
      │      [ ditolak_kaprodi ] ──► (Terminal: Notifikasi dikirim, mahasiswa dapat ajukan baru)
      │
      ▼ (Kaprodi Approve + lockForUpdate)
[ disetujui_kaprodi ] ──► (Terkunci: nomor surat resmi dialokasikan, siap untuk Stage 4)
```

*Status Terminal:* Record dengan status `ditolak_kaprodi` atau `disetujui_kaprodi` tidak dapat diubah statusnya kembali oleh request berikutnya.

---

## 7. Database Changes & Compatibility

* **Tidak ada migrasi DDL baru**: Fondasi tabel `surat_persetujuans` mandiri yang diselesaikan pada Stage 2B/2C (`2026_11_28_000002_make_surat_persetujuans_standalone.php`) telah menyediakan seluruh 20 kolom snapshot mandiri dan kolom relasi opsional.
* **Kompatibilitas PostgreSQL**:
  * Constraint `notifikasis_status_check` (`status IN ('dibaca', 'belum')`) terpenuhi.
  * Constraint `mitras_status_mitra_check` (`status_mitra IN ('terdaftar', 'tidak')`) terpenuhi.
  * Kasus pencarian nama instansi manual menggunakan fungsi PostgreSQL `LOWER(TRIM(nama_instansi_tujuan))`.

---

## 8. UI Implementation

* **Mahasiswa (Friendly Campus Experience)**:
  * Menggunakan warna aksen dan tata letak bootstrap standar LINTAS.
  * Menampilkan badge status informatif (*Menunggu Persetujuan*, *Disetujui*, *Ditolak*).
  * Menampilkan kotak peringatan merah berisi detail alasan penolakan dari Kaprodi beserta tombol langsung untuk *Ajukan Permohonan Baru*.
  * Fitur nomor surat resmi, unduh PDF final, dan QR code disembunyikan sampai surat resmi berstatus `terbit`.
* **Kaprodi (Professional Workspace)**:
  * Antrean menampilkan data mahasiswa, program studi, instansi tujuan, dan posisi magang.
  * Halaman evaluasi menyajikan rincian lengkap data mahasiswa dan instansi tujuan mandiri.
  * Panel persetujuan dilengkapi tombol konfirmasi modal dan formulir penolakan dengan validasi karakter minimal.

---

## 9. Security Controls

1. **Authentication & Authorization**: Seluruh endpoint dilindungi middleware `role:mahasiswa` dan `role:kaprodi`.
2. **IDOR Prevention**:
   * Mahasiswa hanya dapat melihat permohonan miliknya sendiri (`mahasiswa_id` ditentukan dari server session).
   * Kaprodi hanya dapat melihat dan mengevaluasi permohonan dari prodinya (`prodi_id` dicocokkan dengan `prodis.kaprodi_user_id`).
3. **No Client Trust**: Nilai `mahasiswa_id`, `prodi_id`, `nim`, dan `nama_lengkap` tidak dibaca dari input formulir.
4. **Race Condition & Duplikasi (BR-04)**: Penambahan permohonan dan persetujuan/penolakan menggunakan `DB::transaction()` dengan `lockForUpdate()`.
5. **CSRF Protection**: Seluruh request mutasi (`POST`) dilindungi token `@csrf`.

---

## 10 & 11. Hasil Pengujian PostgreSQL & Regresi

Pengujian dijalankan pada database PostgreSQL `lintas_pgsql_testing`:

```text
PHPUnit 11.5.55 by Sebastian Bergmann and contributors.
Runtime: PHP 8.5.6
Configuration: C:\Users\subag\Documents\mbkm\mbkm_fakultas\phpunit.xml

................................................................. 65 / 79 ( 82%)
..............                                                    79 / 79 (100%)

Time: 00:28.112, Memory: 72.00 MB

OK (79 tests, 276 assertions)
```

### Rincian Test Suite:
* `Tests\Unit\ExampleTest`: 1 test PASS
* `Tests\Feature\ExampleTest`: 1 test PASS
* `Tests\Feature\DocumentNumberServiceTest`: 5 tests PASS
* `Tests\Feature\SecurityAndIntegrationTest`: 36 tests PASS
* `Tests\Feature\Stage2BDatabaseAndDeduplicationTest`: 10 tests PASS
* `Tests\Feature\Stage3WorkflowSuratPermohonanTest`: **26 tests PASS**
  * `test_T01`: Mahasiswa melihat daftar surat permohonan miliknya.
  * `test_T02`: Mahasiswa dengan profil tidak lengkap diarahkan kembali.
  * `test_T03`: Mahasiswa pada prodi tanpa Kaprodi aktif dicegah mengajukan.
  * `test_T04`: Mahasiswa profil lengkap dapat mengakses form permohonan.
  * `test_T05`: Pengajuan surat dengan input instansi manual berhasil.
  * `test_T06`: Snapshot identitas mahasiswa terisi dari server-side.
  * `test_T07`: Notifikasi otomatis terkirim ke akun Kaprodi saat pengajuan masuk.
  * `test_T08`: ActivityLog pengajuan mahasiswa tersimpan.
  * `test_T09`: Duplikasi pengajuan aktif ke instansi yang sama ditolak (BR-04).
  * `test_T10`: Pengajuan dengan mitra terdaftar membaca data resmi dari DB.
  * `test_T11`: IDOR cross-mahasiswa diblokir (`404`).
  * `test_T12`: Pengguna belum login dialihkan ke halaman login.
  * `test_T13`: Kaprodi melihat antrean surat prodinya.
  * `test_T14`: IDOR cross-prodi Kaprodi diblokir (`403`).
  * `test_T15`: Kaprodi berhasil menyetujui permohonan status `menunggu_kaprodi`.
  * `test_T16`: Notifikasi dan ActivityLog persetujuan tersimpan untuk mahasiswa.
  * `test_T17`: Kaprodi tidak dapat menyetujui surat yang sudah disetujui.
  * `test_T18`: Kaprodi berhasil menolak permohonan dengan alasan.
  * `test_T19`: Penolakan tanpa alasan ditolak oleh validasi form request.
  * `test_T20`: Notifikasi penolakan beserta alasan terkirim ke mahasiswa.
  * `test_T21`: Kaprodi tidak dapat menolak surat yang sudah ditolak sebelumnya.
  * `test_T22`: Mahasiswa dapat melihat permohonan yang ditolak beserta alasannya.
  * `test_T23`: Role Admin dilarang menyetujui surat melalui endpoint Kaprodi.
  * `test_T24`: Kaprodi dilarang menyetujui surat dari prodi lain (`403`).
  * `test_T25`: Kaprodi dilarang menolak surat dari prodi lain (`403`).
  * `test_T26`: Mahasiswa dapat mengajukan permohonan baru setelah ditolak.

---

## 12. Remaining Risks

1. **Integrasi Penomoran Resmi & Infor-Arsip (Stage 4 Scope)**: Saat ini proses approval baru menyimpan status `disetujui_kaprodi` dan mengalokasikan nomor urut awal. Penerbitan stempel QR dan penyinkronan PDF final berada di Stage 4.
2. **Kueri Pencarian Case-Insensitive 'ILIKE' (P2 Debt)**: Seperti tercatat pada audit Stage 2C, beberapa pencarian teks di controller legacy masih menggunakan operator `LIKE` (case-sensitive di PostgreSQL). Perlu standarisasi bertahap menggunakan `ILIKE`.

---

## 13. Final Verdict

# VERDICT: PASS

Seluruh kriteria penerimaan **Stage 3** terpenuhi:
* Alur pengajuan mandiri Mahasiswa berjalan *end-to-end* tanpa ketergantungan `pengajuan_magangs`.
* Evaluasi Kaprodi terlindungi ABAC server-side dan proteksi konkurensi (`lockForUpdate`).
* State machine konsisten (`draft/menunggu_kaprodi` $\rightarrow$ `disetujui_kaprodi` / `ditolak_kaprodi`).
* 100% test suite lulus (**79 tests, 276 assertions PASS**) pada PostgreSQL `lintas_pgsql_testing`.
* Database development `lintas` tetap murni dan tidak terdampak.
