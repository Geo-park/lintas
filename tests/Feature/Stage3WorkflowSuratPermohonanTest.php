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
use Tests\TestCase;

/**
 * Stage 3 — Workflow Surat Pengantar Magang
 *
 * Mahasiswa → Kaprodi → Disetujui/Ditolak
 *
 * Coverage:
 * - Mahasiswa: index, create (profil lengkap/tidak), store (happy path, duplikat, profil kosong, prodi tanpa Kaprodi)
 * - Kaprodi: index (hanya prodi sendiri), show (IDOR cross-prodi blocked), approve (state machine, lockForUpdate), reject (state machine, alasan wajib)
 * - Security: IDOR cross-mahasiswa, cross-prodi, cross-role (admin, dosen, unauthenticated)
 * - Notifikasi & ActivityLog pada approve dan reject
 * - State machine: hanya menunggu_kaprodi → approve/reject; terminal status tidak bisa diubah
 * - BR-04: Duplikat pengajuan aktif ditolak
 */
class Stage3WorkflowSuratPermohonanTest extends TestCase
{
    use RefreshDatabase;

    // ─── Fixtures ────────────────────────────────────────────────────────────

    protected function createFakultasId(string $suffix = '01'): int
    {
        return DB::table('fakultas')->insertGetId([
            'nama_fakultas' => 'Fakultas Sains dan Teknologi ' . $suffix,
            'created_at'    => now(),
            'updated_at'    => now(),
        ]);
    }

    /**
     * Buat fixture lengkap: Kaprodi + Prodi + Mahasiswa + Mitra + Periode
     */
    protected function createFullFixture(string $suffix = '01'): array
    {
        $fakultasId = $this->createFakultasId($suffix);

        // Kaprodi user
        $kaprodiUser = User::create([
            'name'     => 'Kaprodi ' . $suffix,
            'email'    => "kaprodi.{$suffix}@test.ac.id",
            'password' => Hash::make('password'),
            'role'     => 'kaprodi',
            'status'   => 'aktif',
        ]);

        // Prodi terkait Kaprodi
        $prodi = Prodi::create([
            'fakultas_id'    => $fakultasId,
            'nama_prodi'     => 'Informatika ' . $suffix,
            'jenjang'        => 'S1',
            'kaprodi_user_id'=> $kaprodiUser->id,
            'kaprodi_nama'   => 'Dr. Kaprodi ' . $suffix,
            'kaprodi_nip'    => '19800101' . $suffix,
        ]);

        // Mahasiswa user + profile lengkap
        $mahasiswaUser = User::create([
            'name'     => 'Mahasiswa ' . $suffix,
            'email'    => "mhs.{$suffix}@test.ac.id",
            'password' => Hash::make('password'),
            'role'     => 'mahasiswa',
            'status'   => 'aktif',
        ]);

        $mahasiswaProfile = MahasiswaProfile::create([
            'user_id'         => $mahasiswaUser->id,
            'nim'             => '210411' . $suffix,
            'nama_lengkap'    => 'Mahasiswa ' . $suffix,
            'prodi_id'        => $prodi->id,
            'fakultas_id'     => $fakultasId,
            'semester'        => 6,
            'sks_lulus'       => 100,
            'ipk'             => '3.50',
            'angkatan'        => '2021',
            'jenis_kelamin'   => 'L',
            'tanggal_lahir'   => '2000-01-01',
            'status_mahasiswa'=> 'aktif',
        ]);

        // Mitra aktif
        $mitra = Mitra::create([
            'nama_instansi' => 'PT Digital Nusantara ' . $suffix,
            'alamat'        => 'Jl. Merdeka No. 1, Serang',
            'kota'          => 'Serang',
            'email'         => "hr@digital{$suffix}.test",
            'no_telp'       => '025411111' . $suffix,
            'status_mitra'  => 'terdaftar',
        ]);

        // Periode aktif
        $periode = Periode::create([
            'nama_periode'    => '2026/2027 Ganjil ' . $suffix,
            'tahun'           => 2026,
            'tanggal_mulai'   => '2026-09-01',
            'tanggal_selesai' => '2027-01-31',
            'status'          => 'aktif',
        ]);

        return compact('kaprodiUser', 'prodi', 'mahasiswaUser', 'mahasiswaProfile', 'mitra', 'periode', 'fakultasId');
    }

