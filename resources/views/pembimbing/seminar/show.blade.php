@extends('layouts.app')
@section('title', 'Detail Kelayakan Seminar')
@section('page-title', 'Detail Kelayakan Seminar')
@section('content')

@php
    $pengajuan = $kelayakan->pengajuan;
    $mahasiswa = $pengajuan?->mahasiswa;
    $namaMahasiswa = $mahasiswa?->nama_lengkap ?? 'Mahasiswa';
    $statusSeminar = $pengajuan?->status_seminar ? ucwords(str_replace('_', ' ', $pengajuan->status_seminar)) : 'Belum tersedia';
@endphp

<div class="mb-3">
    <a href="{{ url()->previous() }}" class="btn btn-sm btn-outline-secondary">Kembali</a>
</div>

<div class="card p-4 mb-4">
    <h6 class="fw-bold mb-3">Data Mahasiswa</h6>
    <div class="row g-3">
        <div class="col-md-4">
            <div class="text-muted small">Nama</div>
            <div class="fw-semibold text-break">{{ $namaMahasiswa }}</div>
        </div>
        <div class="col-md-4">
            <div class="text-muted small">NIM</div>
            <div class="fw-semibold text-break">{{ $mahasiswa?->nim ?? '-' }}</div>
        </div>
        <div class="col-md-4">
            <div class="text-muted small">Instansi</div>
            <div class="fw-semibold text-break">{{ $pengajuan?->mitra?->nama_instansi ?? $pengajuan?->nama_instansi_manual ?? 'Belum tersedia' }}</div>
        </div>
    </div>
</div>

<div class="card p-4 mb-4">
    <h6 class="fw-bold mb-3">Jadwal Seminar Hasil Magang</h6>
    @if(blank($pengajuan?->seminar_tanggal) && blank($pengajuan?->seminar_jam) && blank($pengajuan?->seminar_ruangan))
        <div class="text-muted">Jadwal Belum Tersedia</div>
    @else
        <div class="row g-3">
            <div class="col-md-3">
                <div class="text-muted small">Tanggal</div>
                <div class="fw-semibold">{{ $pengajuan?->seminar_tanggal ?? '-' }}</div>
            </div>
            <div class="col-md-3">
                <div class="text-muted small">Jam</div>
                <div class="fw-semibold">{{ $pengajuan?->seminar_jam ? substr($pengajuan->seminar_jam, 0, 5) : '-' }}</div>
            </div>
            <div class="col-md-3">
                <div class="text-muted small">Tempat/Link</div>
                <div class="fw-semibold text-break">{{ $pengajuan?->seminar_ruangan ?? '-' }}</div>
            </div>
            <div class="col-md-3">
                <div class="text-muted small">Status</div>
                <div class="fw-semibold">{{ $statusSeminar }}</div>
            </div>
        </div>
    @endif
</div>

@include('partials.kelayakan-document-cards', [
    'kelayakan' => $kelayakan,
    'reviewerRole' => 'pembimbing_lapangan',
    'validationRoute' => route('pembimbing.seminar.validasi', $kelayakan->id),
])
@endsection
