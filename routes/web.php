<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboard;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\MasterDataController;
use App\Http\Controllers\Admin\MasterMahasiswaController;
use App\Http\Controllers\Admin\MasterDosenController;
use App\Http\Controllers\Admin\MasterPembimbingLapanganController;
use App\Http\Controllers\Admin\PengajuanController as AdminPengajuan;
use App\Http\Controllers\Admin\MitraController;
use App\Http\Controllers\Admin\BimbinganController as AdminBimbingan;
use App\Http\Controllers\Admin\LaporanController;
use App\Http\Controllers\Admin\PedomanController;
use App\Http\Controllers\Admin\PeriodeController;
use App\Http\Controllers\Admin\SeminarController as AdminSeminar;
use App\Http\Controllers\Admin\SkKolektifController;
use App\Http\Controllers\Admin\RekapitulasiNilaiController;
use App\Http\Controllers\Mahasiswa\DashboardController as MahasiswaDashboard;
use App\Http\Controllers\Mahasiswa\PengajuanController as MahasiswaPengajuan;
use App\Http\Controllers\Mahasiswa\BimbinganController as MahasiswaBimbingan;
use App\Http\Controllers\Mahasiswa\LogbookController as MahasiswaLogbook;
use App\Http\Controllers\Mahasiswa\DokumenController;
use App\Http\Controllers\Mahasiswa\PenilaianController as MahasiswaPenilaian;
use App\Http\Controllers\Mahasiswa\SeminarController as MahasiswaSeminar;
use App\Http\Controllers\Mahasiswa\AbsensiController as MahasiswaAbsensi;
use App\Http\Controllers\Mahasiswa\MitraController as MahasiswaMitra;
use App\Http\Controllers\Mahasiswa\LaporanKukertaController as MahasiswaLaporanKukerta;
use App\Http\Controllers\Dosen\DashboardController as DosenDashboard;
use App\Http\Controllers\Dosen\BimbinganController as DosenBimbingan;
use App\Http\Controllers\Dosen\LogbookController as DosenLogbook;
use App\Http\Controllers\Dosen\PenilaianController as DosenPenilaian;
use App\Http\Controllers\Dosen\SeminarController as DosenSeminar;
use App\Http\Controllers\Dosen\LaporanKukertaController as DosenLaporanKukerta;
use App\Http\Controllers\Mitra\DashboardController as MitraDashboard;
use App\Http\Controllers\Mitra\PengajuanController as MitraPengajuan;
use App\Http\Controllers\Mitra\PenilaianController as MitraPenilaian;
use App\Http\Controllers\Mitra\LogbookController as MitraLogbook;
use App\Http\Controllers\Pembimbing\DashboardController as PembimbingDashboard;
use App\Http\Controllers\Pembimbing\MahasiswaController as PembimbingMahasiswa;
use App\Http\Controllers\Pembimbing\BimbinganController as PembimbingBimbingan;
use App\Http\Controllers\Pembimbing\AbsensiController as PembimbingAbsensi;
use App\Http\Controllers\Pembimbing\LogbookController as PembimbingLogbook;
use App\Http\Controllers\Pembimbing\PenilaianController as PembimbingPenilaian;
use App\Http\Controllers\Pembimbing\SeminarController as PembimbingSeminar;
use App\Http\Controllers\Mitra\AbsensiController as MitraAbsensi;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\NotifikasiController;
use App\Http\Controllers\Kaprodi\SuratPersetujuanController as KaprodiSuratController;
use App\Http\Controllers\Mahasiswa\SuratResmiController as MahasiswaSuratResmiController;
use App\Http\Controllers\Mahasiswa\SuratPermohonanController as MahasiswaSuratPermohonanController;
use Illuminate\Http\Request;

// ============ AUTH ============
Route::get('/', fn() => redirect()->route('login'));
Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login');
Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:5,1')->name('login.post');
Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