    /**
     * Payload POST valid untuk form surat permohonan (input manual).
     */
    protected function validStorePayload(string $instansiSuffix = 'A'): array
    {
        return [
            'nama_instansi_tujuan'   => 'PT Teknologi Maju ' . $instansiSuffix,
            'alamat_instansi_tujuan' => 'Jl. Sudirman No. 100',
            'kota_instansi_tujuan'   => 'Jakarta',
            'posisi_magang'          => 'Software Developer',
            'bidang_divisi'          => 'Rekayasa Perangkat Lunak',
            'nama_penerima_surat'    => 'Bapak HRD Manager',
            'jabatan_penerima_surat' => 'Human Resources Manager',
            'tanggal_mulai'          => now()->addDays(7)->format('Y-m-d'),
            'tanggal_selesai'        => now()->addMonths(3)->format('Y-m-d'),
            'deskripsi_kegiatan'     => 'Magang di divisi IT selama 3 bulan.',
        ];
    }

    // ─── T01: Mahasiswa dapat melihat daftar surat miliknya ──────────────────

    public function test_surat_pengantar_terbit_bisa_dipakai_untuk_pengajuan_sk(): void
    {
        $fx = $this->createFullFixture('88');
        \Illuminate\Support\Facades\Storage::fake('public');
        $surat = SuratPersetujuan::create([
            'mahasiswa_id' => $fx['mahasiswaProfile']->id,
            'prodi_id' => $fx['prodi']->id,
            'periode_id' => $fx['periode']->id,
            'mitra_id' => $fx['mitra']->id,
            'jenis_surat' => 'surat_pengantar',
            'status' => 'terbit',
            'source_document_id' => SuratPersetujuan::generateSourceDocumentId(),
            'posisi_magang' => 'Developer',
            'tanggal_mulai' => '2026-02-01',
            'tanggal_selesai' => '2026-07-31',
        ]);

        $this->actingAs($fx['mahasiswaUser'])
            ->get(route('mahasiswa.pengajuan.sk.create'))
            ->assertOk()
            ->assertSee('surat:' . $surat->id);

        $this->post(route('mahasiswa.pengajuan.store'), [
            'jenis_pengajuan' => 'surat_keterangan',
            'pengajuan_awal_id' => 'surat:' . $surat->id,
            'file' => \Illuminate\Http\UploadedFile::fake()->create('balasan.pdf', 20, 'application/pdf'),
            'proposal_magang' => \Illuminate\Http\UploadedFile::fake()->create('proposal.pdf', 20, 'application/pdf'),
        ])->assertRedirect(route('mahasiswa.pengajuan.index'))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('pengajuan_magangs', [
            'surat_persetujuan_id' => $surat->id,
            'jenis_pengajuan' => 'surat_keterangan',
            'mitra_id' => $fx['mitra']->id,
            'tanggal_mulai' => '2026-02-01',
            'tanggal_selesai' => '2026-07-31',
        ]);

        $sk = \App\Models\PengajuanMagang::where('surat_persetujuan_id', $surat->id)->firstOrFail();
        $sk->update(['status_pengajuan' => 'revisi', 'catatan_admin' => 'Ganti proposal.']);
        $proposal = $sk->dokumens()->where('jenis_dokumen', 'proposal_magang')->firstOrFail();
        $proposal->update(['status_verifikasi' => 'revisi']);
        $balasan = $sk->dokumens()->where('jenis_dokumen', 'surat_diterima')->firstOrFail();
        $balasan->update(['status_verifikasi' => 'valid']);

        $this->get(route('mahasiswa.pengajuan.edit', $sk))
            ->assertOk()->assertSee('Ganti proposal.')->assertSee('Ajukan Ulang');
        $this->put(route('mahasiswa.pengajuan.update', $sk), [])
            ->assertSessionHasErrors('proposal_magang');
        $this->put(route('mahasiswa.pengajuan.update', $sk), [
            'proposal_magang' => \Illuminate\Http\UploadedFile::fake()->create('proposal-revisi.pdf', 20, 'application/pdf'),
            'pic_email' => 'pembimbing@example.com',
        ])->assertRedirect(route('mahasiswa.pengajuan.show', $sk))->assertSessionHasNoErrors();

        $this->assertSame('pending', $sk->refresh()->status_pengajuan);
        $this->assertSame('pembimbing@example.com', $sk->pic_email);
        $this->assertSame('pending', $proposal->refresh()->status_verifikasi);
        $this->assertSame('valid', $balasan->refresh()->status_verifikasi);
        $this->assertDatabaseHas('status_histories', ['pengajuan_id' => $sk->id, 'status' => 'revisi_dikirim']);
    }

    public function test_T01_mahasiswa_can_view_own_surat_permohonan_index(): void
    {
        $fx = $this->createFullFixture('01');

        $surat = SuratPersetujuan::create([
            'mahasiswa_id'      => $fx['mahasiswaProfile']->id,
            'prodi_id'          => $fx['prodi']->id,
            'jenis_surat'       => 'surat_pengantar',
            'status'            => 'menunggu_kaprodi',
            'source_document_id'=> SuratPersetujuan::generateSourceDocumentId(),
            'nama_instansi_tujuan' => 'PT Test',
            'posisi_magang'     => 'Developer',
            'nama_penerima_surat'=> 'HRD',
            'jabatan_penerima_surat'=> 'Manager',
        ]);

        $this->actingAs($fx['mahasiswaUser'])->followingRedirects()
            ->get(route('mahasiswa.surat-permohonan.index'))
            ->assertOk()
            ->assertSee('PT Test');
    }

