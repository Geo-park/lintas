# MASTER DESIGN SYSTEM & PANDUAN UI/UX
## Sistem Informasi MBKM / Magang — Fakultas Sains dan Teknologi, UIN SMH Banten

> **Fokus Dokumen:** Spesifikasi Desain UI/UX Murni, Design Tokens, Komponen Visual, Perilaku Responsif, dan Standar Aksesibilitas.  
> **Tema Utama:** *Oat Milk & Warm White* dengan aksen *Primary Blue & Warm Yellow*.  
> **File Referensi Implementasi:** `public/assets/mbkm-layout.css`, `public/assets/mbkm.css`, `public/assets/mbkm.js`, `public/assets/notifications.js`.

---

## 1. Filosofi Desain & Persona Pengguna

Desain antarmuka MBKM membagi pengalaman pengguna ke dalam dua persona utama untuk menyeimbangkan kebutuhan visual yang bersahabat bagi mahasiswa serta efisiensi kerja bagi staf dan dosen:

### 1.1 Mahasiswa: *Friendly Campus Experience*
* **Karakter Visual:** Hangat, ramah, komunikatif, bersih, dan berorientasi progres tahapan.
* **Tujuan Pengalaman:** Mahasiswa selalu mengetahui:
  1. *Di mana posisi tahapan magang mereka saat ini* (Belum Mengajukan, Menunggu Persetujuan, Sedang Magang, Siap Seminar, Nilai Terbit).
  2. *Apa tindakan selanjutnya yang paling penting* (Next Best Action CTA).
  3. *Umpan balik yang jelas jika ada dokumen atau tahapan yang perlu diperbaiki* (Inline feedback & banner revisi).
* **Pendekatan Alur:** Menggunakan *Progressive Stage Indicators* pada dashboard, kartu aksi cepat (*Quick Actions*), serta instruksi yang mudah dipahami tanpa bahasa birokrasi kaku.

### 1.2 Dosen, Pembimbing Lapangan, Mitra, dan Admin: *Professional Workspace*
* **Karakter Visual:** Rapi, padat informasi (*data-dense*), terstruktur tinggi, dan berorientasi tugas (*task-driven*).
* **Tujuan Pengalaman:**
  1. Menampilkan metrik utama (KPI summary cards) dalam sekali pandang.
  2. Memudahkan pemindaian cepat (*scanning*) antrean verifikasi logbook, absensi, dan dokumen kelayakan.
  3. Menyediakan kontrol filter cepat, pencarian instan, dan kolom aksi tabel yang konsisten.
* **Pendekatan Alur:** Kompak, tidak membuang ruang layar, tabel dengan header tegas, indikator status yang kontras, serta form penilaian berbasis rubrik berbobot yang terstruktur rapi.

---

## 2. Design Tokens & Palet Warna

Sistem menggunakan palet bernuansa *earthy, modern, and trustworthy* dengan latar belakang netral hangat (*Oat Milk & Warm White*), struktur navigasi biru formal (*Primary Blue*), serta aksen kuning hangat (*Warm Yellow*) sebagai penanda fokus dan progres.

### 2.1 Palet Warna Utama & Semantik

| Token CSS | Kode Hex | Peran & Penggunaan Desain | Target Rasio Kontras |
|---|---|---|---|
| `--mbkm-bg` | `#F3EDE2` | **Oat Milk** — Latar belakang halaman utama aplikasi (kanvas) | Netral latar |
| `--mbkm-card` / `--mbkm-white` | `#FFFAF2` | **Warm White** — Latar card konten, modal, topbar, dan input | Netral permukaan |
| `--mbkm-primary` | `#315A86` | **Primary Blue** — Sidebar navigasi, tombol primer, heading aktif, link | $\ge 4.5:1$ terhadap `#F3EDE2` |
| `--mbkm-primary-hover` / `--mbkm-deep-blue` | `#244568` | **Deep Blue** — State hover tombol primer, header modal, tab aktif | $\ge 7:1$ terhadap teks putih |
| `--mbkm-yellow` | `#E8C66A` | **Warm Yellow** — Aksen progres, border aktif, focus ring, highlight penting | Aksen visual |
| `--mbkm-yellow-soft` | `#FFF2C9` | **Soft Yellow** — Latar menu sidebar aktif, badge informasi, hover edit | $\ge 4.5:1$ teks gelap |
| `--mbkm-text` | `#252D38` | **Deep Slate** — Teks judul, label penting, teks tabel (tingkat legibilitas tinggi) | $\ge 10:1$ terhadap `#FFFAF2` |
| `--mbkm-text-secondary` | `#465160` | **Slate Secondary** — Deskripsi card, sub-judul, keterangan pendukung | $\ge 4.5:1$ |
| `--mbkm-text-muted` | `#626A73` | **Slate Muted** — Placeholder form, metadata waktu, breadcrumb sekunder | $\ge 3:1$ |
| `--mbkm-border` | `#DDD5C8` | **Warm Stone** — Garis pemisah card, border input form, border tabel | Pembatas kontras |