// ============ DASHBOARD REDIRECT ============
Route::get('/dashboard', function () {
    $role = auth()->user()->activeRole();
    return match($role) {
        'superadmin', 'admin' => redirect()->route('admin.dashboard'),
        'mahasiswa'           => redirect()->route('mahasiswa.dashboard'),
        'dosen'               => redirect()->route('dosen.dashboard'),
        'mitra'               => redirect()->route('mitra.dashboard'),
        'pembimbing_lapangan'=> redirect()->route('pembimbing.dashboard'),
        'kaprodi'             => redirect()->route('kaprodi.dashboard'),
        default               => redirect('/'),
    };
})->middleware('auth')->name('dashboard');

Route::post('/mode/switch', function (Request $request) {
    $user = auth()->user();
    $role = $request->input('role');

    abort_unless($role && $user->hasRoleAccess($role), 403, 'Mode tidak tersedia untuk akun ini.');

    $request->session()->put('active_role', $role);

    return redirect()->route('dashboard')->with('success', 'Mode aktif diubah menjadi ' . $user->roleLabel($role) . '.');
})->middleware('auth')->name('mode.switch');

// ============ ADMIN ============
Route::prefix('admin')->middleware(['auth', 'role:admin,superadmin'])->name('admin.')->group(function () {
    Route::get('/dashboard', [AdminDashboard::class, 'index'])->name('dashboard');
    Route::resource('users', UserController::class);
    Route::get('/master-data', [MasterDataController::class, 'index'])->name('master.index');
    Route::get('/master-data/referensi/{type}', [MasterDataController::class, 'reference'])->name('master.reference.index');
    Route::post('/master-data/referensi/{type}', [MasterDataController::class, 'storeReference'])->name('master.reference.store');
    Route::put('/master-data/referensi/{type}/{id}', [MasterDataController::class, 'updateReference'])->name('master.reference.update');
    Route::delete('/master-data/referensi/{type}/{id}', [MasterDataController::class, 'destroyReference'])->name('master.reference.destroy');
    Route::get('/master-data/mahasiswa/template', [MasterMahasiswaController::class, 'template'])->name('master.mahasiswa.template');
    Route::get('/master-data/mahasiswa/template-xlsx', [MasterMahasiswaController::class, 'templateXlsx'])->name('master.mahasiswa.template-xlsx');
    Route::get('/master-data/mahasiswa/export', [MasterMahasiswaController::class, 'export'])->name('master.mahasiswa.export');
    Route::post('/master-data/mahasiswa/import', [MasterMahasiswaController::class, 'import'])->name('master.mahasiswa.import');
    Route::resource('/master-data/mahasiswa', MasterMahasiswaController::class)->names('master.mahasiswa');
    Route::get('/master-data/dosen/template', [MasterDosenController::class, 'template'])->name('master.dosen.template');
    Route::get('/master-data/dosen/template-xlsx', [MasterDosenController::class, 'templateXlsx'])->name('master.dosen.template-xlsx');
    Route::get('/master-data/dosen/export', [MasterDosenController::class, 'export'])->name('master.dosen.export');
    Route::post('/master-data/dosen/import', [MasterDosenController::class, 'import'])->name('master.dosen.import');
    Route::resource('/master-data/dosen', MasterDosenController::class)->names('master.dosen');
    Route::resource('/master-data/pembimbing-lapangan', MasterPembimbingLapanganController::class)->parameters(['pembimbing-lapangan' => 'pembimbing'])->names('master.pembimbing');
    Route::get('/pengajuan', [AdminPengajuan::class, 'index'])->name('pengajuan.index');
    Route::get('/pengajuan/{id}', [AdminPengajuan::class, 'show'])->name('pengajuan.show');
    Route::post('/pengajuan/{id}/status', [AdminPengajuan::class, 'updateStatus'])->name('pengajuan.status');
    Route::delete('/pengajuan/{id}', [AdminPengajuan::class, 'destroy'])->name('pengajuan.destroy');
    Route::post('/pengajuan/{id}/dokumen', [AdminPengajuan::class, 'updateDokumenStatus'])->name('pengajuan.dokumen.status');
    Route::get('/dokumen/{dokumen}/preview', [AdminPengajuan::class, 'previewDokumen'])->name('dokumen.preview');
    Route::get('/dokumen/{dokumen}/download', [AdminPengajuan::class, 'downloadDokumen'])->name('dokumen.download');
    Route::delete('/dokumen/{dokumen}', [AdminPengajuan::class, 'destroyDokumen'])->name('dokumen.destroy');
    Route::post('/pengajuan/{id}/seminar', [AdminPengajuan::class, 'scheduleSeminar'])->name('pengajuan.seminar');
    Route::get('/seminar', [AdminSeminar::class, 'index'])->name('seminar.index');
    Route::get('/seminar/kelayakan/{kelayakan}/{type}/file', [AdminSeminar::class, 'file'])->name('seminar.file');
    Route::post('/seminar/{id}/schedule', [AdminSeminar::class, 'schedule'])->name('seminar.schedule');
    Route::post('/seminar/{id}/nilai-seminar', [AdminSeminar::class, 'storeSeminarScore'])->name('seminar.nilai-seminar');
    Route::post('/seminar/{id}/reject', [AdminSeminar::class, 'reject'])->name('seminar.reject');
    Route::post('/seminar/{id}/cancel', [AdminSeminar::class, 'cancel'])->name('seminar.cancel');
    Route::post('/pengajuan/{id}/dosen', [AdminPengajuan::class, 'assignDosen'])->name('pengajuan.dosen');
    Route::post('/pengajuan/{id}/mitra', [AdminPengajuan::class, 'assignMitra'])->name('pengajuan.mitra');
    Route::get('/pengajuan/{id}/surat/keterangan', [\App\Http\Controllers\Admin\SuratController::class, 'generateSkIndividual'])->name('pengajuan.surat.keterangan');
    Route::get('/pengajuan/{id}/surat/seminar', [\App\Http\Controllers\Admin\SuratController::class, 'generateSkSeminar'])->name('pengajuan.surat.seminar');
    Route::post('/surat/sk-kolektif', [\App\Http\Controllers\Admin\SuratController::class, 'generateSkKolektif'])->name('surat.sk.kolektif');
    Route::get('/sk-kolektif', [SkKolektifController::class, 'index'])->name('sk-kolektif.index');
    Route::post('/sk-kolektif', [SkKolektifController::class, 'store'])->name('sk-kolektif.store');
    Route::get('/sk-kolektif/penempatan', [SkKolektifController::class, 'penempatan'])->name('sk-kolektif.penempatan');
    Route::get('/sk-kolektif/template-penugasan', [SkKolektifController::class, 'templatePenugasan'])->name('sk-kolektif.template-penugasan');
    Route::get('/sk-kolektif/template-penugasan-xlsx', [SkKolektifController::class, 'templatePenugasanXlsx'])->name('sk-kolektif.template-penugasan-xlsx');
    Route::post('/sk-kolektif/import-penugasan', [SkKolektifController::class, 'importPenugasan'])->name('sk-kolektif.import-penugasan');
    Route::get('/mitra/{mitra}/mou', [MitraController::class, 'mou'])->name('mitra.mou');
    Route::resource('mitra', MitraController::class);
    Route::post('/periode/{periode}/activate', [PeriodeController::class, 'activate'])->name('periode.activate');
    Route::resource('periode', PeriodeController::class)->except(['show']);
    Route::resource('pedoman', PedomanController::class)->except(['show']);
    Route::get('/laporan', [LaporanController::class, 'index'])->name('laporan.index');
    Route::get('/laporan/export', [LaporanController::class, 'export'])->name('laporan.export');
    Route::get('/laporan/kukerta/{laporan}/{type}/{index?}', [LaporanController::class, 'kukertaFile'])->name('laporan.kukerta.file');
    Route::get('/rekapitulasi-nilai', [RekapitulasiNilaiController::class, 'index'])->name('rekapitulasi-nilai.index');
    Route::get('/rekapitulasi-nilai/export/csv', [RekapitulasiNilaiController::class, 'exportCsv'])->name('rekapitulasi-nilai.export.csv');
    Route::get('/rekapitulasi-nilai/export/xlsx', [RekapitulasiNilaiController::class, 'exportXlsx'])->name('rekapitulasi-nilai.export.xlsx');
});

