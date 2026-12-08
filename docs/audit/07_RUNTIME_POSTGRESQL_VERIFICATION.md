# LINTAS — Verifikasi Runtime PostgreSQL Sebelum Stage 3

**Tanggal Verifikasi:** 27 November 2026  
**Repository:** LINTAS / MBKM Fakultas (`c:\Users\subag\Documents\mbkm\mbkm_fakultas`)  
**Sifat Pemeriksaan:** Read-only (tidak mengubah `.env`, tidak menjalankan migrasi, tidak menyalin data, dan tidak menghapus database).

---

## 1. Keputusan Verifikasi

**STATUS: `NEEDS DATA MIGRATION` (disertai `NEEDS CONFIGURATION`)**

- Runtime aplikasi (`php artisan serve`, queue worker, dan Artisan) **masih menggunakan MySQL `8.4.3` (`mbkm_fakultas`)**, bukan PostgreSQL.
- **Database PostgreSQL development LINTAS (mis. `lintas`) belum dibuat**; satu-satunya database LINTAS di PostgreSQL saat ini hanyalah `lintas_pgsql_testing` yang dipakai khusus untuk PHPUnit (`RefreshDatabase`).
- **Data aktif development** (termasuk 1 akun mahasiswa uji manual + 1 riwayat pengajuan magang uji, di samping data seed master) **saat ini masih berada di MySQL `mbkm_fakultas`**.

---

## 2. Database yang Benar-Benar Dipakai Runtime

Pengujian langsung dengan mem-bootstrap Laravel Console Kernel (`php artisan` / `queue:work` / `php artisan serve` pada environment default `local`) menunjukkan:

