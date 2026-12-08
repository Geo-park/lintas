(() => {
    const sidebar = document.querySelector('.sidebar');
    const toggle = document.querySelector('[data-sidebar-toggle]');
    const logoToggle = document.querySelector('[data-logo-toggle]');
    const mobile = matchMedia('(max-width: 767px)');
    const tablet = matchMedia('(min-width: 768px) and (max-width: 1023px)');
    const main = document.querySelector('.main-wrapper');

    if (sidebar && toggle && logoToggle) {
        const groups = Array.from(sidebar.querySelectorAll('.menu-group'));
        const current = sidebar.querySelector('.nav-link.active');
        current?.setAttribute('aria-current', 'page');

        for (const link of sidebar.querySelectorAll('.nav-link')) {
            if (!link.title) link.title = link.textContent.trim();
        }

        function setCompact(compact) {
            document.body.classList.toggle('compact-menu', compact);
            for (const group of groups) {
                if (compact) {
                    group.removeAttribute('name');
                } else {
                    group.name = 'mbkm-menu';
                }
                group.open = compact || group.contains(current);
            }
            toggle.setAttribute('aria-expanded', String(!compact));
            const label = mobile.matches ? 'Tutup sidebar' : compact ? 'Perluas sidebar' : 'Ringkas sidebar';
            logoToggle.title = label;
            logoToggle.setAttribute('aria-label', label);
            logoToggle.setAttribute('aria-expanded', String(!mobile.matches && !compact));
        }

        function drawer(open) {
            document.body.classList.toggle('sidebar-mobile-open', open);
            sidebar.inert = mobile.matches && !open;
            if (main) main.inert = open;
            toggle.setAttribute('aria-expanded', String(open));
            if (mobile.matches) logoToggle.setAttribute('aria-expanded', String(open));
            if (open) {
                const firstAction = sidebar.querySelector('button, a');
                firstAction?.focus();
            }
        }

        function resizeMenu() {
            drawer(false);
            setCompact(tablet.matches);
            if (mobile.matches) toggle.setAttribute('aria-expanded', 'false');
        }

        resizeMenu();
        mobile.addEventListener('change', resizeMenu);
        tablet.addEventListener('change', resizeMenu);

        toggle.addEventListener('click', () => {
            if (mobile.matches) drawer(true);
            else setCompact(!document.body.classList.contains('compact-menu'));
        });

        function closeMenu() {
            drawer(false);
            toggle.focus();
        }

        logoToggle.addEventListener('click', () => {
            if (mobile.matches) closeMenu();
            else setCompact(!document.body.classList.contains('compact-menu'));
        });

        document.querySelector('[data-sidebar-close]')?.addEventListener('click', closeMenu);
        document.querySelector('[data-drawer-close]')?.addEventListener('click', closeMenu);

        document.addEventListener('keydown', event => {
            if (event.key === 'Escape' && document.body.classList.contains('sidebar-mobile-open')) {
                closeMenu();
            }
        });
    }

    // Section 6: Internal Scroll measurement
    function updateVisibleRows() {
        for (const panel of document.querySelectorAll('[data-visible-rows]')) {
            const table = panel.querySelector('table');
            if (!table) continue;
            const rows = table.tBodies[0]?.rows;
            const count = Number(panel.dataset.visibleRows);
            if (!rows || rows.length <= count) {
                panel.style.maxHeight = '';
                continue;
            }

            const measure = () => {
                const headerHeight = table.tHead ? table.tHead.getBoundingClientRect().height : 0;
                let visibleRowsHeight = 0;
                for (let i = 0; i < count && i < rows.length; i++) {
                    visibleRowsHeight += rows[i].getBoundingClientRect().height;
                }
                // Add 6px buffer for border and padding so content doesn't get clipped
                panel.style.maxHeight = Math.ceil(headerHeight + visibleRowsHeight + 6) + 'px';
            };

            measure();
            if (window.ResizeObserver && !panel.__observerSet) {
                panel.__observerSet = true;
                new ResizeObserver(measure).observe(table);
            }
        }
    }

    updateVisibleRows();

    // Auto accessible name and tooltip for icon-only action buttons
    for (const control of document.querySelectorAll('.content-area :is(button, a):has(i.bi)')) {
        if (control.textContent.trim() || control.getAttribute('aria-label')) continue;
        const icon = control.querySelector('i.bi')?.className || '';
        const label = control.title || (
            /bi-pencil/.test(icon) ? 'Ubah' :
            /bi-trash/.test(icon) ? 'Hapus' :
            /bi-eye/.test(icon) ? 'Lihat' :
            /bi-download/.test(icon) ? 'Unduh' :
            /bi-upload/.test(icon) ? 'Unggah' :
            /bi-check/.test(icon) ? 'Setujui' :
            /bi-x/.test(icon) ? 'Tolak' : ''
        );
        if (label) {
            control.title = label;
            control.setAttribute('aria-label', label);
        }
    }

    // =========================================================================
    // TOAST POP-UP NOTIFICATION MANAGER (SEMUA ROLE)
    // =========================================================================
    function initToast(toastEl) {
        if (!toastEl || toastEl.__mbkmInit) return;
        toastEl.__mbkmInit = true;

        const delay = parseInt(toastEl.getAttribute('data-bs-delay') || '6000', 10);
        let timeoutId;

        const dismiss = () => {
            toastEl.classList.add('toast-hiding');
            setTimeout(() => {
                toastEl.remove();
            }, 300);
        };

        const startTimer = () => {
            clearTimeout(timeoutId);
            timeoutId = setTimeout(dismiss, delay);
        };

        startTimer();

        toastEl.addEventListener('mouseenter', () => clearTimeout(timeoutId));
        toastEl.addEventListener('mouseleave', () => startTimer());

        toastEl.querySelector('.btn-close-toast')?.addEventListener('click', (e) => {
            e.preventDefault();
            clearTimeout(timeoutId);
            dismiss();
        });
    }

    for (const toast of document.querySelectorAll('.mbkm-toast')) {
        initToast(toast);
    }

    window.showToast = function(message, type = 'success', title = '') {
        let container = document.getElementById('mbkm-toast-container');
        if (!container) {
            container = document.createElement('div');
            container.id = 'mbkm-toast-container';
            container.className = 'toast-container position-fixed top-0 end-0 p-3';
            document.body.appendChild(container);
        }

        const icons = {
            success: 'bi-check-circle-fill text-success',
            error: 'bi-x-circle-fill text-danger',
            warning: 'bi-exclamation-triangle-fill text-warning',
            info: 'bi-info-circle-fill text-primary'
        };
        const defaultTitles = {
            success: 'Aksi Berhasil!',
            error: 'Terjadi Kesalahan!',
            warning: 'Perhatian!',
            info: 'Informasi'
        };

        const iconClass = icons[type] || icons.info;
        const finalTitle = title || defaultTitles[type] || 'Notifikasi';

        const toast = document.createElement('div');
        toast.className = `toast mbkm-toast toast-${type} show`;
        toast.setAttribute('role', 'alert');
        toast.setAttribute('aria-live', 'assertive');
        toast.setAttribute('aria-atomic', 'true');
        toast.innerHTML = `
            <div class="toast-body d-flex align-items-start gap-3">
                <div class="toast-icon-wrap flex-shrink-0"><i class="bi ${iconClass} fs-4"></i></div>
                <div class="flex-grow-1">
                    <strong class="d-block toast-title mb-1">${finalTitle}</strong>
                    <div class="toast-message">${message}</div>
                </div>
                <button type="button" class="btn-close-toast flex-shrink-0" aria-label="Tutup"><i class="bi bi-x-lg"></i></button>
            </div>
            <div class="toast-progress-bar"><div class="toast-progress"></div></div>
        `;

        container.appendChild(toast);
        initToast(toast);
    };

    // =========================================================================
    // SMOOTH SEAMLESS PAGE TRANSITION HANDLER
    // =========================================================================
    const topLoader = document.getElementById('top-page-loader');

    function completeAndHideLoader() {
        if (!topLoader) return;
        topLoader.classList.remove('loading');
        topLoader.style.width = '100%';
        setTimeout(() => {
            topLoader.style.opacity = '0';
            setTimeout(() => {
                topLoader.style.width = '0%';
            }, 200);
        }, 150);
    }

    // Complete on initial load
    completeAndHideLoader();

    // Reset when navigating back/forward via cache (bfcache)
    window.addEventListener('pageshow', () => {
        completeAndHideLoader();
        const contentArea = document.querySelector('.content-area');
        if (contentArea) contentArea.style.opacity = '1';
    });

    // Listen for internal page link clicks
    document.addEventListener('click', (e) => {
        const link = e.target.closest('a');
        if (!link) return;

        // Skip non-navigational links
        if (
            link.target === '_blank' ||
            link.hasAttribute('download') ||
            e.ctrlKey || e.metaKey || e.shiftKey || e.altKey ||
            link.getAttribute('data-bs-toggle') ||
            link.getAttribute('data-notifications') ||
            link.hasAttribute('data-logo-toggle') ||
            link.hasAttribute('data-sidebar-toggle') ||
            link.hasAttribute('data-drawer-close')
        ) {
            return;
        }

        const href = link.getAttribute('href');
        if (!href || href.startsWith('#') || href.startsWith('javascript:')) return;

        try {
            const targetUrl = new URL(link.href, window.location.origin);
            if (targetUrl.origin === window.location.origin && (targetUrl.pathname !== window.location.pathname || targetUrl.search !== window.location.search)) {
                if (topLoader) {
                    topLoader.classList.add('loading');
                    topLoader.style.opacity = '1';
                    topLoader.style.width = '35%';
                    setTimeout(() => {
                        if (topLoader.classList.contains('loading')) {
                            topLoader.style.width = '70%';
                        }
                    }, 120);
                }
            }
        } catch (err) {}
    });

    // =========================================================================
    // INTERACTIVE PRODUCT TOUR (COMPREHENSIVE SPOTLIGHT ENGINE)
    // =========================================================================
    window.startMbkmProductTour = function() {
        // Close profile dropdown if open
        try {
            document.querySelectorAll('.dropdown-menu.show').forEach(el => {
                const btn = el.closest('.dropdown')?.querySelector('[data-bs-toggle="dropdown"]');
                if (btn && window.bootstrap) {
                    const inst = bootstrap.Dropdown.getInstance(btn);
                    inst?.hide();
                } else {
                    el.classList.remove('show');
                }
            });
        } catch (e) {}

        // Hide written modal if open
        const modalEl = document.getElementById('modalTutorial');
        if (modalEl && window.bootstrap) {
            const modalInstance = bootstrap.Modal.getInstance(modalEl);
            modalInstance?.hide();
        }

        const role = document.body.dataset.userRole || 'mahasiswa';

        const stepCatalogByRole = {
            mahasiswa: [
                {
                    selector: '#main-navigation',
                    title: 'Pusat Navigasi Utama',
                    icon: 'bi-layout-sidebar-inset',
                    text: 'Sidebar ini adalah pusat navigasi utama Anda untuk mengakses seluruh alur magang: mulai dari pengajuan tempat magang, kegiatan berkala, hingga kelulusan.',
                    action: 'Klik menu di sidebar kapan saja untuk berpindah modul sistem.'
                },
                {
                    selector: 'a[href*="pengajuan"]',
                    title: 'Pengajuan Magang & Mitra',
                    icon: 'bi-send-fill',
                    text: 'Daftarkan permohonan magang Anda, pilih mitra atau input instansi mandiri, unggah dokumen persyaratan, dan pantau terbitnya SK Magang resmi.',
                    action: 'Langkah awal sebelum memulai kegiatan magang di instansi.'
                },
                {
                    selector: 'a[href*="logbook"]',
                    title: 'Logbook Kegiatan Magang',
                    icon: 'bi-journal-check',
                    text: 'Catat uraian aktivitas kerja harian atau mingguan Anda secara konsisten dan sertakan bukti dokumen/foto agar dapat diperiksa oleh Dosen dan Pembimbing Lapangan.',
                    action: 'Wajib diisi secara berkala selama masa aktif magang.'
                },
                {
                    selector: 'a[href*="absensi"]',
                    title: 'Absensi Kehadiran Magang',
                    icon: 'bi-calendar2-check-fill',
                    text: 'Lakukan pencatatan presensi kehadiran kerja harian Anda selama bertugas di lokasi instansi mitra magang.',
                    action: 'Isi absensi setiap hari kerja.'
                },
                {
                    selector: 'a[href*="bimbingan"]',
                    title: 'Bimbingan Dosen Pembimbing',
                    icon: 'bi-chat-dots-fill',
                    text: 'Konsultasikan pelaksanaan magang Anda dan terima catatan arahan langsung dari Dosen Pembimbing Fakultas.',
                    action: 'Pantau catatan arahan dari dosen pembimbing secara rutin.'
                },
                {
                    selector: 'a[href*="seminar"]',
                    title: 'Pendaftaran Seminar Magang',
                    icon: 'bi-calendar-check-fill',
                    text: 'Unggah berkas kelayakan seminar magang menjelang akhir penempatan untuk diverifikasi dan mendapatkan jadwal ujian seminar resmi.',
                    action: 'Pastikan seluruh dokumen prasyarat seminar telah lengkap.'
                },
                {
                    selector: 'a[href*="penilaian"]',
                    title: 'Rekapitulasi Nilai Akhir',
                    icon: 'bi-star-fill',
                    text: 'Pantau transparansi penilaian akademik dari Dosen Pembimbing Fakultas dan penilaian kinerja dari Pembimbing Lapangan di instansi.',
                    action: 'Nilai akhir akan terbit setelah ujian seminar selesai dilaksanakan.'
                },
                {
                    selector: 'a[href*="laporan-kukerta"]',
                    title: 'Laporan Magang / Kukerta',
                    icon: 'bi-folder2-open',
                    text: 'Unggah naskah laporan akhir yang telah direvisi dan disahkan berdasarkan masukan seminar sebagai syarat kelulusan program MBKM.',
                    action: 'Unggah naskah final setelah revisi seminar disetujui.'
                },
                {
                    selector: '.progress-card-magang',
                    title: 'Pelacak Progres Magang',
                    icon: 'bi-bar-chart-steps',
                    text: 'Indikator visual ini memantau perjalanan magang Anda: Tahap 1 (Pengajuan), Tahap 2 (Kegiatan Berjalan), Tahap 3 (Seminar), dan Tahap 4 (Selesai).',
                    action: 'Pantau kartu ini di dashboard untuk melihat status terkini berkas Anda.'
                },
                {
                    selector: '[data-logo-toggle]',
                    title: 'Ringkas & Perluas Sidebar',
                    icon: 'bi-arrows-angle-contract',
                    text: 'Klik logo ini untuk meringkas atau memperluas menu navigasi agar layar kerja dan pembacaan berkas lebih lega.',
                    action: 'Gunakan saat membutuhkan ruang kerja yang lebih luas di layar.'
                },
                {
                    selector: '[data-notifications]',
                    title: 'Pusat Notifikasi Instan',
                    icon: 'bi-bell-fill',
                    text: 'Ikon lonceng ini memberikan notifikasi real-time terkait persetujuan berkas, jadwal seminar, dan catatan revisi tanpa perlu membuka email.',
                    action: 'Periksa secara berkala untuk update informasi terbaru.'
                },
                {
                    selector: '.topbar-user',
                    title: 'Menu Profil & Pengaturan Akun',
                    icon: 'bi-person-circle',
                    text: 'Kelola data profil, ganti peran aktif jika memiliki banyak peran, atau jalankan kembali Tur Interaktif ini kapan saja.',
                    action: 'Pilih "Tur Interaktif Fitur" kapan pun Anda ingin mengulang tur ini.'
                }
            ],
            admin: [
                {
                    selector: '#main-navigation',
                    title: 'Pusat Navigasi Admin',
                    icon: 'bi-layout-sidebar-inset',
                    text: 'Kelola seluruh alur operasional magang fakultas secara terpusat melalui sidebar navigasi ini.',
                    action: 'Akses menu operasional administrasi magang.'
                },
                {
                    selector: 'a[href*="pengajuan"]',
                    title: 'Verifikasi Pengajuan & SK Magang',
                    icon: 'bi-file-earmark-check-fill',
                    text: 'Tinjau permohonan magang mahasiswa, periksa kelengkapan berkas, dan terbitkan SK Magang mahasiswa baik mandiri maupun kolektif.',
                    action: 'Lakukan validasi berkas mahasiswa yang masuk.'
                },
                {
                    selector: 'a[href*="seminar"]',
                    title: 'Kelayakan & Penjadwalan Seminar',
                    icon: 'bi-calendar-check-fill',
                    text: 'Periksa kelayakan seminar magang mahasiswa dan tetapkan tanggal, jam pelaksanaan, serta ruang ujian seminar.',
                    action: 'Jadwalkan seminar magang mahasiswa yang telah memenuhi syarat.'
                },
                {
                    selector: 'a[href*="rekapitulasi-nilai"]',
                    title: 'Rekapitulasi Nilai & Dokumen',
                    icon: 'bi-clipboard-data-fill',
                    text: 'Pantau kelengkapan penilaian dari dosen dan mitra lapangan serta ekspor berita acara dan laporan magang.',
                    action: 'Cek kelengkapan nilai sebelum periode magang ditutup.'
                },
                {
                    selector: 'a[href*="users"], a[href*="master"], a[href*="periode"]',
                    title: 'Master Data & Periode Magang',
                    icon: 'bi-database-fill',
                    text: 'Atur data akun pengguna, mitra kerjasama, master data prodi/fakultas, serta kontrol periode pendaftaran magang.',
                    action: 'Kelola referensi sistem dan masa pendaftaran.'
                },
                {
                    selector: '[data-notifications]',
                    title: 'Notifikasi Sistem Admin',
                    icon: 'bi-bell-fill',
                    text: 'Pantau pengajuan berkas baru dan aktivitas mahasiswa yang memerlukan tindakan verifikasi admin.',
                    action: 'Cek pemberitahuan masuk secara berkala.'
                },
                {
                    selector: '.topbar-user',
                    title: 'Profil & Pengaturan Admin',
                    icon: 'bi-person-circle',
                    text: 'Kelola kredensial akun admin atau jalankan kembali Tur Interaktif ini kapan saja.',
                    action: 'Akses pengaturan akun admin Anda di sini.'
                }
            ],
            dosen: [
                {
                    selector: '#main-navigation',
                    title: 'Pusat Navigasi Dosen',
                    icon: 'bi-layout-sidebar-inset',
                    text: 'Kelola bimbingan mahasiswa magang, review logbook kegiatan, dan penilaian evaluasi akademik.',
                    action: 'Akses seluruh menu tugas dosen pembimbing.'
                },
                {
                    selector: 'a[href*="bimbingan"]',
                    title: 'Mahasiswa Bimbingan & Catatan',
                    icon: 'bi-mortarboard-fill',
                    text: 'Pantau daftar mahasiswa bimbingan Anda, lakukan konsultasi, dan berikan catatan arahan pada riwayat bimbingan.',
                    action: 'Beri feedback bimbingan secara berkala.'
                },
                {
                    selector: 'a[href*="logbook"]',
                    title: 'Validasi Logbook Kegiatan',
                    icon: 'bi-journal-text',
                    text: 'Tinjau uraian aktivitas kerja mingguan dan verifikasi bukti dokumen/foto yang dilaporkan mahasiswa binaan Anda.',
                    action: 'Periksa kesesuaian kegiatan magang mahasiswa.'
                },
                {
                    selector: 'a[href*="seminar"], a[href*="penilaian"]',
                    title: 'Seminar Magang & Form Penilaian',
                    icon: 'bi-star-fill',
                    text: 'Hadiri seminar magang sesuai jadwal yang ditetapkan fakultas dan isi form evaluasi penilaian akademik mahasiswa.',
                    action: 'Input nilai evaluasi akademik setelah seminar selesai.'
                },
                {
                    selector: '[data-notifications]',
                    title: 'Notifikasi Bimbingan',
                    icon: 'bi-bell-fill',
                    text: 'Terima notifikasi instan saat mahasiswa mengunggah logbook baru atau saat jadwal seminar magang diterbitkan.',
                    action: 'Cek lonceng notifikasi untuk pesan terkini.'
                },
                {
                    selector: '.topbar-user',
                    title: 'Profil Dosen & Ganti Mode',
                    icon: 'bi-person-circle',
                    text: 'Kelola profil dosen atau gunakan menu Ganti Mode bila Anda juga memiliki hak akses lain di sistem.',
                    action: 'Pilih "Tur Interaktif Fitur" kapan saja untuk memutar ulang tur.'
                }
            ],
            pembimbing_lapangan: [
                {
                    selector: '#main-navigation',
                    title: 'Navigasi Pembimbing Lapangan',
                    icon: 'bi-layout-sidebar-inset',
                    text: 'Kelola dan bimbing mahasiswa magang yang ditempatkan di instansi/perusahaan Anda.',
                    action: 'Akses menu pengawasan magang instansi.'
                },
                {
                    selector: 'a[href*="mahasiswa"], a[href*="absensi"]',
                    title: 'Mahasiswa Binaan & Presensi Kerja',
                    icon: 'bi-people-fill',
                    text: 'Pantau daftar mahasiswa di instansi Anda dan verifikasi kehadiran kerja harian mereka.',
                    action: 'Periksa presensi mahasiswa setiap hari.'
                },
                {
                    selector: 'a[href*="logbook"]',
                    title: 'Review Logbook Mingguan',
                    icon: 'bi-journal-text',
                    text: 'Periksa laporan pekerjaan dan berikan umpan balik terhadap kinerja praktis mahasiswa di tempat kerja.',
                    action: 'Tinjau tugas kerja mahasiswa secara berkala.'
                },
                {
                    selector: 'a[href*="penilaian"]',
                    title: 'Form Penilaian Kinerja Industri',
                    icon: 'bi-star-fill',
                    text: 'Berikan evaluasi nilai kinerja praktis, inisiatif, dan etika kerja mahasiswa saat masa magang berakhir.',
                    action: 'Isi penilaian lapangan saat magang selesai.'
                },
                {
                    selector: '[data-notifications]',
                    title: 'Pemberitahuan Instansi',
                    icon: 'bi-bell-fill',
                    text: 'Terima informasi dan pengumuman koordinasi penting dari pihak fakultas secara seketika.',
                    action: 'Cek pembaruan informasi dari fakultas.'
                },
                {
                    selector: '.topbar-user',
                    title: 'Profil Pembimbing Lapangan',
                    icon: 'bi-person-circle',
                    text: 'Kelola data profil pembimbing dan ulangi tur interaktif ini kapan pun diperlukan.',
                    action: 'Akses menu akun Anda di sini.'
                }
            ]
        };

        const rawSteps = stepCatalogByRole[role] || stepCatalogByRole['mahasiswa'];

        // Filter steps to those with existing elements on current page
        const steps = rawSteps.filter(s => {
            try {
                return !!document.querySelector(s.selector);
            } catch(e) {
                return false;
            }
        });

        if (steps.length === 0) {
            // Fallback default
            steps.push(
                { selector: '#main-navigation', title: 'Navigasi Menu Utama', icon: 'bi-layout-sidebar-inset', text: 'Gunakan sidebar ini untuk mengakses seluruh alur kerja magang Anda.', action: 'Pilih modul dari menu.' },
                { selector: '.topbar-user', title: 'Menu Akun & Bantuan', icon: 'bi-person-circle', text: 'Kelola akun Anda atau ulangi panduan ini kapan saja.', action: 'Pusat pengaturan profil Anda.' }
            );
        }

        let currentIdx = 0;

        // Cleanup existing tour elements
        document.querySelector('.mbkm-tour-overlay-container')?.remove();
        document.querySelector('.mbkm-tour-spotlight-box')?.remove();
        document.querySelector('.mbkm-tour-popover')?.remove();

        // 1. Overlay Container with SVG Mask Cutout
        const overlayContainer = document.createElement('div');
        overlayContainer.className = 'mbkm-tour-overlay-container';
        overlayContainer.innerHTML = `
            <svg class="mbkm-tour-svg-backdrop" width="100%" height="100%">
                <defs>
                    <mask id="mbkm-tour-mask">
                        <rect x="0" y="0" width="100%" height="100%" fill="white" />
                        <rect id="mbkm-tour-cutout" x="0" y="0" width="0" height="0" rx="10" ry="10" fill="black" />
                    </mask>
                </defs>
                <rect x="0" y="0" width="100%" height="100%" fill="rgba(24, 45, 70, 0.72)" mask="url(#mbkm-tour-mask)" />
            </svg>
        `;
        document.body.appendChild(overlayContainer);

        // 2. Spotlight Box
        const spotlightBox = document.createElement('div');
        spotlightBox.className = 'mbkm-tour-spotlight-box';
        document.body.appendChild(spotlightBox);

        // 3. Popover Card
        const popover = document.createElement('div');
        popover.className = 'mbkm-tour-popover';
        document.body.appendChild(popover);

        const cutoutRect = overlayContainer.querySelector('#mbkm-tour-cutout');

        function cleanup() {
            window.removeEventListener('resize', handleResize);
            window.removeEventListener('scroll', handleScroll, true);
            document.removeEventListener('keydown', handleKey);
            overlayContainer.remove();
            spotlightBox.remove();
            popover.remove();
        }

        function handleKey(e) {
            if (e.key === 'Escape') {
                cleanup();
            } else if (e.key === 'ArrowRight' || e.key === 'Enter') {
                if (currentIdx < steps.length - 1) {
                    currentIdx++;
                    renderStep(currentIdx);
                } else {
                    finishTour();
                }
            } else if (e.key === 'ArrowLeft') {
                if (currentIdx > 0) {
                    currentIdx--;
                    renderStep(currentIdx);
                }
            }
        }

        function handleResize() {
            const step = steps[currentIdx];
            if (step) {
                const el = document.querySelector(step.selector);
                if (el) positionElements(el, step);
            }
        }

        let scrollThrottle = null;
        function handleScroll() {
            if (!scrollThrottle) {
                scrollThrottle = setTimeout(() => {
                    scrollThrottle = null;
                    const step = steps[currentIdx];
                    if (step) {
                        const el = document.querySelector(step.selector);
                        if (el) positionElements(el, step);
                    }
                }, 30);
            }
        }

        window.addEventListener('resize', handleResize);
        window.addEventListener('scroll', handleScroll, true);
        document.addEventListener('keydown', handleKey);

        overlayContainer.querySelector('.mbkm-tour-svg-backdrop').addEventListener('click', (e) => {
            // Clicking backdrop advances or closes
            if (currentIdx < steps.length - 1) {
                currentIdx++;
                renderStep(currentIdx);
            } else {
                finishTour();
            }
        });

        function positionElements(el, step) {
            const rect = el.getBoundingClientRect();
            const pad = 6;
            const x = Math.max(0, rect.left - pad);
            const y = Math.max(0, rect.top - pad);
            const w = Math.min(window.innerWidth - x, rect.width + (pad * 2));
            const h = Math.min(window.innerHeight - y, rect.height + (pad * 2));

            // Cutout
            cutoutRect.setAttribute('x', x);
            cutoutRect.setAttribute('y', y);
            cutoutRect.setAttribute('width', w);
            cutoutRect.setAttribute('height', h);

            // Spotlight Box
            spotlightBox.style.top = y + 'px';
            spotlightBox.style.left = x + 'px';
            spotlightBox.style.width = w + 'px';
            spotlightBox.style.height = h + 'px';

            // Popover positioning
            const popW = Math.min(370, window.innerWidth - 32);
            const popH = popover.offsetHeight || 220;
            const margin = 16;

            const spaceRight = window.innerWidth - rect.right;
            const spaceBottom = window.innerHeight - rect.bottom;
            const spaceTop = rect.top;

            let top = 0;
            let left = 0;
            let arrowClass = 'arrow-top';

            if (spaceRight >= popW + margin && rect.left < 360 && window.innerWidth >= 768) {
                // Place to the right (ideal for sidebar items)
                left = rect.right + margin;
                top = Math.max(16, Math.min(window.innerHeight - popH - 16, rect.top + (rect.height / 2) - 40));
                arrowClass = 'arrow-left';
            } else if (spaceBottom >= popH + margin) {
                // Place below
                top = rect.bottom + margin;
                left = Math.max(16, Math.min(window.innerWidth - popW - 16, rect.left + (rect.width / 2) - (popW / 2)));
                arrowClass = 'arrow-top';
            } else if (spaceTop >= popH + margin) {
                // Place above
                top = rect.top - popH - margin;
                left = Math.max(16, Math.min(window.innerWidth - popW - 16, rect.left + (rect.width / 2) - (popW / 2)));
                arrowClass = 'arrow-bottom';
            } else {
                // Fallback
                top = Math.max(16, window.innerHeight - popH - 16);
                left = Math.max(16, Math.min(window.innerWidth - popW - 16, rect.left));
                arrowClass = 'arrow-none';
            }

            popover.style.top = top + 'px';
            popover.style.left = left + 'px';

            const arrowEl = popover.querySelector('.mbkm-tour-popover-arrow');
            if (arrowEl) {
                arrowEl.className = 'mbkm-tour-popover-arrow ' + arrowClass;
            }
        }

        function renderStep(idx) {
            const step = steps[idx];
            const el = document.querySelector(step.selector);

            if (!el) {
                if (idx < steps.length - 1) {
                    currentIdx++;
                    renderStep(currentIdx);
                } else {
                    finishTour();
                }
                return;
            }

            // Auto-open parent details if in sidebar
            const parentDetails = el.closest('details');
            if (parentDetails && !parentDetails.open) {
                parentDetails.open = true;
            }

            // Auto-handle mobile drawer if necessary
            if (window.innerWidth < 992) {
                const inSidebar = el.closest('.sidebar');
                if (inSidebar) {
                    document.body.classList.add('sidebar-open');
                } else {
                    document.body.classList.remove('sidebar-open');
                }
            }

            // Scroll target into view
            try {
                el.scrollIntoView({ behavior: 'smooth', block: 'center', inline: 'nearest' });
            } catch (e) {}

            const progressPct = Math.round(((idx + 1) / steps.length) * 100);

            popover.innerHTML = `
                <div class="mbkm-tour-popover-arrow arrow-top"></div>
                <div class="tour-header">
                    <span class="tour-step-pill">
                        <i class="bi bi-compass-fill"></i> Langkah ${idx + 1} dari ${steps.length}
                    </span>
                    <button type="button" class="tour-btn-close" aria-label="Keluar">&times;</button>
                </div>
                <div class="tour-progress-track">
                    <div class="tour-progress-fill" style="width: ${progressPct}%"></div>
                </div>
                <div class="tour-body">
                    <h6 class="tour-title">
                        <i class="bi ${step.icon || 'bi-star-fill'} text-warning me-2"></i> ${step.title}
                    </h6>
                    <p class="tour-desc">${step.text}</p>
                    ${step.action ? `
                        <div class="tour-action-box">
                            <i class="bi bi-lightbulb-fill text-warning me-1"></i>
                            <strong>Tips Praktis:</strong> ${step.action}
                        </div>
                    ` : ''}
                    <span class="tour-kbd-hint">
                        Gunakan tombol <kbd>&larr;</kbd> <kbd>&rarr;</kbd> navigasi &bull; <kbd>Esc</kbd> keluar
                    </span>
                </div>
                <div class="tour-footer">
                    <button type="button" class="btn btn-sm btn-link tour-skip-btn">Lewati Tur</button>
                    <div class="d-flex align-items-center gap-2">
                        ${idx > 0 ? `<button type="button" class="btn btn-sm btn-outline-secondary tour-prev-btn">&larr; Kembali</button>` : ''}
                        <button type="button" class="btn btn-sm btn-primary tour-next-btn">
                            ${idx === steps.length - 1 ? 'Selesai &check;' : 'Lanjut &rarr;'}
                        </button>
                    </div>
                </div>
            `;

            // Event listeners
            popover.querySelector('.tour-btn-close')?.addEventListener('click', cleanup);
            popover.querySelector('.tour-skip-btn')?.addEventListener('click', cleanup);

            popover.querySelector('.tour-prev-btn')?.addEventListener('click', () => {
                if (currentIdx > 0) {
                    currentIdx--;
                    renderStep(currentIdx);
                }
            });

            popover.querySelector('.tour-next-btn')?.addEventListener('click', () => {
                if (currentIdx < steps.length - 1) {
                    currentIdx++;
                    renderStep(currentIdx);
                } else {
                    finishTour();
                }
            });

            // Delayed position calculation for smooth scroll
            setTimeout(() => {
                positionElements(el, step);
            }, 100);
        }

        function finishTour() {
            // Cutout covers entire screen softly or shows celebration
            cutoutRect.setAttribute('x', 0);
            cutoutRect.setAttribute('y', 0);
            cutoutRect.setAttribute('width', 0);
            cutoutRect.setAttribute('height', 0);
            spotlightBox.style.display = 'none';

            const popW = Math.min(370, window.innerWidth - 32);
            popover.style.top = '50%';
            popover.style.left = '50%';
            popover.style.transform = 'translate(-50%, -50%)';

            popover.innerHTML = `
                <div class="tour-body text-center p-4">
                    <div style="font-size: 3rem; line-height: 1; margin-bottom: 10px;">🎉</div>
                    <h5 class="fw-bold mb-2" style="color: #244568;">Selamat! Tur Selesai</h5>
                    <p class="tour-desc mb-4" style="font-size: 0.9rem;">
                        Anda telah mengenal fitur-fitur utama sistem informasi MBKM. Anda dapat menjalankan kembali Tur Interaktif ini kapan saja melalui menu akun di pojok kanan atas.
                    </p>
                    <div class="d-flex flex-column gap-2">
                        <button type="button" class="btn btn-sm btn-primary py-2 fw-bold tour-finish-btn" style="background-color: #315A86; border-color: #315A86; border-radius: 8px;">
                            <i class="bi bi-check2-circle me-1"></i> Mulai Jelajahi Sistem
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-secondary py-1 tour-open-manual-btn" style="font-size: 0.8rem; border-radius: 8px;">
                            <i class="bi bi-journal-text me-1"></i> Buka Rangkuman Panduan Tertulis
                        </button>
                    </div>
                </div>
            `;

            popover.querySelector('.tour-finish-btn')?.addEventListener('click', () => {
                cleanup();
                if (window.showToast) {
                    window.showToast('Selamat bekerja! Tur fitur berhasil diselesaikan.', 'success', 'Tur Berhasil');
                }
            });

            popover.querySelector('.tour-open-manual-btn')?.addEventListener('click', () => {
                cleanup();
                const mEl = document.getElementById('modalTutorial');
                if (mEl && window.bootstrap) {
                    const mInst = new bootstrap.Modal(mEl);
                    mInst.show();
                }
            });
        }

        renderStep(0);
    };

    // Alias for backward compatibility
    window.startMbkmTour = window.startMbkmProductTour;
})();