Route::middleware('auth')->group(function () {
    Route::get('/pedoman', [PedomanController::class, 'index'])->name('pedoman.index');
    Route::get('/pedoman/{pedoman}', [PedomanController::class, 'show'])->name('pedoman.show');
    Route::get('/pedoman/{pedoman}/preview', [PedomanController::class, 'preview'])->name('pedoman.preview');
    Route::get('/pedoman/{pedoman}/download', [PedomanController::class, 'download'])->name('pedoman.download');
});

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
    Route::get('/notifikasi', [NotifikasiController::class, 'index'])->name('notifikasi.index');
    Route::get('/notifikasi/{notifikasi}/read', [NotifikasiController::class, 'read'])->name('notifikasi.read');
    Route::post('/notifikasi/read-all', [NotifikasiController::class, 'readAll'])->name('notifikasi.read-all');
    Route::delete('/notifikasi/delete-all', [NotifikasiController::class, 'destroyAll'])->name('notifikasi.destroy-all');
    Route::delete('/notifikasi/{notifikasi}', [NotifikasiController::class, 'destroy'])->name('notifikasi.destroy');
    Route::get('/logbook/{logbook}/bukti/preview', [\App\Http\Controllers\LogbookBuktiController::class, 'preview'])->name('logbook.bukti.preview');
    Route::get('/logbook/{logbook}/lampiran/preview', [\App\Http\Controllers\LogbookLampiranController::class, 'preview'])->name('logbook.lampiran.preview');
    Route::get('/seminar/kelayakan/{kelayakan}/dokumen/{documentKey}/preview', [\App\Http\Controllers\KelayakanSeminarDocumentController::class, 'preview'])->name('seminar.kelayakan.document.preview');
    Route::get('/seminar/kelayakan/{kelayakan}/dokumen/{documentKey}/download', [\App\Http\Controllers\KelayakanSeminarDocumentController::class, 'download'])->name('seminar.kelayakan.document.download');
    Route::get('/seminar/kelayakan-archive/{archive}/dokumen/{documentKey}/preview', [\App\Http\Controllers\KelayakanSeminarDocumentController::class, 'previewArchive'])->name('seminar.kelayakan.archive.preview');
    Route::get('/seminar/kelayakan-archive/{archive}/dokumen/{documentKey}/download', [\App\Http\Controllers\KelayakanSeminarDocumentController::class, 'downloadArchive'])->name('seminar.kelayakan.archive.download');
});