### 2.2 Warna Aksi Spesifik (Action Tokens)

| Kategori Aksi | Token Soft (Background) | Token Hover / Border | Warna Ikon / Teks | Ikon Standar |
|---|---|---|---|---|
| **View (Lihat)** | `--mbkm-blue-soft` (`#E2ECF7`) | `#315A86` (Hover: teks/ikon putih) | `#315A86` | `bi-eye` |
| **Edit (Ubah)** | `--mbkm-edit-soft` (`#FFF2C9`) | `--mbkm-edit-hover` (`#C59B39`) | `#765817` | `bi-pencil` |
| **Delete (Hapus)** | `--mbkm-danger-soft` (`#FBE5E2`) | `--mbkm-danger-hover` (`#B84339`) | `#B84339` | `bi-trash` |
| **Approve (Setuju)**| `#E2F5EA` | `#227A4B` | `#1A5C38` | `bi-check2-circle` |
| **Reject (Tolak)** | `#FBE5E2` | `#B84339` | `#932920` | `bi-x-circle` |

### 2.3 Rasio & Distribusi Warna
* **60% Dominasi Netral:** Latar kanvas `#F3EDE2` dan permukaan card `#FFFAF2`.
* **30% Struktur Utama:** Sidebar `#315A86`, topbar `#FFFAF2` bergaris `#DDD5C8`, dan teks `#252D38`.
* **10% Aksen & Interaktivitas:** Warm Yellow `#E8C66A`, badge `#FFF2C9`, dan indikator status interaktif.
* *Aturan Keras:* Dilarang menggunakan warna neon, biru elektrik, gradasi mencolok yang menyilaukan, atau kartu warna pekat yang merusak fokus pemindaian teks.

---

## 3. Tipografi, Spacing, Radius, & Sistem Gerak (Motion)

### 3.1 Tipografi
* **Font Family Utama:** `'Plus Jakarta Sans', system-ui, -apple-system, BlinkMacSystemFont, sans-serif`.
* **Skala Tipografi:**
  * `Heading 1 / Page Title`: 20px–22px, font-weight 700, line-height 1.25.
  * `Heading 2 / Card Title`: 16px–18px, font-weight 600, line-height 1.35.
  * `Heading 3 / Sub-Section`: 14px–15px, font-weight 600.
  * `Body Text`: 14px, font-weight 400 (normal) / 500 (medium), line-height 1.5.
  * `Small / Metadata / Caption`: 12px–13px, font-weight 400 / 500.
  * `Badge / Microcopy`: 11px–12px, font-weight 600, uppercase letter-spacing 0.3px.

### 3.2 Spacing & Grid Skala 8px
* Seluruh jarak (margin, padding, gap) disusun mengikuti kelipatan 4px dan 8px:
  * `Micro-spacing`: 4px (jarak ikon ke teks label).
  * `Component padding`: 8px, 12px, 16px (isi tombol, input form, list item).
  * `Card padding`: 18px–24px.
  * `Section gap`: 24px–32px.

