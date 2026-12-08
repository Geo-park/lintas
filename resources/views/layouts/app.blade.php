<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', config('app.name', 'LINTAS'))</title>
    <link rel="icon" href="{{ asset('assets/img/favicon.ico') }}" type="image/x-icon">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('assets/mbkm-layout.css') }}?v={{ file_exists(public_path('assets/mbkm-layout.css')) ? filemtime(public_path('assets/mbkm-layout.css')) : time() }}">
    @stack('styles')
    <link rel="stylesheet" href="{{ asset('assets/mbkm.css') }}?v={{ file_exists(public_path('assets/mbkm.css')) ? filemtime(public_path('assets/mbkm.css')) : time() }}">
    <style>
        /* Critical Anti-Flicker & Cross-Document View Transitions */
        html, body {
            background-color: #F3EDE2 !important;
        }
        @view-transition {
            navigation: auto;
        }
    </style>
@php
    $user = auth()->user();
    $unreadNotifications = $user->notifikasis()->where('status', 'belum')->count();
    $notificationLabel = $unreadNotifications ? "Notifikasi, $unreadNotifications pesan belum dibaca" : 'Notifikasi';
    $activeRole = $user->activeRole();
    $availableRoles = $user->availableRoles();
    $initials = collect(preg_split('/\s+/u', trim($user->name)))->take(2)->map(fn ($word) => mb_substr($word, 0, 1))->implode('');
@endphp
</head>
<body data-user-role="{{ $activeRole }}">
<div id="top-page-loader" aria-hidden="true"></div>

<!-- SIDEBAR -->
<aside class="sidebar" id="main-navigation">
    <div class="sidebar-brand">
        <button type="button" class="brand-icon sidebar-logo-toggle" data-logo-toggle aria-controls="main-navigation" aria-label="Ringkas sidebar" title="Ringkas sidebar">
            <img src="{{ asset('assets/img/logo-uin-sidebar.png') }}" alt="Logo UIN" class="app-logo-img">
        </button>
        <div class="brand-text">
            <div class="brand-name">LINTAS</div>
            <div class="brand-sub">Sistem Informasi Magang</div>
        </div>
    </div>

    <button class="btn btn-sm btn-outline-light mx-3 my-2 d-md-none" type="button" data-drawer-close><i class="bi bi-x-lg me-1"></i>Tutup menu</button>
    <div class="sidebar-section">
        <div class="sidebar-label">Menu</div>
        <nav class="nav flex-column">
            @include('layouts.sidebar')
        </nav>
    </div>

    <div class="sidebar-footer">
        <form action="{{ route('logout') }}" method="POST">
            @csrf
            <button type="submit" class="btn-logout-side" title="Keluar dari Sistem" aria-label="Keluar dari Sistem">
                <i class="bi bi-box-arrow-left"></i> <span>Keluar dari Sistem</span>
            </button>
        </form>
    </div>
</aside>
<div class="sidebar-overlay" data-sidebar-close></div>

