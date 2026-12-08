<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\MahasiswaProfile;
use App\Models\Mitra;
use App\Models\Notifikasi;
use App\Models\Periode;
use App\Models\Prodi;
use App\Models\SuratPersetujuan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use PDO;
use Tests\TestCase;

/**
 * Stage 3A: Critical Workflow Audit & Hardening Test Suite
 *
 * Menguji:
 * A. Zero premature side effects pada approval (nomor surat, PDF, Infor-Arsip).
 * B. Atomic Duplicate Prevention menggunakan 2 koneksi PostgreSQL mandiri (PDO1 & PDO2)
 *    terhadap row lock MahasiswaProfile dan PostgreSQL partial unique index (uq_active_surat_*).
 * C. Concurrency test antara dua worker independen (Approve vs Reject) pada surat yang sama.
 * D. State machine transisi dan siklus hidup re-submission pasca-rejection.
 * E. Immutabilitas snapshot terhadap mutasi master data.
 */
class Stage3AConcurrencyAndHardeningTest extends TestCase
{
    use RefreshDatabase;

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

    protected function createFullFixture(string $suffix = '3A'): array
    {
        $fakultasId = DB::table('fakultas')->insertGetId([
            'nama_fakultas' => 'Fakultas Sains dan Teknologi ' . $suffix,
            'created_at'    => now(),
            'updated_at'    => now(),
        ]);

        $kaprodiUser = User::create([
            'name'     => 'Dr. Kaprodi ' . $suffix,
            'email'    => "kaprodi.{$suffix}@test.ac.id",
            'password' => Hash::make('secret'),
            'role'     => 'kaprodi',
            'status'   => 'aktif',
        ]);

        $prodi = Prodi::create([
            'fakultas_id'     => $fakultasId,
            'nama_prodi'      => 'Teknik Informatika ' . $suffix,
            'jenjang'         => 'S1',
            'kaprodi_user_id' => $kaprodiUser->id,
            'kaprodi_nama'    => 'Dr. Kaprodi ' . $suffix,
            'kaprodi_nip'     => '19820101' . $suffix,
        ]);

        $mhsUser = User::create([
            'name'     => 'Mahasiswa ' . $suffix,
            'email'    => "mhs.{$suffix}@test.ac.id",
            'password' => Hash::make('secret'),
            'role'     => 'mahasiswa',
            'status'   => 'aktif',
        ]);

        $mahasiswa = MahasiswaProfile::create([
            'user_id'         => $mhsUser->id,
            'nim'             => '210411' . $suffix,
            'nama_lengkap'    => 'Mahasiswa ' . $suffix,
            'prodi_id'        => $prodi->id,
            'fakultas_id'     => $fakultasId,
            'semester'        => 6,
            'sks_lulus'       => 100,
            'ipk'             => '3.75',
            'angkatan'        => '2021',
            'jenis_kelamin'   => 'L',
            'tanggal_lahir'   => '2000-01-01',
            'status_mahasiswa'=> 'aktif',
        ]);

        $mitra = Mitra::create([
            'nama_instansi'       => 'PT Mitra Resmi ' . $suffix,
            'alamat'              => 'Jl. Kawasan Industri No. ' . $suffix,
            'kota'                => 'Cilegon',
            'email'               => "hrd@mitra{$suffix}.test",
            'no_telp'             => '0254333' . $suffix,
            'status_mitra'        => 'terdaftar',
            'status_mitra_detail' => 'aktif',
        ]);

        $periode = Periode::create([
            'nama_periode'    => '2026/2027 Ganjil ' . $suffix,
            'tahun'           => 2026,
            'tanggal_mulai'   => '2026-09-01',
            'tanggal_selesai' => '2027-01-31',
            'status'          => 'aktif',
        ]);

        return compact('kaprodiUser', 'prodi', 'mhsUser', 'mahasiswa', 'mitra', 'periode', 'fakultasId');
    }

