<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Exports\RekapitulasiNilaiExport;
use App\Models\PengajuanMagang;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RekapitulasiNilaiController extends Controller
{
    public function index(Request $request)
    {
        $rows = $this->filteredRows($request);
        $perPage = $this->perPage($request);
        $page = LengthAwarePaginator::resolveCurrentPage();
        $items = $rows->slice(($page - 1) * $perPage, $perPage)->values();

        $rekap = new LengthAwarePaginator(
            $items,
            $rows->count(),
            $perPage,
            $page,
            [
                'path' => $request->url(),
                'query' => $request->query(),
            ]
        );

        return view('admin.rekapitulasi-nilai.index', [
            'rekap' => $rekap,
            'statusOptions' => $this->statusOptions(),
            'perPageOptions' => $this->perPageOptions(),
        ]);
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $rows = $this->filteredRows($request);
        $filename = 'rekapitulasi_nilai_mbkm_' . now()->format('Y-m-d_His') . '.csv';

        return response()->streamDownload(function () use ($rows) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");

            fputcsv($handle, $this->exportHeadings(), ';');
            foreach ($rows as $index => $row) {
                fputcsv($handle, $this->exportRow($row, $index + 1, true), ';');
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function exportXlsx(Request $request)
    {
        $rows = $this->filteredRows($request)
            ->values()
            ->map(fn(array $row, int $index) => $this->exportRow($row, $index + 1, false))
            ->values()
            ->all();

        $filename = 'rekapitulasi_nilai_mbkm_' . now()->format('Y-m-d_His') . '.xlsx';

        return Excel::download(new RekapitulasiNilaiExport($this->exportHeadings(), $rows), $filename);
    }

    private function filteredRows(Request $request): Collection
    {
        $query = PengajuanMagang::query()
            ->with([
                'mahasiswa.user',
                'mitra',
                'bimbingans.dosen.user',
                'pembimbingLapangan.user',
                'penilaian',
            ])
            ->where('jenis_pengajuan', 'surat_keterangan')
            ->whereIn('status_pengajuan', ['berjalan', 'selesai']);

        if ($search = trim((string) $request->input('search'))) {
            $query->whereHas('mahasiswa', function ($mahasiswa) use ($search) {
                $mahasiswa
                    ->where('nama_lengkap', 'like', "%{$search}%")
                    ->orWhere('nim', 'like', "%{$search}%");
            });
        }

        if ($instansi = trim((string) $request->input('instansi'))) {
            $query->where(function ($pengajuan) use ($instansi) {
                $pengajuan
                    ->where('nama_instansi_manual', 'like', "%{$instansi}%")
                    ->orWhereHas('mitra', fn($mitra) => $mitra->where('nama_instansi', 'like', "%{$instansi}%"));
            });
        }

        $rows = $query
            ->latest('id')
            ->get()
            ->map(fn(PengajuanMagang $pengajuan) => $this->buildRow($pengajuan));

        if ($status = trim((string) $request->input('status'))) {
            $rows = $rows->filter(fn(array $row) => $row['status_key'] === $status);
        }

        return $rows->values();
    }

    private function buildRow(PengajuanMagang $pengajuan): array
    {
        $penilaian = $pengajuan->penilaian;
        $nilaiDosen = null;
        $nilaiPembimbing = null;

        if ($penilaian?->hasNilaiDosenTahap1()) {
            $nilaiDosen = $penilaian->nilai_tahap1_dosen ?? $penilaian->calculateNilaiDosenSementara();
        }

        if ($penilaian?->hasNilaiPembimbingTahap1()) {
            $nilaiPembimbing = $penilaian->nilai_tahap1_pembimbing ?? $penilaian->calculateNilaiPembimbingSementara();
        }

        $total = $nilaiDosen !== null && $nilaiPembimbing !== null
            ? round($nilaiDosen + $nilaiPembimbing, 2)
            : null;
        $nilaiAkhir = $total !== null ? round($total / 2, 2) : null;

        return [
            'nama_mahasiswa' => $pengajuan->mahasiswa?->nama_lengkap ?? '-',
            'nim' => $pengajuan->mahasiswa?->nim ?? '-',
            'instansi' => $pengajuan->mitra?->nama_instansi ?? $pengajuan->nama_instansi_manual ?? '-',
            'dosen_pembimbing' => $pengajuan->bimbingans
                ->map(fn($bimbingan) => $bimbingan->dosen?->nama_dosen)
                ->filter()
                ->unique()
                ->values()
                ->implode(', ') ?: 'Belum Ditentukan',
            'pembimbing_lapangan' => $pengajuan->pembimbingLapangan?->nama ?? $pengajuan->pic_nama ?? 'Belum Ditentukan',
            'nilai_dosen' => $nilaiDosen,
            'nilai_pembimbing' => $nilaiPembimbing,
            'total_nilai' => $total,
            'nilai_akhir' => $nilaiAkhir,
            'status_key' => $this->statusKey($nilaiDosen, $nilaiPembimbing),
            'status_label' => $this->statusLabel($nilaiDosen, $nilaiPembimbing),
        ];
    }

    private function statusKey(?float $nilaiDosen, ?float $nilaiPembimbing): string
    {
        if ($nilaiDosen !== null && $nilaiPembimbing !== null) {
            return 'lengkap';
        }

        if ($nilaiDosen === null && $nilaiPembimbing !== null) {
            return 'menunggu_dosen';
        }

        if ($nilaiDosen !== null && $nilaiPembimbing === null) {
            return 'menunggu_pembimbing';
        }

        return 'belum_ada';
    }

    private function statusLabel(?float $nilaiDosen, ?float $nilaiPembimbing): string
    {
        return $this->statusOptions()[$this->statusKey($nilaiDosen, $nilaiPembimbing)];
    }

    private function statusOptions(): array
    {
        return [
            'lengkap' => 'Lengkap',
            'menunggu_dosen' => 'Menunggu Dosen Pembimbing',
            'menunggu_pembimbing' => 'Menunggu Pembimbing Lapangan',
            'belum_ada' => 'Belum Ada Nilai',
        ];
    }

    private function exportHeadings(): array
    {
        return [
            'No.',
            'Nama Mahasiswa',
            'NIM',
            'Instansi/Mitra',
            'Dosen Pembimbing',
            'Pembimbing Lapangan',
            'Nilai Dosen Pembimbing',
            'Nilai Pembimbing Lapangan',
            'Total Nilai',
            'Nilai Akhir',
            'Status Penilaian',
        ];
    }

    private function exportRow(array $row, int $number, bool $forCsv): array
    {
        $escape = fn($value) => $forCsv ? $this->escapeSpreadsheetText($value) : $this->escapeSpreadsheetText($value);

        return [
            $number,
            $escape($row['nama_mahasiswa']),
            $escape($row['nim']),
            $escape($row['instansi']),
            $escape($row['dosen_pembimbing']),
            $escape($row['pembimbing_lapangan']),
            $this->formatExportNumber($row['nilai_dosen']),
            $this->formatExportNumber($row['nilai_pembimbing']),
            $this->formatExportNumber($row['total_nilai']),
            $this->formatExportNumber($row['nilai_akhir']),
            $escape($row['status_label']),
        ];
    }

    private function exportNumber(?float $value): float|string
    {
        return $value === null ? '—' : round($value, 2);
    }

    private function formatExportNumber(?float $value): float|string
    {
        return $value === null ? '-' : round($value, 2);
    }

    private function perPage(Request $request): int
    {
        $perPage = (int) $request->input('per_page', 10);

        return in_array($perPage, $this->perPageOptions(), true) ? $perPage : 10;
    }

    private function perPageOptions(): array
    {
        return [5, 10, 50, 100, 200];
    }

    private function escapeSpreadsheetText(?string $value): string
    {
        $value = (string) ($value ?? '');
        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@'], true)) {
            return "'" . $value;
        }

        return $value;
    }
}