// ============ MAHASISWA ============
Route::prefix('mahasiswa')->middleware(['auth', 'role:mahasiswa'])->name('mahasiswa.')->group(function () {
    Route::get('/dashboard', [MahasiswaDashboard::class, 'index'])->name('dashboard');
    Route::get('/pengajuan/sk-magang', [MahasiswaPengajuan::class, 'createSk'])->name('pengajuan.sk.create');
    Route::resource('pengajuan', MahasiswaPengajuan::class)->only(['index', 'create', 'store', 'show', 'edit', 'update']);
    Route::post('/pengajuan/{pengajuan}/cancel', [MahasiswaPengajuan::class, 'cancel'])->name('pengajuan.cancel');
    Route::get('/mitra', [MahasiswaMitra::class, 'index'])->name('mitra.index');
    Route::get('/seminar', [MahasiswaSeminar::class, 'index'])->name('seminar.index');
    Route::post('/seminar', [MahasiswaSeminar::class, 'store'])->name('seminar.store');
    Route::get('/seminar/{pengajuanId}/kelayakan', [MahasiswaSeminar::class, 'createKelayakan'])->name('seminar.kelayakan.create');
    Route::post('/seminar/{pengajuanId}/kelayakan', [MahasiswaSeminar::class, 'storeKelayakan'])->name('seminar.kelayakan.store');
    Route::get('/seminar/kelayakan/{kelayakanId}/{type}/file', [MahasiswaSeminar::class, 'file'])->name('seminar.kelayakan.file');
    Route::post('/seminar/{pengajuanId}/cancel', [MahasiswaSeminar::class, 'cancel'])->name('seminar.cancel');
    Route::get('/seminar/{pengajuanId}/surat', [MahasiswaSeminar::class, 'downloadSurat'])->name('seminar.surat');
    Route::get('/logbook', [MahasiswaPengajuan::class, 'needsActivePengajuan'])->defaults('feature', 'Logbook')->name('logbook.info');
    Route::get('/logbook/{pengajuanId}', [MahasiswaLogbook::class, 'index'])->name('logbook.index');
    Route::post('/logbook/{pengajuanId}', [MahasiswaLogbook::class, 'store'])->name('logbook.store');
    Route::get('/logbook/item/{logbook}/edit', [MahasiswaLogbook::class, 'edit'])->name('logbook.edit');
    Route::put('/logbook/item/{logbook}', [MahasiswaLogbook::class, 'update'])->name('logbook.update');
    Route::delete('/logbook/item/{logbook}', [MahasiswaLogbook::class, 'destroy'])->name('logbook.destroy');
    Route::get('/logbook/{pengajuanId}/export', [MahasiswaLogbook::class, 'export'])->name('logbook.export');
    Route::get('/logbook/foto/{logbook}/preview', [MahasiswaLogbook::class, 'previewFoto'])->name('logbook.foto.preview');
    Route::get('/absensi', [MahasiswaAbsensi::class, 'index'])->name('absensi.index');
    Route::post('/absensi', [MahasiswaAbsensi::class, 'store'])->name('absensi.store');
    Route::get('/absensi/{absensi}/preview', [MahasiswaAbsensi::class, 'preview'])->name('absensi.preview');
    Route::get('/bimbingan', [MahasiswaBimbingan::class, 'index'])->name('bimbingan.index');
    Route::get('/bimbingan/create', [MahasiswaBimbingan::class, 'create'])->name('bimbingan.create');
    Route::post('/bimbingan', [MahasiswaBimbingan::class, 'store'])->name('bimbingan.store');
    Route::get('/bimbingan/{bimbingan}', [MahasiswaBimbingan::class, 'show'])->name('bimbingan.show');
    Route::get('/bimbingan/{bimbingan}/download', [MahasiswaBimbingan::class, 'download'])->name('bimbingan.download');
    Route::delete('/bimbingan/{bimbingan}', [MahasiswaBimbingan::class, 'destroy'])->name('bimbingan.destroy');
    Route::get('/dokumen', [MahasiswaPengajuan::class, 'needsActivePengajuan'])->defaults('feature', 'Dokumen')->name('dokumen.info');
    Route::get('/dokumen/{pengajuanId}', [DokumenController::class, 'index'])->name('dokumen.index');
    Route::post('/dokumen/{pengajuanId}', [DokumenController::class, 'store'])->name('dokumen.store');
    Route::put('/dokumen/file/{dokumenId}', [DokumenController::class, 'update'])->name('dokumen.update');
    Route::delete('/dokumen/file/{dokumenId}', [DokumenController::class, 'destroy'])->name('dokumen.destroy');
    Route::get('/dokumen/file/{dokumenId}/preview', [DokumenController::class, 'preview'])->name('dokumen.preview');
    Route::get('/dokumen/file/{dokumenId}/download', [DokumenController::class, 'download'])->name('dokumen.download');
    Route::get('/surat', [MahasiswaPengajuan::class, 'needsActivePengajuan'])->defaults('feature', 'Surat/Download Surat')->name('surat.info');
    Route::get('/penilaian', [MahasiswaPengajuan::class, 'needsActivePengajuan'])->defaults('feature', 'Penilaian')->name('penilaian.info');
    Route::get('/penilaian/{pengajuanId}', [MahasiswaPenilaian::class, 'show'])->name('penilaian.show');
    Route::get('/penilaian/{pengajuanId}/{type}/file', [MahasiswaPenilaian::class, 'file'])->name('penilaian.file');
    Route::get('/laporan-kukerta', [MahasiswaLaporanKukerta::class, 'index'])->name('laporan-kukerta.index');
    Route::post('/laporan-kukerta', [MahasiswaLaporanKukerta::class, 'store'])->name('laporan-kukerta.store');
    Route::put('/laporan-kukerta/{laporan}', [MahasiswaLaporanKukerta::class, 'update'])->name('laporan-kukerta.update');
    Route::get('/laporan-kukerta/{laporan}/{type}/{index?}', [MahasiswaLaporanKukerta::class, 'file'])->name('laporan-kukerta.file');
});

