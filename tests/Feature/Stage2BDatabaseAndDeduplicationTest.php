<?php

namespace Tests\Feature;

use App\Models\InforArsipWebhookEvent;
use App\Models\MahasiswaProfile;
use App\Models\Mitra;
use App\Models\PengajuanMagang;
use App\Models\Periode;
use App\Models\Prodi;
use App\Models\SuratPersetujuan;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Stage2BDatabaseAndDeduplicationTest extends TestCase
{
    use RefreshDatabase;

    protected string $migrationWebhook = 'database/migrations/2026_11_28_000001_create_infor_arsip_webhook_events_table.php';
    protected string $migrationStandalone = 'database/migrations/2026_11_28_000002_make_surat_persetujuans_standalone.php';
    protected string $migrationPengajuanLink = 'database/migrations/2026_11_28_000003_add_surat_persetujuan_id_to_pengajuan_magangs_table.php';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'infor_arsip.enabled' => true,
            'infor_arsip.base_url' => 'https://arsip.example.test',
            'infor_arsip.api_key' => 'stage2b_api_key',
            'infor_arsip.webhook_secret' => 'stage2b_webhook_secret',
            'infor_arsip.retry_sleep' => 0,
        ]);
    }

    protected function runStage2BMigrationsUp(): void
    {
        (require base_path($this->migrationStandalone))->up();
        (require base_path($this->migrationWebhook))->up();
        (require base_path($this->migrationPengajuanLink))->up();
    }

    protected function runStage2BMigrationsDown(): void
    {
        (require base_path($this->migrationPengajuanLink))->down();
        (require base_path($this->migrationWebhook))->down();
        (require base_path($this->migrationStandalone))->down();
    }

    protected function createStudentFixture(string $suffix): array
    {
        $fakultasId = DB::table('fakultas')->insertGetId([
            'nama_fakultas' => 'Fakultas Sains dan Teknologi',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $prodi = Prodi::create([
            'fakultas_id' => $fakultasId,
            'kode_prodi' => 'IF-' . $suffix,
            'nama_prodi' => 'Informatika',
            'jenjang' => 'S1',
        ]);

        $user = User::create([
            'name' => 'Mahasiswa ' . $suffix,
            'email' => "mhs.{$suffix}@univ.test",
            'password' => Hash::make('secret'),
            'role' => 'mahasiswa',
            'status' => 'aktif',
        ]);

        $mahasiswa = MahasiswaProfile::create([
            'user_id' => $user->id,
            'nim' => '210411' . $suffix,
            'nama_lengkap' => 'Mahasiswa ' . $suffix,
            'prodi_id' => $prodi->id,
            'fakultas_id' => $fakultasId,
            'semester' => 6,
        ]);

        $periode = Periode::create([
            'nama_periode' => '2026/2027 Ganjil',
            'tahun' => 2026,
            'tanggal_mulai' => '2026-09-01',
            'tanggal_selesai' => '2027-01-31',
            'status' => 'aktif',
        ]);

        $mitra = Mitra::create([
            'nama_instansi' => 'PT Nusantara Digital ' . $suffix,
            'alamat' => 'Jl. Sudirman No. 10',
            'kota' => 'Serang',
            'email' => 'hr@nusantara.test',
            'no_telp' => '0254123456',
        ]);

        return compact('user', 'prodi', 'mahasiswa', 'periode', 'mitra');
    }

    protected function postSignedWebhook(string $uri, array $payload, ?string $secret = null, ?int $timestamp = null)
    {
        $secret ??= (string) config('infor_arsip.webhook_secret');
        $timestamp ??= time();
        $rawBody = json_encode($payload, JSON_UNESCAPED_SLASHES);
        $signature = hash_hmac('sha256', $rawBody, $secret);

        return $this->call('POST', $uri, [], [], [], [
            'HTTP_X-Infor-Arsip-Signature' => $signature,
            'HTTP_X-Infor-Arsip-Timestamp' => (string) $timestamp,
            'HTTP_ACCEPT' => 'application/json',
            'CONTENT_TYPE' => 'application/json',
        ], $rawBody);
    }

    public function test_01_insert_standalone_surat_without_pengajuan_id_and_capture_snapshot(): void
    {
        $fx = $this->createStudentFixture('01');

        $surat = new SuratPersetujuan([
            'mahasiswa_id' => $fx['mahasiswa']->id,
            'prodi_id' => $fx['prodi']->id,
            'periode_id' => $fx['periode']->id,
            'mitra_id' => $fx['mitra']->id,
            'jenis_surat' => 'surat_pengantar',
            'source_document_id' => SuratPersetujuan::generateSourceDocumentId(),
            'nama_instansi_tujuan' => 'PT Nusantara Digital 01',
            'alamat_instansi_tujuan' => 'Jl. Sudirman No. 10, Serang',
            'kota_instansi_tujuan' => 'Serang',
            'bidang_divisi' => 'Divisi Rekayasa Perangkat Lunak',
            'kontak_instansi' => '0254123456',
            'email_instansi' => 'hr@nusantara.test',
            'nama_penerima_surat' => null,
            'jabatan_penerima_surat' => 'Kepala Bagian SDM',
            'tanggal_mulai' => '2026-12-01',
            'tanggal_selesai' => '2027-02-28',
            'status' => 'menunggu_kaprodi',
        ]);
        $surat->fillIdentitySnapshot($fx['mahasiswa'], $fx['periode']);
        $surat->save();

        $fresh = $surat->fresh();
        $this->assertNull($fresh->pengajuan_id);
        $this->assertEquals('surat_pengantar', $fresh->jenis_surat);
        $this->assertEquals('Kepala Bagian SDM', $fresh->jabatan_penerima_surat);
        $this->assertNull($fresh->nama_penerima_surat);
        $this->assertEquals(6, $fresh->semester_berjalan_snapshot);
        $this->assertEquals('21041101', $fresh->mahasiswa_nim_snapshot);
        $this->assertEquals('2026/2027 Ganjil', $fresh->tahun_akademik_snapshot);

        $fx['mahasiswa']->update(['semester' => 7]);
        $this->assertEquals(6, $fresh->fresh()->semester_berjalan_snapshot);
    }

    public function test_02_nullable_approval_ref_and_idempotency_key_allow_multiple_pending_letters(): void
    {
        $fx = $this->createStudentFixture('02');

        $surat1 = SuratPersetujuan::create([
            'mahasiswa_id' => $fx['mahasiswa']->id,
            'prodi_id' => $fx['prodi']->id,
            'jenis_surat' => 'surat_pengantar',
            'source_document_id' => 'SRC-PEND-01',
            'status' => 'menunggu_kaprodi',
        ]);

        $surat2 = SuratPersetujuan::create([
            'mahasiswa_id' => $fx['mahasiswa']->id,
            'prodi_id' => $fx['prodi']->id,
            'jenis_surat' => 'surat_pengantar',
            'source_document_id' => 'SRC-PEND-02',
            'status' => 'menunggu_kaprodi',
        ]);

        $this->assertNull($surat1->approval_ref);
        $this->assertNull($surat1->idempotency_key);
        $this->assertNull($surat2->approval_ref);
        $this->assertNull($surat2->idempotency_key);
        $this->assertNotEquals($surat1->id, $surat2->id);
    }

    public function test_03_historical_records_remain_compatible_and_archive_survives_pengajuan_delete(): void
    {
        $fx = $this->createStudentFixture('03');

        $pengajuan = PengajuanMagang::create([
            'mahasiswa_id' => $fx['mahasiswa']->id,
            'periode_id' => $fx['periode']->id,
            'jenis_pengajuan' => 'surat_pengantar',
            'jenis_magang' => 'mandiri',
            'mitra_id' => $fx['mitra']->id,
            'posisi_magang' => 'Backend Intern',
            'tanggal_mulai' => '2026-12-01',
            'tanggal_selesai' => '2027-02-01',
            'status_pengajuan' => 'disetujui',
        ]);

        $historicalSurat = SuratPersetujuan::create([
            'pengajuan_id' => $pengajuan->id,
            'mahasiswa_id' => $fx['mahasiswa']->id,
            'prodi_id' => $fx['prodi']->id,
            'jenis_surat' => 'surat_pengantar',
            'approval_ref' => 'APV-HIST-03',
            'idempotency_key' => 'uuid-hist-03',
            'status' => 'terbit',
            'final_pdf_path' => 'surat/final/hist.pdf',
            'qr_token' => 'QR-HIST-03',
        ]);

        $this->assertEquals('PT Nusantara Digital 03', $historicalSurat->resolvedInstansiNama());
        $this->assertEquals('Backend Intern', $historicalSurat->resolvedBidangDivisi());

        $pengajuan->delete();
        $survived = SuratPersetujuan::find($historicalSurat->id);
        $this->assertNotNull($survived);
        $this->assertNull($survived->pengajuan_id);
        $this->assertEquals('terbit', $survived->status);
    }

    public function test_04_unique_event_id_enforced_at_database_level(): void
    {
        InforArsipWebhookEvent::create([
            'event_id' => 'evt-db-unique-01',
            'event_type' => 'document.published',
            'payload_sha256' => hash('sha256', '{"a":1}'),
            'processing_status' => 'processed',
            'received_at' => now(),
        ]);

        $this->expectException(QueryException::class);

        InforArsipWebhookEvent::create([
            'event_id' => 'evt-db-unique-01',
            'event_type' => 'document.published',
            'payload_sha256' => hash('sha256', '{"a":1}'),
            'processing_status' => 'processed',
            'received_at' => now(),
        ]);
    }

    public function test_05_concurrent_webhook_delivery_blocks_duplicate_in_flight_and_returns_idempotent_after_processed(): void
    {
        Storage::fake('local');
        $finalPdfBody = '%PDF-1.4 Concurrent Webhook Test';
        $finalPdfHash = hash('sha256', $finalPdfBody);

        $fx = $this->createStudentFixture('05');
        $surat = SuratPersetujuan::create([
            'mahasiswa_id' => $fx['mahasiswa']->id,
            'prodi_id' => $fx['prodi']->id,
            'jenis_surat' => 'surat_pengantar',
            'approval_ref' => 'APV-CONC-2B-05',
            'source_document_id' => 'SRC-CONC-2B-05',
            'idempotency_key' => 'uuid-conc-2b-05',
            'status' => 'dikirim_ke_arsip',
        ]);

        $payload = [
            'event_id' => 'evt-conc-2b-05',
            'document_id' => 'DOC-CONC-2B-05',
            'source_document_id' => 'SRC-CONC-2B-05',
            'final_pdf_sha256' => $finalPdfHash,
        ];
        $rawPayload = json_encode($payload, JSON_UNESCAPED_SLASHES);

        $inFlightEvent = InforArsipWebhookEvent::create([
            'event_id' => 'evt-conc-2b-05',
            'event_type' => 'document.published',
            'payload_sha256' => hash('sha256', $rawPayload),
            'processing_status' => 'processing',
            'surat_persetujuan_id' => $surat->id,
            'attempt_count' => 1,
            'received_at' => now(),
        ]);

        Http::fake([
            'https://arsip.example.test/api/v1/documents/DOC-CONC-2B-05/download' => Http::response($finalPdfBody, 200, [
                'Content-Type' => 'application/pdf',
            ]),
        ]);

        $concurrentResp = $this->postSignedWebhook('/api/v1/infor-arsip/webhook/document-published', $payload);
        $concurrentResp->assertStatus(503);
        Http::assertNothingSent();

        $inFlightEvent->update([
            'processing_status' => 'processed',
            'processed_at' => now(),
            'response_status_code' => 200,
        ]);
        $surat->markPublished('QR-CONC-05', 'https://arsip.example.test/v/QR-CONC-05', 'surat/final/conc.pdf', $finalPdfHash, 'DOC-CONC-2B-05');

        Cache::flush();
        $dupResp = $this->postSignedWebhook('/api/v1/infor-arsip/webhook/document-published', $payload);
        $dupResp->assertStatus(200)->assertJson(['idempotent' => true]);
        Http::assertNothingSent();
    }

    public function test_06_retry_after_transient_ia03_failure_succeeds_without_duplicate_issuance(): void
    {
        Storage::fake('local');
        $finalPdfBody = '%PDF-1.4 Retry Recovery PDF';
        $finalPdfHash = hash('sha256', $finalPdfBody);

        $fx = $this->createStudentFixture('06');
        $surat = SuratPersetujuan::create([
            'mahasiswa_id' => $fx['mahasiswa']->id,
            'prodi_id' => $fx['prodi']->id,
            'jenis_surat' => 'surat_pengantar',
            'approval_ref' => 'APV-RETRY-2B-06',
            'source_document_id' => 'SRC-RETRY-2B-06',
            'idempotency_key' => 'uuid-retry-2b-06',
            'status' => 'dikirim_ke_arsip',
        ]);

        Http::fake([
            'https://arsip.example.test/api/v1/documents/DOC-RETRY-2B-06/download' => Http::sequence()
                ->push('Service Unavailable', 503)
                ->push($finalPdfBody, 200, ['Content-Type' => 'application/pdf']),
        ]);

        $payload = [
            'event_id' => 'evt-retry-2b-06',
            'document_id' => 'DOC-RETRY-2B-06',
            'source_document_id' => 'SRC-RETRY-2B-06',
            'final_pdf_sha256' => $finalPdfHash,
        ];

        $res1 = $this->postSignedWebhook('/api/v1/infor-arsip/webhook/document-published', $payload);
        $res1->assertStatus(503);

        $eventRow = InforArsipWebhookEvent::where('event_id', 'evt-retry-2b-06')->firstOrFail();
        $this->assertEquals('failed_transient', $eventRow->processing_status);
        $this->assertEquals(1, $eventRow->attempt_count);
        $this->assertEquals('dikirim_ke_arsip', $surat->fresh()->status);
        $this->assertEquals('pending_delivery', $surat->fresh()->sync_status);

        $res2 = $this->postSignedWebhook('/api/v1/infor-arsip/webhook/document-published', $payload);
        $res2->assertStatus(200);

        $eventRow->refresh();
        $this->assertEquals('processed', $eventRow->processing_status);
        $this->assertEquals(2, $eventRow->attempt_count);
        $this->assertNotNull($eventRow->processed_at);
        $this->assertEquals('terbit', $surat->fresh()->status);

        $res3 = $this->postSignedWebhook('/api/v1/infor-arsip/webhook/document-published', $payload);
        $res3->assertStatus(200)->assertJson(['idempotent' => true]);
        Http::assertSentCount(2);
    }

    public function test_07_same_event_id_with_different_payload_is_rejected_and_recorded_as_conflict(): void
    {
        $fx = $this->createStudentFixture('07');
        SuratPersetujuan::create([
            'mahasiswa_id' => $fx['mahasiswa']->id,
            'prodi_id' => $fx['prodi']->id,
            'jenis_surat' => 'surat_pengantar',
            'approval_ref' => 'APV-CONFLICT-07',
            'source_document_id' => 'SRC-CONFLICT-07',
            'idempotency_key' => 'uuid-conflict-07',
            'status' => 'dikirim_ke_arsip',
        ]);

        $payloadA = [
            'event_id' => 'evt-conflict-2b-07',
            'source_document_id' => 'SRC-CONFLICT-07',
            'failure_code' => 'ERR_A',
            'message' => 'Kegagalan A',
        ];

        $this->postSignedWebhook('/api/v1/infor-arsip/webhook/document-failed', $payloadA)
            ->assertStatus(200);

        $payloadB = [
            'event_id' => 'evt-conflict-2b-07',
            'source_document_id' => 'SRC-CONFLICT-07',
            'failure_code' => 'ERR_B',
            'message' => 'Payload berbeda',
        ];

        $this->postSignedWebhook('/api/v1/infor-arsip/webhook/document-failed', $payloadB)
            ->assertStatus(409);

        $eventRow = InforArsipWebhookEvent::where('event_id', 'evt-conflict-2b-07')->firstOrFail();
        $this->assertEquals('processed', $eventRow->processing_status);
        $this->assertEquals(1, $eventRow->conflict_count);
        $this->assertNotNull($eventRow->last_conflict_at);
    }

    public function test_08_sk_magang_can_reference_official_published_surat_persetujuan(): void
    {
        $fx = $this->createStudentFixture('08');

        $officialLetter = SuratPersetujuan::create([
            'mahasiswa_id' => $fx['mahasiswa']->id,
            'prodi_id' => $fx['prodi']->id,
            'periode_id' => $fx['periode']->id,
            'mitra_id' => $fx['mitra']->id,
            'jenis_surat' => 'surat_pengantar',
            'nomor_surat' => '4001/Un.17/F.IV.J.3/PP.001/XI/2026',
            'approval_ref' => 'APV-SK-REF-08',
            'source_document_id' => 'SRC-SK-REF-08',
            'idempotency_key' => 'uuid-sk-ref-08',
            'status' => 'terbit',
            'final_pdf_path' => 'surat/final/sk_ref_08.pdf',
            'qr_token' => 'QR-SK-REF-08',
        ]);

        $skMagang = PengajuanMagang::create([
            'mahasiswa_id' => $fx['mahasiswa']->id,
            'surat_persetujuan_id' => $officialLetter->id,
            'periode_id' => $fx['periode']->id,
            'jenis_pengajuan' => 'surat_keterangan',
            'jenis_magang' => 'mandiri',
            'mitra_id' => $fx['mitra']->id,
            'posisi_magang' => 'Software Engineer Intern',
            'tanggal_mulai' => '2026-12-01',
            'tanggal_selesai' => '2027-02-28',
            'status_pengajuan' => 'pending',
        ]);

        $this->assertEquals($officialLetter->id, $skMagang->fresh()->suratPersetujuan->id);
        $this->assertTrue($officialLetter->fresh()->pengajuanMagangs->contains('id', $skMagang->id));
    }

    public function test_09_stage_2b_migration_rollback_preserves_existing_and_nullable_records(): void
    {
        $fx = $this->createStudentFixture('09');

        $standalonePending = SuratPersetujuan::create([
            'mahasiswa_id' => $fx['mahasiswa']->id,
            'prodi_id' => $fx['prodi']->id,
            'jenis_surat' => 'surat_pengantar',
            'source_document_id' => 'SRC-ROLLBACK-09',
            'nama_instansi_tujuan' => 'PT Rollback Aman',
            'jabatan_penerima_surat' => 'Direktur SDM',
            'status' => 'menunggu_kaprodi',
        ]);

        $this->assertTrue(Schema::hasTable('infor_arsip_webhook_events'));
        $this->assertTrue(Schema::hasColumn('pengajuan_magangs', 'surat_persetujuan_id'));
        $this->assertTrue(Schema::hasColumn('surat_persetujuans', 'jabatan_penerima_surat'));

        $this->runStage2BMigrationsDown();

        $this->assertFalse(Schema::hasTable('infor_arsip_webhook_events'));
        $this->assertFalse(Schema::hasColumn('pengajuan_magangs', 'surat_persetujuan_id'));
        $this->assertFalse(Schema::hasColumn('surat_persetujuans', 'jabatan_penerima_surat'));

        $survived = DB::table('surat_persetujuans')->where('id', $standalonePending->id)->first();
        $this->assertNotNull($survived);
        $this->assertEquals('SRC-ROLLBACK-09', $survived->source_document_id);

        $this->runStage2BMigrationsUp();
    }

    public function test_10_kaprodi_and_pembimbing_lapangan_roles_and_postgresql_constraints_work(): void
    {
        $kaprodi = User::create([
            'name' => 'Kaprodi PG Test',
            'email' => 'kaprodi.pg@univ.test',
            'password' => Hash::make('secret'),
            'role' => 'kaprodi',
            'status' => 'aktif',
        ]);

        $pembimbing = User::create([
            'name' => 'Pembimbing PG Test',
            'email' => 'pembimbing.pg@univ.test',
            'password' => Hash::make('secret'),
            'role' => 'pembimbing_lapangan',
            'status' => 'aktif',
        ]);

        $this->assertEquals('kaprodi', $kaprodi->role);
        $this->assertEquals('pembimbing_lapangan', $pembimbing->role);

        $this->expectException(QueryException::class);

        User::create([
            'name' => 'Invalid Role PG',
            'email' => 'invalid.role@univ.test',
            'password' => Hash::make('secret'),
            'role' => 'role_tidak_sah',
            'status' => 'aktif',
        ]);
    }
}