### 3.3 Radius & Elevasi (Shadows)
* **Radius Border:**
  * `Card & Container`: `12px` (`--mbkm-radius-card`).
  * `Button & Form Input`: `8px` (`--mbkm-radius-control`).
  * `Badge & Pill`: `9999px` (Full rounded pill).
  * `Modal & Dialog Box`: `16px`.
* **Sistem Elevasi (Soft Realistic Shadows):**
  * `Level 0 (Flat card)`: `border: 1px solid #DDD5C8; box-shadow: none;`
  * `Level 1 (Interactive card / button rest)`: `box-shadow: 0 2px 6px rgba(36, 69, 104, 0.06);`
  * `Level 2 (Hover state / Dropdown)`: `box-shadow: 0 6px 16px rgba(36, 69, 104, 0.12); transform: translateY(-2px);`
  * `Level 3 (Modal / Floating Toast)`: `box-shadow: 0 12px 36px rgba(36, 69, 104, 0.18);`

### 3.4 Sistem Gerak (Motion & Transition)
* **Durasi Standar:** `180ms ease` (`--mbkm-motion`).
* **Hover Transform:** Tombol aksi dan kartu interaktif bergerak halus ke atas maksimal `-2px`.
* **Aksesibilitas Gerak:** Wajib mematuhi media query `@media (prefers-reduced-motion: reduce)`: transisi dinonaktifkan (`transition: none; transform: none;`).

---

## 4. Spesifikasi Komponen Global

### 4.1 Sidebar Navigasi
* **Warna Dasar:** Solid Primary Blue `#315A86` dengan teks putih dan ikon berpenampilan bersih.
* **Dimensi:**
  * Desktop Expanded: Lebar tetap **264px**, menempel di sisi kiri (*sticky full-height*).
  * Tablet Compact: **76px** dengan ikon terpusat dan tooltip label.
  * Mobile (<768px): **Off-canvas Drawer** dengan overlay gelap dan penangkap fokus keyboard (*focus trap*).
* **Header Sidebar:**
  * Logo UIN di dalam wadah kuning lembut `#FFF2C9` (44×44px, radius 10px, border `#E8C66A`).
  * Teks judul "MBKM Fakultas" (15px semibold) & sub "Sistem Informasi Magang" (11px).
  * Tombol logo dapat diklik untuk toggle collapse sidebar.
* **Grup Menu (Accordion):**
  * Menggunakan tag HTML native `<details class="menu-group" name="mbkm-menu">` dengan `<summary>` ber-panah transisi otomatis.
  * Hanya satu grup menu yang terbuka pada satu waktu (*single accordion behavior*).
* **Item Menu (Nav Link):**
  * Default: Teks putih dengan opacity 90%, background transparan.
  * Hover: Background biru lebih terang (`rgba(255, 255, 255, 0.12)`), teks putih solid.
  * **Active Menu:** Background **Soft Yellow `#FFF2C9`**, border kiri kuning `#E8C66A`, teks **Deep Blue `#244568` tebal (weight 700)**.
* **Aturan Khusus Sidebar:**
  * **DILARANG** menempatkan kartu profil pengguna, foto avatar besar, atau informasi peran di dalam sidebar.
  * Bagian footer sidebar hanya memuat tombol *Keluar dari Sistem* (Logout).

### 4.2 Topbar & Header Akun
* **Warna Dasar:** Warm White `#FFFAF2` dengan garis batas bawah `1.5px solid #DDD5C8`. Tinggi desktop: **72px**.
* **Area Kiri:**
  * Tombol hamburger drawer (muncul hanya di mobile `<768px`).
  * Judul halaman aktif (Heading 5) dilengkapi breadcrumb: *Beranda > Nama Halaman*.
