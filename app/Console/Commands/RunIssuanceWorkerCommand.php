<?php

namespace App\Console\Commands;

use App\Services\DocumentNumberService;
use App\Services\LetterIssuanceService;
use App\Support\IssuanceFaultSeam;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use PDO;
use Throwable;

class RunIssuanceWorkerCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'surat:test-worker 
                            {worker_id : ID unik proses worker}
                            {scenario : Skenario pengujian (C1, C2, C3, C4, R1)}
                            {--surat-id= : ID SuratPersetujuan untuk skenario C2/C3/C4/R1}
                            {--year=2026 : Tahun untuk sequence C1}
                            {--month=11 : Bulan untuk sequence C1}
                            {--barrier-key= : PostgreSQL advisory lock key untuk sinkronisasi barrier}
                            {--hold-commit-barrier= : PostgreSQL advisory lock key untuk menahan worker tepat sebelum COMMIT (khusus R1)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Worker proses CLI untuk pengujian konkurensi nyata multi-koneksi PostgreSQL Stage 4C';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $workerId = $this->argument('worker_id');
        $scenario = strtoupper((string) $this->argument('scenario'));
        $suratId = $this->option('surat-id') ? (int) $this->option('surat-id') : null;
        $year = (int) $this->option('year');
        $month = (int) $this->option('month');
        $barrierKey = $this->option('barrier-key') ? (int) $this->option('barrier-key') : null;
        $holdCommitBarrierKey = $this->option('hold-commit-barrier') ? (int) $this->option('hold-commit-barrier') : null;

        // Safety Guard: Pastikan hanya berjalan di database testing
        $currentDb = config('database.connections.pgsql.database');
        if ($currentDb !== 'lintas_pgsql_testing') {
            $this->error("SAFETY VIOLATION: Worker ditolak berjalan di database {$currentDb}. Hanya diizinkan di lintas_pgsql_testing!");
            return Command::FAILURE;
        }

        // Buka gate persetujuan administratif khusus untuk sesi testing worker
        config(['surat.issuance_gate_approved' => true]);

        // Jika barrier key diberikan, sinkronkan proses melalui PostgreSQL Advisory Lock
        // 1. Registrasi kesiapan worker ke database (Deterministic Readiness Registration)
        // 2. Terblokir pada SELECT pg_advisory_lock() hingga parent melepaskan lock
        if ($barrierKey !== null) {
            DB::table('concurrency_worker_readiness')->updateOrInsert(
                ['barrier_key' => $barrierKey, 'worker_id' => (string) $workerId],
                ['status' => 'READY', 'updated_at' => now(), 'created_at' => now()]
            );

            DB::select('SELECT pg_advisory_lock(?);', [$barrierKey]);
            DB::select('SELECT pg_advisory_unlock(?);', [$barrierKey]);
        }

        $output = [
            'worker_id' => $workerId,
            'scenario' => $scenario,
            'status' => 'unknown',
            'pid' => getmypid(),
        ];

        try {
            switch ($scenario) {
                case 'C1':
                    // Inisialisasi sekuens bulan baru secara konkuren
                    $date = Carbon::create($year, $month, 1, 10, 0, 0, 'Asia/Jakarta');
                    $service = app(DocumentNumberService::class);
                    $res = $service->generateNomorSuratMagang($date, 'Un.17/F.VI.J.3', 'PP.001', '4');

                    $output['status'] = 'ok';
                    $output['nomor_surat'] = $res['nomor_surat'];
                    $output['urutan'] = $res['urutan'];
                    break;

                case 'C2':
                case 'C3':
                case 'C4':
                    // Penerbitan surat konkuren
                    if (!$suratId) {
                        throw new \InvalidArgumentException('Option --surat-id wajib diisi untuk skenario ini.');
                    }

                    $service = app(LetterIssuanceService::class);
                    $res = $service->issue($suratId);

                    $output['status'] = 'ok';
                    $output['nomor_surat'] = $res['nomor_surat'];
                    $output['already_issued'] = $res['already_issued'];
                    $output['pdf_path'] = $res['pdf_path'];
                    $output['pdf_hash'] = $res['pdf_hash'];
                    break;

                case 'R1':
                    // Penerbitan yang ditahan tepat sebelum COMMIT agar Worker B (reconcile) dapat menyela secara nyata
                    if (!$suratId || !$holdCommitBarrierKey) {
                        throw new \InvalidArgumentException('Option --surat-id dan --hold-commit-barrier wajib diisi untuk skenario R1.');
                    }

                    $seam = new IssuanceFaultSeam(
                        onBeforeCommit: function ($connection, $suratModel, $finalRelativePath) use ($holdCommitBarrierKey, $workerId) {
                            $cfg = config('database.connections.pgsql');
                            $dsn = sprintf(
                                'pgsql:host=%s;port=%s;dbname=%s;options=\'--client_encoding=UTF8\'',
                                $cfg['host'],
                                $cfg['port'],
                                $cfg['database']
                            );
                            $coordPdo = new PDO($dsn, $cfg['username'], $cfg['password'], [
                                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                            ]);

                            // Catat status kesiapan ke koneksi independen agar terlihat oleh Worker B
                            // SEMENTARA transaksi penerbitan ini tetap terbuka (belum COMMIT)
                            $stmt = $coordPdo->prepare(
                                'INSERT INTO concurrency_worker_readiness (barrier_key, worker_id, status, created_at, updated_at)
                                 VALUES (?, ?, ?, NOW(), NOW())
                                 ON CONFLICT (barrier_key, worker_id) DO UPDATE SET status = EXCLUDED.status, updated_at = NOW()'
                            );
                            $stmt->execute([$holdCommitBarrierKey, (string) $workerId, 'FINAL_PUBLISHED_BEFORE_COMMIT']);

                            // Tunggu hingga parent selesai menjalankan surat:reconcile dan melepas barrier lock
                            $lockStmt = $coordPdo->prepare('SELECT pg_advisory_lock(?);');
                            $lockStmt->execute([$holdCommitBarrierKey]);
                            $unlockStmt = $coordPdo->prepare('SELECT pg_advisory_unlock(?);');
                            $unlockStmt->execute([$holdCommitBarrierKey]);
                        }
                    );

                    $service = new LetterIssuanceService(app(DocumentNumberService::class), $seam);
                    $res = $service->issue($suratId);

                    $output['status'] = 'ok';
                    $output['nomor_surat'] = $res['nomor_surat'];
                    $output['already_issued'] = $res['already_issued'];
                    $output['pdf_path'] = $res['pdf_path'];
                    $output['pdf_hash'] = $res['pdf_hash'];
                    break;

                default:
                    throw new \InvalidArgumentException("Skenario [{$scenario}] tidak dikenal.");
            }
        } catch (Throwable $e) {
            $output['status'] = 'error';
            $output['exception'] = get_class($e);
            $output['message'] = $e->getMessage();
        }

        // Tampilkan JSON terstruktur ke stdout
        $this->line('WORKER_RESULT:' . json_encode($output));

        return $output['status'] === 'ok' ? Command::SUCCESS : Command::FAILURE;
    }
}