// ============ DOSEN ============
Route::prefix('dosen')->middleware(['auth', 'role:dosen'])->name('dosen.')->group(function () {
    Route::get('/dashboard', [DosenDashboard::class, 'index'])->name('dashboard');
    Route::get('/bimbingan', [DosenBimbingan::class, 'index'])->name('bimbingan.index');
    Route::get('/bimbingan/{pengajuanId}/detail', [DosenBimbingan::class, 'show'])->name('bimbingan.show');
    Route::get('/bimbingan/{pengajuanId}/formal', [DosenBimbingan::class, 'formalIndex'])->name('bimbingan.formal.index');
    Route::get('/bimbingan/formal/{bimbingan}', [DosenBimbingan::class, 'formalShow'])->name('bimbingan.formal.show');
    Route::get('/bimbingan/formal/{bimbingan}/file', [DosenBimbingan::class, 'file'])->name('bimbingan.formal.file');
    Route::post('/bimbingan/formal/{bimbingan}/reply', [DosenBimbingan::class, 'reply'])->name('bimbingan.formal.reply');
    Route::get('/logbook', [DosenLogbook::class, 'index'])->name('logbook.index');
    Route::get('/logbook/{pengajuanId}', [DosenLogbook::class, 'show'])->name('logbook.show');
    Route::post('/logbook/{id}/validasi', [DosenLogbook::class, 'validasi'])->name('logbook.validasi');
    Route::get('/logbook/{pengajuanId}/export', [DosenLogbook::class, 'export'])->name('logbook.export');
    Route::get('/logbook/foto/{logbook}/preview', [DosenLogbook::class, 'previewFoto'])->name('logbook.foto.preview');
    Route::get('/seminar', [DosenSeminar::class, 'index'])->name('seminar.index');
    Route::get('/seminar/kelayakan/{kelayakan}', [DosenSeminar::class, 'show'])->name('seminar.show');
    Route::post('/seminar/kelayakan/{kelayakan}/validasi', [DosenSeminar::class, 'validasi'])->name('seminar.validasi');
    Route::get('/seminar/kelayakan/{kelayakan}/{type}/file', [DosenSeminar::class, 'file'])->name('seminar.file');
    Route::get('/seminar/kelayakan/{kelayakan}', [DosenSeminar::class, 'show'])->name('seminar.show');
    Route::post('/seminar/kelayakan/{kelayakan}/validasi', [DosenSeminar::class, 'validasi'])->name('seminar.validasi');
    Route::get('/seminar/kelayakan/{kelayakan}/{type}/file', [DosenSeminar::class, 'file'])->name('seminar.file');
    Route::get('/penilaian', [DosenPenilaian::class, 'index'])->name('penilaian.index');
    Route::get('/penilaian/{pengajuanId}', [DosenPenilaian::class, 'create'])->name('penilaian.create');
    Route::get('/penilaian/{pengajuanId}/file', [DosenPenilaian::class, 'file'])->name('penilaian.file');
    Route::post('/penilaian/{pengajuanId}', [DosenPenilaian::class, 'store'])->name('penilaian.store');
    Route::get('/laporan-kukerta', [DosenLaporanKukerta::class, 'index'])->name('laporan-kukerta.index');
    Route::get('/laporan-kukerta/{laporan}', [DosenLaporanKukerta::class, 'show'])->name('laporan-kukerta.show');
    Route::get('/laporan-kukerta/{laporan}/{type}/{index?}', [DosenLaporanKukerta::class, 'file'])->name('laporan-kukerta.file');
});