* **Area Kanan:**
  * **Tombol Notifikasi (`.notif-btn`):** Background `#F3EDE2`, border `#DDD5C8`, ikon lonceng `#315A86`. Jika ada pesan baru, muncul badge merah oranye bertuliskan angka unread (maksimal `99+`).
  * **Notification Popover Panel:** Panel popover dinamis yang muncul tepat di bawah ikon lonceng, menampung daftar notifikasi, opsi tandai dibaca, dan link langsung ke detail dokumen.
  * **Menu Akun & Profil:** Menampilkan inisial dua huruf dalam lingkaran avatar, nama lengkap, label peran saat ini, dan ikon panah bawah.
  * **Dropdown Menu Profil:**
    * Kartu identitas ringkas: Avatar besar, Nama, Email/NIM, dan Badge peran.
    * Tautan ke halaman *Akun Saya*.
    * Tombol *Mulai Tur Interaktif Sistem* (`#btn-start-interactive-tour`).
    * **Pemilih Peran (Mode Switch):** Jika akun memiliki lebih dari satu hak akses, daftar peran ditampilkan dengan indikator centang pada peran yang sedang aktif.
    * Tombol Logout.

### 4.3 Tombol Aksi (Buttons & Action Icons) — Standar Wajib
Setiap tombol aksi di seluruh aplikasi—termasuk tombol yang hanya memuat ikon (*icon-only button*)—wajib memiliki background berwarna, border/elevasi lembut, status hover nyata, status pressed, dan focus outline yang kontras.

```
+-----------------------------------------------------------------------------------------+
|                                    HIERARKI TOMBOL                                      |
+-----------------------------------------------------------------------------------------+
| Primary Button    : Background #315A86 | Teks Putih | Hover #244568                     |
| Secondary Button  : Background #FFFAF2 | Border #DDD5C8 | Hover #E2ECF7                 |
| View Action (Eye) : Background #E2ECF7 | Ikon #315A86   | Hover #315A86 (Ikon Putih)    |
| Edit Action (Pen) : Background #FFF2C9 | Ikon #765817   | Hover #E8C66A (Ikon Deep Blue)|
| Delete (Trash)    : Background #FBE5E2 | Ikon #B84339   | Hover #B84339 (Ikon Putih)    |
+-----------------------------------------------------------------------------------------+
```

* **Icon-Only Buttons:** Wajib memiliki atribut `title` dan `aria-label` yang terisi otomatis (misal: "Lihat", "Ubah", "Hapus", "Unduh") untuk keterbacaan screen reader.
* **Dimensi Touch Target:** Minimal **44×44px** pada perangkat mobile dan tablet.
* **Focus State:** Wajib memiliki `outline: 3px solid #E8C66A; outline-offset: 2px;`.

### 4.4 Kartu Konten (Cards) & Grid Dashboard
* Latar belakang Warm White `#FFFAF2`, border halus `#DDD5C8`, border-radius `12px`.
* Padding dalam `20px` (desktop) dan `16px` (mobile).
* **Clickable Card:** Diberikan efek hover lift `transform: translateY(-3px)` dan bayangan lebih tegas. Card non-interaktif tidak boleh bergerak saat disentuh kursor.
* Header kartu memisahkan judul dengan garis pembatas halus dan menampung tombol aksi kontekstual di sebelah kanan.

### 4.5 Tabel Data & Tabel Manajemen
* Background tabel: Warm White `#FFFAF2` dengan zebra striping netral sangat tipis jika baris padat.
* Header kolom (`<thead>`): Latar belakang `#F3EDE2` (Oat Milk), teks huruf tebal `#252D38`, border-bottom `2px solid #DDD5C8`.
* Baris (`<tbody><tr>`): Border-bottom `1px solid #DDD5C8`. State hover baris berwarna biru lembut (`#F0F5FA`) dengan indikator aksen garis biru di sisi kiri.
* Kolom Aksi tabel selalu memiliki perataan tengah atau kanan dengan tombol ikonik berwarna (View, Edit, Delete) yang terstruktur rapi.
* Tabel pada tampilan ponsel wajib dibungkus dengan container `.table-responsive` yang memiliki indikator visual bahwa tabel dapat digeser horizontal.

### 4.6 Segmented Tabs Navigasi
Digunakan untuk mengelompokkan sub-halaman yang saling berkaitan (misal: profil mitra, tahapan kelayakan seminar, dan tab penilaian):
* **Container Tab:** Warna Oat Milk `#F3EDE2` dengan radius `10px` dan padding `4px`.
* **Tab Aktif:** Background Primary Blue `#315A86`, teks putih, font-weight 600, bayangan lembut.
* **Tab Inaktif:** Background putih/transparan, teks `#315A86`, border transparan; saat hover berubah menjadi biru lembut `#E2ECF7`.

