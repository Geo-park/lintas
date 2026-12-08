<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $surat->jenis_surat === 'surat_pengantar' ? 'Surat Pengantar Magang' : 'Surat Keterangan Magang' }}</title>
    <style>
        @page {
            margin: 1.25cm 2.0cm 2.0cm 2.0cm;
            size: A4 portrait;
        }
        body {
            font-family: 'Times New Roman', Times, serif;
            font-size: 11pt;
            line-height: 1.35;
            color: #000;
        }
        .kop-table {
            width: 100%;
            border-collapse: collapse;
        }
        .kop-table td {
            padding: 0;
            vertical-align: middle;
        }
        .kop-logo {
            width: 90px;
            text-align: left;
            vertical-align: top;
        }
        .kop-logo img {
            width: 82px;
            height: auto;
        }
        .kop-text {
            text-align: center;
            padding-right: 50px;
        }
        .kop-header-1 {
            font-size: 12pt;
            font-weight: bold;
            line-height: 1.15;
        }
        .kop-header-2 {
            font-size: 13pt;
            font-weight: bold;
            line-height: 1.15;
        }
        .kop-header-3 {
            font-size: 14pt;
            font-weight: bold;
            line-height: 1.15;
        }
        .kop-address {
            font-size: 8.5pt;
            font-weight: bold;
            line-height: 1.2;
            margin-top: 4px;
        }
        .kop-email {
            font-size: 8.5pt;
            font-weight: bold;
            line-height: 1.2;
        }
        .kop-email a {
            color: #0563C1;
            text-decoration: underline;
        }
        .kop-divider {
            border-top: 1px solid #000;
            border-bottom: 3px solid #000;
            height: 2px;
            margin-top: 4px;
            margin-bottom: 16px;
        }
        .meta-table {
            width: 100%;
            margin-bottom: 14px;
            border-collapse: collapse;
        }
        .meta-table td {
            vertical-align: top;
            padding: 1px 0;
            font-size: 11pt;
        }
        .meta-label {
            width: 75px;
        }
        .meta-colon {
            width: 15px;
        }
        .recipient-block {
            margin-bottom: 16px;
            line-height: 1.3;
        }
        .recipient-block .name {
            font-weight: bold;
        }
        .salutation {
            margin-bottom: 6px;
        }
        .paragraph {
            text-align: justify;
            text-indent: 36pt;
            margin-bottom: 8px;
            line-height: 1.35;
        }
        .data-table {
            width: 100%;
            margin-top: 4px;
            margin-bottom: 10px;
            margin-left: 36pt;
            border-collapse: collapse;
        }
        .data-table td {
            vertical-align: top;
            padding: 3px 0;
            font-size: 11pt;
        }
        .data-label {
            width: 135px;
        }
        .data-colon {
            width: 15px;
        }
        .signature-table {
            page-break-inside: avoid;
            width: 100%;
            margin-top: 28px;
            border-collapse: collapse;
        }
        .signature-table td {
            vertical-align: top;
        }
        .signature-space {
            width: 71%;
        }
        .signature-content {
            width: 29%;
            text-align: center;
            line-height: 1.25;
        }
        .qr-placeholder-box {
            display: block;
            width: 16mm;
            height: 16mm;
            margin: 3px auto;
        }
    </style>