| Komponen Runtime | Koneksi Aktif Sebenarnya | Sumber Konfigurasi | Catatan |
|---|---|---|---|
| **Web (`php artisan serve`)** | `mysql` → `mbkm_fakultas` (`127.0.0.1:3306`, MySQL `8.4.3`) | `.env:18-21` | `APP_ENV=local`, `configurationIsCached=NO` |
| **Queue Worker (`php artisan queue:work`)** | `database` → `mysql` (`mbkm_fakultas`) | `.env:31`, [config/queue.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/config/queue.php#L16-L127) | `queue.batching.database=mysql`, `queue.failed.database=mysql` |
| **Cache & Session** | `database` → `mysql` (`mbkm_fakultas`) | `.env:24,32` | Mengikuti `DB_CONNECTION=mysql` |
| **Artisan CLI (`php artisan ...`)** | `mysql` → `mbkm_fakultas` (`65` migrasi `Ran`, `3` migrasi Stage 2B `Pending`) | `.env:18-21` | Hanya `--env=testing` / PHPUnit yang memakai `.env.testing` & [phpunit.xml](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/phpunit.xml#L27-L31) (`lintas_pgsql_testing`) |

### Pemeriksaan `.env`, Environment Variables, & Config Cache
- **`.env` (baris non-rahasia):** `APP_ENV=local` (`L2`), `DB_CONNECTION=mysql` (`L18`), `DB_HOST=127.0.0.1` (`L19`), `DB_PORT=3306` (`L20`), `DB_DATABASE=mbkm_fakultas` (`L21`), `SESSION_DRIVER=database` (`L24`), `QUEUE_CONNECTION=database` (`L31`), `CACHE_STORE=database` (`L32`).
- **Process / OS Environment Variables:** `APP_ENV`, `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_URL`, `QUEUE_CONNECTION`, `CACHE_STORE`, `SESSION_DRIVER` seluruhnya `<unset>`, sehingga `.env` tidak di-override oleh environment shell/OS.
- **Laravel Configuration Cache:** `configurationIsCached=NO` (`bootstrap/cache/config.php` tidak ada; di `bootstrap/cache/` hanya terdapat `packages.php`, `services.php`, dan file `.tmp` lama).

---

## 3. Status Database PostgreSQL vs MySQL `mbkm_fakultas`

### A. Instance PostgreSQL `18.4` (`127.0.0.1:5432`)
Daftar database yang ditemukan:
1. `infor_arsip_dev` (16 tabel — milik service Infor-Arsip)
2. `infor_arsip_testing` (16 tabel — milik testing Infor-Arsip)
3. `lab_data_sains` (13 tabel — proyek lain)
4. `lintas_pgsql_testing` (40 tabel — database **testing PHPUnit terisolasi** LINTAS; berisi `migrations=68`, `angkatans=7`, `kelas=6` dari migrasi, tanpa data pengguna/aplikasi)
5. `postgres` (database sistem)

**Temuan:** Belum ada database PostgreSQL **development** untuk LINTAS (mis. `lintas` seperti pada [.env.example](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/.env.example#L24-L30)).

### B. Perbandingan Isi Data: MySQL `mbkm_fakultas` vs PostgreSQL Development

| Kategori / Tabel | MySQL `mbkm_fakultas` | PostgreSQL Dev (`lintas`) | Keterangan Sumber Data |
|---|---|---|---|
| **Status Database & Migrasi** | **Ada** (`39` tabel; `65` migrasi `Ran`, `3` migrasi Stage 2B `Pending`) | **Belum dibuat** *(hanya ada `lintas_pgsql_testing`)* | MySQL belum menjalankan 3 migrasi Stage 2B (`2026_11_28_000001`–`000003`) |
| `users` | `6` baris (`Super Admin`, `Admin MBKM`, `Ahmad Fauzi`, `Dr. Budi Santoso`, `Rina Pratiwi`, `Mahasiswa Uji Reguler`) | `0` (DB belum ada) | `5` akun dari [UserSeeder.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/database/seeders/UserSeeder.php), **`1` akun uji manual** (`user#6: Mahasiswa Uji Reguler`, NIM `2024999901`) |
| `fakultas`, `prodis`, `periodes`, `mitras`, `dosens`, `pembimbing_lapangans` | `1`, `1` (`kaprodi_user_id=NULL`), `1`, `2`, `1`, `1` | `0` (DB belum ada) | Data seed standar dari [UserSeeder.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/database/seeders/UserSeeder.php) (`2026-11-13`) |
| `mahasiswa_profiles` | `2` baris | `0` (DB belum ada) | `1` dari seeder (`Ahmad Fauzi`), **`1` profil uji manual** (`Mahasiswa Uji Reguler`) |
| `angkatans`, `kelas` | `7`, `6` | `0` (ada di `lintas_pgsql_testing`: `7`, `6`) | Dihasilkan otomatis oleh migrasi `2026_06_10_000001_phase1_master_data_foundation` |
| `pengajuan_magangs`, `status_histories`, `notifikasis` | `1` (status `dibatalkan`), `1`, `4` | `0` (DB belum ada) | **Riwayat uji UI manual** oleh `user#6` (`2026-11-16` / `2026-11-24`) |
| `surat_persetujuans`, `document_sequences`, `dokumens`, `bimbingans`, `bimbingan_formals`, `logbooks`, `absensi_magangs`, `penilaians`, `kelayakan_seminars`, `laporan_kukertas`, `jobs` | Seluruhnya `0` baris | `0` (DB belum ada) | Belum ada data arsip surat resmi, nomor surat, dokumen, atau bimbingan/nilai |
| `sessions`, `cache` | `2`, `4` | `0` | Data runtime ephemeral |

---

## 4. Evaluasi Data yang Perlu Dipertahankan Sebelum Cutover

1. **Tidak ada data arsip surat atau transaksi produksi yang terancam** (`surat_persetujuans = 0`, `document_sequences = 0`, `dokumens = 0`, `penilaians = 0`).
2. **Data yang perlu diputuskan sebelum pindah ke PostgreSQL:**
   - **Wajib tersedia di PostgreSQL dev:** Master awal & akun login (`users`, `fakultas`, `prodis`, `periodes`, `mitras`, `dosens`, `mahasiswa_profiles`, `pembimbing_lapangans`). Sebagian besar dapat dipulihkan langsung lewat `php artisan db:seed` ([DatabaseSeeder.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/database/seeders/DatabaseSeeder.php)), kecuali akun/riwayat uji manual `Mahasiswa Uji Reguler` (`user#6`, `mahasiswa_profiles#2`), `pengajuan_magangs#1` (`dibatalkan`), `status_histories#1`, dan `notifikasis#1..4`.
   - **Tidak perlu dipertahankan:** `sessions` (`2`) dan `cache` (`4`).
3. **Catatan Stage 3:** Akun dengan role `kaprodi` belum ada di MySQL maupun `UserSeeder` (`prodis.kaprodi_user_id = NULL`), sehingga untuk Stage 3 tetap diperlukan akun Kaprodi uji di PostgreSQL development.

---

## 5. Rekomendasi Langkah Terkendali (Menunggu Persetujuan)

Jangan langsung mengubah `.env` sebelum langkah berikut disetujui dan dijalankan:
1. Buat database PostgreSQL development baru yang terpisah dari testing, misalnya `lintas` pada PostgreSQL `18.4` (`127.0.0.1:5432`).
2. Putuskan salah satu opsi pengisian data awal:
   - **Opsi A (Clean Seeding — disarankan jika riwayat batal #"dnjadjsd" tidak dibutuhkan):** Jalankan 68 migrasi pada database PostgreSQL `lintas`, jalankan `DatabaseSeeder` ([UserSeeder.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/database/seeders/UserSeeder.php)), lalu tambahkan akun `kaprodi` untuk pengujian Stage 3.
   - **Opsi B (Salin data dev MySQL → PostgreSQL):** Salin isi tabel master + `user#6` / `pengajuan_magangs#1` dari MySQL `mbkm_fakultas` ke PostgreSQL `lintas` setelah 68 migrasi dijalankan pada PostgreSQL.
3. Setelah PostgreSQL `lintas` berisi skema (`68` migrasi) dan data awal, baru perbarui `.env` (`DB_CONNECTION=pgsql`, `DB_HOST=127.0.0.1`, `DB_PORT=5432`, `DB_DATABASE=lintas`) serta jalankan `php artisan config:clear`.
