# CATATAN KEAMANAN SISTEM (SECURITY AUDIT & DEVELOPER GUIDE)
## Sistem Informasi MBKM / Magang — Fakultas Sains dan Teknologi, UIN SMH Banten

> **Tujuan Dokumen:** Dokumentasi komprehensif mengenai postur keamanan, arsitektur proteksi data, mitigasi kerentanan OWASP, kontrol akses berkas rahasia, serta temuan audit keamanan (*security hardening*) yang wajib diperhatikan oleh tim developer.  
> **Lokasi File Dokumen:** `c:\Users\subag\Documents\mbkm\mbkm_fakultas\CATATAN_KEAMANAN_MBKM.md`  
> **Framework:** Laravel 12 on PHP 8.2+

---

## DAFTAR ISI
1. [1. Ringkasan Postur Keamanan Sistem](#1-ringkasan-postur-keamanan-sistem)
2. [2. Autentikasi, Manajemen Sesi, & Akun](#2-autentikasi-manajemen-sesi--akun)
3. [3. Kontrol Akses & Otorisasi Bertingkat (RBAC & ABAC / Anti-IDOR)](#3-kontrol-akses--otorisasi-bertingkat-rbac--abac--anti-idor)
4. [4. Keamanan Pengunggahan & Penyajian Berkas (File Upload Security)](#4-keamanan-pengunggahan--penyajian-berkas-file-upload-security)
5. [5. Mitigasi Kerentanan Baku OWASP Top 10](#5-mitigasi-kerentanan-baku-owasp-top-10)
6. [6. Jejak Audit & Non-Repudiasi (Audit Trail & Integrity)](#6-jejak-audit--non-repudiasi-audit-trail--integrity)
7. [7. Aturan Keamanan Operasional & Jaringan (Security Guidelines)](#7-aturan-keamanan-operasional--jaringan-security-guidelines)
8. [8. Temuan Audit Keamanan Kritis & Panduan Hardening](#8-temuan-audit-keamanan-kritis--panduan-hardening)

---

## 1. Ringkasan Postur Keamanan Sistem

Sistem Informasi MBKM mengelola data bernilai tinggi, mencakup:
* **Data Identitas Pribadi (PII):** NIM, NIDN, NIK/tempat lahir, nomor WhatsApp, email, dan alamat mahasiswa/dosen.
* **Kerahasiaan Industri (Corporate NDA):** Laporan magang perusahaan, dokumen kerja sama MOU instansi, draf jurnal ilmiah belum rilis, serta produk inovasi magang.
* **Integritas Nilai Akademik:** Nilai evaluasi lapangan, nilai ujian seminar, dan keputusan kelulusan mahasiswa.

Oleh karena itu, arsitektur keamanan di folder `mbkm_fakultas` menerapkan prinsip **Defense in Depth (Pertahanan Berlapis)** yang mencakup autentikasi ketat, validasi kepemilikan data (*ownership authorization*), sanitasi jalur berkas (*path traversal defense*), dan pembatasan denial-of-service (*DoS upload limit*).

---

## 2. Autentikasi, Manajemen Sesi, & Akun

### 2.1 Enkripsi & Password Hashing
* Sistem menggunakan algoritma hashing modern berbasis **Bcrypt / Argon2** yang ditangani langsung oleh arsitektur Laravel 12.
* Pada model `User.php`:
  ```php
  protected function casts(): array {
      return [
          'email_verified_at' => 'datetime',
          'password' => 'hashed', // Auto-hash saat disimpan & verifikasi otomatis
      ];
  }
  ```
* Sandi tidak pernah disimpan dalam bentuk plain-text dan dilindungi oleh properti `$hidden = ['password', 'remember_token']` agar tidak bocor dalam response JSON atau serialisasi model.

### 2.2 Siklus Hidup Sesi & Pencegahan Session Fixation
* **Saat Login Berhasil (`LoginController@login`):**
  Sistem mengeksekusi `$request->session()->regenerate();` untuk menerbitkan session ID baru dan menggugurkan ID sesi pra-otentikasi, mencegah serangan *Session Fixation*.
* **Saat Logout (`LoginController@logout`):**
  Sistem menjalankan:
  ```php
  Auth::logout();
  $request->session()->invalidate();
  $request->session()->regenerateToken(); // Regenerasi token CSRF baru
  ```
* **Cookie Proteksi:**
  Konfigurasi `config/session.php` mengaktifkan `http_only => true` (mencegah cookie sesi dicuri via XSS JavaScript) dan `same_site => 'lax'` (mencegah eksploitasi CSRF lintas domain).

### 2.3 Mekanisme Penguncian Akun Nonaktif (Instant Lockout)
Sistem memiliki kontrol ganda untuk menolak pengguna yang telah dinonaktifkan oleh administrator:
1. **Di `LoginController`:** Pengecekan status saat otentikasi. Jika `status === 'nonaktif'`, login ditolak langsung.
2. **Di `RoleMiddleware`:** Pada **setiap permintaan HTTP**, middleware memverifikasi status keaktifan user. Jika akun diubah menjadi `nonaktif` di tengah-tengah sesi aktif, middleware langsung membekukan sesi:
   ```php
   if (auth()->user()->status === 'nonaktif') {
       auth()->logout();
       $request->session()->invalidate();
       $request->session()->regenerateToken();
       return redirect()->route('login')->withErrors(['email' => 'Akun Anda nonaktif. Silakan hubungi admin.']);
   }
   ```

### 2.4 Keamanan Multi-Role & Role Switching
Pengguna dengan multi-persona (misal Admin sekaligus Dosen) berpindah peran melalui `POST /mode/switch`.
Endpoint ini diamankan secara ketat:
```php
$user = auth()->user();
$role = $request->input('role');
abort_unless($role && $user->hasRoleAccess($role), 403, 'Mode tidak tersedia untuk akun ini.');
$request->session()->put('active_role', $role);
```
Pengguna **tidak dapat** memalsukan role di session jika akunnya tidak memiliki relasi profil yang sah di basis data (`availableRoles()`).

---

## 3. Kontrol Akses & Otorisasi Bertingkat (RBAC & ABAC / Anti-IDOR)

Sistem menggabungkan dua level otorisasi:
1. **Role-Based Access Control (RBAC):** Menjamin pengguna hanya bisa memasuki grup route yang diizinkan untuk perannya via `RoleMiddleware`.
2. **Attribute-Based / Ownership Access Control (ABAC):** Mencegah kerentanan **IDOR (Insecure Direct Object Reference)**, di mana seorang user mencoba mengakses atau memanipulasi data pengguna lain hanya dengan mengganti parameter ID di URL.

### 3.1 Matriks Pencegahan IDOR pada Komponen Kritis

| Entitas / Aksi | File Controller | Logika Validasi Kepemilikan (Anti-IDOR) |
|---|---|---|
| **Unduh Bukti Foto Logbook** | `LogbookBuktiController` | Method `canAccess()` memvalidasi apakah logbook milik mahasiswa login, atau dosen yang ditugaskan di `bimbingans`, atau pembimbing/mitra penempatan mahasiswa tersebut. Jika tidak cocok, `abort(403)`. |
| **Unduh Lampiran PDF Logbook** | `LogbookLampiranController` | Validasi multi-relasi ketat (`idsMatch()`) antara `pengajuan_id`, mahasiswa pemilik, dosen pembimbing, dan mentor industri. |
| **Dokumen Kelayakan Seminar** | `KelayakanSeminarDocumentController` | `authorizeDocumentAccess()` memastikan hanya mahasiswa pemilik, Dosen Pembimbing yang terdaftar, Pembimbing Lapangan, atau Admin yang dapat mengunduh berkas laporan akhir, draft jurnal, dan produk magang. |
| **Arsip Revisi Dokumen** | `KelayakanSeminarDocumentController` | Method `previewArchive()` memeriksa relasi arsip terhadap kelayakan seminar aktif dan hak akses pemohon. |
| **Edit/Update Pengajuan Magang** | `Mahasiswa/PengajuanController` | `idsMatch($pengajuan->mahasiswa_id, auth()->user()->mahasiswaProfile?->id)` memastikan mahasiswa A tidak bisa mengedit atau membatalkan pengajuan milik mahasiswa B. |
| **Kirim Balasan Bimbingan** | `Dosen/BimbinganController` & `Pembimbing/BimbinganController` | Memvalidasi bahwa bimbingan formal yang dibalas ditujukan khusus untuk dosen/pembimbing yang sedang login. |
| **Pengisian Nilai Magang** | `Dosen/PenilaianController` & `Pembimbing/PenilaianController` | Memastikan hanya dosen pembimbing atau pembimbing lapangan yang resmi terhubung di `pengajuan_magangs` yang diizinkan mengisi form penilaian. |

---

## 4. Keamanan Pengunggahan & Penyajian Berkas (File Upload Security)

Pengunggahan dokumen adalah vektor serangan paling berisiko tinggi (potensi upload web shell, path traversal, dan server storage exhaustion). Sistem menerapkan pengamanan terpadu melalui trait `HandlesSecurePublicFiles`:

```mermaid
flowchart TD
    Upload[Mahasiswa / User Unggah Berkas] --> ValSize{Ukuran > 50 MB?}
    ValSize -- Ya --> CatchPost[Ditangkap Global Handler PostTooLargeException -> Flash Error Aman]
    ValSize -- Tidak --> ValMime{MIME & Ekstensi Sesuai? mimes:pdf,docx,jpg}
    ValMime -- Tidak --> RejectForm[Form Validation Error: File Tidak Valid]
    ValMime -- Ya --> HashStore[Disimpan dengan Random Hash di storage/app/public/documents/...]
    
    RequestFile[Permintaan Unduh / Preview Berkas] --> AuthGate{Lolos canAccess Ownership?}
    AuthGate -- Tidak --> Deny[HTTP 403 Forbidden]
    AuthGate -- Ya --> PathNorm[Sanitasi normalizePublicPath: Strip Traversal Prefixes]
    PathNorm --> ExistsCheck{File Eksis di Disk?}
    ExistsCheck -- Tidak --> NotFound[HTTP 404 Not Found]
    ExistsCheck -- Ya --> StreamResponse[Stream File dengan Header Keamanan: nosniff, private cache, Content-Disposition]
```

### 4.1 Mitigasi Serangan Path Traversal (`normalizePublicPath`)
Fungsi `normalizePublicPath(?string $path)` pada `HandlesSecurePublicFiles.php` membersihkan path dari upaya penelusuran folder sembarangan (`../` atau manipulasi URI prefix):
```php
$path = str_replace('\\', '/', trim($path));
$path = parse_url($path, PHP_URL_PATH) ?: $path;
$path = ltrim($path, '/');

foreach (['storage/app/public/', 'public/storage/', 'storage/', 'public/'] as $prefix) {
    if (str_starts_with($path, $prefix)) {
        $path = substr($path, strlen($prefix));
        break;
    }
}
```

### 4.2 Header Keamanan HTTP pada Streaming Berkas
Saat berkas disajikan kepada pengguna, controller menyuntikkan header protektif:
```php
return response()->stream(function () use ($absolutePath) {
    readfile($absolutePath);
}, 200, [
    'Content-Type' => $disk->mimeType($path) ?: 'application/octet-stream',
    'Content-Length' => (string) filesize($absolutePath),
    'Content-Disposition' => HeaderUtils::makeDisposition(ResponseHeaderBag::DISPOSITION_INLINE, $filename),
    'Cache-Control' => 'private, max-age=0, must-revalidate',
    'X-Content-Type-Options' => 'nosniff',
]);
```
* `Cache-Control: private, max-age=0, must-revalidate`: Mencegah server proxy publik atau browser komputer bersama menyimpan cache laporan/dokumen rahasia mahasiswa.
* `X-Content-Type-Options: nosniff`: Mencegah browser mengeksekusi berkas teks/gambar berbahaya sebagai HTML atau JavaScript (*drive-by download / MIME confusion attack*).
* `response()->stream()` dengan `readfile()`: Berkas dialirkan langsung (*chunked stream*), mencegah server kehabisan memori RAM saat banyak pengguna mengunduh berkas berukuran besar secara bersamaan.

### 4.3 Mitigasi Denial-of-Service Unggahan (50 MB PostTooLarge Exception)
Diatur di `bootstrap/app.php`:
```php
->withExceptions(function (Exceptions $exceptions): void {
    $exceptions->render(function (\Illuminate\Http\Exceptions\PostTooLargeException $e, $request) {
        return back()->with('error', 'Ukuran file melebihi batas maksimal 50 MB. Jika mengunggah beberapa dokumen sekaligus, kurangi ukuran file lalu coba kembali.');
    });
})
```
Ini mencegah server mengalami crash HTTP 500 atau *Uncaught Fatal Error* saat mahasiswa mencoba mengunggah beberapa berkas beresolusi tinggi sekaligus.

---

## 5. Mitigasi Kerentanan Baku OWASP Top 10

### 5.1 SQL Injection Prevention
* Seluruh operasi query basis data menggunakan **Eloquent ORM** dan **Query Builder** dengan *prepared statements* serta *parameter binding*.
* Tidak ditemukan penggunaan query mentah berisiko seperti `DB::raw("... WHERE id = " . $id)`. Parameter input pengguna selalu dipisahkan dari struktur SQL.

### 5.2 Mass Assignment Protection
* Seluruh Eloquent Model mendefinisikan whitelist atribut yang ketat melalui array `$fillable`.
* Contoh pada `PengajuanMagang.php`, `Penilaian.php`, dan `Logbook.php`: field administratif penting seperti status kelulusan, nilai akhir, atau status verifikasi hanya dapat dimodifikasi secara terprogram oleh controller yang berwenang, bukan melalui pengiriman form sembarangan.

### 5.3 Cross-Site Scripting (XSS) Prevention
* Template Blade secara baku menggunakan kurung kurawal ganda `{{ $variable }}` yang otomatis menjalankan fungsi `htmlspecialchars()` PHP untuk meng-escape karakter berbahaya (`<`, `>`, `"`, `&`).
* Penggunaan kurung kurawal mentah `{!! $html !!}` dibatasi secara ketat hanya pada data yang telah divalidasi oleh sistem internal (misalnya pesan format template atau pagination renderer).

### 5.4 Cross-Site Request Forgery (CSRF) Protection
* Middleware `ValidateCsrfToken` aktif secara global untuk seluruh rute web (`routes/web.php`).
* Setiap form HTML wajib menyertakan token `@csrf`.
* Permintaan penghapusan atau pembaruan wajib menggunakan method spoofing yang sah (`@method('PUT')` atau `@method('DELETE')`), mencegah request palsu via link `GET`.

---

## 6. Jejak Audit & Non-Repudiasi (Audit Trail & Integrity)

Sistem menjamin integritas data akademik dan mencegah pengguna menyangkal tindakan yang telah dilakukan (*non-repudiation*) melalui 4 tabel audit terpisah:

1. `status_histories`:
   * Mencatat setiap perubahan status pengajuan magang dan seminar (dari `pending`, `disetujui`, `revisi`, hingga `selesai`).
   * Menyimpan `user_id` pengubah, `status` baru, `catatan`, dan waktu timestamp akurat.
2. `kelayakan_seminar_catatan_histories`:
   * Merekam seluruh catatan revisi yang diberikan Dosen Pembimbing maupun Pembimbing Lapangan terkait 3 dokumen syarat seminar.
   * Riwayat catatan ini bersifat permanen dan tidak terhapus meskipun mahasiswa mengunggah ulang dokumen revisi.
3. `kelayakan_seminar_archives`:
   * Menyimpan riwayat fisik berkas dokumen versi terdahulu sebelum revisi dilakukan, sehingga dosen atau admin dapat melakukan perbandingan (*revision diff*).
4. `activity_logs`:
   * Menampung log peristiwa penting sistem untuk kebutuhan penelusuran forensik admin.

---

## 7. Aturan Keamanan Operasional & Jaringan (Security Guidelines)

Berdasarkan spesifikasi keamanan di [DESIGN.md](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/DESIGN.md#L33-L43), developer wajib mematuhi aturan berikut saat bekerja di repositori ini:

### 7.1 Pembatasan Lingkungan Jaringan (Strict Zero-Exposure Rule)
* **DILARANG** menjalankan dev server Laravel (`php artisan serve`), Vite server, atau Laragon/Apache dengan binding ke alamat publik atau wildcard `0.0.0.0` tanpa persetujuan eksplisit.
* **DILARANG** membuka port forwarding, tunnel (seperti ngrok, cloudflared, localtunnel), atau mengekspos port aplikasi ke jaringan lokal/internet tanpa izin.
* Pengembangan dan pengujian frontend dilakukan secara statis atau di lingkungan lokal tertutup (*strictly localhost*).

### 7.2 Perlindungan File Lingkungan & Kredensial (`.env`)
* File `.env` memuat rahasia sistem kritis:
  * `APP_KEY`: Kunci enkripsi sesi, cookie, dan password reset.
  * Kredensial basis data MySQL (`DB_USERNAME`, `DB_PASSWORD`).
  * Kredensial server email SMTP (`MAIL_USERNAME`, `MAIL_PASSWORD`).
* File `.env` telah didaftarkan dalam `.gitignore` dan **DILARANG KERAS** di-commit ke repositori git publik.
* File `.env.example` hanya memuat template variabel tanpa membocorkan kata sandi atau kunci produksi asli.

---

## 8. Temuan Audit Keamanan Kritis & Panduan Hardening

Berdasarkan audit source code aktual, berikut adalah temuan celah keamanan yang perlu segera diperbaiki (*hardening*) sebelum aplikasi dirilis ke tahap produksi (*production deployment*):

### ⚠️ Temuan 1: Route Debug Migrasi Terbuka untuk Publik (KRITIS)
* **Lokasi Kode:** [routes/web.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/routes/web.php#L287-L295)
* **Kode Bermasalah:**
  ```php
  Route::get('/run-migration-temp-direct', function () {
      try {
          \Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);
          \Illuminate\Support\Facades\Artisan::call('optimize:clear');
          return "Migrasi database dan pembersihan cache BERHASIL!";
      } catch (\Exception $e) {
          return "Error: " . $e->getMessage();
      }
  });
  ```
* **Risiko Keamanan:** Route ini dapat diakses oleh siapa saja di internet tanpa autentikasi (`publicly accessible`). Penyerang dapat memicu eksekusi artisan `migrate --force` dan `optimize:clear` secara berulang yang dapat menyebabkan DoS atau merusak konsistensi skema basis data produksi.
* **Solusi Perbaikan:** **Hapus route ini** sebelum deploy ke server produksi, atau bungkus dengan middleware proteksi `['auth', 'role:superadmin']`.

---

### ⚠️ Temuan 2: Belum Ada Rate Limiting pada Halaman Login (SEDANG)
* **Lokasi Kode:** [LoginController.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/app/Http/Controllers/Auth/LoginController.php) & [routes/web.php](file:///c:/Users/subag/Documents/mbkm/mbkm_fakultas/routes/web.php#L55)
* **Risiko Keamanan:** Endpoint `POST /login` belum dilengkapi pembatas frekuensi (*rate limiter / throttle*). Penyerang dapat melakukan serangan *brute-force* atau *credential stuffing* terhadap akun mahasiswa dan dosen.
* **Solusi Perbaikan:** Tambahkan middleware throttle bawaan Laravel pada rute login:
  ```php
  Route::post('/login', [LoginController::class, 'login'])
      ->middleware('throttle:5,1') // Maksimal 5 percobaan gagal per 1 menit
      ->name('login.post');
  ```

---

### ⚠️ Temuan 3: Isolasi Berkas Symlink Public Storage (SEDANG)
* **Kondisi:** Sebagian dokumen disimpan di `storage/app/public/...` dan dapat diakses melalui symlink `public/storage/...`.
* **Risiko:** Meskipun route preview (`HandlesSecurePublicFiles`) telah memiliki otorisasi kepemilikan ketat, berkas yang berada di folder symlink `public/storage/` secara teoritis bisa langsung diunduh oleh peramban jika penyerang berhasil menebak nama berkas (*hash-guessing*).
* **Solusi Perbaikan:**
  1. Untuk dokumen dengan tingkat kerahasiaan tinggi (seperti Laporan Keuangan Mitra, Draft Jurnal, dan Nilai), simpan di disk privat `storage/app/private/` (di luar jangkauan web server publik) dan hanya sajikan melalui route gateway otorisasi.
  2. Pastikan file `.htaccess` pada web server Apache/Nginx menonaktifkan directory browsing (`Options -Indexes`).

---

### 💡 Rekomendasi Hardening Tambahan (Production Readiness)

1. **Aktifkan HTTPS & Secure Cookies di `.env` Produksi:**
   ```env
   APP_ENV=production
   APP_DEBUG=false
   SESSION_SECURE_COOKIE=true
   ```
2. **Tambahkan Security Headers Global (Middleware):**
   * `X-Frame-Options: SAMEORIGIN` (Mencegah serangan *Clickjacking*).
   * `Strict-Transport-Security: max-age=31536000; includeSubDomains` (HSTS).
   * `Referrer-Policy: strict-origin-when-cross-origin`.
3. **Penyembunyian Exception Trace:**
   Pastikan `APP_DEBUG=false` di lingkungan produksi agar pesan error database atau stack trace sistem tidak bocor ke antarmuka pengguna.

---
*Dokumen ini disusun untuk menjadi panduan audit keamanan baku bagi pengembang dan administrator Sistem Informasi MBKM Fakultas Sains dan Teknologi.*