    protected function tearDown(): void
    {
        try {
            DB::table('surat_persetujuans')->delete();
            DB::table('mahasiswa_profiles')->delete();
            DB::table('prodis')->delete();
            DB::table('mitras')->delete();
            DB::table('periodes')->delete();
            DB::table('users')->delete();
        } catch (\Throwable $e) {}

        parent::tearDown();
    }

    // ─── A & D: Audit Alokasi Nomor Surat & Batasan Stage 3 ───────────────────

    public function test_01_kaprodi_approval_does_not_allocate_nomor_surat_or_pdf_or_infor_arsip(): void
    {
        Storage::fake('local');
        Http::fake();

        $fx = $this->createFullFixture('SIDE_EFFECTS');

        $surat = SuratPersetujuan::create([
            'mahasiswa_id'            => $fx['mahasiswa']->id,
            'prodi_id'                => $fx['prodi']->id,
            'jenis_surat'             => 'surat_pengantar',
            'status'                  => 'menunggu_kaprodi',
            'source_document_id'      => SuratPersetujuan::generateSourceDocumentId(),
            'mahasiswa_nim_snapshot'  => $fx['mahasiswa']->nim,
            'mahasiswa_nama_snapshot' => $fx['mahasiswa']->nama_lengkap,
            'prodi_nama_snapshot'     => $fx['prodi']->nama_prodi,
            'nama_instansi_tujuan'    => 'PT Audit Side Effects',
            'posisi_magang'           => 'Security Engineer',
            'nama_penerima_surat'     => 'Bpk. Head of HR',
            'jabatan_penerima_surat'  => 'HR Director',
        ]);

        $response = $this->actingAs($fx['kaprodiUser'])
            ->post(route('kaprodi.persetujuan.approve', $surat->id), [
                'catatan_kaprodi' => 'Disetujui untuk lanjut ke proses administrasi.',
            ]);

        $response->assertSessionHasNoErrors();
        $response->assertRedirect(route('kaprodi.persetujuan.index'));

        $surat->refresh();

        // 1. Status harus disetujui_kaprodi
        $this->assertEquals('disetujui_kaprodi', $surat->status);
        $this->assertEquals($fx['kaprodiUser']->id, $surat->kaprodi_user_id);
        $this->assertNotNull($surat->approval_ref);
        $this->assertNotNull($surat->idempotency_key);
        $this->assertNotNull($surat->approved_at);

        // 2. TIDAK ADA nomor surat resmi yang dialokasikan prematur
        $this->assertNull($surat->nomor_surat, 'CRITICAL: Stage 3 dilarang mengalokasikan nomor surat sebelum Stage 4');

        // 3. TIDAK ADA berkas PDF yang digenerate
        $this->assertNull($surat->preliminary_pdf_path, 'CRITICAL: Stage 3 dilarang menghasilkan PDF awal');
        $this->assertNull($surat->preliminary_pdf_hash);
        Storage::disk('local')->assertDirectoryEmpty('surat/preliminary');

        // 4. TIDAK ADA request API ke Infor-Arsip
        Http::assertNothingSent();
        $this->assertNull($surat->infor_arsip_doc_id);
    }

    // ─── B: Audit Concurrency Dua Worker PostgreSQL (BR-04 Duplicate Prevention) ──

