<?php

namespace Tests\Feature;

use App\Exceptions\LetterIntegrityException;
use App\Exceptions\LetterIssuanceException;
use App\Exceptions\LetterPartialMetadataException;
use App\Models\ActivityLog;
use App\Models\DocumentSequence;
use App\Models\MahasiswaProfile;
use App\Models\Mitra;
use App\Models\Prodi;
use App\Models\SuratPersetujuan;
use App\Models\User;
use App\Services\DocumentNumberService;
use App\Services\LetterIssuanceService;
use App\Support\IssuanceFaultSeam;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use ReflectionClass;
use RuntimeException;
use Tests\TestCase;

class Stage4CFailureInjectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->forgetInstance(IssuanceFaultSeam::class);
        $this->app->forgetInstance(LetterIssuanceService::class);
        Storage::fake('local');
        config([
            'surat.storage_disk' => 'local',
            'surat.default_unit_code' => 'Un.17/F.VI.J.3',
            'surat.default_classification_code' => 'PP.001',
            'surat.doc_type_prefix' => '4',
            'surat.issuance_gate_approved' => true,
        ]);
    }

    protected function tearDown(): void
    {
        $this->app->forgetInstance(IssuanceFaultSeam::class);
        $this->app->forgetInstance(LetterIssuanceService::class);
        parent::tearDown();
    }

    protected function createValidApprovedLetterFixture(string $suffix = '4C'): array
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
            'kaprodi_nip'     => '198509172018011002', // 18-digit valid NIP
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
            'approval_ref'               => 'APV-ST4C-' . strtoupper(bin2hex(random_bytes(4))),
            'idempotency_key'            => 'IDEMP-ST4C-' . strtoupper(bin2hex(random_bytes(6))),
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

    // =========================================================================
    // 1. STATE C & STATE D: IDEMPOTENCY & FAILING CLOSED (ST4B-A01)
    // =========================================================================

    public function test_01_state_c_file_hilang_menolak_nomor_baru_dan_lempar_integrity_exception(): void
    {
        $fixture = $this->createValidApprovedLetterFixture('01');
        $service = app(LetterIssuanceService::class);

        // Penerbitan awal sukses
        $res = $service->issue($fixture['surat']);
        $initialNomor = $res['nomor_surat'];

        // Hapus fisik berkas dari storage (simulasi berkas hilang)
        Storage::disk('local')->delete($res['pdf_path']);

        $seqBefore = DocumentSequence::where('year', now()->year)->where('month', now()->month)->first()->last_number;

        // Upaya penerbitan ulang harus fail closed (throw LetterIntegrityException)
        try {
            $service->issue($fixture['surat']);
            $this->fail('Seharusnya melempar LetterIntegrityException karena berkas fisik hilang');
        } catch (LetterIntegrityException $e) {
            $this->assertStringContainsString('State C', $e->getMessage());
            $this->assertStringContainsString('tidak ditemukan pada disk privat', $e->getMessage());
        }

        // Pastikan tidak ada alokasi nomor baru
        $seqAfter = DocumentSequence::where('year', now()->year)->where('month', now()->month)->first()->last_number;
        $this->assertEquals($seqBefore, $seqAfter, 'Sequence tidak boleh bertambah saat State C terdeteksi');

        $suratFresh = $fixture['surat']->fresh();
        $this->assertEquals($initialNomor, $suratFresh->nomor_surat, 'Nomor surat awal tidak boleh berubah');

        // Pastikan incident tercatat di ActivityLog
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $suratFresh->kaprodi_user_id,
            'aktivitas' => $e->getMessage(),
        ]);
    }

    public function test_02_state_c_hash_mismatch_menolak_nomor_baru_dan_lempar_integrity_exception(): void
    {
        $fixture = $this->createValidApprovedLetterFixture('02');
        $service = app(LetterIssuanceService::class);

        $res = $service->issue($fixture['surat']);

        // Manipulasi isi berkas di disk
        Storage::disk('local')->put($res['pdf_path'], 'tampered-content-for-testing');

        $seqBefore = DocumentSequence::where('year', now()->year)->where('month', now()->month)->first()->last_number;

        try {
            $service->issue($fixture['surat']);
            $this->fail('Seharusnya melempar LetterIntegrityException karena hash fisik mismatch');
        } catch (LetterIntegrityException $e) {
            $this->assertStringContainsString('State C', $e->getMessage());
            $this->assertStringContainsString('Checksum SHA-256 berkas fisik tidak cocok', $e->getMessage());
            $this->assertDatabaseHas('activity_logs', [
                'user_id' => $fixture['surat']->kaprodi_user_id,
                'aktivitas' => $e->getMessage(),
            ]);
        }

        $seqAfter = DocumentSequence::where('year', now()->year)->where('month', now()->month)->first()->last_number;
        $this->assertEquals($seqBefore, $seqAfter);
    }

    public function test_03_state_d_nomor_ada_tapi_path_null_lempar_partial_metadata_exception(): void
    {
        $fixture = $this->createValidApprovedLetterFixture('03');
        $fixture['surat']->update([
            'nomor_surat' => '4001/Un.17/F.VI.J.3/PP.001/XI/2026',
            'preliminary_pdf_path' => null,
            'preliminary_pdf_hash' => null,
        ]);

        $service = app(LetterIssuanceService::class);

        try {
            $service->issue($fixture['surat']);
            $this->fail('Seharusnya melempar LetterPartialMetadataException');
        } catch (LetterPartialMetadataException $e) {
            $this->assertStringContainsString('State D', $e->getMessage());
            $this->assertDatabaseHas('activity_logs', [
                'aktivitas' => $e->getMessage(),
            ]);
        }
    }

    public function test_04_state_d_path_ada_tapi_nomor_null_lempar_partial_metadata_exception(): void
    {
        $fixture = $this->createValidApprovedLetterFixture('04');
        $fixture['surat']->update([
            'nomor_surat' => null,
            'preliminary_pdf_path' => 'preliminary_pdf/test.pdf',
            'preliminary_pdf_hash' => hash('sha256', 'dummy'),
        ]);

        $service = app(LetterIssuanceService::class);

        try {
            $service->issue($fixture['surat']);
            $this->fail('Seharusnya melempar LetterPartialMetadataException');
        } catch (LetterPartialMetadataException $e) {
            $this->assertStringContainsString('State D', $e->getMessage());
            $this->assertDatabaseHas('activity_logs', [
                'aktivitas' => $e->getMessage(),
            ]);
        }
    }

    public function test_05_state_d_hash_ada_tapi_nomor_null_lempar_partial_metadata_exception(): void
    {
        $fixture = $this->createValidApprovedLetterFixture('05');
        $fixture['surat']->update([
            'nomor_surat' => null,
            'preliminary_pdf_path' => null,
            'preliminary_pdf_hash' => hash('sha256', 'dummy'),
        ]);

        $service = app(LetterIssuanceService::class);

        try {
            $service->issue($fixture['surat']);
            $this->fail('Seharusnya melempar LetterPartialMetadataException');
        } catch (LetterPartialMetadataException $e) {
            $this->assertStringContainsString('State D', $e->getMessage());
            $this->assertDatabaseHas('activity_logs', [
                'aktivitas' => $e->getMessage(),
            ]);
        }
    }

    // =========================================================================
    // 2. FILESYSTEM & STORAGE FAILURE INJECTION (ST4B-A02, A05, A06)
    // =========================================================================

    public function test_06_storage_write_gagal_membersihkan_staging_dan_rollback_transaksi(): void
    {
        $fixture = $this->createValidApprovedLetterFixture('06');

        // Gunakan custom disk mock yang mengembalikan false saat put()
        $diskMock = \Mockery::mock(\Illuminate\Contracts\Filesystem\Filesystem::class);
        $diskMock->shouldReceive('put')->andReturn(false);
        $diskMock->shouldReceive('exists')->andReturn(false);
        Storage::set('mock_fail_disk', $diskMock);
        config(['surat.storage_disk' => 'mock_fail_disk']);

        $service = app(LetterIssuanceService::class);

        try {
            $service->issue($fixture['surat']);
            $this->fail('Seharusnya gagal saat storage write mengembalikan false');
        } catch (LetterIssuanceException $e) {
            $this->assertStringContainsString('Gagal menulis berkas PDF ke media penyimpanan staging', $e->getMessage());
        }

        // Reset config disk
        config(['surat.storage_disk' => 'local']);

        // Model surat tetap bersih
        $this->assertNull($fixture['surat']->fresh()->nomor_surat);
        $this->assertNull($fixture['surat']->fresh()->preliminary_pdf_path);
    }

    public function test_07_staging_file_0_byte_ditolak_dan_dibersihkan(): void
    {
        $fixture = $this->createValidApprovedLetterFixture('07');

        // Simulasikan storage disk di mana size() mengembalikan 0
        $realDisk = Storage::disk('local');
        $diskMock = \Mockery::mock($realDisk)->makePartial();
        $diskMock->shouldReceive('size')->andReturn(0);
        $diskMock->shouldReceive('exists')->andReturn(true);
        $diskMock->shouldReceive('delete')->andReturn(true);

        Storage::set('mock_zero_byte', $diskMock);
        config(['surat.storage_disk' => 'mock_zero_byte']);

        $service = app(LetterIssuanceService::class);

        try {
            $service->issue($fixture['surat']);
            $this->fail('Seharusnya gagal saat size staging berkas adalah 0 byte');
        } catch (LetterIssuanceException $e) {
            $this->assertStringContainsString('berkas berukuran kosong', $e->getMessage());
        }

        config(['surat.storage_disk' => 'local']);
        $this->assertNull($fixture['surat']->fresh()->nomor_surat);
    }

    public function test_08_pdf_render_exception_membersihkan_file_dan_rollback_transaksi(): void
    {
        $fixture = $this->createValidApprovedLetterFixture('08');

        // Mock Pdf facade output agar melempar exception engine
        Pdf::shouldReceive('loadView->setPaper->output')
            ->andThrow(new RuntimeException('DomPDF rendering engine crashed due to memory limit'));

        $service = app(LetterIssuanceService::class);

        try {
            $service->issue($fixture['surat']);
            $this->fail('Seharusnya melempar RuntimeException dari DomPDF');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('DomPDF rendering engine crashed', $e->getMessage());
        }

        // Verifikasi tidak ada file tertinggal di staging maupun final
        $stagingFiles = Storage::disk('local')->files('preliminary_pdf/staging');
        $finalFiles = Storage::disk('local')->files('preliminary_pdf');
        $this->assertEmpty($stagingFiles);
        $this->assertEmpty($finalFiles);

        // Verifikasi database tidak menyimpan nomor surat
        $this->assertNull($fixture['surat']->fresh()->nomor_surat);
    }

    public function test_09_commit_failure_outer_boundary_membersihkan_staging_dan_mempertahankan_promoted_file(): void
    {
        $fixture = $this->createValidApprovedLetterFixture('09');
        $fixtureLain = $this->createValidApprovedLetterFixture('09B');

        // Buat konflik nomor surat yang akan gagal saat insert/update pada batas DB constraint
        $conflictingNomor = '4001/Un.17/F.VI.J.3/PP.001/' . DocumentNumberService::getRomanMonth(now()->month) . '/' . now()->year;
        $fixtureLain['surat']->update(['nomor_surat' => $conflictingNomor]);

        $service = app(LetterIssuanceService::class);

        try {
            $service->issue($fixture['surat']);
            $this->fail('Seharusnya gagal karena unique violation nomor_surat');
        } catch (\Illuminate\Database\QueryException $e) {
            $this->assertStringContainsString('unique', strtolower($e->getMessage()));
        }

        // Verifikasi Stage 4C.2 / P1-01: Berkas staging dibersihkan, dan berkas final fisik
        // DIPERTAHANKAN (zero data loss policy) untuk kandidat audit manual rekonsiliasi.
        $stagingFiles = Storage::disk('local')->files('preliminary_pdf/staging');
        $this->assertEmpty($stagingFiles, 'Berkas staging harus bersih setelah outer boundary catch');

        $finalFiles = Storage::disk('local')->files('preliminary_pdf');
        $this->assertCount(1, $finalFiles, 'Sesuai P1-01: Berkas final fisik dipertahankan untuk audit candidate');
    }

    // =========================================================================
    // 3. STRICT SNAPSHOT & DATA VALIDATION (ST4B-A07, A08, A09)
    // =========================================================================

    public function test_10_strict_snapshot_mahasiswa_nama_kosong_ditolak_tanpa_fallback(): void
    {
        $fixture = $this->createValidApprovedLetterFixture('10');
        // Kosongkan snapshot nama, meskipun profil mahasiswa memiliki nama lengkap
        $fixture['surat']->update(['mahasiswa_nama_snapshot' => null]);
        $this->assertNotEmpty($fixture['mahasiswa']->nama_lengkap);

        $service = app(LetterIssuanceService::class);

        $this->expectException(LetterIssuanceException::class);
        $this->expectExceptionMessage('Data snapshot nama mahasiswa kosong pada surat permohonan');

        $service->issue($fixture['surat']);
    }

    public function test_11_strict_snapshot_nim_kosong_ditolak_tanpa_fallback(): void
    {
        $fixture = $this->createValidApprovedLetterFixture('11');
        $fixture['surat']->update(['mahasiswa_nim_snapshot' => '']);
        $this->assertNotEmpty($fixture['mahasiswa']->nim);

        $service = app(LetterIssuanceService::class);

        $this->expectException(LetterIssuanceException::class);
        $this->expectExceptionMessage('Data snapshot NIM mahasiswa kosong pada surat permohonan');

        $service->issue($fixture['surat']);
    }

    public function test_12_strict_snapshot_prodi_kosong_ditolak_tanpa_fallback(): void
    {
        $fixture = $this->createValidApprovedLetterFixture('12');
        $fixture['surat']->update(['prodi_nama_snapshot' => null]);

        $service = app(LetterIssuanceService::class);

        $this->expectException(LetterIssuanceException::class);
        $this->expectExceptionMessage('Data snapshot program studi mahasiswa kosong pada surat permohonan');

        $service->issue($fixture['surat']);
    }

    public function test_13_kaprodi_nip_format_resmi_18_digit_dan_10_digit_diterima(): void
    {
        $service = app(LetterIssuanceService::class);

        // Case 1: 18-digit NIP PNS/PPPK (contoh: 198509172018011002)
        $f1 = $this->createValidApprovedLetterFixture('13A');
        $f1['surat']->update(['kaprodi_nip' => '198509172018011002']);
        $res1 = $service->issue($f1['surat']);
        $this->assertNotNull($res1['nomor_surat']);

        // Case 2: 10-digit NIDN/NUP (contoh: 0017098501)
        $f2 = $this->createValidApprovedLetterFixture('13B');
        $f2['surat']->update(['kaprodi_nip' => '0017098501']);
        $res2 = $service->issue($f2['surat']);
        $this->assertNotNull($res2['nomor_surat']);
    }

    public function test_14_kaprodi_nip_format_invalid_atau_placeholder_ditolak(): void
    {
        $service = app(LetterIssuanceService::class);
        $invalidNips = [
            '12345678', // 8 digit (kurang)
            'NIP-KAPRODI', // placeholder huruf
            '19850917-ABC', // mengandung huruf
            '000000000000000000', // all zero dummy
        ];

        foreach ($invalidNips as $idx => $badNip) {
            $f = $this->createValidApprovedLetterFixture('14_' . $idx);
            $f['surat']->update(['kaprodi_nip' => $badNip]);

            try {
                $service->issue($f['surat']);
                $this->fail("Seharusnya menolak NIP invalid [{$badNip}]");
            } catch (LetterIssuanceException $e) {
                $this->assertStringContainsString('NIP pejabat Kaprodi penandatangan tidak valid', $e->getMessage());
            }
        }
    }

    public function test_15_reconciliation_command_safety_first_report_only(): void
    {
        $disk = Storage::disk('local');

        // Buat orphan staging file
        $oldStagingFile = 'preliminary_pdf/staging/stage_orphan_manual.pdf';
        $disk->put($oldStagingFile, 'dummy staging content');

        // Buat unreferenced final file
        $unreferencedFinalFile = 'preliminary_pdf/Surat_Pengantar_unreferenced_999.pdf';
        $disk->put($unreferencedFinalFile, 'dummy unreferenced content');

        // 1. Eksekusi command dalam mode DRY-RUN dengan grace-minutes=0
        Artisan::call('surat:reconcile', [
            '--dry-run' => true,
            '--grace-minutes' => 0,
        ]);
        $dryRunOutput = Artisan::output();

        $this->assertStringContainsString('DRY-RUN', $dryRunOutput);
        $this->assertStringContainsString('stage_orphan_manual.pdf', $dryRunOutput);
        $this->assertStringContainsString('Surat_Pengantar_unreferenced_999.pdf', $dryRunOutput);

        // Pastikan pada mode dry-run berkas TIDAK dihapus
        $this->assertTrue($disk->exists($oldStagingFile));
        $this->assertTrue($disk->exists($unreferencedFinalFile));

        // 2. Eksekusi command dalam mode LIVE AUDIT (ST4C-A01: Report-Only, Tidak Dihapus Otomatis)
        Artisan::call('surat:reconcile', [
            '--grace-minutes' => 0,
        ]);
        $liveOutput = Artisan::output();

        $this->assertStringContainsString('LIVE AUDIT', $liveOutput);
        $this->assertStringContainsString('REPORT-ONLY', $liveOutput);

        // ST4C-A01: Verifikasi berkas orphan dan unreferenced TIDAK dihapus otomatis (Aman dari race condition transaksi aktif)
        $this->assertTrue($disk->exists($oldStagingFile), 'Berkas staging tidak boleh dihapus otomatis tanpa bukti attempt selesai');
        $this->assertTrue($disk->exists($unreferencedFinalFile), 'Berkas unreferenced final PDF tidak boleh dihapus otomatis');
    }

    public function test_16_unit_code_default_menggunakan_config_dan_konsisten(): void
    {
        config(['surat.default_unit_code' => 'Un.17/F.VI.J.3']);

        $service = app(DocumentNumberService::class);
        $date = Carbon::create(2026, 11, 28, 10, 0, 0, 'Asia/Jakarta');

        // Panggil tanpa parameter unit code (harus mengambil dari config Un.17/F.VI.J.3)
        $res = $service->generateNomorSuratMagang($date);

        $this->assertStringContainsString('/Un.17/F.VI.J.3/', $res['nomor_surat']);
        $this->assertStringNotContainsString('F.IV', $res['nomor_surat']);
    }

    // =========================================================================
    // 4. MANDATORY STAGE 4C.1 SCENARIOS (R1, R2, R3, R5, R6)
    // =========================================================================

    public function test_r1_reconciliation_during_active_issuance_does_not_delete_active_final_pdf(): void
    {
        $fixture = $this->createValidApprovedLetterFixture('R1');
        $disk = Storage::disk('local');

        // Simulasikan kondisi di mana Worker A sedang aktif: berkas final sudah disalin tapi belum commit di DB
        $cleanNomor = '4001-Un.17-F.VI.J.3-PP.001-XI-2026';
        $activeFinalPath = "preliminary_pdf/Surat_Pengantar_{$cleanNomor}_{$fixture['surat']->approval_ref}.pdf";
        $disk->put($activeFinalPath, 'active transaction in progress content');

        $this->assertTrue($disk->exists($activeFinalPath));

        // Rekonsiliasi berjalan di tengah transaksi aktif Worker A
        Artisan::call('surat:reconcile', ['--grace-minutes' => 0]);

        // Verifikasi ST4C-A01: Berkas aktif TIDAK dihapus oleh proses rekonsiliasi
        $this->assertTrue($disk->exists($activeFinalPath), 'Berkas final transaksi aktif tidak boleh dihapus oleh rekonsiliasi');
    }

    // R2-A: Pre-commit exception (Injeksi kegagalan tepat sebelum COMMIT setelah save())
    public function test_r2_a_exception_before_commit_rolls_back_cleanly(): void
    {
        $fixture = $this->createValidApprovedLetterFixture('R2A');
        $disk = Storage::disk('local');

        $seam = new IssuanceFaultSeam(
            onBeforeCommit: function ($connection, $suratModel, $finalPath) {
                throw new RuntimeException('SIMULATED_PRE_COMMIT_FAILURE: Failure injected right before COMMIT');
            }
        );

        $service = new LetterIssuanceService(app(DocumentNumberService::class), $seam);

        try {
            $service->issue($fixture['surat']);
            $this->fail('Seharusnya melempar RuntimeException sebelum COMMIT');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('SIMULATED_PRE_COMMIT_FAILURE', $e->getMessage());
        }

        // Verifikasi transaksi rollback: database tidak menyimpan metadata penerbitan parsial
        $fresh = $fixture['surat']->fresh();
        $this->assertNull($fresh->nomor_surat);
        $this->assertNull($fresh->preliminary_pdf_path);
        $this->assertNull($fresh->preliminary_pdf_hash);

        // Sesuai kebijakan preservasi Zero Data Loss: final PDF yang sudah dipublikasikan tidak dihapus otomatis,
        // sedangkan staging yang sudah ter-link dan terverifikasi bersih.
        $this->assertEmpty($disk->files('preliminary_pdf/staging'));
        $this->assertCount(1, $disk->files('preliminary_pdf'));
    }

    // R2-B: Post-commit response loss (COMMIT benar-benar sukses di PostgreSQL, namun caller menerima exception)
    public function test_r2_b_commit_succeeded_response_lost_is_idempotent(): void
    {
        $fixture = $this->createValidApprovedLetterFixture('R2B');
        $disk = Storage::disk('local');

        $seam = new IssuanceFaultSeam(
            onAfterCommit: function ($suratModel, $finalPath) {
                throw new RuntimeException('SIMULATED_RESPONSE_LOST_AFTER_COMMIT: HTTP worker disconnected after DB COMMIT');
            }
        );

        $faultyService = new LetterIssuanceService(app(DocumentNumberService::class), $seam);

        try {
            $faultyService->issue($fixture['surat']);
            $this->fail('Seharusnya melempar RuntimeException pasca-commit');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('SIMULATED_RESPONSE_LOST_AFTER_COMMIT', $e->getMessage());
        }

        // Verifikasi metadata SUDAH committed di DB meskipun caller menerima exception
        $committed = $fixture['surat']->fresh();
        $this->assertNotNull($committed->nomor_surat);
        $this->assertNotNull($committed->preliminary_pdf_path);
        $this->assertNotNull($committed->preliminary_pdf_hash);
        $this->assertTrue($disk->exists($committed->preliminary_pdf_path));

        $seqBeforeRetry = DocumentSequence::where('year', now()->year)->where('month', now()->month)->first()->last_number;

        // Caller melakukan retry eksplisit dengan service normal -> State B mengembalikan dokumen existing
        $cleanService = new LetterIssuanceService(app(DocumentNumberService::class));
        $retryRes = $cleanService->issue($fixture['surat']);

        $this->assertTrue($retryRes['already_issued']);
        $this->assertEquals($committed->nomor_surat, $retryRes['nomor_surat']);
        $this->assertEquals($committed->preliminary_pdf_path, $retryRes['pdf_path']);
        $this->assertEquals($committed->preliminary_pdf_hash, $retryRes['pdf_hash']);

        // Pastikan sequence tidak bertambah (zero duplicate nomor surat)
        $seqAfterRetry = DocumentSequence::where('year', now()->year)->where('month', now()->month)->first()->last_number;
        $this->assertEquals($seqBeforeRetry, $seqAfterRetry);

        // Pastikan SHA-256 berkas fisik tetap valid
        $this->assertEquals($committed->preliminary_pdf_hash, hash_file('sha256', $disk->path($committed->preliminary_pdf_path)));
    }

    // R2-C: Ambiguous COMMIT outcome (SIMULATED commit-boundary interruption)
    public function test_r2_c_unknown_commit_outcome_preserves_final_pdf_and_prevents_duplicates(): void
    {
        $disk = Storage::disk('local');

        // Sub-skenario 1: SIMULATED COMMIT berhasil di server PostgreSQL tetapi ACK hilang pada boundary COMMIT
        $fixtureCommitted = $this->createValidApprovedLetterFixture('R2C1');
        $seamAckLost = new IssuanceFaultSeam(
            onCommitBoundary: function ($connection, $suratModel, $finalPath) {
                $connection->commit();
                throw new RuntimeException('SIMULATED_COMMIT_BOUNDARY_ACK_LOST: Server committed, ACK dropped');
            }
        );

        $service1 = new LetterIssuanceService(app(DocumentNumberService::class), $seamAckLost);
        try {
            $service1->issue($fixtureCommitted['surat']);
            $this->fail('Seharusnya melempar RuntimeException pada COMMIT boundary');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('SIMULATED_COMMIT_BOUNDARY_ACK_LOST', $e->getMessage());
        }

        $afterAckLost = $fixtureCommitted['surat']->fresh();
        $this->assertNotNull($afterAckLost->nomor_surat);
        $this->assertTrue($disk->exists($afterAckLost->preliminary_pdf_path));

        // Recovery via retry State B harus idempoten tanpa nomor baru
        $seqBefore = DocumentSequence::where('year', now()->year)->where('month', now()->month)->first()->last_number;
        $recoveryRes = (new LetterIssuanceService(app(DocumentNumberService::class)))->issue($fixtureCommitted['surat']);
        $this->assertTrue($recoveryRes['already_issued']);
        $this->assertEquals($afterAckLost->nomor_surat, $recoveryRes['nomor_surat']);
        $this->assertEquals($seqBefore, DocumentSequence::where('year', now()->year)->where('month', now()->month)->first()->last_number);

        // Sub-skenario 2: SIMULATED COMMIT gagal/rollback pada boundary COMMIT (caller tetap melihat exception ambigu)
        $fixtureRolledBack = $this->createValidApprovedLetterFixture('R2C2');
        $expectedNomor = '4002/Un.17/F.VI.J.3/PP.001/' . DocumentNumberService::getRomanMonth(now()->month) . '/' . now()->year;
        $cleanNomor = Str::slug(str_replace(['/', '\\'], '-', $expectedNomor));
        $expectedFinalPath = "preliminary_pdf/Surat_Pengantar_{$cleanNomor}_{$fixtureRolledBack['surat']->approval_ref}.pdf";

        $seamRollbackAtCommit = new IssuanceFaultSeam(
            onCommitBoundary: function ($connection, $suratModel, $finalPath) {
                $connection->rollBack();
                throw new RuntimeException('SIMULATED_COMMIT_BOUNDARY_DROPPED: Connection dropped before COMMIT completed');
            }
        );

        $service2 = new LetterIssuanceService(app(DocumentNumberService::class), $seamRollbackAtCommit);
        try {
            $service2->issue($fixtureRolledBack['surat']);
            $this->fail('Seharusnya melempar RuntimeException pada COMMIT boundary');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('SIMULATED_COMMIT_BOUNDARY_DROPPED', $e->getMessage());
        }

        // Berkas final fisik WAJIB tetap dipertahankan (tidak dihapus oleh outer catch!)
        $this->assertTrue($disk->exists($expectedFinalPath), 'Berkas final fisik wajib dipertahankan pada ambiguous COMMIT');
        $this->assertNull($fixtureRolledBack['surat']->fresh()->nomor_surat);

        // Retry tidak menimpa berkas ambigu yang dipertahankan (fail-closed anti-overwrite) dan rekonsiliasi melaporkannya
        try {
            (new LetterIssuanceService(app(DocumentNumberService::class)))->issue($fixtureRolledBack['surat']);
            $this->fail('Retry harus menolak overwrite berkas final ambigu yang dipertahankan');
        } catch (LetterIssuanceException $e) {
            $this->assertStringContainsString('Overwrite dokumen resmi dilarang', $e->getMessage());
        }
        $this->assertTrue($disk->exists($expectedFinalPath));
        $exitCode = Artisan::call('surat:reconcile', ['--grace-minutes' => 0]);
        $this->assertEquals(2, $exitCode);
        $this->assertStringContainsString($expectedFinalPath, Artisan::output());
    }

    // R3-A: Simulasi publikasi konkuren (race window sebelum link O_EXCL) tidak boleh menimpa dokumen eksisting
    public function test_r3_a_concurrent_publication_prevents_overwrite(): void
    {
        $fixture = $this->createValidApprovedLetterFixture('R3A');
        $disk = Storage::disk('local');

        $capturedFinalAbsPath = null;
        $seam = new IssuanceFaultSeam(
            onBeforePublication: function ($suratModel, $stagingAbsPath, $finalAbsPath) use (&$capturedFinalAbsPath) {
                $capturedFinalAbsPath = $finalAbsPath;
                // Simulasikan worker paralel lain memenangkan race dan memublikasikan berkas sah tepat sebelum link()
                $dir = dirname($finalAbsPath);
                if (!is_dir($dir)) {
                    mkdir($dir, 0755, true);
                }
                file_put_contents($finalAbsPath, 'authentic-parallel-worker-document');
            }
        );

        $service = new LetterIssuanceService(app(DocumentNumberService::class), $seam);

        try {
            $service->issue($fixture['surat']);
            $this->fail('Seharusnya melempar exception karena berkas final sudah dibuat worker lain (O_EXCL)');
        } catch (LetterIssuanceException $e) {
            $this->assertStringContainsString('Overwrite dokumen resmi dilarang', $e->getMessage());
        }

        // Verifikasi berkas sah milik worker paralel TIDAK tertimpa atau rusak
        $this->assertNotNull($capturedFinalAbsPath);
        $this->assertEquals('authentic-parallel-worker-document', file_get_contents($capturedFinalAbsPath));
        $this->assertNull($fixture['surat']->fresh()->nomor_surat);
        $this->assertEmpty($disk->files('preliminary_pdf/staging'));
    }

    // R3-B: Kegagalan penulisan parsial pada staging terdeteksi, ditolak, dan tidak pernah dipublikasikan ke final
    public function test_r3_b_partial_write_detected_and_prevents_invalid_publication(): void
    {
        $fixture = $this->createValidApprovedLetterFixture('R3B');
        $disk = Storage::disk('local');

        $seam = new IssuanceFaultSeam(
            onStagingWrite: function ($handle, string $stagingAbsolutePath) {
                // Simulasikan penulisan parsial / terpotong sebelum flush & size check
                ftruncate($handle, 16);
            }
        );

        $service = new LetterIssuanceService(app(DocumentNumberService::class), $seam);

        try {
            $service->issue($fixture['surat']);
            $this->fail('Seharusnya melempar LetterIssuanceException karena partial write terdeteksi');
        } catch (LetterIssuanceException $e) {
            $this->assertStringContainsString('penulisan parsial terdeteksi', $e->getMessage());
        }

        // Verifikasi tidak ada berkas final parsial yang pernah terlihat/dipublikasikan
        $this->assertEmpty($disk->files('preliminary_pdf'));
        $this->assertEmpty($disk->files('preliminary_pdf/staging'));

        // Database rollback bersih
        $fresh = $fixture['surat']->fresh();
        $this->assertNull($fresh->nomor_surat);
        $this->assertNull($fresh->preliminary_pdf_path);
    }

    // R3-C: Kegagalan publikasi tidak menyimpan metadata penerbitan ke database
    public function test_r3_c_publication_failure_leaves_no_committed_metadata(): void
    {
        $fixture = $this->createValidApprovedLetterFixture('R3C');
        $disk = Storage::disk('local');

        $seam = new IssuanceFaultSeam(
            onBeforePublication: function () {
                throw new LetterIssuanceException('SIMULATED_PUBLICATION_IO_FAILURE: Target filesystem read-only');
            }
        );

        $service = new LetterIssuanceService(app(DocumentNumberService::class), $seam);

        try {
            $service->issue($fixture['surat']);
            $this->fail('Seharusnya gagal pada fase publikasi');
        } catch (LetterIssuanceException $e) {
            $this->assertStringContainsString('SIMULATED_PUBLICATION_IO_FAILURE', $e->getMessage());
        }

        $fresh = $fixture['surat']->fresh();
        $this->assertNull($fresh->nomor_surat);
        $this->assertNull($fresh->preliminary_pdf_path);
        $this->assertNull($fresh->preliminary_pdf_hash);
        $this->assertEmpty($disk->files('preliminary_pdf'));
    }

    // R3-D: Checksum mismatch saat verifikasi publikasi bersikap fail-closed dan menghapus link final korup
    public function test_r3_d_checksum_mismatch_during_publication_fails_closed(): void
    {
        $fixture = $this->createValidApprovedLetterFixture('R3D');
        $disk = Storage::disk('local');

        $seam = new IssuanceFaultSeam(
            onAfterPublication: function (string $finalAbsolutePath) {
                // Simulasikan korupsi bit pada media penyimpanan setelah link()
                file_put_contents($finalAbsolutePath, 'corrupted-bytes-during-storage-sync');
            }
        );

        $service = new LetterIssuanceService(app(DocumentNumberService::class), $seam);

        try {
            $service->issue($fixture['surat']);
            $this->fail('Seharusnya melempar LetterIssuanceException karena checksum SHA-256 tidak cocok');
        } catch (LetterIssuanceException $e) {
            $this->assertStringContainsString('Checksum SHA-256 berkas final tidak cocok', $e->getMessage());
        }

        // Link final korup dilepas agar tidak ada berkas final korup tersisa di path final
        $this->assertEmpty($disk->files('preliminary_pdf'));
        $fresh = $fixture['surat']->fresh();
        $this->assertNull($fresh->nomor_surat);
        $this->assertNull($fresh->preliminary_pdf_path);
    }

    // R4: Isolasi seam injection (tidak ada static mutable hook & tidak ada kontaminasi antar-test)
    public function test_r4_static_hook_isolation_no_cross_test_contamination(): void
    {
        // Pastikan LetterIssuanceService tidak memiliki static mutable property untuk hooks
        $reflection = new ReflectionClass(LetterIssuanceService::class);
        $staticProps = $reflection->getStaticProperties();
        $this->assertEmpty($staticProps, 'LetterIssuanceService tidak boleh menyimpan static mutable state/hooks');

        $fixtureFail = $this->createValidApprovedLetterFixture('R4_FAIL');
        $seam = new IssuanceFaultSeam(
            onBeforePublication: function () {
                throw new RuntimeException('INJECTED_FAULT_FOR_INSTANCE_A');
            }
        );

        $faultyService = new LetterIssuanceService(app(DocumentNumberService::class), $seam);
        try {
            $faultyService->issue($fixtureFail['surat']);
            $this->fail('Instance A harus melempar exception');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('INJECTED_FAULT_FOR_INSTANCE_A', $e->getMessage());
        }

        // Instance berikutnya dari container harus 100% bersih tanpa kontaminasi fault seam dari instance A
        $fixtureOk = $this->createValidApprovedLetterFixture('R4_OK');
        $cleanService = app(LetterIssuanceService::class);
        $res = $cleanService->issue($fixtureOk['surat']);

        $this->assertFalse($res['already_issued']);
        $this->assertNotNull($res['nomor_surat']);
        $this->assertTrue(Storage::disk('local')->exists($res['pdf_path']));
    }

    // R5-Recovery: Recovery-aware staging cleanup mempertahankan artefak staging terverifikasi saat publikasi gagal
    public function test_r5_recovery_aware_staging_cleanup_preserves_required_recovery_artifact(): void
    {
        $fixture = $this->createValidApprovedLetterFixture('R5REC');
        $disk = Storage::disk('local');

        $seam = new IssuanceFaultSeam(
            onBeforePublication: function () {
                throw new RuntimeException('SIMULATED_PUBLICATION_CRASH_BEFORE_FINAL_LINK');
            }
        );

        $service = new LetterIssuanceService(app(DocumentNumberService::class), $seam);

        try {
            $service->issue($fixture['surat']);
            $this->fail('Seharusnya gagal sebelum publikasi final');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('SIMULATED_PUBLICATION_CRASH_BEFORE_FINAL_LINK', $e->getMessage());
        }

        // Final belum berhasil dipublikasikan, sementara staging terverifikasi adalah satu-satunya artefak lengkap -> HARUS dipertahankan!
        $this->assertEmpty($disk->files('preliminary_pdf'));
        $stagingFiles = $disk->files('preliminary_pdf/staging');
        $this->assertCount(1, $stagingFiles, 'Staging terverifikasi wajib dipertahankan sebagai kandidat recovery saat publikasi final gagal');
        $this->assertGreaterThan(0, $disk->size($stagingFiles[0]));

        // Rekonsiliasi harus melaporkan sebagai ORPHAN_STAGING_CANDIDATE (exit code 2) tanpa menghapusnya
        $exitCode = Artisan::call('surat:reconcile', ['--grace-minutes' => 0]);
        $this->assertEquals(2, $exitCode);
        $this->assertStringContainsString('AUDIT_CANDIDATES_PRESENT', Artisan::output());
        $this->assertTrue($disk->exists($stagingFiles[0]));
    }

    public function test_r5_reconciliation_idempotency_does_not_mutate_filesystem_or_database(): void
    {
        $disk = Storage::disk('local');
        $testFile = 'preliminary_pdf/staging/stage_idemp_test.pdf';
        $disk->put($testFile, 'staging test data');

        $initialFiles = $disk->allFiles('preliminary_pdf');

        // Jalankan perintah 3 kali berturut-turut
        Artisan::call('surat:reconcile');
        $out1 = Artisan::output();

        Artisan::call('surat:reconcile');
        $out2 = Artisan::output();

        Artisan::call('surat:reconcile');
        $out3 = Artisan::output();

        $finalFiles = $disk->allFiles('preliminary_pdf');

        // Idempotensi: Hasil pemeriksaan dan kondisi berkas tetap konsisten tanpa perubahan mutasi
        $this->assertEquals($initialFiles, $finalFiles);
        $this->assertStringContainsString('REPORT-ONLY', $out1);
        $this->assertStringContainsString('REPORT-ONLY', $out2);
        $this->assertStringContainsString('REPORT-ONLY', $out3);
    }

    public function test_r6_test_isolation_verifies_no_global_delete_executed(): void
    {
        // Buat sekuens independen untuk bulan/tahun lain (misal 2040 bulan 12)
        DocumentSequence::updateOrCreate(
            ['document_type' => 'surat_magang', 'unit_code' => 'Un.17/F.VI.J.3', 'classification_code' => 'PP.001', 'year' => 2040, 'month' => 12],
            ['last_number' => 77]
        );

        $fixture = $this->createValidApprovedLetterFixture('R6');
        $service = app(LetterIssuanceService::class);
        $service->issue($fixture['surat']);

        // Verifikasi sekuens independen tahun 2040 tetap utuh dan tidak terhapus
        $seq2040 = DocumentSequence::where('year', 2040)->where('month', 12)->first();
        $this->assertNotNull($seq2040, 'Sekuens milik pengujian lain tidak boleh terhapus (terhindar dari global delete)');
        $this->assertEquals(77, $seq2040->last_number);

        // Cleanup lokal spesifik
        $seq2040->delete();
    }
}