// ============ MITRA ============
Route::prefix('pembimbing-lapangan')->middleware(['auth', 'role:pembimbing_lapangan'])->name('pembimbing.')->group(function () {
    Route::get('/dashboard', [PembimbingDashboard::class, 'index'])->name('dashboard');
    Route::get('/mahasiswa', [PembimbingMahasiswa::class, 'index'])->name('mahasiswa.index');
    Route::get('/mahasiswa/{pengajuanId}', [PembimbingMahasiswa::class, 'show'])->name('mahasiswa.show');
    Route::get('/bimbingan', [PembimbingBimbingan::class, 'index'])->name('bimbingan.index');
    Route::get('/bimbingan/{pengajuanId}/formal', [PembimbingBimbingan::class, 'formalIndex'])->name('bimbingan.formal.index');
    Route::get('/bimbingan/formal/{bimbingan}', [PembimbingBimbingan::class, 'formalShow'])->name('bimbingan.formal.show');
    Route::get('/bimbingan/formal/{bimbingan}/file', [PembimbingBimbingan::class, 'file'])->name('bimbingan.formal.file');
    Route::post('/bimbingan/formal/{bimbingan}/reply', [PembimbingBimbingan::class, 'reply'])->name('bimbingan.formal.reply');
    Route::get('/absensi', [PembimbingAbsensi::class, 'index'])->name('absensi.index');
    Route::post('/absensi/{absensi}/validasi', [PembimbingAbsensi::class, 'validasi'])->name('absensi.validasi');
    Route::get('/absensi/{absensi}/preview', [PembimbingAbsensi::class, 'preview'])->name('absensi.preview');
    Route::get('/logbook', [PembimbingLogbook::class, 'index'])->name('logbook.index');
    Route::get('/logbook/{pengajuanId}', [PembimbingLogbook::class, 'show'])->name('logbook.show');
    Route::post('/logbook/{id}/validasi', [PembimbingLogbook::class, 'validasi'])->name('logbook.validasi');
    Route::get('/logbook/foto/{logbook}/preview', [PembimbingLogbook::class, 'previewFoto'])->name('logbook.foto.preview');
    Route::get('/seminar', [PembimbingSeminar::class, 'index'])->name('seminar.index');
    Route::get('/seminar/kelayakan/{kelayakan}', [PembimbingSeminar::class, 'show'])->name('seminar.show');
    Route::post('/seminar/kelayakan/{kelayakan}/validasi', [PembimbingSeminar::class, 'validasi'])->name('seminar.validasi');
    Route::get('/seminar/kelayakan/{kelayakan}/{type}/file', [PembimbingSeminar::class, 'file'])->name('seminar.file');
    Route::get('/seminar', [PembimbingSeminar::class, 'index'])->name('seminar.index');
    Route::get('/seminar/kelayakan/{kelayakan}', [PembimbingSeminar::class, 'show'])->name('seminar.show');
    Route::post('/seminar/kelayakan/{kelayakan}/validasi', [PembimbingSeminar::class, 'validasi'])->name('seminar.validasi');
    Route::get('/seminar/kelayakan/{kelayakan}/{type}/file', [PembimbingSeminar::class, 'file'])->name('seminar.file');
    Route::get('/penilaian', [PembimbingPenilaian::class, 'index'])->name('penilaian.index');
    Route::get('/penilaian/{pengajuanId}', [PembimbingPenilaian::class, 'create'])->name('penilaian.create');
    Route::get('/penilaian/{pengajuanId}/file', [PembimbingPenilaian::class, 'file'])->name('penilaian.file');
    Route::post('/penilaian/{pengajuanId}', [PembimbingPenilaian::class, 'store'])->name('penilaian.store');
});
Route::prefix('mitra')->middleware(['auth', 'role:mitra'])->name('mitra.')->group(function () {
    Route::get('/dashboard', [MitraDashboard::class, 'index'])->name('dashboard');
    Route::get('/pengajuan', [MitraPengajuan::class, 'index'])->name('pengajuan.index');
    Route::get('/pengajuan/{pengajuanId}', [MitraPengajuan::class, 'show'])->name('pengajuan.show');
    Route::get('/pic', [MitraPengajuan::class, 'pic'])->name('pic.index');
    Route::get('/absensi', [MitraAbsensi::class, 'index'])->name('absensi.index');
    Route::post('/absensi/{absensi}/validasi', [MitraAbsensi::class, 'validasi'])->name('absensi.validasi');
    Route::get('/absensi/{absensi}/preview', [MitraAbsensi::class, 'preview'])->name('absensi.preview');
    Route::get('/logbook', [MitraLogbook::class, 'index'])->name('logbook.index');
    Route::get('/logbook/{pengajuanId}', [MitraLogbook::class, 'show'])->name('logbook.show');
    Route::get('/logbook', [MitraLogbook::class, 'index'])->name('logbook.index');
    Route::get('/logbook/{pengajuanId}', [MitraLogbook::class, 'show'])->name('pengajuan.show');
    Route::post('/logbook/{id}/validasi', [MitraLogbook::class, 'validasi'])->name('logbook.validasi');
    Route::get('/logbook/foto/{logbook}/preview', [MitraLogbook::class, 'previewFoto'])->name('logbook.foto.preview');
    Route::get('/penilaian', [MitraPenilaian::class, 'index'])->name('penilaian.index');
    Route::get('/penilaian/{pengajuanId}', [MitraPenilaian::class, 'create'])->name('penilaian.create');
    Route::post('/penilaian/{pengajuanId}', [MitraPenilaian::class, 'store'])->name('penilaian.store');
});

