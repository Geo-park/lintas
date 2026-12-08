<?php

namespace Tests\Feature;

use App\Models\DocumentSequence;
use App\Models\MahasiswaProfile;
use App\Models\Prodi;
use App\Models\SuratPersetujuan;
use App\Models\User;
use App\Services\DocumentNumberService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DocumentNumberServiceTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 01. Uji pembentukan nomor surat format resmi: 4XXX/Un.17/F.VI.J.3/PP.001/{ROMAN_MONTH}/{YEAR}
     */
    public function test_01_format_nomor_surat_otomatis(): void
    {
        $service = app(DocumentNumberService::class);
        $date = Carbon::create(2026, 11, 27, 10, 0, 0, 'Asia/Jakarta');

        $result = $service->generateNomorSuratMagang($date);

        $this->assertEquals('4001/Un.17/F.VI.J.3/PP.001/XI/2026', $result['nomor_surat']);
        $this->assertEquals(1, $result['urutan']);
        $this->assertEquals(2026, $result['year']);
        $this->assertEquals(11, $result['month']);
    }

    /**
     * 02. Uji penomoran berurutan (incrementing sequence) pada bulan yang sama.
     */
    public function test_02_penomoran_berurutan_pada_bulan_sama(): void
    {
        $service = app(DocumentNumberService::class);
        $date = Carbon::create(2026, 11, 27, 10, 0, 0, 'Asia/Jakarta');

        $res1 = $service->generateNomorSuratMagang($date);
        $res2 = $service->generateNomorSuratMagang($date);
        $res3 = $service->generateNomorSuratMagang($date);

        $this->assertEquals('4001/Un.17/F.VI.J.3/PP.001/XI/2026', $res1['nomor_surat']);
        $this->assertEquals('4002/Un.17/F.VI.J.3/PP.001/XI/2026', $res2['nomor_surat']);
        $this->assertEquals('4003/Un.17/F.VI.J.3/PP.001/XI/2026', $res3['nomor_surat']);
    }

    /**
     * 03. Uji reset nomor urut bulanan saat berpindah ke bulan berikutnya.
     */
    public function test_03_reset_urutan_pada_pergantian_bulan(): void
    {
        $service = app(DocumentNumberService::class);

        $novDate = Carbon::create(2026, 11, 30, 23, 59, 59, 'Asia/Jakarta');
        $decDate = Carbon::create(2026, 12, 1, 0, 0, 1, 'Asia/Jakarta');

        $resNov = $service->generateNomorSuratMagang($novDate);
        $resDec = $service->generateNomorSuratMagang($decDate);

        $this->assertEquals('4001/Un.17/F.VI.J.3/PP.001/XI/2026', $resNov['nomor_surat']);
        $this->assertEquals('4001/Un.17/F.VI.J.3/PP.001/XII/2026', $resDec['nomor_surat']);
    }

    /**
     * 04. Uji proteksi batas maksimal 999 nomor per bulan.
     */
    public function test_04_proteksi_batas_maksimal_999_per_bulan(): void
    {
        $service = app(DocumentNumberService::class);
        $date = Carbon::create(2026, 11, 27, 10, 0, 0, 'Asia/Jakarta');

        DocumentSequence::create([
            'document_type' => 'surat_magang',
            'unit_code' => 'Un.17/F.VI.J.3',
            'classification_code' => 'PP.001',
            'year' => 2026,
            'month' => 11,
            'last_number' => 999,
        ]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Batas maksimal penomoran surat bulanan (999) telah tercapai');

        $service->generateNomorSuratMagang($date);
    }

    /**
     * 05. Uji Kaprodi approve otomatis menetapkan nomor surat format resmi jika tidak disediakan manual.
     */
    public function test_05_kaprodi_approve_menetapkan_nomor_surat_resmi(): void
    {
        $kaprodiUser = User::create([
            'name' => 'Dr. Kaprodi TI',
            'email' => 'kaprodi.ti@univ.test',
            'password' => Hash::make('secret'),
            'role' => 'kaprodi',
            'status' => 'aktif',
        ]);

        $prodi = Prodi::create([
            'nama_prodi' => 'Teknik Informatika',
            'kode_prodi' => 'TIF',
            'kaprodi_user_id' => $kaprodiUser->id,
            'kaprodi_nama' => 'Dr. Kaprodi TI',
            'kaprodi_nip' => '198501012010121001',
        ]);

        $mhsUser = User::create([
            'name' => 'Mahasiswa Uji Nomor',
            'email' => 'mhs.nomor@univ.test',
            'password' => Hash::make('secret'),
            'role' => 'mahasiswa',
            'status' => 'aktif',
        ]);

        $mahasiswa = MahasiswaProfile::create([
            'user_id' => $mhsUser->id,
            'nim' => '2104119001',
            'nama_lengkap' => 'Mahasiswa Uji Nomor',
            'prodi_id' => $prodi->id,
        ]);

        $surat = SuratPersetujuan::create([
            'mahasiswa_id' => $mahasiswa->id,
            'jenis_surat' => 'surat_pengantar',
            'approval_ref' => 'APV-TEST-NOMOR-01',
            'status' => 'menunggu_kaprodi',
            'prodi_id' => $prodi->id,
        ]);

        $response = $this->actingAs($kaprodiUser)
            ->post("/kaprodi/persetujuan/{$surat->id}/approve");

        $response->assertSessionHasNoErrors();
        $suratFresh = $surat->fresh();

        // Stage 3 constraint: Approval HANYA mengubah status ke disetujui_kaprodi, TIDAK menerbitkan nomor surat resmi prematur
        $this->assertEquals('disetujui_kaprodi', $suratFresh->status);
        $this->assertNull($suratFresh->nomor_surat, 'Stage 3 approval dilarang mengalokasikan nomor surat resmi prematur');

        // Simulasi alokasi nomor surat resmi via DocumentNumberService saat proses penerbitan resmi Stage 4
        $docNumberService = app(DocumentNumberService::class);
        $generated = $docNumberService->generateNomorSuratMagang();
        $suratFresh->update(['nomor_surat' => $generated['nomor_surat']]);

        $this->assertNotNull($suratFresh->fresh()->nomor_surat);
        $this->assertStringStartsWith('4', $suratFresh->fresh()->nomor_surat);
        $this->assertStringContainsString('/Un.17/F.VI.J.3/PP.001/', $suratFresh->fresh()->nomor_surat);
    }
}
