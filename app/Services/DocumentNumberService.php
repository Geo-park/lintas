<?php

namespace App\Services;

use App\Models\DocumentSequence;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DocumentNumberService
{
    /**
     * Map bulan numerik ke angka Romawi.
     */
    protected const ROMAN_MONTHS = [
        1 => 'I',
        2 => 'II',
        3 => 'III',
        4 => 'IV',
        5 => 'V',
        6 => 'VI',
        7 => 'VII',
        8 => 'VIII',
        9 => 'IX',
        10 => 'X',
        11 => 'XI',
        12 => 'XII',
    ];

    /**
     * Generate nomor surat magang otomatis bulanan.
     * Format: 4XXX/{unit_code}/{classification_code}/{BULAN_ROMAWI}/{TAHUN}
     * Contoh: 4001/Un.17/F.IV.J.3/PP.001/XI/2026
     *
     * @param Carbon|null $date Tanggal acuan (default: now di zona Asia/Jakarta)
     * @param string $unitCode Kode unit instansi (default: Un.17/F.IV.J.3)
     * @param string $classificationCode Kode klasifikasi surat (default: PP.001)
     * @param string $docTypePrefix Digit awalan jenis surat (default: '4' untuk surat magang)
     * @return array [ 'nomor_surat' => string, 'urutan' => int, 'year' => int, 'month' => int ]
     * @throws RuntimeException Jika nomor urut melebihi 999
     */
    public function generateNomorSuratMagang(
        ?Carbon $date = null,
        ?string $unitCode = null,
        ?string $classificationCode = null,
        ?string $docTypePrefix = null
    ): array {
        $now = ($date ? $date->copy() : Carbon::now())->setTimezone('Asia/Jakarta');
        $year = (int) $now->year;
        $month = (int) $now->month;
        $documentType = 'surat_magang';

        $unitCode = $unitCode ?: config('surat.default_unit_code', 'Un.17/F.VI.J.3');
        $classificationCode = $classificationCode ?: config('surat.default_classification_code', 'PP.001');
        $docTypePrefix = $docTypePrefix ?: config('surat.doc_type_prefix', '4');

        return DB::transaction(function () use ($documentType, $unitCode, $classificationCode, $year, $month, $docTypePrefix) {
            // 1. Inisialisasi atomik baris sequence untuk bulan baru menggunakan INSERT ... ON CONFLICT DO NOTHING
            // Menjamin baris sequence selalu ada di PostgreSQL sebelum lockForUpdate() dieksekusi.
            DB::table('document_sequences')->insertOrIgnore([
                'document_type' => $documentType,
                'unit_code' => $unitCode,
                'classification_code' => $classificationCode,
                'year' => $year,
                'month' => $month,
                'last_number' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // 2. Pessimistic row-level locking pada baris yang sudah dijamin ada
            $sequence = DocumentSequence::where('document_type', $documentType)
                ->where('unit_code', $unitCode)
                ->where('classification_code', $classificationCode)
                ->where('year', $year)
                ->where('month', $month)
                ->lockForUpdate()
                ->firstOrFail();

            $nextNumber = $sequence->last_number + 1;

            if ($nextNumber > 999) {
                throw new RuntimeException("Batas maksimal penomoran surat bulanan (999) telah tercapai untuk periode {$month}/{$year}. Silakan hubungi administrator.");
            }

            $sequence->last_number = $nextNumber;
            $sequence->save();

            $formattedUrutan = str_pad((string) $nextNumber, 3, '0', STR_PAD_LEFT);
            $romanMonth = self::ROMAN_MONTHS[$month] ?? 'I';
            $nomorSurat = "{$docTypePrefix}{$formattedUrutan}/{$unitCode}/{$classificationCode}/{$romanMonth}/{$year}";

            return [
                'nomor_surat' => $nomorSurat,
                'urutan' => $nextNumber,
                'year' => $year,
                'month' => $month,
            ];
        }, 3);
    }

    /**
     * Mendapatkan angka Romawi dari bulan (1-12).
     */
    public static function getRomanMonth(int $month): string
    {
        return self::ROMAN_MONTHS[$month] ?? 'I';
    }
}