    // ─── T02: Mahasiswa dengan profil tidak lengkap tidak bisa buka form create ──

    public function test_T02_mahasiswa_incomplete_profile_redirected_from_create(): void
    {
        $fx = $this->createFullFixture('02');

        // Kosongkan sks_lulus agar profil terdeteksi belum lengkap
        $fx['mahasiswaProfile']->update(['sks_lulus' => null]);

        $this->actingAs($fx['mahasiswaUser'])
            ->get(route('mahasiswa.surat-permohonan.create'))
            ->assertRedirect(route('mahasiswa.pengajuan.index'))
            ->assertSessionHas('error');
    }

    // ─── T03: Mahasiswa dengan prodi tanpa Kaprodi tidak bisa buka form create ──

    public function test_T03_mahasiswa_prodi_without_kaprodi_blocked_from_create(): void
    {
        $fx = $this->createFullFixture('03');

        // Hapus kaprodi_user_id dari prodi
        $fx['prodi']->update(['kaprodi_user_id' => null]);

        $this->actingAs($fx['mahasiswaUser'])
            ->get(route('mahasiswa.surat-permohonan.create'))
            ->assertRedirect(route('mahasiswa.pengajuan.index'))
            ->assertSessionHas('error');
    }

    // ─── T04: Mahasiswa dengan profil lengkap bisa melihat form create ────────

    public function test_T04_mahasiswa_complete_profile_can_see_create_form(): void
    {
        $fx = $this->createFullFixture('04');

        $this->actingAs($fx['mahasiswaUser'])
            ->get(route('mahasiswa.surat-permohonan.create'))
            ->assertOk()
            ->assertSee('Ajukan Surat Pengantar Magang');
    }

    // ─── T05: Mahasiswa berhasil store surat (happy path, manual input) ───────

    public function test_T05_mahasiswa_can_store_surat_permohonan_manual_input(): void
    {
        $fx = $this->createFullFixture('05');

        $this->actingAs($fx['mahasiswaUser'])
            ->post(route('mahasiswa.surat-permohonan.store'), $this->validStorePayload())
            ->assertRedirect();

        $this->assertDatabaseHas('surat_persetujuans', [
            'mahasiswa_id'       => $fx['mahasiswaProfile']->id,
            'prodi_id'           => $fx['prodi']->id,
            'jenis_surat'        => 'surat_pengantar',
            'status'             => 'menunggu_kaprodi',
            'nama_instansi_tujuan'=> 'PT Teknologi Maju A',
            'tanggal_mulai' => '2026-02-01',
            'tanggal_selesai' => '2026-07-31',
        ]);
    }

    // ─── T06: Snapshot identitas diisi dari server, bukan dari form ───────────

    public function test_T06_identity_snapshot_filled_from_server_not_form(): void
    {
        $fx = $this->createFullFixture('06');

        $this->actingAs($fx['mahasiswaUser'])
            ->post(route('mahasiswa.surat-permohonan.store'), $this->validStorePayload());

        $surat = SuratPersetujuan::where('mahasiswa_id', $fx['mahasiswaProfile']->id)->first();

        $this->assertNotNull($surat);
        $this->assertEquals($fx['mahasiswaProfile']->nim, $surat->mahasiswa_nim_snapshot);
        $this->assertEquals($fx['mahasiswaProfile']->nama_lengkap, $surat->mahasiswa_nama_snapshot);
        $this->assertNotNull($surat->source_document_id);
    }

    // ─── T07: Notifikasi dikirim ke Kaprodi saat store ───────────────────────

    public function test_T07_notification_sent_to_kaprodi_on_store(): void
    {
        $fx = $this->createFullFixture('07');

        $this->actingAs($fx['mahasiswaUser'])
            ->post(route('mahasiswa.surat-permohonan.store'), $this->validStorePayload());

        $this->assertDatabaseHas('notifikasis', [
            'user_id' => $fx['kaprodiUser']->id,
            'judul'   => 'Permohonan Surat Baru',
        ]);
    }

    // ─── T08: ActivityLog dicatat saat store ─────────────────────────────────

