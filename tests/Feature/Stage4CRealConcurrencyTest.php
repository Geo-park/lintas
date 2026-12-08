<?php

namespace Tests\Feature;

use App\Models\DocumentSequence;
use App\Models\MahasiswaProfile;
use App\Models\Mitra;
use App\Models\Prodi;
use App\Models\SuratPersetujuan;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use PDO;
use RuntimeException;
use Tests\TestCase;

/**
 * Stage 4C.1: True Multi-Process PostgreSQL Concurrency Testing
 * 
 * Menguji perlindungan konkurensi di level PostgreSQL menggunakan proses worker CLI independen
 * dan sinkronisasi barrier berbasis PostgreSQL Advisory Locks (pg_advisory_lock)
 * dengan Deterministic Readiness Registration (tanpa usleep arbitrer).
 */
class Stage4CRealConcurrencyTest extends TestCase
{
    protected array $createdSuratIds = [];
    protected array $createdUserIds = [];
    protected array $createdProdiIds = [];
    protected array $createdMahasiswaIds = [];
    protected array $createdMitraIds = [];
    protected array $createdFakultasIds = [];
    protected array $createdSequenceKeys = [];

    protected function setUp(): void
    {
        parent::setUp();

        // Safety Preflight Check: Pastikan database aktif adalah testing
        $currentDb = config('database.connections.pgsql.database');
        $this->assertEquals(
            'lintas_pgsql_testing',
            $currentDb,
            'CRITICAL SAFETY CHECK: Concurrency test hanya boleh dijalankan pada database lintas_pgsql_testing!'
        );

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
        // ST4C-A07: Test Database Isolation (Hapus HANYA data dan sekuens milik test ini)
        if (!empty($this->createdSuratIds)) {
            $surats = SuratPersetujuan::whereIn('id', $this->createdSuratIds)->get();
            $disk = Storage::disk('local');
            foreach ($surats as $s) {
                if ($s->preliminary_pdf_path && $disk->exists($s->preliminary_pdf_path)) {
                    $disk->delete($s->preliminary_pdf_path);
                }
            }
            SuratPersetujuan::whereIn('id', $this->createdSuratIds)->delete();
        }

        if (!empty($this->createdMahasiswaIds)) {
            MahasiswaProfile::whereIn('id', $this->createdMahasiswaIds)->delete();
        }

        if (!empty($this->createdProdiIds)) {
            Prodi::whereIn('id', $this->createdProdiIds)->delete();
        }

        if (!empty($this->createdUserIds)) {
            User::whereIn('id', $this->createdUserIds)->delete();
        }

        if (!empty($this->createdMitraIds)) {
            Mitra::whereIn('id', $this->createdMitraIds)->delete();
        }

        if (!empty($this->createdFakultasIds)) {
            DB::table('fakultas')->whereIn('id', $this->createdFakultasIds)->delete();
        }

        if (!empty($this->createdSequenceKeys)) {
            foreach ($this->createdSequenceKeys as $k) {
                DocumentSequence::where('document_type', $k['type'])
                    ->where('year', $k['year'])
                    ->where('month', $k['month'])
                    ->delete();
            }
        }

        // Bersihkan tabel kesiapan barrier untuk kunci yang digunakan dalam pengujian
        DB::table('concurrency_worker_readiness')->whereIn('barrier_key', [777001, 777002, 777003, 777004, 777101])->delete();

        parent::tearDown();
    }