### 4.7 Form Kontrol & Validasi Inline
* **Input, Select, & Textarea:** Background `#FFFAF2`, border `1.5px solid #DDD5C8`, border-radius `8px`, teks `#252D38`.
* **State Focus:** Border berubah menjadi Primary Blue `#315A86` dengan cincin pendar (*focus ring*) kuning hangat `box-shadow: 0 0 0 3px rgba(232, 198, 106, 0.40);`.
* **Validasi Error Inline:** Pesan error diletakkan tepat di bawah field bersangkutan dengan ikon peringatan (`bi-exclamation-circle`), teks merah `#B84339`, dan border input berubah merah.
* **File Upload Area:** Wadah drop-zone bertitik halus (*dashed border*) dengan instruksi jelas batas ukuran (maksimal 50 MB), format yang diterima (PDF, DOCX, JPG), dan indikator nama file terpilih.

### 4.8 Toast Pop-Up Notification Engine
Sistem notifikasi popup melayang di pojok kanan atas layar (`#mbkm-toast-container`):
* Jenis Toast:
  * `toast-success`: Aksen hijau `#227A4B`, ikon checklist, judul "Aksi Berhasil!".
  * `toast-error`: Aksen merah `#B84339`, ikon tanda seru segidelapan, judul "Pemberitahuan".
  * `toast-warning`: Aksen kuning emas `#C59B39`, ikon segitiga waspada, judul "Perhatian".
  * `toast-info`: Aksen biru `#315A86`, ikon info, judul "Informasi".
* Fitur Interaktif: Tombol tutup (x), progress bar hitung mundur durasi (6–7 detik), jeda timer saat kursor diarahkan ke atas toast (*pause on hover*), dan animasi keluar memudar (*fade-out slide*).

### 4.9 Modal Panduan & Tur Interaktif Fitur
* **Modal Tutorial (`#modalTutorial`):** Dialog ramah pengguna berisi penjelasan alur kerja sistem sesuai peran aktif yang sedang login.
* **Tur Interaktif (`window.startMbkmProductTour()`):**
  * Memandu pengguna langkah demi langkah dengan menyorot elemen UI nyata di layar.
  * Menampilkan balon tooltip berlatar Warm White dengan tombol navigasi: *Sebelumnya*, *Selanjutnya*, dan *Selesai*.
  * Menghormati tombol `Escape` untuk keluar dari tur kapan saja.

---

## 5. Aturan Presisi Scroll Internal (Internal Scroll Rules)

Untuk mencegah halaman dashboard membentang terlalu panjang ke bawah sementara informasi penting terlewat, diterapkan **Sistem Pengukuran Scroll Internal**:

```
+-----------------------------------------------------------------------------------------+
|                              ATURAN TINGGI WIDGET DASHBOARD                             |
+-----------------------------------------------------------------------------------------+
| 1. Widget Aktivitas Terbaru (Semua Role) : Maksimal 3 entri terlihat                    |
| 2. Widget Daftar Mahasiswa (Dosen/Mitra) : Maksimal 4 baris mahasiswa terlihat          |
| 3. Elemen Luar Scroll                     : Judul, filter, tombol tambah, header tabel   |
| 4. Mekanisme Kalkulasi                   : Otomatis diukur via JavaScript ResizeObserver|
+-----------------------------------------------------------------------------------------+
```

### Rincian Ketentuan:
1. **Widget Aktivitas Terbaru di Dashboard (Semua Role):**
   * Menampilkan maksimal **3 item aktivitas** pada tinggi normal.
   * Jika entri lebih dari 3, area daftar bergulir secara vertikal di dalam widget (`overflow-y: auto`).
   * Judul widget, filter tanggal, dan tombol link selengkapnya **wajib berada di luar** area scroll.