</head>
<body>
    @php
        $semMap = [
            1 => 'Satu',
            2 => 'Dua',
            3 => 'Tiga',
            4 => 'Empat',
            5 => 'Lima',
            6 => 'Enam',
            7 => 'Tujuh',
            8 => 'Delapan',
        ];
        $semVal = $surat->semester_berjalan_snapshot ?: ($surat->mahasiswa?->semester ?? null);
        $semText = $semVal ? ($semVal . (isset($semMap[$semVal]) ? ' (' . $semMap[$semVal] . ')' : '')) : '-';
        
        $periodeText = '-';
        if ($surat->tanggal_mulai && $surat->tanggal_selesai) {
            $periodeText = \Carbon\Carbon::parse($surat->tanggal_mulai)->translatedFormat('F Y') . ' sd ' . \Carbon\Carbon::parse($surat->tanggal_selesai)->translatedFormat('F Y');
        }

        $tanggalSurat = $surat->approved_at 
            ? \Carbon\Carbon::parse($surat->approved_at)->translatedFormat('d F Y')
            : ($surat->created_at ? \Carbon\Carbon::parse($surat->created_at)->translatedFormat('d F Y') : date('d F Y'));

        $logoPath = public_path('assets/img/logo-uin.png');
    @endphp

    <!-- KOP SURAT RESMI UIN SMH BANTEN -->
    <table class="kop-table">
        <tr>
            <td class="kop-logo">
                <img src="{{ $logoPath }}" alt="Logo UIN">
            </td>
            <td class="kop-text">
                <div class="kop-header-1">KEMENTERIAN AGAMA</div>
                <div class="kop-header-1">UNIVERSITAS ISLAM NEGERI</div>
                <div class="kop-header-1">SULTAN MAULANA HASANUDDIN BANTEN</div>
                <div class="kop-header-2">FAKULTAS SAINS DAN TEKNOLOGI</div>
                <div class="kop-header-3">PROGRAM STUDI {{ strtoupper($surat->resolvedProdiNama() !== '-' ? $surat->resolvedProdiNama() : 'INFORMATIKA') }}</div>
                <div class="kop-address">Jl. Syech Nawawi Al Bantani Kp. Andamui Kel. Sukawana Kec. Curug Kota Serang 42171</div>
                <div class="kop-email">Email: <span style="color: #0563C1; text-decoration: underline;">informatika@uinbanten.ac.id</span></div>
            </td>
        </tr>
    </table>
    <div class="kop-divider"></div>

    <!-- NOMOR, LAMPIRAN, HAL, DAN TANGGAL -->
    <table class="meta-table">
        <tr>
            <td class="meta-label">Nomor</td>
            <td class="meta-colon">:</td>
            <td style="width: 250px;">{{ $surat->nomor_surat ?? ($surat->approval_ref ? 'DRAFT/' . $surat->approval_ref : '... / Dalam Proses') }}</td>
            <td style="text-align: right;">Serang, {{ $tanggalSurat }}</td>
        </tr>
        <tr>
            <td class="meta-label">Lampiran</td>
            <td class="meta-colon">:</td>
            <td>-</td>
            <td></td>
        </tr>
        <tr>
            <td class="meta-label">Hal</td>
            <td class="meta-colon">:</td>
            <td><em><strong>Permohonan Magang</strong></em></td>
            <td></td>
        </tr>
    </table>

    <!-- PENERIMA SURAT -->
    <div class="recipient-block">
        <div>Kepada Yth.</div>
        <div class="name">{{ $surat->nama_penerima_surat ?: ($surat->jabatan_penerima_surat ?: 'HRD / Pimpinan') }} {{ $surat->resolvedInstansiNama() }}</div>
        <div>di {{ $surat->resolvedInstansiAlamat() !== '-' ? $surat->resolvedInstansiAlamat() : ($surat->kota_instansi_tujuan ?? 'Tempat') }}</div>
    </div>

    <!-- SALAM PEMBUKA -->
    <div class="salutation">Dengan hormat,</div>

    <!-- PARAGRAF PEMBUKA -->
    <div class="paragraph">
        Dalam rangka memberikan pengalaman kerja dan meningkatkan kompetensi mahasiswa melalui kegiatan praktik secara langsung di dunia kerja, Program Studi {{ $surat->resolvedProdiNama() !== '-' ? $surat->resolvedProdiNama() : 'Informatika' }}, Fakultas Sains dan Teknologi, UIN Sultan Maulana Hasanuddin Banten bermaksud mengajukan permohonan pelaksanaan kegiatan magang bagi mahasiswa kami di instansi/perusahaan yang Bapak/Ibu pimpin.
    </div>

    <div style="margin-bottom: 4px;">Adapun mahasiswa yang kami ajukan untuk mengikuti kegiatan magang adalah sebagai berikut:</div>

    <!-- TABEL DATA MAHASISWA -->
    <table class="data-table">
        <tr>
            <td class="data-label">Nama</td>
            <td class="data-colon">:</td>
            <td>{{ $surat->resolvedMahasiswaNama() }}</td>
        </tr>
        <tr>
            <td class="data-label">NIM</td>
            <td class="data-colon">:</td>
            <td>{{ $surat->resolvedMahasiswaNim() }}</td>
        </tr>
        <tr>
            <td class="data-label">Semester</td>
            <td class="data-colon">:</td>
            <td>{{ $semText }}</td>
        </tr>
        <tr>
            <td class="data-label">Periode Magang</td>
            <td class="data-colon">:</td>
            <td>{{ $periodeText }}</td>
        </tr>
    </table>

    <!-- PARAGRAF PERMOHONAN -->
    <div class="paragraph">
        Sehubungan dengan hal tersebut, kami memohon kesediaan Bapak/Ibu untuk memberikan kesempatan kepada mahasiswa tersebut agar dapat melaksanakan kegiatan magang di instansi/perusahaan yang Bapak/Ibu pimpin.
    </div>

    <!-- PARAGRAF PENUTUP -->
    <div class="paragraph">
        Demikian surat permohonan ini kami sampaikan. Besar harapan kami agar permohonan ini dapat diterima. Atas perhatian dan kerja sama Bapak/Ibu, kami mengucapkan terima kasih.
    </div>

    <!-- TANDA TANGAN / PENGESAHAN KAPRODI -->
    <table class="signature-table">
        <tr>
            <td class="signature-space"></td>
            <td class="signature-content">
                <div>Ketua Prodi {{ $surat->resolvedProdiNama() !== '-' ? $surat->resolvedProdiNama() : 'Informatika' }}</div>
                <!-- Ruang Kosong Steril untuk Stempel / QR Infor-Arsip pada Finalisasi Dokumen -->
                <a class="qr-placeholder-box" href="https://lintas.invalid/pdf/kaprodi-signature"></a>
                <div>{{ $surat->kaprodi_nama ?? 'Ketua Program Studi' }}</div>
                <div>NIP. {{ $surat->kaprodi_nip ?? '-' }}</div>
            </td>
        </tr>
    </table>

</body>
</html>