    protected function getRawTestingPdoConnection(): PDO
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
            PDO::ATTR_TIMEOUT            => 10,
        ]);
    }

    protected function createCommittedApprovedLetterFixture(string $suffix): SuratPersetujuan
    {
        $rand = bin2hex(random_bytes(4));

        $fakultasId = DB::table('fakultas')->insertGetId([
            'nama_fakultas' => 'Fakultas Sains dan Teknologi ' . $suffix . ' ' . $rand,
            'created_at'    => now(),
            'updated_at'    => now(),
        ]);
        $this->createdFakultasIds[] = $fakultasId;

        $kaprodiUser = User::create([
            'name'     => 'Dr. Ahmad Tabrani, M.T.I ' . $suffix,
            'email'    => 'kaprodi.' . strtolower($suffix) . '.' . $rand . '@univ.test',
            'password' => Hash::make('secret'),
            'role'     => 'kaprodi',
            'status'   => 'aktif',
        ]);
        $this->createdUserIds[] = $kaprodiUser->id;

        $prodi = Prodi::create([
            'nama_prodi'      => 'Informatika ' . $suffix . ' ' . $rand,
            'kode_prodi'      => 'INF-' . strtoupper($rand),
            'fakultas_id'     => $fakultasId,
            'kaprodi_user_id' => $kaprodiUser->id,
            'kaprodi_nama'    => 'Ahmad Tabrani, M.T.I',
            'kaprodi_nip'     => '198509172018011002',
        ]);
        $this->createdProdiIds[] = $prodi->id;

        $mhsUser = User::create([
            'name'     => 'Arlen Prima Dinova ' . $suffix,
            'email'    => 'mhs.' . strtolower($suffix) . '.' . $rand . '@univ.test',
            'password' => Hash::make('secret'),
            'role'     => 'mahasiswa',
            'status'   => 'aktif',
        ]);
        $this->createdUserIds[] = $mhsUser->id;

        $mahasiswa = MahasiswaProfile::create([
            'user_id'      => $mhsUser->id,
            'nim'          => '241' . rand(100000, 999999),
            'nama_lengkap' => 'Arlen Prima Dinova ' . $suffix,
            'prodi_id'     => $prodi->id,
            'fakultas_id'  => $fakultasId,
            'semester'     => 5,
            'sks_lulus'    => 90,
            'ipk'          => 3.75,
        ]);
        $this->createdMahasiswaIds[] = $mahasiswa->id;

        $mitra = Mitra::create([
            'nama_instansi'       => 'PT Qiscus Tekno ' . $suffix . ' ' . $rand,
            'alamat'              => 'Jl. Timoho No. 43, Muja Muju, Yogyakarta',
            'status_mitra'        => 'terdaftar',
            'status_mitra_detail' => 'aktif',
        ]);
        $this->createdMitraIds[] = $mitra->id;

        $surat = SuratPersetujuan::create([
            'mahasiswa_id'               => $mahasiswa->id,
            'prodi_id'                   => $prodi->id,
            'mitra_id'                   => $mitra->id,
            'jenis_surat'                => 'surat_pengantar',
            'status'                     => 'disetujui_kaprodi',
            'approval_ref'               => 'APV-CONC-' . strtoupper(bin2hex(random_bytes(4))),
            'idempotency_key'            => 'IDEMP-CONC-' . strtoupper(bin2hex(random_bytes(6))),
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

        $this->createdSuratIds[] = $surat->id;

        return $surat;
    }

    /**
     * Meluncurkan worker-worker konkuren yang disinkronkan secara DETERMINISTIK via PostgreSQL Advisory Lock
     * dan tabel registrasi kesiapan `concurrency_worker_readiness` (ST4C-A06 & ST4C-A08).
     */
    protected function runConcurrentWorkers(array $workerConfigs, int $barrierKey): array
    {
        $pdo = $this->getRawTestingPdoConnection();

        // 1. Bersihkan tabel kesiapan barrier sebelum worker diluncurkan
        $pdo->exec("DELETE FROM concurrency_worker_readiness WHERE barrier_key = {$barrierKey};");

        // 2. Kunci barrier lock di parent process
        $pdo->exec("SELECT pg_advisory_lock({$barrierKey});");

        $processes = [];
        $pipes = [];
        $phpBinary = PHP_BINARY;
        $artisanPath = base_path('artisan');

        // ST4C-A08: Konfigurasi environment anak secara dinamis tanpa kredensial hardcode
        $dbConfig = config('database.connections.pgsql');
        $env = getenv();
        $env['APP_ENV'] = 'testing';
        $env['DB_DATABASE'] = $dbConfig['database'];
        $env['DB_USERNAME'] = $dbConfig['username'] ?? '';
        $env['DB_PASSWORD'] = $dbConfig['password'] ?? '';

        foreach ($workerConfigs as $workerId => $cmdArgs) {
            $cmd = "\"{$phpBinary}\" \"{$artisanPath}\" surat:test-worker {$workerId} {$cmdArgs} --barrier-key={$barrierKey} --env=testing";

            $descriptors = [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ];

            $proc = proc_open($cmd, $descriptors, $p, base_path(), $env);
            if (!is_resource($proc)) {
                $pdo->exec("SELECT pg_advisory_unlock({$barrierKey});");
                throw new RuntimeException("Gagal menjalankan child worker {$workerId}");
            }

            $processes[$workerId] = $proc;
            $pipes[$workerId] = $p;
        }

        // ST4C-A06: Deterministic Readiness Synchronization
        // Parent menunggu secara deterministik hingga SELURUH worker terdaftar READY di tabel PostgreSQL
        $expectedCount = count($workerConfigs);
        $timeoutSeconds = 8;
        $startTime = microtime(true);
        $allReady = false;

        while ((microtime(true) - $startTime) < $timeoutSeconds) {
            $readyCount = (int) $pdo->query("SELECT COUNT(*) FROM concurrency_worker_readiness WHERE barrier_key = {$barrierKey} AND status = 'READY'")->fetchColumn();
            if ($readyCount >= $expectedCount) {
                $allReady = true;
                break;
            }
            usleep(15000); // 15ms interval
        }

        if (!$allReady) {
            $pdo->exec("SELECT pg_advisory_unlock({$barrierKey});");
            throw new RuntimeException("TIMEOUT: Workers gagal mencapai status READY pada barrier {$barrierKey} dalam batas waktu {$timeoutSeconds} detik.");
        }

        // 3. Seluruh worker terbukti 100% READY dan terblokir pada pg_advisory_lock.
        // Lepaskan barrier seketika! Seluruh worker menerobos masuk secara simultan
        $pdo->exec("SELECT pg_advisory_unlock({$barrierKey});");

        $results = [];
        foreach ($processes as $workerId => $proc) {
            $stdout = stream_get_contents($pipes[$workerId][1]);
            $stderr = stream_get_contents($pipes[$workerId][2]);
            fclose($pipes[$workerId][0]);
            fclose($pipes[$workerId][1]);
            fclose($pipes[$workerId][2]);
            $exitCode = proc_close($proc);

            $parsedResult = null;
            if (preg_match('/WORKER_RESULT:(.+)$/m', $stdout, $matches)) {
                $parsedResult = json_decode(trim($matches[1]), true);
            }

            $results[$workerId] = [
                'exit_code' => $exitCode,
                'stdout'    => $stdout,
                'stderr'    => $stderr,
                'result'    => $parsedResult,
            ];
        }

        return $results;
    }

    // =========================================================================
    // SCENARIO C1: Concurrent first sequence initialization
    // =========================================================================
    public function test_scenario_c1_concurrent_first_sequence_initialization(): void
    {
        $year = 2031;
        $month = 1;
        $this->createdSequenceKeys[] = ['type' => 'surat_magang', 'year' => $year, 'month' => $month];

        // Pastikan baris sequence belum ada di database
        DocumentSequence::where('document_type', 'surat_magang')
            ->where('year', $year)
            ->where('month', $month)
            ->delete();

        $barrierKey = 777001;
        $workers = [
            'W1' => "C1 --year={$year} --month={$month}",
            'W2' => "C1 --year={$year} --month={$month}",
        ];

        $results = $this->runConcurrentWorkers($workers, $barrierKey);

        // Verifikasi kedua worker berhasil
        $this->assertEquals(0, $results['W1']['exit_code'], "Worker 1 gagal: " . $results['W1']['stdout'] . $results['W1']['stderr']);
        $this->assertEquals(0, $results['W2']['exit_code'], "Worker 2 gagal: " . $results['W2']['stdout'] . $results['W2']['stderr']);

        $res1 = $results['W1']['result'];
        $res2 = $results['W2']['result'];

        $this->assertEquals('ok', $res1['status']);
        $this->assertEquals('ok', $res2['status']);

        // Verifikasi database sequence: Tepat 1 baris sequence yang terbentuk
        $count = DocumentSequence::where('document_type', 'surat_magang')
            ->where('year', $year)
            ->where('month', $month)
            ->count();
        $this->assertEquals(1, $count, 'Hanya tepat 1 baris sequence yang boleh terbentuk pada race condition inisialisasi bulan baru');

        // Verifikasi nomor yang dialokasikan unik dan berurutan (4001 dan 4002)
        $numbers = [$res1['urutan'], $res2['urutan']];
        sort($numbers);
        $this->assertEquals([1, 2], $numbers, 'Urutan harus 1 dan 2 tanpa lost update');

        $seq = DocumentSequence::where('document_type', 'surat_magang')
            ->where('year', $year)
            ->where('month', $month)
            ->first();
        $this->assertEquals(2, $seq->last_number);
    }

    // =========================================================================
    // SCENARIO C2: Same letter concurrent issuance
    // =========================================================================
    public function test_scenario_c2_same_letter_concurrent_issuance(): void
    {
        $surat = $this->createCommittedApprovedLetterFixture('C2');
        $this->createdSequenceKeys[] = ['type' => 'surat_magang', 'year' => now()->year, 'month' => now()->month];

        $barrierKey = 777002;
        $workers = [
            'W1' => "C2 --surat-id={$surat->id}",
            'W2' => "C2 --surat-id={$surat->id}",
        ];

        $results = $this->runConcurrentWorkers($workers, $barrierKey);

        $this->assertEquals(0, $results['W1']['exit_code'], $results['W1']['stdout'] . $results['W1']['stderr']);
        $this->assertEquals(0, $results['W2']['exit_code'], $results['W2']['stdout'] . $results['W2']['stderr']);

        $r1 = $results['W1']['result'];
        $r2 = $results['W2']['result'];

        $this->assertEquals('ok', $r1['status']);
        $this->assertEquals('ok', $r2['status']);

        // Satu worker menerbitkan pertama (already_issued: false), satu lagi idempoten (already_issued: true)
        $issuedStates = [$r1['already_issued'], $r2['already_issued']];
        $this->assertContains(false, $issuedStates);
        $this->assertContains(true, $issuedStates);

        // Kedua worker mengembalikan nomor surat dan path PDF yang persis sama
        $this->assertEquals($r1['nomor_surat'], $r2['nomor_surat']);
        $this->assertEquals($r1['pdf_path'], $r2['pdf_path']);
        $this->assertEquals($r1['pdf_hash'], $r2['pdf_hash']);

        // Verifikasi file fisik ada dan valid
        $this->assertTrue(Storage::disk('local')->exists($r1['pdf_path']));
    }

    // =========================================================================
    // SCENARIO C3: Different letters concurrent issuance
    // =========================================================================
    public function test_scenario_c3_different_letters_concurrent_issuance(): void
    {
        $suratA = $this->createCommittedApprovedLetterFixture('C3A');
        $suratB = $this->createCommittedApprovedLetterFixture('C3B');
        $this->createdSequenceKeys[] = ['type' => 'surat_magang', 'year' => now()->year, 'month' => now()->month];

        $barrierKey = 777003;
        $workers = [
            'W1' => "C3 --surat-id={$suratA->id}",
            'W2' => "C3 --surat-id={$suratB->id}",
        ];

        $results = $this->runConcurrentWorkers($workers, $barrierKey);

        $this->assertEquals(0, $results['W1']['exit_code'], $results['W1']['stdout'] . $results['W1']['stderr']);
        $this->assertEquals(0, $results['W2']['exit_code'], $results['W2']['stdout'] . $results['W2']['stderr']);

        $r1 = $results['W1']['result'];
        $r2 = $results['W2']['result'];

        $this->assertEquals('ok', $r1['status']);
        $this->assertEquals('ok', $r2['status']);

        $this->assertFalse($r1['already_issued']);
        $this->assertFalse($r2['already_issued']);

        // Nomor yang dialokasikan harus berbeda dan berurutan
        $this->assertNotEquals($r1['nomor_surat'], $r2['nomor_surat']);

        // Berkas kedua surat tersimpan secara terpisah
        $this->assertTrue(Storage::disk('local')->exists($r1['pdf_path']));
        $this->assertTrue(Storage::disk('local')->exists($r2['pdf_path']));
    }

    // =========================================================================
    // SCENARIO C4: Concurrent retry after failure
    // =========================================================================
    public function test_scenario_c4_concurrent_retry_after_failure(): void
    {
        $surat = $this->createCommittedApprovedLetterFixture('C4');

        // Rekayasa surat ke State D (Metadata parsial: nomor_surat ada, tapi path null)
        $surat->update([
            'nomor_surat' => '4099/Un.17/F.VI.J.3/PP.001/XI/2026',
            'preliminary_pdf_path' => null,
            'preliminary_pdf_hash' => null,
        ]);

        $seqBefore = DocumentSequence::where('year', now()->year)->where('month', now()->month)->first()?->last_number ?? 0;

        $barrierKey = 777004;
        $workers = [
            'W1' => "C4 --surat-id={$surat->id}",
            'W2' => "C4 --surat-id={$surat->id}",
        ];

        $results = $this->runConcurrentWorkers($workers, $barrierKey);

        // Kedua worker harus gagal (exit code non-zero) dan fail-closed
        $this->assertNotEquals(0, $results['W1']['exit_code']);
        $this->assertNotEquals(0, $results['W2']['exit_code']);

        $r1 = $results['W1']['result'];
        $r2 = $results['W2']['result'];

        $this->assertEquals('error', $r1['status']);
        $this->assertEquals('error', $r2['status']);
        $this->assertStringContainsString('State D', $r1['message']);
        $this->assertStringContainsString('State D', $r2['message']);

        // Pastikan tidak ada alokasi nomor baru
        $seqAfter = DocumentSequence::where('year', now()->year)->where('month', now()->month)->first()?->last_number ?? 0;
        $this->assertEquals($seqBefore, $seqAfter, 'Sequence tidak boleh bertambah saat terjadi konkurensi retry pada metadata parsial');
    }

    // =========================================================================
    // SCENARIO R1 (P2-03): Real Concurrent Issuance vs Reconciliation
    // =========================================================================
    public function test_scenario_r1_real_concurrent_reconciliation_during_active_issuance(): void
    {
        $surat = $this->createCommittedApprovedLetterFixture('R1REAL');
        $this->createdSequenceKeys[] = ['type' => 'surat_magang', 'year' => now()->year, 'month' => now()->month];

        $holdCommitBarrierKey = 777101;
        $pdo = $this->getRawTestingPdoConnection();
        $pdo->exec("DELETE FROM concurrency_worker_readiness WHERE barrier_key = {$holdCommitBarrierKey};");
        $pdo->exec("SELECT pg_advisory_lock({$holdCommitBarrierKey});");

        $phpBinary = PHP_BINARY;
        $artisanPath = base_path('artisan');
        $dbConfig = config('database.connections.pgsql');
        $env = getenv();
        $env['APP_ENV'] = 'testing';
        $env['DB_DATABASE'] = $dbConfig['database'];
        $env['DB_USERNAME'] = $dbConfig['username'] ?? '';
        $env['DB_PASSWORD'] = $dbConfig['password'] ?? '';

        $cmdWorkerA = "\"{$phpBinary}\" \"{$artisanPath}\" surat:test-worker W_R1 R1 --surat-id={$surat->id} --hold-commit-barrier={$holdCommitBarrierKey} --env=testing";
        $procA = proc_open($cmdWorkerA, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipesA, base_path(), $env);
        $this->assertTrue(is_resource($procA), 'Worker A gagal dijalankan');

        try {
            // Tunggu secara deterministik hingga Worker A telah memublikasikan final PDF dan berhenti tepat sebelum COMMIT
            $timeoutSeconds = 12;
            $start = microtime(true);
            $ready = false;
            while ((microtime(true) - $start) < $timeoutSeconds) {
                $status = $pdo->query("SELECT status FROM concurrency_worker_readiness WHERE barrier_key = {$holdCommitBarrierKey} AND worker_id = 'W_R1'")->fetchColumn();
                if ($status === 'FINAL_PUBLISHED_BEFORE_COMMIT') {
                    $ready = true;
                    break;
                }
                usleep(20000);
            }
            $this->assertTrue($ready, 'TIMEOUT: Worker A tidak mencapai barrier FINAL_PUBLISHED_BEFORE_COMMIT');

            // Saat Worker A masih di dalam transaksi PostgreSQL aktif (belum COMMIT),
            // Worker B (rekonsiliasi) dijalankan sebagai proses CLI & koneksi PostgreSQL terpisah!
            $cmdWorkerB = "\"{$phpBinary}\" \"{$artisanPath}\" surat:reconcile --grace-minutes=0 --env=testing";
            $procB = proc_open($cmdWorkerB, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipesB, base_path(), $env);
            $this->assertTrue(is_resource($procB), 'Worker B (reconcile) gagal dijalankan');

            $stdoutB = stream_get_contents($pipesB[1]);
            $stderrB = stream_get_contents($pipesB[2]);
            fclose($pipesB[0]);
            fclose($pipesB[1]);
            fclose($pipesB[2]);
            $exitCodeB = proc_close($procB);

            // Verifikasi: Rekonsiliasi mendeteksi unreferenced file milik transaksi aktif Worker A
            // (exit code 2 = AUDIT_CANDIDATES_PRESENT) dan TIDAK menghapus berkas aktif tersebut!
            $this->assertEquals(2, $exitCodeB, "Expected reconcile exit code 2 (AUDIT_CANDIDATES_PRESENT). Out: {$stdoutB} Err: {$stderrB}");
            $this->assertStringContainsString('UNREFERENCED_FINAL', $stdoutB);
            $this->assertStringContainsString($surat->approval_ref, $stdoutB);

            // Pastikan berkas final milik Worker A tetap eksis di disk selama transaksi masih terbuka
            $matchingFiles = array_values(array_filter(
                Storage::disk('local')->files('preliminary_pdf'),
                fn (string $p) => str_contains($p, $surat->approval_ref)
            ));
            $this->assertCount(1, $matchingFiles, 'Berkas aktif Worker A tidak boleh dihapus oleh Worker B (reconcile)');
        } finally {
            // Lepaskan barrier agar Worker A melanjutkan COMMIT dan tidak menggantung
            $pdo->exec("SELECT pg_advisory_unlock({$holdCommitBarrierKey});");
        }

        // Tunggu Worker A menyelesaikan COMMIT
        $stdoutA = stream_get_contents($pipesA[1]);
        $stderrA = stream_get_contents($pipesA[2]);
        fclose($pipesA[0]);
        fclose($pipesA[1]);
        fclose($pipesA[2]);
        $exitCodeA = proc_close($procA);

        $this->assertEquals(0, $exitCodeA, "Worker A gagal menyelesaikan COMMIT: {$stdoutA} {$stderrA}");
        preg_match('/WORKER_RESULT:(.+)$/m', $stdoutA, $matches);
        $resA = json_decode(trim($matches[1] ?? '{}'), true);
        $this->assertEquals('ok', $resA['status'] ?? null);

        // Verifikasi metadata DB committed dan integritas SHA-256 berkas final setelah COMMIT selesai
        $fresh = $surat->fresh();
        $this->assertEquals($resA['nomor_surat'], $fresh->nomor_surat);
        $this->assertEquals($resA['pdf_path'], $fresh->preliminary_pdf_path);
        $this->assertTrue(Storage::disk('local')->exists($fresh->preliminary_pdf_path));
        $this->assertEquals($fresh->preliminary_pdf_hash, hash_file('sha256', Storage::disk('local')->path($fresh->preliminary_pdf_path)));

        // Setelah Worker A COMMIT, rekonsiliasi ulang tidak lagi melaporkan berkas surat ini sebagai unreferenced
        $cmdReconcileAfter = "\"{$phpBinary}\" \"{$artisanPath}\" surat:reconcile --grace-minutes=0 --env=testing";
        $procAfter = proc_open($cmdReconcileAfter, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipesAfter, base_path(), $env);
        $stdoutAfter = stream_get_contents($pipesAfter[1]);
        fclose($pipesAfter[0]);
        fclose($pipesAfter[1]);
        fclose($pipesAfter[2]);
        proc_close($procAfter);

        $this->assertStringNotContainsString($fresh->preliminary_pdf_path, $stdoutAfter);
    }
}