// ============ KAPRODI PERSATUAN SURAT ============
Route::prefix('kaprodi')->middleware(['auth', 'role:kaprodi'])->name('kaprodi.')->group(function () {
    Route::get('/profil', [\App\Http\Controllers\Kaprodi\ProfilController::class, 'edit'])->name('profil.edit');
    Route::put('/profil', [\App\Http\Controllers\Kaprodi\ProfilController::class, 'update'])->name('profil.update');
    Route::get('/dashboard', [KaprodiSuratController::class, 'dashboard'])->name('dashboard');
    Route::get('/persetujuan', [KaprodiSuratController::class, 'index'])->name('persetujuan.index');
    Route::get('/persetujuan/riwayat', [KaprodiSuratController::class, 'history'])->name('persetujuan.history');
    Route::get('/persetujuan/{id}', [KaprodiSuratController::class, 'show'])->name('persetujuan.show');
    Route::post('/persetujuan/{id}/approve', [KaprodiSuratController::class, 'approve'])->name('persetujuan.approve');
    Route::post('/persetujuan/{id}/reject', [KaprodiSuratController::class, 'reject'])->name('persetujuan.reject');
    Route::get('/persetujuan/{id}/preview', [KaprodiSuratController::class, 'previewPreliminaryPdf'])->name('persetujuan.preview');
});

// ============ MAHASISWA SURAT PERMOHONAN MAGANG & SURAT RESMI DOWNLOAD ============
Route::prefix('mahasiswa')->middleware(['auth', 'role:mahasiswa'])->name('mahasiswa.')->group(function () {
    // Surat Permohonan Magang (Stage 3: Workflow Mandiri Mahasiswa → Kaprodi)
    Route::get('/surat-permohonan', [MahasiswaSuratPermohonanController::class, 'index'])->name('surat-permohonan.index');
    Route::get('/surat-permohonan/create', [MahasiswaSuratPermohonanController::class, 'create'])->name('surat-permohonan.create');
    Route::post('/surat-permohonan', [MahasiswaSuratPermohonanController::class, 'store'])->name('surat-permohonan.store');
    Route::get('/surat-permohonan/{id}', [MahasiswaSuratPermohonanController::class, 'show'])->name('surat-permohonan.show');

    // Unduh / pratinjau PDF final surat resmi yang sudah terbit
    Route::get('/surat-resmi/{id}/download', [MahasiswaSuratResmiController::class, 'download'])->name('surat-resmi.download');
    Route::get('/surat-resmi/{id}/preview', [MahasiswaSuratResmiController::class, 'preview'])->name('surat-resmi.preview');
});
