@extends('layouts.app')
@section('title', 'Notifikasi')
@section('page-title', 'Notifikasi')

@section('content')

<div class="card p-4 notification-page">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
        <div>
            <h2 class="h6 fw-bold mb-1">Notifikasi</h2>
            <div class="text-muted small">
                {{ $notifikasis->total() ? 'Menampilkan notifikasi terbaru Anda.' : 'Belum ada notifikasi untuk akun ini.' }}
            </div>
        </div>
        @if($notifikasis->total() > 0)
            <details class="ms-auto"><summary class="small text-muted">Kelola</summary><div class="d-flex flex-wrap gap-2 mt-2">
                <form action="{{ route('notifikasi.read-all') }}" method="POST">
                    @csrf
                    <button class="btn btn-primary btn-sm">Tandai Semua Dibaca</button>
                </form>
                <form action="{{ route('notifikasi.destroy-all') }}" method="POST" onsubmit="return confirm('Hapus semua notifikasi Anda?')">
                    @csrf @method('DELETE')
                    <button class="btn btn-outline-danger btn-sm">Hapus Semua</button>
                </form>
            </div></details>
        @endif
    </div>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    @if($notifikasis->count() > 0)
        <div class="d-grid gap-3">
            @foreach($notifikasis as $notifikasi)
                @php
                    $unread = $notifikasi->status === 'belum';
                @endphp
                <div class="notification-item {{ $unread ? 'unread' : '' }}">
                    <div class="d-flex align-items-center gap-2">
                        <a href="{{ route('notifikasi.read', $notifikasi->id) }}" class="d-flex align-items-start gap-3 text-decoration-none text-dark flex-grow-1">
                            <span class="notification-icon" aria-hidden="true"><i class="bi {{ $unread ? 'bi-envelope' : 'bi-envelope-open' }}"></i></span>
                            <div class="flex-grow-1" style="min-width:0">
                            <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                <div class="fw-bold notification-message">{{ $notifikasi->judul ?: 'Notifikasi' }}</div>
                                @if($unread)
                                    <span class="notification-status">Belum dibaca</span>
                                @endif
                            </div>
                            <div class="text-muted small notification-message">{{ $notifikasi->pesan ?: '-' }}</div>
                            <div class="text-muted small mt-2">
                                {{ optional($notifikasi->created_at)->timezone(config('app.timezone'))->format('d/m/Y H:i') }}
                            </div>
                            </div>
                        </a>
                        <div class="text-md-end">
                            <form action="{{ route('notifikasi.destroy', $notifikasi->id) }}" method="POST" onsubmit="return confirm('Hapus notifikasi ini?')">
                                @csrf @method('DELETE')
                                <button class="notification-delete" aria-label="Hapus notifikasi" title="Hapus notifikasi"><i class="bi bi-trash" aria-hidden="true"></i></button>
                            </form>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="mt-4">
            {{ $notifikasis->links('pagination::bootstrap-5') }}
        </div>
    @else
        <div class="empty-state text-center text-muted">
            Belum ada notifikasi.
        </div>
    @endif
</div>
@endsection