<!-- MAIN -->
<div class="main-wrapper">
    <div class="topbar">
        <button type="button" class="mobile-menu-btn d-md-none" data-sidebar-toggle aria-controls="main-navigation" aria-label="Buka sidebar" title="Buka sidebar">
            <i class="bi bi-list fs-4" aria-hidden="true"></i>
        </button>
        <div class="topbar-left">
            <h5>@yield('page-title')</h5>
            <div class="topbar-breadcrumb">
                <i class="bi bi-house-fill"></i>
                <span>Beranda</span>
                <i class="bi bi-chevron-right"></i>
                <span>@yield('page-title')</span>
            </div>
        </div>
        <div class="topbar-right">
            <a href="{{ route('notifikasi.index') }}" data-notifications aria-haspopup="dialog" aria-controls="notification-popup" aria-label="{{ $notificationLabel }}" title="{{ $notificationLabel }}" class="notif-btn text-decoration-none position-relative">
                <i class="bi bi-bell-fill" aria-hidden="true"></i>
                @if($unreadNotifications > 0)
                    <span class="notification-count" aria-hidden="true">{{ $unreadNotifications > 99 ? '99+' : $unreadNotifications }}</span>
                @endif
            </a>
            <div class="dropdown">
                <button class="topbar-user profile-toggle border-0" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Menu akun {{ $user->name }}">
                    <span class="profile-caption"><strong>{{ $user->name }}</strong><small>{{ $user->roleLabel($activeRole) }}</small></span>
                    <span class="profile-avatar">{{ mb_strtoupper($initials) }}</span>
                    <i class="bi bi-chevron-down" aria-hidden="true"></i>
                </button>
                <ul class="dropdown-menu dropdown-menu-end profile-menu shadow-sm">
                    <li class="profile-identity">
                        <span class="profile-avatar profile-avatar-lg">{{ mb_strtoupper($initials) }}</span>
                        <div class="profile-identity-info">
                            <strong class="profile-name">{{ $user->name }}</strong>
                            <small class="profile-sub">{{ $activeRole === 'mahasiswa' ? ($user->mahasiswaProfile?->nim ?: $user->email) : $user->email }}</small>
                            <span class="badge badge-yellow profile-role-badge mt-1">{{ $user->roleLabel($activeRole) }}</span>
                        </div>
                    </li>
                    <li>
                        <a class="dropdown-item" href="{{ route('profile.show') }}">
                            <i class="bi bi-person"></i>
                            <span>Akun Saya</span>
                        </a>
                    </li>
                    <li>
                        <button type="button" class="dropdown-item d-flex align-items-center gap-2" id="btn-start-interactive-tour" onclick="window.startMbkmProductTour ? window.startMbkmProductTour() : null">
                            <i class="bi bi-compass text-primary"></i>
                            <span>Tur Interaktif Fitur</span>
                        </button>
                    </li>
                    @if(count($availableRoles) > 1)
                        <li><hr class="dropdown-divider"></li>
                        <li><h6 class="dropdown-header">Ganti Mode</h6></li>
                        @foreach($availableRoles as $roleOption)
                            <li>
                                <form action="{{ route('mode.switch') }}" method="POST">
                                    @csrf
                                    <input type="hidden" name="role" value="{{ $roleOption }}">
                                    <button type="submit" class="dropdown-item d-flex align-items-center justify-content-between {{ $activeRole === $roleOption ? 'active' : '' }}">
                                        <span>{{ $user->roleLabel($roleOption) }}</span>
                                        @if($activeRole === $roleOption)
                                            <i class="bi bi-check2 text-primary"></i>
                                        @endif
                                    </button>
                                </form>
                            </li>
                        @endforeach
                        <li><hr class="dropdown-divider"></li>
                    @endif
                    <li>
                        <form action="{{ route('logout') }}" method="POST">
                            @csrf
                            <button type="submit" class="dropdown-item btn-logout">
                                <i class="bi bi-box-arrow-right"></i>
                                <span>Keluar</span>
                            </button>
                        </form>
                    </li>
                </ul>
            </div>
        </div>
    </div>

    <div class="content-area">
        @if(session('success'))
            <div class="alert alert-success alert-dismissible fade show mb-4" role="status">
                <i class="bi bi-check-circle-fill me-2"></i>{{ session('success') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger alert-dismissible fade show mb-4" role="alert">
                <i class="bi bi-exclamation-circle-fill me-2"></i>{{ session('error') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif
        @if($errors->any())
            <div class="alert alert-danger mb-4" role="alert">
                <div class="d-flex align-items-center gap-2 mb-2">
                    <i class="bi bi-exclamation-triangle-fill text-danger fs-5"></i>
                    <strong>Mohon lengkapi isian formulir berikut:</strong>
                </div>
                <ul class="mb-0 ps-3">
                    @foreach($errors->all() as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
        @yield('content')
    </div>
</div>

<!-- TOAST POP-UP NOTIFICATIONS (BERLAKU DI SEMUA ROLE) -->
<div id="mbkm-toast-container" class="toast-container position-fixed top-0 end-0 p-3" style="z-index: 1095;" aria-live="polite" aria-atomic="true">
    @if(session('success'))
        <div class="toast mbkm-toast toast-success show" role="alert" aria-live="assertive" aria-atomic="true" data-bs-delay="6000">
            <div class="toast-body d-flex align-items-start gap-3">
                <div class="toast-icon-wrap text-success flex-shrink-0">
                    <i class="bi bi-check-circle-fill fs-4"></i>
                </div>
                <div class="flex-grow-1">
                    <strong class="d-block toast-title text-success mb-1">Aksi Berhasil!</strong>
                    <div class="toast-message">{{ session('success') }}</div>
                </div>
                <button type="button" class="btn-close-toast flex-shrink-0" aria-label="Tutup"><i class="bi bi-x-lg"></i></button>
            </div>
            <div class="toast-progress-bar"><div class="toast-progress"></div></div>
        </div>
    @endif

    @if(session('error'))
        <div class="toast mbkm-toast toast-error show" role="alert" aria-live="assertive" aria-atomic="true" data-bs-delay="7000">
            <div class="toast-body d-flex align-items-start gap-3">
                <div class="toast-icon-wrap text-danger flex-shrink-0">
                    <i class="bi bi-x-circle-fill fs-4"></i>
                </div>
                <div class="flex-grow-1">
                    <strong class="d-block toast-title text-danger mb-1">Pemberitahuan</strong>
                    <div class="toast-message">{{ session('error') }}</div>
                </div>
                <button type="button" class="btn-close-toast flex-shrink-0" aria-label="Tutup"><i class="bi bi-x-lg"></i></button>
            </div>
            <div class="toast-progress-bar"><div class="toast-progress"></div></div>
        </div>
    @endif

    @if(session('warning'))
        <div class="toast mbkm-toast toast-warning show" role="alert" aria-live="assertive" aria-atomic="true" data-bs-delay="6500">
            <div class="toast-body d-flex align-items-start gap-3">
                <div class="toast-icon-wrap text-warning flex-shrink-0">
                    <i class="bi bi-exclamation-triangle-fill fs-4"></i>
                </div>
                <div class="flex-grow-1">
                    <strong class="d-block toast-title text-warning mb-1">Perhatian</strong>
                    <div class="toast-message">{{ session('warning') }}</div>
                </div>
                <button type="button" class="btn-close-toast flex-shrink-0" aria-label="Tutup"><i class="bi bi-x-lg"></i></button>
            </div>
            <div class="toast-progress-bar"><div class="toast-progress"></div></div>
        </div>
    @endif

    @if(session('info') || session('status'))
        <div class="toast mbkm-toast toast-info show" role="alert" aria-live="polite" aria-atomic="true" data-bs-delay="6000">
            <div class="toast-body d-flex align-items-start gap-3">
                <div class="toast-icon-wrap text-primary flex-shrink-0">
                    <i class="bi bi-info-circle-fill fs-4"></i>
                </div>
                <div class="flex-grow-1">
                    <strong class="d-block toast-title text-primary mb-1">Informasi</strong>
                    <div class="toast-message">{{ session('info') ?? session('status') }}</div>
                </div>
                <button type="button" class="btn-close-toast flex-shrink-0" aria-label="Tutup"><i class="bi bi-x-lg"></i></button>
            </div>
            <div class="toast-progress-bar"><div class="toast-progress"></div></div>
        </div>
    @endif

    @if($errors->any())
        <div class="toast mbkm-toast toast-error show" role="alert" aria-live="assertive" aria-atomic="true" data-bs-delay="6000">
            <div class="toast-body d-flex align-items-start gap-3">
                <div class="toast-icon-wrap text-danger flex-shrink-0">
                    <i class="bi bi-exclamation-octagon-fill fs-4"></i>
                </div>
                <div class="flex-grow-1">
                    <strong class="d-block toast-title text-danger mb-1">Periksa Kembali Formulir</strong>
                    <div class="toast-message">Mohon periksa dan lengkapi data yang belum sesuai pada formulir.</div>
                </div>
                <button type="button" class="btn-close-toast flex-shrink-0" aria-label="Tutup"><i class="bi bi-x-lg"></i></button>
            </div>
            <div class="toast-progress-bar"><div class="toast-progress"></div></div>
        </div>
    @endif
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
@include('partials.modal-tutorial')
<div id="notification-popup" popover="auto" tabindex="-1" role="dialog" aria-label="Daftar notifikasi">
    <div data-notification-content aria-live="polite"></div>
</div>
<script src="{{ asset('assets/notifications.js') }}?v={{ file_exists(public_path('assets/notifications.js')) ? filemtime(public_path('assets/notifications.js')) : time() }}" defer></script>
<script src="{{ asset('assets/mbkm.js') }}?v={{ file_exists(public_path('assets/mbkm.js')) ? filemtime(public_path('assets/mbkm.js')) : time() }}" defer></script>
@stack('scripts')
</body>
</html>
