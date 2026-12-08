<!-- MODAL PANDUAN & TUTORIAL SISTEM (SEMUA ROLE) -->
<div class="modal fade" id="modalTutorial" tabindex="-1" aria-labelledby="modalTutorialLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content" style="background-color: #FFFAF2; border: 1px solid #DDD5C8; border-radius: 16px; box-shadow: 0 12px 36px rgba(0,0,0,0.18);">
            <div class="modal-header border-bottom" style="border-color: #DDD5C8 !important; padding: 18px 24px;">
                <div class="d-flex align-items-center gap-3">
                    <div style="width: 42px; height: 42px; background: #FFF2C9; border: 1px solid #E8C66A; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 1.25rem; color: #244568; flex-shrink: 0;">
                        <i class="bi bi-compass-fill"></i>
                    </div>
                    <div>
                        <h5 class="modal-title fw-bold mb-0" id="modalTutorialLabel" style="color: #244568;">Panduan & Tutorial Sistem</h5>
                        <div class="text-muted small">Pelajari fitur utama dan alur penggunaan sistem LINTAS</div>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>

            <div class="modal-body p-4">
                <!-- Banner Tur Interaktif -->
                <div class="p-3 mb-4 rounded-3 d-flex flex-wrap justify-content-between align-items-center gap-3" style="background-color: #244568; color: #FFFFFF; border-radius: 12px;">
                    <div>
                        <div class="fw-bold mb-1" style="font-size: 0.98rem;"><i class="bi bi-lightbulb-fill text-warning me-2"></i>Ingin Coba Tur Interaktif?</div>
                        <div style="color: rgba(255, 255, 255, 0.85); font-size: 0.84rem;">Sistem akan memandu dan menyorot langsung elemen penting pada layar Anda langkah demi langkah.</div>
                    </div>
                    <button type="button" class="btn btn-sm text-nowrap" style="background-color: #E8C66A; color: #244568; font-weight: 700; border-radius: 8px; padding: 7px 16px;" onclick="window.startMbkmProductTour ? window.startMbkmProductTour() : window.startMbkmTour()">
                        <i class="bi bi-play-circle-fill me-1"></i> Mulai Tur Interaktif Sekarang
                    </button>
                </div>

                @php
                    $roleCurrent = auth()->user()->activeRole();
                @endphp

                @if($roleCurrent === 'mahasiswa')
                    <!-- PANDUAN ROLE MAHASISWA -->
                    <div class="mb-3">
                        <span class="badge" style="background: #FFF2C9; color: #244568; border: 1px solid #E8C66A; font-weight: 600; font-size: 0.8rem; padding: 5px 12px; border-radius: 99px;">
                            <i class="bi bi-mortarboard-fill me-1"></i> Alur Magang Mahasiswa
                        </span>
                    </div>

                    <div class="tutorial-step-card d-flex align-items-start gap-3">
                        <div class="tutorial-step-num">1</div>
                        <div class="flex-grow-1">
                            <h6 class="fw-bold mb-1" style="color: #244568;">Pengajuan Magang</h6>
                            <p class="text-muted small mb-0">Buka menu <strong>Pengajuan Magang &gt; Pengajuan</strong>. Klik <em>"Ajukan Magang"</em>, lengkapi formulir pendaftaran mitra, dan unggah berkas yang disyaratkan. Pantau status pengajuan hingga disetujui fakultas dan SK Magang diterbitkan.</p>
                        </div>
                    </div>

                    <div class="tutorial-step-card d-flex align-items-start gap-3">
                        <div class="tutorial-step-num">2</div>
                        <div class="flex-grow-1">
                            <h6 class="fw-bold mb-1" style="color: #244568;">Pelaksanaan & Kegiatan Magang</h6>
                            <p class="text-muted small mb-0">Setelah SK terbit dan magang berjalan, buka menu <strong>Kegiatan Magang</strong> untuk mengisi <strong>Diary Magang harian/mingguan</strong> dengan bukti foto/PDF, mengisi <strong>Absensi Magang</strong> harian, serta melakukan konsultasi dan bimbingan bersama dosen pembimbing.</p>
                        </div>
                    </div>

                    <div class="tutorial-step-card d-flex align-items-start gap-3">
                        <div class="tutorial-step-num">3</div>
                        <div class="flex-grow-1">
                            <h6 class="fw-bold mb-1" style="color: #244568;">Pendaftaran & Seminar Magang</h6>
                            <p class="text-muted small mb-0">Menjelang akhir magang, masuk ke menu <strong>Laporan Magang / Kukerta &gt; Seminar Magang</strong>. Unggah berkas persyaratan kelayakan seminar. Setelah diverifikasi layak oleh admin, Anda akan menerima jadwal seminar resmi.</p>
                        </div>
                    </div>

                    <div class="tutorial-step-card d-flex align-items-start gap-3">
                        <div class="tutorial-step-num">4</div>
                        <div class="flex-grow-1">
                            <h6 class="fw-bold mb-1" style="color: #244568;">Nilai & Laporan Magang / Kukerta</h6>
                            <p class="text-muted small mb-0">Setelah seminar, unggah laporan akhir yang telah disempurnakan pada menu <strong>Laporan Magang / Kukerta</strong>. Periksa rekapitulasi nilai akhir dari dosen dan pembimbing lapangan pada menu <strong>Nilai</strong>.</p>
                        </div>
                    </div>

                @elseif(in_array($roleCurrent, ['admin', 'superadmin']))
                    <!-- PANDUAN ROLE ADMIN -->
                    <div class="mb-3">
                        <span class="badge" style="background: #FFF2C9; color: #244568; border: 1px solid #E8C66A; font-weight: 600; font-size: 0.8rem; padding: 5px 12px; border-radius: 99px;">
                            <i class="bi bi-shield-lock-fill me-1"></i> Panduan Pengelolaan Admin Fakultas
                        </span>
                    </div>

                    <div class="tutorial-step-card d-flex align-items-start gap-3">
                        <div class="tutorial-step-num">1</div>
                        <div class="flex-grow-1">
                            <h6 class="fw-bold mb-1" style="color: #244568;">Verifikasi Pengajuan & SK Magang</h6>
                            <p class="text-muted small mb-0">Periksa pengajuan baru mahasiswa pada menu <strong>Magang &gt; Pengajuan</strong>. Lakukan persetujuan berkas, penugasan dosen pembimbing, dan penerbitan SK Magang (kolektif maupun perorangan).</p>
                        </div>
                    </div>

                    <div class="tutorial-step-card d-flex align-items-start gap-3">
                        <div class="tutorial-step-num">2</div>
                        <div class="flex-grow-1">
                            <h6 class="fw-bold mb-1" style="color: #244568;">Penjadwalan & Kelayakan Seminar</h6>
                            <p class="text-muted small mb-0">Pada menu <strong>Akademik &gt; Seminar Magang</strong>, verifikasi berkas kelayakan seminar mahasiswa, lalu tetapkan tanggal, jam, dan ruangan pelaksanaan seminar magang.</p>
                        </div>
                    </div>

                    <div class="tutorial-step-card d-flex align-items-start gap-3">
                        <div class="tutorial-step-num">3</div>
                        <div class="flex-grow-1">
                            <h6 class="fw-bold mb-1" style="color: #244568;">Rekapitulasi Nilai & Laporan</h6>
                            <p class="text-muted small mb-0">Pantau kelengkapan nilai dari dosen dan pembimbing lapangan pada menu <strong>Rekapitulasi Nilai</strong>, cetak berita acara, dan pantau sebaran laporan magang.</p>
                        </div>
                    </div>

                    <div class="tutorial-step-card d-flex align-items-start gap-3">
                        <div class="tutorial-step-num">4</div>
                        <div class="flex-grow-1">
                            <h6 class="fw-bold mb-1" style="color: #244568;">Manajemen Master Data & Periode</h6>
                            <p class="text-muted small mb-0">Kelola akun pengguna, data mitra, master mahasiswa/dosen, serta aktifkan periode pendaftaran magang pada menu <strong>Data Master</strong> dan <strong>Periode</strong>.</p>
                        </div>
                    </div>

                @elseif($roleCurrent === 'dosen')
                    <!-- PANDUAN ROLE DOSEN -->
                    <div class="mb-3">
                        <span class="badge" style="background: #FFF2C9; color: #244568; border: 1px solid #E8C66A; font-weight: 600; font-size: 0.8rem; padding: 5px 12px; border-radius: 99px;">
                            <i class="bi bi-person-video3 me-1"></i> Panduan Dosen Pembimbing
                        </span>
                    </div>

                    <div class="tutorial-step-card d-flex align-items-start gap-3">
                        <div class="tutorial-step-num">1</div>
                        <div class="flex-grow-1">
                            <h6 class="fw-bold mb-1" style="color: #244568;">Mahasiswa Bimbingan & Catatan Bimbingan</h6>
                            <p class="text-muted small mb-0">Buka menu <strong>Mahasiswa Bimbingan</strong> untuk melihat daftar mahasiswa yang Anda bimbing dan memberikan catatan/arahan pada riwayat bimbingan.</p>
                        </div>
                    </div>

                    <div class="tutorial-step-card d-flex align-items-start gap-3">
                        <div class="tutorial-step-num">2</div>
                        <div class="flex-grow-1">
                            <h6 class="fw-bold mb-1" style="color: #244568;">Review & Validasi Diary Magang</h6>
                            <p class="text-muted small mb-0">Pantau keaktifan mahasiswa melalui menu <strong>Diary Magang</strong>. Periksa uraian kegiatan mingguan dan bukti dokumen yang dilampirkan mahasiswa.</p>
                        </div>
                    </div>

                    <div class="tutorial-step-card d-flex align-items-start gap-3">
                        <div class="tutorial-step-num">3</div>
                        <div class="flex-grow-1">
                            <h6 class="fw-bold mb-1" style="color: #244568;">Seminar Magang & Penilaian</h6>
                            <p class="text-muted small mb-0">Hadiri seminar magang mahasiswa sesuai jadwal pada menu <strong>Seminar Magang</strong>, lalu isi form evaluasi nilai akademik pada menu <strong>Penilaian</strong>.</p>
                        </div>
                    </div>

                @elseif($roleCurrent === 'pembimbing_lapangan')
                    <!-- PANDUAN ROLE PEMBIMBING LAPANGAN -->
                    <div class="mb-3">
                        <span class="badge" style="background: #FFF2C9; color: #244568; border: 1px solid #E8C66A; font-weight: 600; font-size: 0.8rem; padding: 5px 12px; border-radius: 99px;">
                            <i class="bi bi-person-badge-fill me-1"></i> Panduan Pembimbing Lapangan
                        </span>
                    </div>

                    <div class="tutorial-step-card d-flex align-items-start gap-3">
                        <div class="tutorial-step-num">1</div>
                        <div class="flex-grow-1">
                            <h6 class="fw-bold mb-1" style="color: #244568;">Mahasiswa Binaan Instansi</h6>
                            <p class="text-muted small mb-0">Pantau daftar mahasiswa yang ditempatkan di instansi/perusahaan Anda pada menu <strong>Mahasiswa Binaan</strong>.</p>
                        </div>
                    </div>

                    <div class="tutorial-step-card d-flex align-items-start gap-3">
                        <div class="tutorial-step-num">2</div>
                        <div class="flex-grow-1">
                            <h6 class="fw-bold mb-1" style="color: #244568;">Verifikasi Absensi & Diary Magang</h6>
                            <p class="text-muted small mb-0">Periksa kehadiran harian pada menu <strong>Absensi Mahasiswa</strong> dan review kebenaran aktivitas kerja mahasiswa pada menu <strong>Diary Magang Mahasiswa</strong>.</p>
                        </div>
                    </div>

                    <div class="tutorial-step-card d-flex align-items-start gap-3">
                        <div class="tutorial-step-num">3</div>
                        <div class="flex-grow-1">
                            <h6 class="fw-bold mb-1" style="color: #244568;">Penilaian Lapangan</h6>
                            <p class="text-muted small mb-0">Berikan penilaian kinerja praktis mahasiswa di tempat magang pada menu <strong>Penilaian Lapangan</strong> saat masa magang berakhir.</p>
                        </div>
                    </div>

                @else
                    <!-- PANDUAN ROLE MITRA -->
                    <div class="mb-3">
                        <span class="badge" style="background: #FFF2C9; color: #244568; border: 1px solid #E8C66A; font-weight: 600; font-size: 0.8rem; padding: 5px 12px; border-radius: 99px;">
                            <i class="bi bi-building-fill me-1"></i> Panduan Akun Mitra
                        </span>
                    </div>

                    <div class="tutorial-step-card d-flex align-items-start gap-3">
                        <div class="tutorial-step-num">1</div>
                        <div class="flex-grow-1">
                            <h6 class="fw-bold mb-1" style="color: #244568;">Manajemen PIC / Pembimbing Lapangan</h6>
                            <p class="text-muted small mb-0">Tambahkan atau kelola data pembimbing lapangan instansi Anda pada menu <strong>Pembimbing Lapangan/PIC</strong> agar dapat membimbing mahasiswa.</p>
                        </div>
                    </div>

                    <div class="tutorial-step-card d-flex align-items-start gap-3">
                        <div class="tutorial-step-num">2</div>
                        <div class="flex-grow-1">
                            <h6 class="fw-bold mb-1" style="color: #244568;">Pantau Kegiatan & Penilaian</h6>
                            <p class="text-muted small mb-0">Pantau daftar mahasiswa yang magang, absensi, logbook, serta berikan penilaian lapangan melalui menu yang tersedia.</p>
                        </div>
                    </div>
                @endif

                <!-- Tips Pintar Penggunaan -->
                <div class="mt-4 pt-3 border-top" style="border-color: #DDD5C8 !important;">
                    <h6 class="fw-bold mb-2" style="color: #244568;"><i class="bi bi-stars text-warning me-2"></i>Tips Pintar Penggunaan Website</h6>
                    <div class="row g-2">
                        <div class="col-md-6">
                            <div class="p-2 rounded" style="background: rgba(49, 90, 134, 0.05); border: 1px solid rgba(49, 90, 134, 0.12); font-size: 0.82rem;">
                                <strong><i class="bi bi-bell-fill text-primary me-1"></i> Notifikasi Instan:</strong> Klik lonceng di kanan atas untuk melihat update berkas dan pengumuman tanpa harus membuka email.
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="p-2 rounded" style="background: rgba(49, 90, 134, 0.05); border: 1px solid rgba(49, 90, 134, 0.12); font-size: 0.82rem;">
                                <strong><i class="bi bi-layout-sidebar text-primary me-1"></i> Ringkas Sidebar:</strong> Klik logo di pojok kiri atas untuk melebarkan area tampilan dokumen Anda.
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="p-2 rounded" style="background: rgba(49, 90, 134, 0.05); border: 1px solid rgba(49, 90, 134, 0.12); font-size: 0.82rem;">
                                <strong><i class="bi bi-arrow-repeat text-primary me-1"></i> Ganti Mode Peran:</strong> Jika Anda memiliki banyak peran (misal Dosen sekaligus Admin), ganti mode langsung dari menu foto profil.
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="p-2 rounded" style="background: rgba(49, 90, 134, 0.05); border: 1px solid rgba(49, 90, 134, 0.12); font-size: 0.82rem;">
                                <strong><i class="bi bi-book text-primary me-1"></i> Pedoman & SOP:</strong> Unduh buku panduan dan template dokumen resmi melalui menu Pedoman & SOP.
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal-footer border-top d-flex justify-content-between" style="border-color: #DDD5C8 !important; padding: 14px 24px;">
                <span class="text-muted small">Panduan ini dapat dibuka kapan saja melalui menu akun Anda.</span>
                <button type="button" class="btn btn-primary btn-sm px-4" data-bs-dismiss="modal" style="background-color: #315A86; border-color: #315A86; font-weight: 600; border-radius: 8px;">
                    Saya Mengerti &check;
                </button>
            </div>
        </div>
    </div>
</div>