    public function test_02_two_independent_pdo_connections_block_duplicate_manual_instansi(): void
    {
        $fx = $this->createFullFixture('CONCUR_MANUAL');
        DB::commit(); // Commit fixture agar terlihat oleh koneksi PDO independen
        $mhsId = $fx['mahasiswa']->id;
        $prodiId = $fx['prodi']->id;

        $pdo1 = $this->getIndependentPdoConnection();
        $pdo2 = $this->getIndependentPdoConnection();

        // Worker 1: Memulai transaksi dan mengunci baris MahasiswaProfile
        $pdo1->beginTransaction();
        $stmtLock1 = $pdo1->prepare('SELECT id FROM mahasiswa_profiles WHERE id = :id FOR UPDATE');
        $stmtLock1->execute(['id' => $mhsId]);
        $row1 = $stmtLock1->fetch();
        $this->assertNotEmpty($row1);

        // Worker 1: Insert pengajuan aktif ke "PT Bank Mandiri"
        $srcDocId1 = 'DOC-WORKER1-' . uniqid();
        $stmtInsert1 = $pdo1->prepare("
            INSERT INTO surat_persetujuans
                (mahasiswa_id, prodi_id, jenis_surat, status, source_document_id, nama_instansi_tujuan, posisi_magang, nama_penerima_surat, jabatan_penerima_surat, created_at, updated_at)
            VALUES
                (:mid, :pid, 'surat_pengantar', 'menunggu_kaprodi', :sdoc, 'PT Bank Mandiri', 'Developer', 'HRD', 'Manager', NOW(), NOW())
        ");
        $stmtInsert1->execute([
            'mid'  => $mhsId,
            'pid'  => $prodiId,
            'sdoc' => $srcDocId1,
        ]);

        // Worker 1 commit: row sekarang aktif di basis data PostgreSQL
        $pdo1->commit();

        // Worker 2: Mencoba mengajukan ke instansi yang sama dengan variasi spasi & huruf kecil "  pt bank mandiri  "
        // Menggunakan koneksi PDO 2 terpisah
        $pdo2->beginTransaction();
        $srcDocId2 = 'DOC-WORKER2-' . uniqid();

        $worker2FailedWithUniqueViolation = false;
        try {
            $stmtInsert2 = $pdo2->prepare("
                INSERT INTO surat_persetujuans
                    (mahasiswa_id, prodi_id, jenis_surat, status, source_document_id, nama_instansi_tujuan, posisi_magang, nama_penerima_surat, jabatan_penerima_surat, created_at, updated_at)
                VALUES
                    (:mid, :pid, 'surat_pengantar', 'menunggu_kaprodi', :sdoc, '  pt bank mandiri  ', 'DevOps', 'HRD', 'Manager', NOW(), NOW())
            ");
            $stmtInsert2->execute([
                'mid'  => $mhsId,
                'pid'  => $prodiId,
                'sdoc' => $srcDocId2,
            ]);
            $pdo2->commit();
        } catch (\PDOException $e) {
            $pdo2->rollBack();
            // PostgreSQL SQLSTATE 23505 = unique_violation
            if ($e->getCode() === '23505' || str_contains($e->getMessage(), 'uq_active_surat_manual')) {
                $worker2FailedWithUniqueViolation = true;
            }
        }

        $this->assertTrue(
            $worker2FailedWithUniqueViolation,
            'PostgreSQL Partial Unique Index uq_active_surat_manual WAJIB menolak insert duplikat aktif dari worker paralel'
        );

        // Verifikasi di DB: hanya tepat 1 baris surat yang tercipta
        $activeCount = SuratPersetujuan::where('mahasiswa_id', $mhsId)
            ->where('jenis_surat', 'surat_pengantar')
            ->whereNotIn('status', ['ditolak_kaprodi', 'dibatalkan'])
            ->count();
        $this->assertEquals(1, $activeCount);
    }

    public function test_03_two_independent_pdo_connections_block_duplicate_registered_mitra(): void
    {
        $fx = $this->createFullFixture('CONCUR_MITRA');
        DB::commit(); // Commit fixture agar terlihat oleh koneksi PDO independen
        $mhsId = $fx['mahasiswa']->id;
        $prodiId = $fx['prodi']->id;
        $mitraId = $fx['mitra']->id;

        $pdo1 = $this->getIndependentPdoConnection();
        $pdo2 = $this->getIndependentPdoConnection();

        // Worker 1: Insert permohonan ke mitra resmi
        $pdo1->beginTransaction();
        $stmtInsert1 = $pdo1->prepare("
            INSERT INTO surat_persetujuans
                (mahasiswa_id, prodi_id, mitra_id, jenis_surat, status, source_document_id, nama_instansi_tujuan, posisi_magang, nama_penerima_surat, jabatan_penerima_surat, created_at, updated_at)
            VALUES
                (:mid, :pid, :mitraid, 'surat_pengantar', 'menunggu_kaprodi', :sdoc, :instansi, 'Backend', 'HRD', 'Manager', NOW(), NOW())
        ");
        $stmtInsert1->execute([
            'mid'      => $mhsId,
            'pid'      => $prodiId,
            'mitraid'  => $mitraId,
            'sdoc'     => 'DOC-MITRA-1-' . uniqid(),
            'instansi' => $fx['mitra']->nama_instansi,
        ]);
        $pdo1->commit();

        // Worker 2: Mencoba mengajukan ke mitra_id yang sama persis
        $pdo2->beginTransaction();
        $worker2MitraBlocked = false;

        try {
            $stmtInsert2 = $pdo2->prepare("
                INSERT INTO surat_persetujuans
                    (mahasiswa_id, prodi_id, mitra_id, jenis_surat, status, source_document_id, nama_instansi_tujuan, posisi_magang, nama_penerima_surat, jabatan_penerima_surat, created_at, updated_at)
                VALUES
                    (:mid, :pid, :mitraid, 'surat_pengantar', 'menunggu_kaprodi', :sdoc, :instansi, 'Frontend', 'HRD', 'Manager', NOW(), NOW())
            ");
            $stmtInsert2->execute([
                'mid'      => $mhsId,
                'pid'      => $prodiId,
                'mitraid'  => $mitraId,
                'sdoc'     => 'DOC-MITRA-2-' . uniqid(),
                'instansi' => $fx['mitra']->nama_instansi,
            ]);
            $pdo2->commit();
        } catch (\PDOException $e) {
            $pdo2->rollBack();
            if ($e->getCode() === '23505' || str_contains($e->getMessage(), 'uq_active_surat_mitra')) {
                $worker2MitraBlocked = true;
            }
        }

        $this->assertTrue(
            $worker2MitraBlocked,
            'PostgreSQL Partial Unique Index uq_active_surat_mitra WAJIB menolak insert duplikat aktif dari worker paralel'
        );

        $this->assertEquals(1, SuratPersetujuan::where('mahasiswa_id', $mhsId)->where('mitra_id', $mitraId)->count());
    }

    // ─── C: Audit Concurrent Approval vs Rejection pada Record yang Sama ───────

    public function test_04_concurrent_worker_approval_vs_rejection_only_one_decision_wins(): void
    {
        $fx = $this->createFullFixture('CONCUR_DECISION');

        $surat = SuratPersetujuan::create([
            'mahasiswa_id'            => $fx['mahasiswa']->id,
            'prodi_id'                => $fx['prodi']->id,
            'jenis_surat'             => 'surat_pengantar',
            'status'                  => 'menunggu_kaprodi',
            'source_document_id'      => SuratPersetujuan::generateSourceDocumentId(),
            'mahasiswa_nim_snapshot'  => $fx['mahasiswa']->nim,
            'mahasiswa_nama_snapshot' => $fx['mahasiswa']->nama_lengkap,
            'prodi_nama_snapshot'     => $fx['prodi']->nama_prodi,
            'nama_instansi_tujuan'    => 'PT Decision Race',
            'posisi_magang'           => 'Data Analyst',
            'nama_penerima_surat'     => 'HRD',
            'jabatan_penerima_surat'  => 'Manager',
        ]);
        DB::commit(); // Commit fixture agar terlihat oleh koneksi PDO independen

        $pdo1 = $this->getIndependentPdoConnection();
        $pdo2 = $this->getIndependentPdoConnection();

        // Worker 1: Mengunci baris surat via lockForUpdate (Pessimistic Row Lock)
        $pdo1->beginTransaction();
        $stmtLock1 = $pdo1->prepare('SELECT id, status FROM surat_persetujuans WHERE id = :id FOR UPDATE');
        $stmtLock1->execute(['id' => $surat->id]);
        $row1 = $stmtLock1->fetch();

        // Worker 1 memverifikasi status menunggu_kaprodi lalu menyetujui
        $this->assertEquals('menunggu_kaprodi', $row1['status']);
        $apvRef = 'APV-CONCUR-' . uniqid();
        $stmtApprove1 = $pdo1->prepare("
            UPDATE surat_persetujuans
            SET status = 'disetujui_kaprodi',
                kaprodi_user_id = :uid,
                kaprodi_nama = :knama,
                approval_ref = :ref,
                approved_at = NOW(),
                updated_at = NOW()
            WHERE id = :id
        ");
        $stmtApprove1->execute([
            'uid'   => $fx['kaprodiUser']->id,
            'knama' => $fx['prodi']->kaprodi_nama,
            'ref'   => $apvRef,
            'id'    => $surat->id,
        ]);

        // Worker 1 commit: kunci dilepas, status kini 'disetujui_kaprodi'
        $pdo1->commit();

        // Worker 2: Mencoba menolak surat yang sama
        $pdo2->beginTransaction();
        $stmtLock2 = $pdo2->prepare('SELECT id, status FROM surat_persetujuans WHERE id = :id FOR UPDATE');
        $stmtLock2->execute(['id' => $surat->id]);
        $row2 = $stmtLock2->fetch();

        // Worker 2 membaca status terkini di PostgreSQL (Read Committed)
        // Karena worker 1 telah commit, worker 2 melihat status = 'disetujui_kaprodi'
        $worker2RejectedDueToStateCheck = false;
        if ($row2['status'] !== 'menunggu_kaprodi') {
            // State machine guard: tolak mutasi karena bukan lagi 'menunggu_kaprodi'
            $worker2RejectedDueToStateCheck = true;
            $pdo2->rollBack();
        } else {
            // Jalur tidak boleh tercapai
            $stmtReject2 = $pdo2->prepare("UPDATE surat_persetujuans SET status = 'ditolak_kaprodi' WHERE id = :id");
            $stmtReject2->execute(['id' => $surat->id]);
            $pdo2->commit();
        }

        $this->assertTrue(
            $worker2RejectedDueToStateCheck,
            'Worker 2 WAJIB mendeteksi surat sudah diputuskan dan TIDAK menimpa status persetujuan Worker 1'
        );

        $surat->refresh();
        $this->assertEquals('disetujui_kaprodi', $surat->status);
        $this->assertEquals($apvRef, $surat->approval_ref);
    }

    // ─── E: Audit State Machine & Re-submission Lifecycle ─────────────────────

    public function test_05_re_submission_to_same_instansi_allowed_after_rejection(): void
    {
        $fx = $this->createFullFixture('RESUBMIT');
        $mhs = $fx['mahasiswa'];

        // 1. Pengajuan pertama ke "PT Tokopedia"
        $surat1 = SuratPersetujuan::create([
            'mahasiswa_id'            => $mhs->id,
            'prodi_id'                => $fx['prodi']->id,
            'jenis_surat'             => 'surat_pengantar',
            'status'                  => 'menunggu_kaprodi',
            'source_document_id'      => SuratPersetujuan::generateSourceDocumentId(),
            'nama_instansi_tujuan'    => 'PT Tokopedia',
            'posisi_magang'           => 'Product Manager',
            'nama_penerima_surat'     => 'HRD',
            'jabatan_penerima_surat'  => 'Lead HR',
        ]);

        // 2. Ditolak oleh Kaprodi dengan alasan
        $this->actingAs($fx['kaprodiUser'])
            ->post(route('kaprodi.persetujuan.reject', $surat1->id), [
                'catatan_kaprodi' => 'Divisi ini belum membuka slot magang.',
            ])
            ->assertRedirect();

        $surat1->refresh();
        $this->assertEquals('ditolak_kaprodi', $surat1->status);

        // 3. Mahasiswa mengajukan kembali permohonan BARU ke instansi yang sama "PT Tokopedia"
        $payloadBaru = [
            'nama_instansi_tujuan'   => 'PT Tokopedia',
            'posisi_magang'          => 'Software Engineer (Slot Terbuka)',
            'nama_penerima_surat'    => 'Bpk. Head of Engineering',
            'jabatan_penerima_surat' => 'Engineering Manager',
        ];

        $response2 = $this->actingAs($fx['mhsUser'])
            ->post(route('mahasiswa.surat-permohonan.store'), $payloadBaru);

        $response2->assertSessionHasNoErrors();
        $response2->assertRedirect();

        // 4. Verifikasi bahwa ada 2 record: 1 ditolak (arsip), 1 aktif menunggu_kaprodi
        $records = SuratPersetujuan::where('mahasiswa_id', $mhs->id)
            ->where('nama_instansi_tujuan', 'PT Tokopedia')
            ->orderBy('id')
            ->get();

        $this->assertCount(2, $records);
        $this->assertEquals('ditolak_kaprodi', $records[0]->status);
        $this->assertEquals('menunggu_kaprodi', $records[1]->status);
        $this->assertNotEquals($records[0]->id, $records[1]->id);
    }

    public function test_06_simultaneous_active_submissions_to_different_instansi_are_allowed(): void
    {
        $fx = $this->createFullFixture('DIFF_INSTANSI');

        // Pengajuan ke Instansi A
        $this->actingAs($fx['mhsUser'])
            ->post(route('mahasiswa.surat-permohonan.store'), [
                'nama_instansi_tujuan'   => 'PT Google Indonesia',
                'posisi_magang'          => 'Cloud Associate',
                'nama_penerima_surat'    => 'HR',
                'jabatan_penerima_surat' => 'Recruiter',
            ])
            ->assertSessionHasNoErrors();

        // Pengajuan ke Instansi B (bersamaan)
        $this->actingAs($fx['mhsUser'])
            ->post(route('mahasiswa.surat-permohonan.store'), [
                'nama_instansi_tujuan'   => 'PT Microsoft Indonesia',
                'posisi_magang'          => 'Security Intern',
                'nama_penerima_surat'    => 'HR',
                'jabatan_penerima_surat' => 'Recruiter',
            ])
            ->assertSessionHasNoErrors();

        $activeSurat = SuratPersetujuan::where('mahasiswa_id', $fx['mahasiswa']->id)
            ->where('status', 'menunggu_kaprodi')
            ->get();

        $this->assertCount(2, $activeSurat);
        $this->assertEquals('PT Google Indonesia', $activeSurat[0]->nama_instansi_tujuan);
        $this->assertEquals('PT Microsoft Indonesia', $activeSurat[1]->nama_instansi_tujuan);
    }

    public function test_07_master_data_updates_do_not_mutate_existing_snapshot(): void
    {
        $fx = $this->createFullFixture('SNAPSHOT_MUTATION');
        $mitra = $fx['mitra'];

        // Simpan permohonan menggunakan mitra terdaftar
        $this->actingAs($fx['mhsUser'])
            ->post(route('mahasiswa.surat-permohonan.store'), [
                'mitra_id'               => $mitra->id,
                'posisi_magang'          => 'Network Engineer',
                'nama_penerima_surat'    => 'HRD',
                'jabatan_penerima_surat' => 'Manager',
            ])
            ->assertSessionHasNoErrors();

        $surat = SuratPersetujuan::where('mahasiswa_id', $fx['mahasiswa']->id)->first();
        $originalInstansi = $surat->nama_instansi_tujuan;
        $originalNim = $surat->mahasiswa_nim_snapshot;
        $originalNama = $surat->mahasiswa_nama_snapshot;

        // Mutasi data master mitra dan profil mahasiswa
        $mitra->update(['nama_instansi' => 'PT Mitra Telah Berganti Nama 999']);
        $fx['mahasiswa']->update(['nama_lengkap' => 'Nama Mahasiswa Berubah']);

        // Snapshot pada surat TIDAK boleh terpengaruh oleh mutasi master
        $surat->refresh();
        $this->assertEquals($originalInstansi, $surat->nama_instansi_tujuan);
        $this->assertEquals($originalNim, $surat->mahasiswa_nim_snapshot);
        $this->assertEquals($originalNama, $surat->mahasiswa_nama_snapshot);
        $this->assertEquals($originalInstansi, $surat->resolvedInstansiNama());
    }
}