2. **Widget Mahasiswa Bimbingan/Binaan (Dashboard Dosen, Pembimbing Lapangan, Mitra):**
   * Menampilkan maksimal **4 baris mahasiswa** pada tinggi default tabel.
   * Selebihnya bergulir secara vertikal di dalam bodi tabel widget.
   * Header tabel (`<thead>`), pencarian instan, dan judul tetap diam (*pinned*) di luar scroll.
3. **Pengecualian Mutlak:**
   * Dilarang keras menerapkan scroll internal sempit ini pada tabel manajemen data master, halaman daftar mahasiswa lengkap, halaman riwayat logbook lengkap, atau halaman penilaian. Halaman-halaman penuh tersebut wajib menggunakan penomoran halaman standar (*pagination*).

---

## 6. Desain Dashboard Adaptif per Role

### 6.1 Dashboard Mahasiswa (Friendly Campus)
* **Greeting Header:** Salam personal hangat ("Halo, [Nama Mahasiswa]!"), NIM, Program Studi, dan status keaktifan semester.
* **Progress Stepper Card:** Diagram lintasan progres magang:
  $$\text{Pengajuan} \longrightarrow \text{Penerbitan SK} \longrightarrow \text{Masa Magang} \longrightarrow \text{Kelayakan Seminar} \longrightarrow \text{Seminar Hasil} \longrightarrow \text{Nilai Akhir}$$
  Setiap langkah menampilkan status: *Selesai (Hijau)*, *Sedang Berjalan (Kuning)*, atau *Terkunci (Abu-abu)*.
* **Next Best Action Card:** Kartu sorotan utama yang memberi tahu aksi paling mendesak yang harus dilakukan mahasiswa (contoh: "Laporan Magang Anda memerlukan revisi. Klik untuk melihat catatan pembimbing.").
* **3-Activity Widget:** Daftar riwayat submit logbook atau notifikasi terakhir mahasiswa (maksimal 3 entri + scroll).

### 6.2 Dashboard Dosen Pembimbing (Professional Workspace)
* **Statistik Cepat (4 Kolom KPI):**
  1. Total Mahasiswa Bimbingan
  2. Logbook Menunggu Validasi
  3. Dokumen Kelayakan Perlu Diperiksa
  4. Penilaian Belum Lengkap
* **Widget Mahasiswa Bimbingan:** Menampilkan 4 baris mahasiswa dengan progres logbook dan tombol cepat ke halaman bimbingan.
* **Widget Logbook Terbaru:** Menampilkan 3 pengajuan logbook terkini dari mahasiswa bimbingan yang membutuhkan respons cepat.

### 6.3 Dashboard Pembimbing Lapangan & Mitra
* **Ringkasan Mahasiswa Magang di Perusahaan:** Jumlah mahasiswa aktif, divisi penempatan, dan status absensi hari ini.
* **Antrean Cepat Absensi & Logbook:** Menampilkan daftar presensi kehadiran yang belum diverifikasi dengan tombol setujui cepat.
* **Widget Mahasiswa Binaan:** 4 baris mahasiswa terlihat dengan navigasi ke penilaian kerja industri.

### 6.4 Dashboard Admin & Superadmin
* **Executive Summary KPI Cards:** Total Pengajuan Magang, Jumlah Mitra MOU Aktif, Mahasiswa Sedang Magang, Jadwal Seminar Minggu Ini, dan Antrean SK Kolektif.
* **Action Center (Work Queue):** Daftar permohonan magang baru yang membutuhkan verifikasi dokumen dan penetapan pembimbing.
* **Log Aktivitas Sistem Terkini:** 3 item riwayat operasional sistem.

---

## 7. Responsivitas & Standar Breakpoints

| Breakpoint | Target Layar | Penataan Layout UI |
|---|---|---|
| **Desktop** (`\ge 1024px`) | Monitor, Laptop Standar | Sidebar expanded (264px), topbar sticky, grid KPI 4 kolom, tabel penuh dengan semua kolom tampil, modal ukuran proporsional tengah. |
| **Tablet** (`768px – 1023px`) | iPad, Tablet Android | Sidebar compact (76px ikonik), grid KPI 2 kolom, form terbagi dua kolom, padding konten disesuaikan menjadi 16px. |
| **Mobile** (`< 768px`) | Smartphone | Sidebar berubah menjadi drawer off-canvas dengan backdrop overlay gelap, grid 1 kolom, card informasi mobile-first, tabel dapat digeser horizontal dengan scrollbar lembut, tombol aksi memiliki jarak aman sentuhan jempol. |

