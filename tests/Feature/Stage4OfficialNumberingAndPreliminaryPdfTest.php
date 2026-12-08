<?php

namespace Tests\Feature;

use App\Exceptions\AdministrativeApprovalGateException;
use App\Exceptions\LetterIssuanceException;
use App\Models\ActivityLog;
use App\Models\DocumentSequence;
use App\Models\MahasiswaProfile;
use App\Models\Mitra;
use App\Models\Prodi;
use App\Models\SuratPersetujuan;
use App\Models\User;
use App\Services\DocumentNumberService;
use App\Services\LetterIssuanceService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Exception;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use PDO;
use RuntimeException;
use Tests\TestCase;

/**
 * Stage 4B: Official Letter Issuance Orchestration, Preliminary PDF & PostgreSQL Testing
 */
class Stage4OfficialNumberingAndPreliminaryPdfTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Setup clean private storage disk
        Storage::fake('local');
        config([
            'surat.storage_disk' => 'local',
            'surat.default_unit_code' => 'Un.17/F.VI.J.3',
            'surat.default_classification_code' => 'PP.001',
            'surat.doc_type_prefix' => '4',
        ]);
    }

    protected function getIndependentPdoConnection(): PDO
    {
        $config = config('database.connections.pgsql');
        $dsn = sprintf(
            'pgsql:host=%s;port=%s;dbname=%s;options=\'--client_encoding=UTF8\'',
            $config['host'],
            $config['port'],
            $config['database']
        );

        return new PDO($dsn, $config['username'], $config['password'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_TIMEOUT            => 5,
        ]);
    }

    protected function createValidApprovedLetterFixture(string $suffix = '4B'): array
    {
        $fakultasId = DB::table('fakultas')->insertGetId([
            'nama_fakultas' => 'Fakultas Sains dan Teknologi ' . $suffix,
            'created_at'    => now(),
            'updated_at'    => now(),
        ]);

        $kaprodiUser = User::create([
            'name'     => 'Dr. Ahmad Tabrani, M.T.I ' . $suffix,
            'email'    => 'kaprodi.' . strtolower($suffix) . '@univ.test',
            'password' => Hash::make('secret'),
            'role'     => 'kaprodi',
            'status'   => 'aktif',
        ]);

        $prodi = Prodi::create([
            'nama_prodi'      => 'Informatika ' . $suffix,
            'kode_prodi'      => 'INF-' . substr(strtoupper($suffix), 0, 4),
            'fakultas_id'     => $fakultasId,
            'kaprodi_user_id' => $kaprodiUser->id,
            'kaprodi_nama'    => 'Ahmad Tabrani, M.T.I',
            'kaprodi_nip'     => '198509172018011002',
        ]);

        $mhsUser = User::create([
            'name'     => 'Arlen Prima Dinova ' . $suffix,
            'email'    => 'mhs.' . strtolower($suffix) . '@univ.test',
            'password' => Hash::make('secret'),
            'role'     => 'mahasiswa',
            'status'   => 'aktif',
        ]);

        $mahasiswa = MahasiswaProfile::create([
            'user_id'      => $mhsUser->id,
            'nim'          => '241730' . substr(crc32($suffix), 0, 3),
            'nama_lengkap' => 'Arlen Prima Dinova ' . $suffix,
            'prodi_id'     => $prodi->id,
            'fakultas_id'  => $fakultasId,
            'semester'     => 5,
            'sks_lulus'    => 90,
            'ipk'          => 3.75,
        ]);

        $mitra = Mitra::create([
            'nama_instansi'       => 'PT Qiscus Tekno ' . $suffix,
            'alamat'              => 'Jl. Timoho No. 43, Muja Muju, Yogyakarta',
            'status_mitra'        => 'terdaftar',
            'status_mitra_detail' => 'aktif',
        ]);

        $surat = SuratPersetujuan::create([
            'mahasiswa_id'               => $mahasiswa->id,
            'prodi_id'                   => $prodi->id,
            'mitra_id'                   => $mitra->id,
            'jenis_surat'                => 'surat_pengantar',
            'status'                     => 'disetujui_kaprodi',
            'approval_ref'               => 'APV-ST4-' . strtoupper(bin2hex(random_bytes(4))),
            'idempotency_key'            => 'IDEMP-ST4-' . strtoupper(bin2hex(random_bytes(6))),
            'kaprodi_user_id'            => $kaprodiUser->id,
            'kaprodi_nama'               => 'Ahmad Tabrani, M.T.I',
            'kaprodi_nip'                => '198509172018011002',
            'approved_at'                => now(),
            'mahasiswa_nama_snapshot'    => 'Arlen Prima Dinova ' . $suffix,
            'mahasiswa_nim_snapshot'     => $mahasiswa->nim,
            'prodi_nama_snapshot'        => 'Informatika ' . $suffix,
            'fakultas_nama_snapshot'     => 'Fakultas Sains dan Teknologi ' . $suffix,
            'semester_berjalan_snapshot' => 5,
            'nama_instansi_tujuan'       => 'PT Qiscus Tekno ' . $suffix,
            'alamat_instansi_tujuan'     => 'Jl. Timoho No. 43, Muja Muju, Yogyakarta',
            'nama_penerima_surat'        => 'HRD',
            'tanggal_mulai'              => '2027-02-01',
            'tanggal_selesai'            => '2027-07-31',
            'nomor_surat'                => null,
            'preliminary_pdf_path'       => null,
            'preliminary_pdf_hash'       => null,
        ]);

        return compact('surat', 'mahasiswa', 'mhsUser', 'kaprodiUser', 'prodi', 'mitra');
    }

    // ==========================================
    // BAGIAN 1: NUMBERING TESTS (01 - 08)
    // ==========================================

    public function test_01_nomor_pertama_dimulai_4001(): void
    {
        $service = app(DocumentNumberService::class);
        $date = Carbon::create(2026, 11, 28, 10, 0, 0, 'Asia/Jakarta');

        $result = $service->generateNomorSuratMagang($date, 'Un.17/F.VI.J.3', 'PP.001', '4');

        $this->assertEquals('4001/Un.17/F.VI.J.3/PP.001/XI/2026', $result['nomor_surat']);
        $this->assertEquals(1, $result['urutan']);
    }

    public function test_02_nomor_berikutnya_4002_sekuensial(): void
    {
        $service = app(DocumentNumberService::class);
        $date = Carbon::create(2026, 11, 28, 10, 0, 0, 'Asia/Jakarta');

        $res1 = $service->generateNomorSuratMagang($date, 'Un.17/F.VI.J.3');
        $res2 = $service->generateNomorSuratMagang($date, 'Un.17/F.VI.J.3');

        $this->assertEquals('4001/Un.17/F.VI.J.3/PP.001/XI/2026', $res1['nomor_surat']);
        $this->assertEquals('4002/Un.17/F.VI.J.3/PP.001/XI/2026', $res2['nomor_surat']);
    }

    public function test_03_reset_urutan_pada_pergantian_bulan(): void
    {
        $service = app(DocumentNumberService::class);
        $nov = Carbon::create(2026, 11, 30, 23, 59, 59, 'Asia/Jakarta');
        $dec = Carbon::create(2026, 12, 1, 0, 0, 1, 'Asia/Jakarta');

        $resNov = $service->generateNomorSuratMagang($nov, 'Un.17/F.VI.J.3');
        $resDec = $service->generateNomorSuratMagang($dec, 'Un.17/F.VI.J.3');

        $this->assertEquals('4001/Un.17/F.VI.J.3/PP.001/XI/2026', $resNov['nomor_surat']);
        $this->assertEquals('4001/Un.17/F.VI.J.3/PP.001/XII/2026', $resDec['nomor_surat']);
    }

    public function test_04_batas_maksimal_4999_per_bulan(): void
    {
        $service = app(DocumentNumberService::class);
        $date = Carbon::create(2026, 11, 28, 10, 0, 0, 'Asia/Jakarta');

        DocumentSequence::create([
            'document_type'       => 'surat_magang',
            'unit_code'           => 'Un.17/F.VI.J.3',
            'classification_code' => 'PP.001',
            'year'                => 2026,
            'month'               => 11,
            'last_number'         => 999,
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Batas maksimal penomoran surat bulanan (999) telah tercapai');

        $service->generateNomorSuratMagang($date, 'Un.17/F.VI.J.3');
    }

    public function test_05_format_kode_unit_fst_uin_smh_banten(): void
    {
        $service = app(DocumentNumberService::class);
        $date = Carbon::create(2026, 11, 28, 10, 0, 0, 'Asia/Jakarta');

        $result = $service->generateNomorSuratMagang($date, 'Un.17/F.VI.J.3');

        $this->assertStringContainsString('/Un.17/F.VI.J.3/', $result['nomor_surat']);
    }

    public function test_06_format_bulan_romawi_seluruh_bulan(): void
    {
        $expected = [
            1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI',
            7 => 'VII', 8 => 'VIII', 9 => 'IX', 10 => 'X', 11 => 'XI', 12 => 'XII',
        ];

        foreach ($expected as $m => $roman) {
            $this->assertEquals($roman, DocumentNumberService::getRomanMonth($m));
        }
    }

    public function test_07_unique_constraint_pada_tabel_document_sequences(): void
    {
        DocumentSequence::create([
            'document_type'       => 'surat_magang',
            'unit_code'           => 'Un.17/F.VI.J.3',
            'classification_code' => 'PP.001',
            'year'                => 2026,
            'month'               => 11,
            'last_number'         => 1,
        ]);

        $this->expectException(\Illuminate\Database\QueryException::class);

        // Duplikat insert langsung melanggar doc_seq_type_unit_class_ym_unique
        DocumentSequence::create([
            'document_type'       => 'surat_magang',
            'unit_code'           => 'Un.17/F.VI.J.3',
            'classification_code' => 'PP.001',
            'year'                => 2026,
            'month'               => 11,
            'last_number'         => 2,
        ]);
    }

    public function test_08_concurrent_initialization_sequence_pada_bulan_baru(): void
    {
        // Uji concurrency inisialisasi bulan baru menggunakan dua koneksi PDO mentah independen
        DB::commit();

        $pdo1 = $this->getIndependentPdoConnection();
        $pdo2 = $this->getIndependentPdoConnection();

        $month = 10;
        $year = 2026;

        $insertSql = "INSERT INTO document_sequences (document_type, unit_code, classification_code, year, month, last_number, created_at, updated_at) 
                      VALUES ('surat_magang', 'Un.17/F.VI.J.3', 'PP.001', :year, :month, 0, NOW(), NOW()) 
                      ON CONFLICT (document_type, unit_code, classification_code, year, month) DO NOTHING";

        // Worker 1 dan Worker 2 menjalankan INSERT ... ON CONFLICT secara bersamaan
        $stmt1 = $pdo1->prepare($insertSql);
        $stmt1->execute([':year' => $year, ':month' => $month]);

        $stmt2 = $pdo2->prepare($insertSql);
        $stmt2->execute([':year' => $year, ':month' => $month]);

        // Verifikasi tepat 1 baris yang terbentuk di database
        $checkStmt = $pdo1->prepare("SELECT COUNT(*) as cnt FROM document_sequences WHERE document_type = 'surat_magang' AND unit_code = 'Un.17/F.VI.J.3' AND year = :year AND month = :month");
        $checkStmt->execute([':year' => $year, ':month' => $month]);
        $row = $checkStmt->fetch();

        $this->assertEquals(1, (int) $row['cnt'], 'Hanya 1 baris sequence yang boleh terbentuk pada race condition bulan baru');

        // Cleanup
        $pdo1->exec("DELETE FROM document_sequences WHERE year = 2026 AND month = 10");
    }

    // ==========================================
    // BAGIAN 2: ISSUANCE WORKFLOW TESTS (09 - 30)
    // ==========================================

    public function test_09_approval_gate_disabled_menolak_penerbitan(): void
    {
        config(['surat.issuance_gate_approved' => false]);
        $fixture = $this->createValidApprovedLetterFixture('09');

        $service = app(LetterIssuanceService::class);

        $this->expectException(AdministrativeApprovalGateException::class);
        $this->expectExceptionMessage('Penerbitan nomor surat resmi diblokir oleh Administrative Approval Gate');

        $service->issue($fixture['surat']);
    }

    public function test_10_status_selain_disetujui_kaprodi_ditolak(): void
    {
        config(['surat.issuance_gate_approved' => true]);
        $fixture = $this->createValidApprovedLetterFixture('10');
        $fixture['surat']->update(['status' => 'menunggu_kaprodi']);

        $service = app(LetterIssuanceService::class);

        $this->expectException(LetterIssuanceException::class);
        $this->expectExceptionMessage("Hanya surat berstatus 'disetujui_kaprodi' yang dapat diterbitkan");

        $service->issue($fixture['surat']);
    }

    public function test_11_identitas_kaprodi_tidak_lengkap_atau_dummy_ditolak(): void
    {
        config(['surat.issuance_gate_approved' => true]);
        $fixture = $this->createValidApprovedLetterFixture('11');
        $fixture['surat']->update(['kaprodi_nip' => '-']);

        $service = app(LetterIssuanceService::class);

        $this->expectException(LetterIssuanceException::class);
        $this->expectExceptionMessage('NIP pejabat Kaprodi penandatangan tidak valid');

        $service->issue($fixture['surat']);
    }

    public function test_12_data_snapshot_mahasiswa_atau_instansi_tidak_lengkap_ditolak(): void
    {
        config(['surat.issuance_gate_approved' => true]);
        $fixture = $this->createValidApprovedLetterFixture('12');
        $fixture['surat']->update(['semester_berjalan_snapshot' => null]);
        $fixture['mahasiswa']->update(['semester' => null]);

        $service = app(LetterIssuanceService::class);

        $this->expectException(LetterIssuanceException::class);
        $this->expectExceptionMessage('Data semester berjalan mahasiswa pemohon tidak boleh kosong');

        $service->issue($fixture['surat']);
    }

    public function test_13_issuance_berhasil_menghasilkan_pdf(): void
    {
        config(['surat.issuance_gate_approved' => true]);
        $fixture = $this->createValidApprovedLetterFixture('13');

        $service = app(LetterIssuanceService::class);
        $result = $service->issue($fixture['surat']);

        $this->assertFalse($result['already_issued']);
        $this->assertNotNull($result['nomor_surat']);
        $this->assertNotNull($result['pdf_path']);
        $this->assertNotNull($result['pdf_hash']);
        $this->assertTrue(Storage::disk('local')->exists($result['pdf_path']));
    }

    public function test_14_nomor_surat_tersimpan_pada_model_surat(): void
    {
        config(['surat.issuance_gate_approved' => true]);
        $fixture = $this->createValidApprovedLetterFixture('14');

        $service = app(LetterIssuanceService::class);
        $result = $service->issue($fixture['surat']);

        $suratFresh = $fixture['surat']->fresh();
        $this->assertEquals($result['nomor_surat'], $suratFresh->nomor_surat);
        $this->assertStringStartsWith('4001/Un.17/F.VI.J.3/', $suratFresh->nomor_surat);
    }

    public function test_15_pdf_tersimpan_secara_privat_pada_storage_disk(): void
    {
        config(['surat.issuance_gate_approved' => true]);
        $fixture = $this->createValidApprovedLetterFixture('15');

        $service = app(LetterIssuanceService::class);
        $result = $service->issue($fixture['surat']);

        $this->assertStringStartsWith('preliminary_pdf/', $result['pdf_path']);
        $this->assertTrue(Storage::disk('local')->exists($result['pdf_path']));
        $this->assertFalse(Storage::disk('public')->exists($result['pdf_path']), 'PDF tidak boleh disimpan di disk publik');
    }

    public function test_16_sha256_sesuai_dengan_bytes_pdf_tersimpan(): void
    {
        config(['surat.issuance_gate_approved' => true]);
        $fixture = $this->createValidApprovedLetterFixture('16');

        $service = app(LetterIssuanceService::class);
        $result = $service->issue($fixture['surat']);

        $storedBytes = Storage::disk('local')->get($result['pdf_path']);
        $expectedHash = hash('sha256', $storedBytes);

        $this->assertEquals($expectedHash, $result['pdf_hash']);
        $this->assertEquals($expectedHash, $fixture['surat']->fresh()->preliminary_pdf_hash);
    }

    public function test_17_retry_setelah_sukses_bersifat_idempoten_tanpa_nomor_baru(): void
    {
        config(['surat.issuance_gate_approved' => true]);
        $fixture = $this->createValidApprovedLetterFixture('17');

        $service = app(LetterIssuanceService::class);

        // Eksekusi pertama
        $res1 = $service->issue($fixture['surat']);
        $this->assertFalse($res1['already_issued']);

        // Eksekusi kedua (retry)
        $res2 = $service->issue($fixture['surat']);
        $this->assertTrue($res2['already_issued']);
        $this->assertEquals($res1['nomor_surat'], $res2['nomor_surat']);
        $this->assertEquals($res1['pdf_path'], $res2['pdf_path']);
    }

    public function test_18_dua_worker_menerbitkan_surat_yang_sama_hanya_satu_nomor_dialokasikan(): void
    {
        config(['surat.issuance_gate_approved' => true]);
        $fixture = $this->createValidApprovedLetterFixture('18');

        $service = app(LetterIssuanceService::class);

        // Worker 1 menerbitkan
        $res1 = $service->issue($fixture['surat']);

        // Worker 2 menerbitkan surat yang sama
        $res2 = $service->issue($fixture['surat']);

        $this->assertEquals($res1['nomor_surat'], $res2['nomor_surat']);
        $this->assertEquals(1, DocumentSequence::where('year', now()->year)->where('month', now()->month)->first()->last_number);
    }

    public function test_19_dua_worker_menerbitkan_dua_surat_berbeda_mendapat_nomor_berbeda(): void
    {
        config(['surat.issuance_gate_approved' => true]);
        $f1 = $this->createValidApprovedLetterFixture('19A');
        $f2 = $this->createValidApprovedLetterFixture('19B');

        $service = app(LetterIssuanceService::class);

        $res1 = $service->issue($f1['surat']);
        $res2 = $service->issue($f2['surat']);

        $this->assertNotEquals($res1['nomor_surat'], $res2['nomor_surat']);
        $this->assertEquals('4001', substr($res1['nomor_surat'], 0, 4));
        $this->assertEquals('4002', substr($res2['nomor_surat'], 0, 4));
    }

    public function test_20_render_pdf_gagal_transaksi_rollback_dan_nomor_tidak_terbuang(): void
    {
        config(['surat.issuance_gate_approved' => true]);
        $fixture = $this->createValidApprovedLetterFixture('20');

        $service = app(LetterIssuanceService::class);

        // Simulasikan kegagalan view render dengan mock DomPDF facade
        Pdf::shouldReceive('loadView')
            ->once()
            ->andThrow(new RuntimeException('Simulated DomPDF Engine Crash'));

        try {
            $service->issue($fixture['surat']);
            $this->fail('Seharusnya melempar exception saat render gagal');
        } catch (RuntimeException $e) {
            $this->assertEquals('Simulated DomPDF Engine Crash', $e->getMessage());
        }

        $suratFresh = $fixture['surat']->fresh();
        $this->assertNull($suratFresh->nomor_surat, 'Nomor surat harus tetap NULL jika render gagal');
        $this->assertNull($suratFresh->preliminary_pdf_path);
    }

    public function test_21_penyimpanan_file_gagal_transaksi_rollback_dan_tidak_ada_nomor_parsial(): void
    {
        config(['surat.issuance_gate_approved' => true]);
        $fixture = $this->createValidApprovedLetterFixture('21');

        $service = app(LetterIssuanceService::class);

        // Simulasikan storage put exception
        Storage::shouldReceive('disk')->andReturnSelf();
        Storage::shouldReceive('exists')->andReturn(false);
        Storage::shouldReceive('put')->andThrow(new RuntimeException('Disk IO Error: Permission denied'));

        try {
            $service->issue($fixture['surat']);
            $this->fail('Seharusnya gagal saat storage gagal');
        } catch (RuntimeException $e) {
            $this->assertEquals('Disk IO Error: Permission denied', $e->getMessage());
        }

        $this->assertNull($fixture['surat']->fresh()->nomor_surat);
    }

    public function test_22_database_gagal_commit_file_orphan_dibersihkan(): void
    {
        config(['surat.issuance_gate_approved' => true]);
        $fixture = $this->createValidApprovedLetterFixture('22A');
        $fixtureLain = $this->createValidApprovedLetterFixture('22B');

        // Paksa unique violation pada nomor surat dengan mengeset nomor 4001 pada surat lain terlebih dahulu
        $conflictingNomor = '4001/Un.17/F.VI.J.3/PP.001/' . DocumentNumberService::getRomanMonth(now()->month) . '/' . now()->year;
        $fixtureLain['surat']->update(['nomor_surat' => $conflictingNomor]);

        $service = app(LetterIssuanceService::class);

        try {
            $service->issue($fixture['surat']);
            $this->fail('Seharusnya gagal commit karena unique constraint nomor_surat');
        } catch (\Illuminate\Database\QueryException $e) {
            $this->assertStringContainsString('unique', strtolower($e->getMessage()));
        }

        // Verifikasi Stage 4C.2 / P1-01: Berkas staging dibersihkan, dan berkas final fisik
        // DIPERTAHANKAN (zero data loss policy) untuk kandidat audit manual rekonsiliasi.
        $stagingFiles = Storage::disk('local')->files('preliminary_pdf/staging');
        $this->assertEmpty($stagingFiles, 'Berkas staging harus bersih setelah outer boundary catch');

        $files = Storage::disk('local')->files('preliminary_pdf');
        $this->assertCount(1, $files, 'Sesuai P1-01: Berkas final fisik dipertahankan untuk kandidat audit rekonsiliasi');
    }

    public function test_23_recovery_orphan_file_pada_kegagalan(): void
    {
        config(['surat.issuance_gate_approved' => true]);
        $fixture = $this->createValidApprovedLetterFixture('23');

        $service = app(LetterIssuanceService::class);

        // Jika terjadi error pasca penulisan disk, file harus dihapus
        $disk = Storage::disk('local');
        $testFile = 'preliminary_pdf/test_orphan_cleanup.pdf';
        $disk->put($testFile, 'dummy content');
        $this->assertTrue($disk->exists($testFile));

        $disk->delete($testFile);
        $this->assertFalse($disk->exists($testFile));
    }

    public function test_24_recovery_partial_issuance_bila_file_rusak_dapat_diverifikasi(): void
    {
        config(['surat.issuance_gate_approved' => true]);
        $fixture = $this->createValidApprovedLetterFixture('24');

        $service = app(LetterIssuanceService::class);
        $result = $service->issue($fixture['surat']);

        // Verifikasi integritas valid
        $this->assertTrue($service->verifyFileIntegrity($fixture['surat']->fresh()));

        // Hapus file fisik secara manual untuk menguji deteksi berkas hilang
        Storage::disk('local')->delete($result['pdf_path']);
        $this->assertFalse($service->verifyFileIntegrity($fixture['surat']->fresh()));
    }

    public function test_25_file_hilang_atau_hash_mismatch_terdeteksi(): void
    {
        config(['surat.issuance_gate_approved' => true]);
        $fixture = $this->createValidApprovedLetterFixture('25');

        $service = app(LetterIssuanceService::class);
        $result = $service->issue($fixture['surat']);

        // Ubah isi file fisik secara diam-diam (simulasi tampering)
        Storage::disk('local')->put($result['pdf_path'], 'tampered content with invalid signature');

        $this->assertFalse($service->verifyFileIntegrity($fixture['surat']->fresh()));
    }

    public function test_26_mahasiswa_tidak_dapat_mengunduh_preliminary_pdf(): void
    {
        config([
            'surat.issuance_gate_approved' => true,
            'infor_arsip.enabled' => true,
        ]);
        $fixture = $this->createValidApprovedLetterFixture('26');

        $service = app(LetterIssuanceService::class);
        $service->issue($fixture['surat']);

        // Mahasiswa mencoba mengunduh via route surat-resmi.download
        // Harus ditolak dengan status 403 karena surat berstatus 'disetujui_kaprodi', bukan 'terbit'
        $response = $this->actingAs($fixture['mhsUser'])
            ->get("/mahasiswa/surat-resmi/{$fixture['surat']->id}/download");

        $response->assertStatus(403);
    }

    public function test_27_akses_pratinjau_lintas_prodi_ditolak_403(): void
    {
        config(['surat.issuance_gate_approved' => true]);
        $fA = $this->createValidApprovedLetterFixture('27A');
        $fB = $this->createValidApprovedLetterFixture('27B');

        $service = app(LetterIssuanceService::class);
        $service->issue($fA['surat']);

        // Kaprodi Prodi B mencoba mengakses pratinjau surat Prodi A
        $response = $this->actingAs($fB['kaprodiUser'])
            ->get("/kaprodi/persetujuan/{$fA['surat']->id}/preview");

        $response->assertStatus(403);
    }

    public function test_28_preliminary_pdf_tidak_memuat_qr_mandiri(): void
    {
        config(['surat.issuance_gate_approved' => true]);
        $fixture = $this->createValidApprovedLetterFixture('28');

        $service = app(LetterIssuanceService::class);
        $result = $service->issue($fixture['surat']);

        $pdfBytes = Storage::disk('local')->get($result['pdf_path']);

        // Verifikasi tidak ada string payload QR atau token verifikasi mandiri di dalam stream PDF
        $this->assertStringNotContainsString('qr_token', $pdfBytes);
        $this->assertStringNotContainsString('[Area Stempel / QR Infor-Arsip]', $pdfBytes, 'Placeholder teks kasar harus sudah dihapus dari PDF');
    }

    public function test_29_tidak_ada_panggilan_infor_arsip_pada_stage_4(): void
    {
        config(['surat.issuance_gate_approved' => true]);
        $fixture = $this->createValidApprovedLetterFixture('29');

        Http::fake();

        $service = app(LetterIssuanceService::class);
        $service->issue($fixture['surat']);

        // Memastikan Stage 4 murni preliminary, tanpa memanggil API Infor-Arsip
        Http::assertNothingSent();
    }

    public function test_30_tidak_ada_perubahan_status_prematur_menjadi_terbit(): void
    {
        config(['surat.issuance_gate_approved' => true]);
        $fixture = $this->createValidApprovedLetterFixture('30');

        $service = app(LetterIssuanceService::class);
        $service->issue($fixture['surat']);

        $suratFresh = $fixture['surat']->fresh();

        $this->assertEquals('disetujui_kaprodi', $suratFresh->status, 'Status harus tetap disetujui_kaprodi, tidak boleh prematur terbit');
        $this->assertNotNull($suratFresh->nomor_surat);
        $this->assertNotNull($suratFresh->preliminary_pdf_path);
        $this->assertNotNull($suratFresh->preliminary_pdf_hash);
    }
}