    public function test_T08_activity_log_recorded_on_store(): void
    {
        $fx = $this->createFullFixture('08');

        $this->actingAs($fx['mahasiswaUser'])
            ->post(route('mahasiswa.surat-permohonan.store'), $this->validStorePayload());

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $fx['mahasiswaUser']->id,
        ]);
    }

    // ─── T09: BR-04 Duplikat pengajuan aktif ke instansi yang sama ditolak ───

    public function test_T09_duplicate_active_submission_to_same_instansi_rejected(): void
    {
        $fx = $this->createFullFixture('09');

        // Ajuan pertama
        $this->actingAs($fx['mahasiswaUser'])
            ->post(route('mahasiswa.surat-permohonan.store'), $this->validStorePayload('SAME'));

        $count = SuratPersetujuan::where('mahasiswa_id', $fx['mahasiswaProfile']->id)->count();
        $this->assertEquals(1, $count);

        // Ajuan kedua ke instansi sama (case-insensitive)
        $payload2 = $this->validStorePayload('SAME');
        $payload2['nama_instansi_tujuan'] = '  pt teknologi maju same  '; // variasi case/spasi

        $this->actingAs($fx['mahasiswaUser'])
            ->post(route('mahasiswa.surat-permohonan.store'), $payload2)
            ->assertRedirect(route('mahasiswa.pengajuan.index'))
            ->assertSessionHas('error');

        $this->assertEquals(1, SuratPersetujuan::where('mahasiswa_id', $fx['mahasiswaProfile']->id)->count());
    }

    // ─── T10: Store dengan mitra_id terdaftar — nama instansi dari DB ────────

    public function test_T10_store_with_registered_mitra_uses_db_name(): void
    {
        $fx = $this->createFullFixture('10');

        $payload = [
            'mitra_id'               => $fx['mitra']->id,
            'posisi_magang'          => 'Backend Developer',
            'nama_penerima_surat'    => 'Bpk. HR',
            'jabatan_penerima_surat' => 'Manager',
            'tanggal_mulai'          => now()->addDays(7)->format('Y-m-d'),
            'tanggal_selesai'        => now()->addMonths(3)->format('Y-m-d'),
        ];

        $this->actingAs($fx['mahasiswaUser'])
            ->post(route('mahasiswa.surat-permohonan.store'), $payload);

        $surat = SuratPersetujuan::where('mahasiswa_id', $fx['mahasiswaProfile']->id)->first();
        $this->assertNotNull($surat);
        $this->assertEquals($fx['mitra']->id, $surat->mitra_id);
        $this->assertEquals($fx['mitra']->nama_instansi, $surat->nama_instansi_tujuan);
    }

    // ─── T11: IDOR — Mahasiswa tidak bisa melihat surat mahasiswa lain ────────

    public function test_T11_idor_mahasiswa_cannot_view_other_mahasiswa_surat(): void
    {
        $fx1 = $this->createFullFixture('11a');
        $fx2 = $this->createFullFixture('11b');

        $surat = SuratPersetujuan::create([
            'mahasiswa_id'       => $fx1['mahasiswaProfile']->id,
            'prodi_id'           => $fx1['prodi']->id,
            'jenis_surat'        => 'surat_pengantar',
            'status'             => 'menunggu_kaprodi',
            'source_document_id' => SuratPersetujuan::generateSourceDocumentId(),
            'nama_instansi_tujuan'=> 'PT Lain',
            'posisi_magang'      => 'QA',
            'nama_penerima_surat'=> 'HRD',
            'jabatan_penerima_surat'=> 'Manager',
        ]);

        // Mahasiswa 2 coba akses surat mahasiswa 1
        $this->actingAs($fx2['mahasiswaUser'])
            ->get(route('mahasiswa.surat-permohonan.show', $surat->id))
            ->assertStatus(404);
    }

    // ─── T12: Unauthenticated tidak bisa akses surat permohonan ──────────────

    public function test_T12_unauthenticated_cannot_access_surat_permohonan(): void
    {
        $this->get(route('mahasiswa.surat-permohonan.index'))
            ->assertRedirect(route('login'));

        $this->get(route('mahasiswa.surat-permohonan.create'))
            ->assertRedirect(route('login'));
    }

    // ─── T13: Kaprodi dapat melihat antrean permohonan prodinya ─────────────

    public function test_T13_kaprodi_can_see_own_prodi_antrean(): void
    {
        $fx = $this->createFullFixture('13');

        SuratPersetujuan::create([
            'mahasiswa_id'       => $fx['mahasiswaProfile']->id,
            'prodi_id'           => $fx['prodi']->id,
            'jenis_surat'        => 'surat_pengantar',
            'status'             => 'menunggu_kaprodi',
            'source_document_id' => SuratPersetujuan::generateSourceDocumentId(),
            'nama_instansi_tujuan'=> 'PT Test Prodi',
            'posisi_magang'      => 'Developer',
            'nama_penerima_surat'=> 'HRD',
            'jabatan_penerima_surat'=> 'Manager',
        ]);

        $this->actingAs($fx['kaprodiUser'])
            ->get(route('kaprodi.persetujuan.index'))
            ->assertOk()
            ->assertSee('PT Test Prodi');
    }

    // ─── T14: IDOR Kaprodi — Kaprodi A tidak bisa melihat surat Kaprodi B ────

    public function test_T14_idor_kaprodi_cannot_view_other_prodi_surat(): void
    {
        $fx1 = $this->createFullFixture('14a');
        $fx2 = $this->createFullFixture('14b');

        $suratFx1 = SuratPersetujuan::create([
            'mahasiswa_id'       => $fx1['mahasiswaProfile']->id,
            'prodi_id'           => $fx1['prodi']->id,
            'jenis_surat'        => 'surat_pengantar',
            'status'             => 'menunggu_kaprodi',
            'source_document_id' => SuratPersetujuan::generateSourceDocumentId(),
            'nama_instansi_tujuan'=> 'PT Prodi A',
            'posisi_magang'      => 'Developer',
            'nama_penerima_surat'=> 'HRD',
            'jabatan_penerima_surat'=> 'Manager',
        ]);

        // Kaprodi B coba akses surat prodi A
        $this->actingAs($fx2['kaprodiUser'])
            ->get(route('kaprodi.persetujuan.show', $suratFx1->id))
            ->assertStatus(403);
    }

    // ─── T15: Kaprodi berhasil approve surat berstatus menunggu_kaprodi ──────

    public function test_T15_kaprodi_can_approve_menunggu_kaprodi_surat(): void
    {
        $fx = $this->createFullFixture('15');
        config(['surat.issuance_gate_approved' => true]);
        \Illuminate\Support\Facades\Bus::fake([\App\Jobs\TerbitkanSuratMagang::class]);
        $this->mock(\App\Services\InforArsipService::class)
            ->shouldReceive('isConfigured')->once()->andReturn(true);

        $surat = SuratPersetujuan::create([
            'mahasiswa_id'       => $fx['mahasiswaProfile']->id,
            'prodi_id'           => $fx['prodi']->id,
            'jenis_surat'        => 'surat_pengantar',
            'status'             => 'menunggu_kaprodi',
            'source_document_id' => SuratPersetujuan::generateSourceDocumentId(),
            'mahasiswa_nim_snapshot'  => $fx['mahasiswaProfile']->nim,
            'mahasiswa_nama_snapshot' => $fx['mahasiswaProfile']->nama_lengkap,
            'prodi_nama_snapshot'     => $fx['prodi']->nama_prodi,
            'nama_instansi_tujuan'    => 'PT Test Approve',
            'posisi_magang'           => 'Developer',
            'nama_penerima_surat'     => 'HRD',
            'jabatan_penerima_surat'  => 'Manager',
        ]);

        $this->actingAs($fx['kaprodiUser'])
            ->post(route('kaprodi.persetujuan.approve', $surat->id), [
                'catatan_kaprodi' => 'Disetujui.',
            ])
            ->assertRedirect(route('kaprodi.persetujuan.index'));

        \Illuminate\Support\Facades\Bus::assertDispatched(
            \App\Jobs\TerbitkanSuratMagang::class,
            fn ($job) => $job->suratId === $surat->id && $job->afterCommit === true
        );

        $surat->refresh();
        $this->assertEquals('disetujui_kaprodi', $surat->status);
        $this->assertEquals($fx['kaprodiUser']->id, $surat->kaprodi_user_id);
        $this->assertNotNull($surat->approval_ref);
        $this->assertNull($surat->nomor_surat, 'Stage 3: Tidak ada nomor surat resmi yang diterbitkan saat approval');
        $this->assertNull($surat->preliminary_pdf_path, 'Stage 3: Tidak ada PDF yang digenerate saat approval');
        $this->assertNull($surat->infor_arsip_doc_id, 'Stage 3: Tidak ada request API ke Infor-Arsip saat approval');
    }

    // ─── T16: Notifikasi mahasiswa dikirim saat approve ──────────────────────

    public function test_T16_notification_sent_to_mahasiswa_on_approve(): void
    {
        $fx = $this->createFullFixture('16');

        $surat = SuratPersetujuan::create([
            'mahasiswa_id'       => $fx['mahasiswaProfile']->id,
            'prodi_id'           => $fx['prodi']->id,
            'jenis_surat'        => 'surat_pengantar',
            'status'             => 'menunggu_kaprodi',
            'source_document_id' => SuratPersetujuan::generateSourceDocumentId(),
            'mahasiswa_nim_snapshot'  => $fx['mahasiswaProfile']->nim,
            'mahasiswa_nama_snapshot' => $fx['mahasiswaProfile']->nama_lengkap,
            'prodi_nama_snapshot'     => $fx['prodi']->nama_prodi,
            'nama_instansi_tujuan'    => 'PT Notif Test',
            'posisi_magang'           => 'Developer',
            'nama_penerima_surat'     => 'HRD',
            'jabatan_penerima_surat'  => 'Manager',
        ]);

        $this->actingAs($fx['kaprodiUser'])
            ->post(route('kaprodi.persetujuan.approve', $surat->id), []);

        $this->assertDatabaseHas('notifikasis', [
            'user_id' => $fx['mahasiswaUser']->id,
            'judul'   => 'Surat Pengantar Magang Disetujui',
        ]);

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $fx['kaprodiUser']->id,
        ]);
    }

    // ─── T17: State machine — Kaprodi tidak bisa approve surat yg sudah disetujui ─

    public function test_T17_kaprodi_cannot_approve_already_approved_surat(): void
    {
        $fx = $this->createFullFixture('17');

        $surat = SuratPersetujuan::create([
            'mahasiswa_id'       => $fx['mahasiswaProfile']->id,
            'prodi_id'           => $fx['prodi']->id,
            'jenis_surat'        => 'surat_pengantar',
            'status'             => 'disetujui_kaprodi', // sudah disetujui
            'approval_ref'       => SuratPersetujuan::generateApprovalRef(),
            'idempotency_key'    => SuratPersetujuan::generateIdempotencyKey(),
            'source_document_id' => SuratPersetujuan::generateSourceDocumentId(),
            'nomor_surat'        => 'B/001/FAKE/2026',
            'nama_instansi_tujuan'=> 'PT Sudah Setuju',
            'posisi_magang'      => 'Developer',
            'nama_penerima_surat'=> 'HRD',
            'jabatan_penerima_surat'=> 'Manager',
        ]);

        $this->actingAs($fx['kaprodiUser'])
            ->post(route('kaprodi.persetujuan.approve', $surat->id), [])
            ->assertSessionHas('error');

        $surat->refresh();
        $this->assertEquals('disetujui_kaprodi', $surat->status);
    }

    // ─── T18: Kaprodi berhasil reject surat berstatus menunggu_kaprodi ───────

    public function test_T18_kaprodi_can_reject_menunggu_kaprodi_surat(): void
    {
        $fx = $this->createFullFixture('18');

        $surat = SuratPersetujuan::create([
            'mahasiswa_id'       => $fx['mahasiswaProfile']->id,
            'prodi_id'           => $fx['prodi']->id,
            'jenis_surat'        => 'surat_pengantar',
            'status'             => 'menunggu_kaprodi',
            'source_document_id' => SuratPersetujuan::generateSourceDocumentId(),
            'nama_instansi_tujuan'=> 'PT Tolak Test',
            'posisi_magang'      => 'QA Engineer',
            'nama_penerima_surat'=> 'HRD',
            'jabatan_penerima_surat'=> 'Manager',
        ]);

        $this->actingAs($fx['kaprodiUser'])
            ->post(route('kaprodi.persetujuan.reject', $surat->id), [
                'catatan_kaprodi' => 'Instansi belum memiliki MOU resmi dengan fakultas.',
            ])
            ->assertRedirect(route('kaprodi.persetujuan.index'));

        $surat->refresh();
        $this->assertEquals('ditolak_kaprodi', $surat->status);
        $this->assertStringContainsString('MOU', $surat->catatan_kaprodi);
    }

    // ─── T19: Reject wajib alasan — tanpa catatan ditolak ────────────────────

    public function test_T19_reject_requires_catatan_penolakan(): void
    {
        $fx = $this->createFullFixture('19');

        $surat = SuratPersetujuan::create([
            'mahasiswa_id'       => $fx['mahasiswaProfile']->id,
            'prodi_id'           => $fx['prodi']->id,
            'jenis_surat'        => 'surat_pengantar',
            'status'             => 'menunggu_kaprodi',
            'source_document_id' => SuratPersetujuan::generateSourceDocumentId(),
            'nama_instansi_tujuan'=> 'PT Tolak Alasan',
            'posisi_magang'      => 'QA',
            'nama_penerima_surat'=> 'HRD',
            'jabatan_penerima_surat'=> 'Manager',
        ]);

        $this->actingAs($fx['kaprodiUser'])
            ->post(route('kaprodi.persetujuan.reject', $surat->id), [
                'catatan_kaprodi' => '', // kosong
            ])
            ->assertSessionHasErrors(['catatan_kaprodi']);

        $surat->refresh();
        $this->assertEquals('menunggu_kaprodi', $surat->status);
    }

    // ─── T20: Notifikasi mahasiswa dikirim saat reject ────────────────────────

    public function test_T20_notification_sent_to_mahasiswa_on_reject(): void
    {
        $fx = $this->createFullFixture('20');

        $surat = SuratPersetujuan::create([
            'mahasiswa_id'       => $fx['mahasiswaProfile']->id,
            'prodi_id'           => $fx['prodi']->id,
            'jenis_surat'        => 'surat_pengantar',
            'status'             => 'menunggu_kaprodi',
            'source_document_id' => SuratPersetujuan::generateSourceDocumentId(),
            'nama_instansi_tujuan'=> 'PT Notif Tolak',
            'posisi_magang'      => 'Developer',
            'nama_penerima_surat'=> 'HRD',
            'jabatan_penerima_surat'=> 'Manager',
        ]);

        $this->actingAs($fx['kaprodiUser'])
            ->post(route('kaprodi.persetujuan.reject', $surat->id), [
                'catatan_kaprodi' => 'Lokasi magang terlalu jauh dari kampus.',
            ]);

        $this->assertDatabaseHas('notifikasis', [
            'user_id' => $fx['mahasiswaUser']->id,
            'judul'   => 'Surat Pengantar Magang Ditolak',
        ]);

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $fx['kaprodiUser']->id,
        ]);
    }

    // ─── T21: State machine — Kaprodi tidak bisa reject surat yang sudah ditolak ─

    public function test_T21_kaprodi_cannot_reject_already_rejected_surat(): void
    {
        $fx = $this->createFullFixture('21');

        $surat = SuratPersetujuan::create([
            'mahasiswa_id'       => $fx['mahasiswaProfile']->id,
            'prodi_id'           => $fx['prodi']->id,
            'jenis_surat'        => 'surat_pengantar',
            'status'             => 'ditolak_kaprodi', // sudah ditolak
            'source_document_id' => SuratPersetujuan::generateSourceDocumentId(),
            'catatan_kaprodi'    => 'Alasan lama.',
            'nama_instansi_tujuan'=> 'PT Sudah Tolak',
            'posisi_magang'      => 'Developer',
            'nama_penerima_surat'=> 'HRD',
            'jabatan_penerima_surat'=> 'Manager',
        ]);

        $this->actingAs($fx['kaprodiUser'])
            ->post(route('kaprodi.persetujuan.reject', $surat->id), [
                'catatan_kaprodi' => 'Alasan baru yang akan menimpa.',
            ])
            ->assertSessionHas('error');

        $surat->refresh();
        $this->assertEquals('ditolak_kaprodi', $surat->status);
        $this->assertEquals('Alasan lama.', $surat->catatan_kaprodi);
    }

    // ─── T22: Mahasiswa bisa melihat riwayat ditolak beserta alasan ──────────

    public function test_T22_mahasiswa_can_see_rejected_surat_with_reason(): void
    {
        $fx = $this->createFullFixture('22');

        $surat = SuratPersetujuan::create([
            'mahasiswa_id'       => $fx['mahasiswaProfile']->id,
            'prodi_id'           => $fx['prodi']->id,
            'jenis_surat'        => 'surat_pengantar',
            'status'             => 'ditolak_kaprodi',
            'catatan_kaprodi'    => 'MOU belum tanda tangan.',
            'source_document_id' => SuratPersetujuan::generateSourceDocumentId(),
            'nama_instansi_tujuan'=> 'PT Tolak Lama',
            'posisi_magang'      => 'Developer',
            'nama_penerima_surat'=> 'HRD',
            'jabatan_penerima_surat'=> 'Manager',
        ]);

        $this->actingAs($fx['mahasiswaUser'])
            ->get(route('mahasiswa.surat-permohonan.show', $surat->id))
            ->assertOk()
            ->assertSee('MOU belum tanda tangan.')
            ->assertSee('Ajukan Permohonan Baru');
    }

    // ─── T23: Cross-role — Admin tidak bisa approve surat ────────────────────

    public function test_T23_admin_cannot_approve_surat_via_kaprodi_route(): void
    {
        $fx = $this->createFullFixture('23');

        $adminUser = User::create([
            'name'     => 'Admin 23',
            'email'    => 'admin23@test.ac.id',
            'password' => Hash::make('password'),
            'role'     => 'admin',
            'status'   => 'aktif',
        ]);

        $surat = SuratPersetujuan::create([
            'mahasiswa_id'       => $fx['mahasiswaProfile']->id,
            'prodi_id'           => $fx['prodi']->id,
            'jenis_surat'        => 'surat_pengantar',
            'status'             => 'menunggu_kaprodi',
            'source_document_id' => SuratPersetujuan::generateSourceDocumentId(),
            'nama_instansi_tujuan'=> 'PT Admin Test',
            'posisi_magang'      => 'Developer',
            'nama_penerima_surat'=> 'HRD',
            'jabatan_penerima_surat'=> 'Manager',
        ]);

        $this->actingAs($adminUser)
            ->post(route('kaprodi.persetujuan.approve', $surat->id), [])
            ->assertStatus(403);

        $surat->refresh();
        $this->assertEquals('menunggu_kaprodi', $surat->status);
    }

    // ─── T24: Cross-prodi — Kaprodi B tidak bisa approve surat prodi A ───────

    public function test_T24_cross_prodi_kaprodi_cannot_approve_other_prodi(): void
    {
        $fx1 = $this->createFullFixture('24a');
        $fx2 = $this->createFullFixture('24b');

        $suratFx1 = SuratPersetujuan::create([
            'mahasiswa_id'       => $fx1['mahasiswaProfile']->id,
            'prodi_id'           => $fx1['prodi']->id,
            'jenis_surat'        => 'surat_pengantar',
            'status'             => 'menunggu_kaprodi',
            'source_document_id' => SuratPersetujuan::generateSourceDocumentId(),
            'mahasiswa_nim_snapshot'  => $fx1['mahasiswaProfile']->nim,
            'mahasiswa_nama_snapshot' => $fx1['mahasiswaProfile']->nama_lengkap,
            'prodi_nama_snapshot'     => $fx1['prodi']->nama_prodi,
            'nama_instansi_tujuan'    => 'PT Cross Prodi',
            'posisi_magang'           => 'Developer',
            'nama_penerima_surat'     => 'HRD',
            'jabatan_penerima_surat'  => 'Manager',
        ]);

        // Kaprodi B coba approve surat prodi A
        $this->actingAs($fx2['kaprodiUser'])
            ->post(route('kaprodi.persetujuan.approve', $suratFx1->id), [])
            ->assertStatus(403);

        $suratFx1->refresh();
        $this->assertEquals('menunggu_kaprodi', $suratFx1->status);
    }

    // ─── T25: Cross-prodi — Kaprodi B tidak bisa reject surat prodi A ────────

    public function test_T25_cross_prodi_kaprodi_cannot_reject_other_prodi(): void
    {
        $fx1 = $this->createFullFixture('25a');
        $fx2 = $this->createFullFixture('25b');

        $suratFx1 = SuratPersetujuan::create([
            'mahasiswa_id'       => $fx1['mahasiswaProfile']->id,
            'prodi_id'           => $fx1['prodi']->id,
            'jenis_surat'        => 'surat_pengantar',
            'status'             => 'menunggu_kaprodi',
            'source_document_id' => SuratPersetujuan::generateSourceDocumentId(),
            'nama_instansi_tujuan'=> 'PT Cross Prodi Reject',
            'posisi_magang'      => 'Developer',
            'nama_penerima_surat'=> 'HRD',
            'jabatan_penerima_surat'=> 'Manager',
        ]);

        $this->actingAs($fx2['kaprodiUser'])
            ->post(route('kaprodi.persetujuan.reject', $suratFx1->id), [
                'catatan_kaprodi' => 'Cross prodi rejection attempt.',
            ])
            ->assertStatus(403);

        $suratFx1->refresh();
        $this->assertEquals('menunggu_kaprodi', $suratFx1->status);
    }

    // ─── T26: mahasiswa mengajukan surat baru setelah ditolak (tidak re-submit yang lama) ─

    public function test_T26_mahasiswa_can_submit_new_after_rejection(): void
    {
        $fx = $this->createFullFixture('26');

        // Surat lama sudah ditolak
        SuratPersetujuan::create([
            'mahasiswa_id'       => $fx['mahasiswaProfile']->id,
            'prodi_id'           => $fx['prodi']->id,
            'jenis_surat'        => 'surat_pengantar',
            'status'             => 'ditolak_kaprodi',
            'catatan_kaprodi'    => 'Ditolak dulu.',
            'source_document_id' => SuratPersetujuan::generateSourceDocumentId(),
            'nama_instansi_tujuan'=> 'PT Lama Ditolak',
            'posisi_magang'      => 'Developer',
            'nama_penerima_surat'=> 'HRD',
            'jabatan_penerima_surat'=> 'Manager',
        ]);

        // Ajukan baru ke instansi berbeda
        $this->actingAs($fx['mahasiswaUser'])
            ->post(route('mahasiswa.surat-permohonan.store'), $this->validStorePayload('BARU'));

        $this->assertEquals(2, SuratPersetujuan::where('mahasiswa_id', $fx['mahasiswaProfile']->id)->count());

        $latest = SuratPersetujuan::where('mahasiswa_id', $fx['mahasiswaProfile']->id)
            ->where('status', 'menunggu_kaprodi')->first();
        $this->assertNotNull($latest);
    }
}