---

## 8. Anti-Flicker & Cross-Document View Transitions

Untuk memberikan pengalaman selancar yang semulus Single Page Application (SPA) tanpa kedip putih saat berpindah halaman:
1. **Critical Inline Background:** Pada tag `<head>` layout utama disematkan warna dasar:
   ```html
   <style>
       html, body { background-color: #F3EDE2 !important; }
       @view-transition { navigation: auto; }
   </style>
   ```
2. **Top Page Loader Bar:** Elemen `#top-page-loader` di bagian paling atas viewport memberikan indikator pemuatan halus saat tautan diklik sebelum halaman baru selesai dirender.
3. **Preload Aset CSS:** File stylesheet utama `mbkm-layout.css` dan `mbkm.css` dimuat seawal mungkin dengan penanda versi timestamp untuk mencegah jeda render (*flash of unstyled content*).

---

## 9. Aksesibilitas (WCAG AA Compliance)

1. **Kontras Rasio Teks:** Seluruh teks utama `#252D38` dan secondary `#465160` memiliki rasio kontras $\ge 4.5:1$ terhadap latar belakang `#F3EDE2` dan `#FFFAF2`. Teks pada tombol kuning terang menggunakan warna gelap (`#244568` atau `#765817`), bukan warna putih.
2. **Navigasi Keyboard Penuh:**
   * Tombol `Tab` berpindah secara logis antar elemen interaktif.
   * Indikator fokus terlihat jelas dengan cincin kuning hangat `#E8C66A`.
   * Tombol `Escape` menutup drawer sidebar, popover notifikasi, dan modal dialog.
3. **Label Pembaca Layar (Screen Readers):**
   * Seluruh tombol ikonik memiliki atribut `aria-label` dan `title`.
   * Elemen status dan badge memiliki teks deskriptif (tidak hanya mengandalkan kode warna).
   * Dialog modal memiliki `aria-labelledby` dan `role="dialog"`.

---

## 10. Checklist Penerimaan Desain UI/UX (Acceptance Criteria)

- [ ] **Palet Warna Baku:** Kanvas menggunakan Oat Milk `#F3EDE2`, card Warm White `#FFFAF2`, navigasi Primary Blue `#315A86`, dan aksen Warm Yellow `#E8C66A`.
- [ ] **Tipografi:** Plus Jakarta Sans diterapkan di seluruh teks, heading, tombol, dan tabel.
- [ ] **Sidebar Navigasi:** Lebar 264px (desktop), 76px (tablet), drawer (mobile). Menu aktif berwarna Soft Yellow `#FFF2C9`. Tidak ada kartu profil di sidebar.
- [ ] **Topbar:** Menyediakan breadcrumb, notifikasi popover, avatar inisial, dan fitur *Mode Switch* multi-role.
- [ ] **Standar Tombol:** Semua tombol memiliki border, background warna, hover transform `-2px`, dan accessible label pada tombol icon-only.
- [ ] **Warna Aksi Konsisten:** View berwarna biru lembut, Edit berwarna kuning lembut, Delete berwarna merah lembut di seluruh tabel aplikasi.
- [ ] **Segmented Tabs:** Memiliki status aktif, inaktif, dan hover yang kontras dan nyaman dipandang.
- [ ] **Scroll Internal:** Widget aktivitas di dashboard dibatasi maksimal 3 entri terlihat; widget mahasiswa dibatasi maksimal 4 baris terlihat.
- [ ] **Toast Pop-Up:** Muncul di pojok kanan atas dengan progress bar waktu dan auto-dismiss.
- [ ] **Responsif:** Dapat dioperasikan dengan nyaman pada layar ponsel pintar tanpa elemen yang terpotong secara permanen.
- [ ] **Aksesibilitas & Anti-Flicker:** Navigasi bebas kedip putih dengan outline fokus kuning yang jelas.
