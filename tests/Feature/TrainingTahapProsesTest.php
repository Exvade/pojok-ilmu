<?php

use App\Jobs\SendS2sCompetency;
use App\Models\MManpower;
use App\Models\MSkill;
use App\Models\S2sCompetencySync;
use App\Models\S2sProduct;
use App\Models\Training;
use App\Models\TrainingEnrollment;
use App\Models\User;
use App\Services\S2sCompetencySyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

function tahapAdmin(): User
{
    return User::create(['user_id' => 'ADMIN-TAHAP', 'name' => 'Admin Tahap', 'role' => 1, 'is_superadmin' => true, 'can_manage_curriculum' => true]);
}

/** @return array<string, mixed> */
function tahapPayload(array $overrides = []): array
{
    return [
        'kode_training' => 'BOX', 'departemens' => ['PRODUKSI'], 'level' => 1, 'judul' => 'BOX BATTERY',
        'max_retries' => 3, 'passing_grade' => 80, ...$overrides,
    ];
}

function tahapTraining(string $code, ?string $stage = null, string $title = 'Training uji'): Training
{
    $skill = MSkill::firstOrCreate(['kode_skill' => 'TAHAP-' . $code], ['nama_skill' => $title, 'kategori' => 'Pengujian']);

    return Training::create(['kode_training' => $code, 'skill_id' => $skill->id, 'level' => 1, 'judul' => $title, 'departemen' => 'PRODUKSI', 'requires_ojt' => true, 'proses' => $stage]);
}

test('training dengan tahap dibuat satu per tahap dengan kode dan judul konsisten', function () {
    $this->actingAs(tahapAdmin())
        ->post('/admin/trainings', tahapPayload(['proses' => ['receiving', 'finish_goods']]))
        ->assertSessionHasNoErrors()->assertSessionHas('success');

    $trainings = Training::orderBy('kode_training')->get();

    expect($trainings->pluck('kode_training')->all())->toBe(['BOX-FG', 'BOX-RCV'])
        ->and($trainings->pluck('proses')->all())->toBe(['finish_goods', 'receiving'])
        ->and($trainings->pluck('judul')->all())->toBe(['BOX BATTERY - Finish Goods', 'BOX BATTERY - Receiving'])
        ->and(MSkill::count())->toBe(2);
});

test('training tanpa tahap seperti kaizen tetap dibuat tunggal tanpa kode tambahan', function () {
    $this->actingAs(tahapAdmin())
        ->post('/admin/trainings', tahapPayload(['kode_training' => 'KAIZEN', 'judul' => 'Kaizen']))
        ->assertSessionHasNoErrors();

    $training = Training::where('kode_training', 'KAIZEN')->firstOrFail();

    expect($training->proses)->toBeNull()
        ->and($training->judul)->toBe('Kaizen')
        ->and(Training::count())->toBe(1);
});

test('pembuatan training per tahap menolak peserta awal dan kode yang sudah dipakai', function () {
    $manpower = MManpower::create(['mp_id' => 'OP-TAHAP', 'nik' => 'OP-TAHAP', 'nama' => 'Operator Tahap', 'departemen' => 'PRODUKSI', 'bagian' => 'OPERATOR', 'status' => true, 'haris_synced_at' => now()]);
    tahapTraining('BOX-FG', 'finish_goods');

    $this->actingAs(tahapAdmin())
        ->post('/admin/trainings', tahapPayload(['proses' => ['receiving'], 'manpower_ids' => [$manpower->id]]))
        ->assertSessionHasErrors('manpower_ids');

    $this->post('/admin/trainings', tahapPayload(['proses' => ['receiving', 'finish_goods']]))
        ->assertSessionHasErrors('kode_training');

    $this->post('/admin/trainings', tahapPayload(['proses' => ['bukan-tahap']]))->assertSessionHasErrors('proses.0');

    expect(Training::where('kode_training', 'BOX-RCV')->exists())->toBeFalse();
});

test('tahap training dapat diubah dan dikosongkan lewat ubah training', function () {
    $training = tahapTraining('BOX-EDIT');
    $payload = tahapPayload(['kode_training' => 'BOX-EDIT']);

    $this->actingAs(tahapAdmin())->put('/admin/trainings/' . $training->id, [...$payload, 'proses' => 'production'])->assertSessionHasNoErrors();
    expect($training->fresh()->proses)->toBe('production');

    $this->put('/admin/trainings/' . $training->id, [...$payload, 'proses' => 'tidak-ada'])->assertSessionHasErrors('proses');

    $this->put('/admin/trainings/' . $training->id, [...$payload, 'proses' => ''])->assertSessionHasNoErrors();
    expect($training->fresh()->proses)->toBeNull();
});

test('daftar training menampilkan lencana tahap dan dapat disaring', function () {
    tahapTraining('LIST-RCV', 'receiving', 'Part A');
    tahapTraining('LIST-FG', 'finish_goods', 'Part A');
    tahapTraining('LIST-KZN', null, 'Kaizen');

    $this->actingAs(tahapAdmin())->get('/admin/trainings')->assertOk()
        ->assertSee('Tahap Receiving')->assertSee('Tahap Finish Goods')->assertSee('LIST-KZN');

    $this->get('/admin/trainings?proses=receiving')->assertOk()->assertSee('LIST-RCV')->assertDontSee('LIST-FG')->assertDontSee('LIST-KZN');
    $this->get('/admin/trainings?proses=tanpa')->assertOk()->assertSee('LIST-KZN')->assertDontSee('LIST-RCV');
});

test('impor training menyimpan kolom proses opsional dan menjaga tahap bila kolom tidak ada', function () {
    $admin = tahapAdmin();
    $import = function (string $csv) use ($admin) {
        $file = UploadedFile::fake()->createWithContent('training.csv', $csv);
        $preview = $this->actingAs($admin)->post(route('admin.imports.store', 'trainings'), ['file' => $file])->assertOk()->assertViewHas('preview');

        return $preview->viewData('preview');
    };

    $invalid = $import("kode_training,departemen,level,judul,proses\nIMP-1,SEMUA,1,Impor satu,tahap-aneh\n");
    expect($invalid['rows'][0]['is_valid'] ?? null)->toBeFalse();

    $valid = $import("kode_training,departemen,level,judul,proses\nIMP-RCV,SEMUA,1,Impor receiving,Finish Goods\nIMP-KZN,SEMUA,1,Impor kaizen,\n");
    $this->post(route('admin.imports.confirm', 'trainings'), ['preview_token' => $valid['token']])->assertSessionHas('success');

    expect(Training::where('kode_training', 'IMP-RCV')->value('proses'))->toBe('finish_goods')
        ->and(Training::where('kode_training', 'IMP-KZN')->value('proses'))->toBeNull();

    $again = $import("kode_training,departemen,level,judul\nIMP-RCV,SEMUA,1,Impor receiving diperbarui\n");
    $this->post(route('admin.imports.confirm', 'trainings'), ['preview_token' => $again['token']])->assertSessionHas('success');

    expect(Training::where('kode_training', 'IMP-RCV')->first())->judul->toBe('Impor receiving diperbarui')->proses->toBe('finish_goods');
});

function tahapEnrollmentLulus(?string $stage): TrainingEnrollment
{
    $manpower = MManpower::create(['mp_id' => 'S2S-TAHAP', 'nik' => '1.TAHAP', 'nama' => 'Karyawan Tahap', 'departemen' => 'PRODUKSI', 'bagian' => 'OPERATOR', 'status' => true]);
    $training = tahapTraining('PART-X-RCV', $stage, 'Part X Receiving');
    $training->s2sProducts()->attach(S2sProduct::create(['kode_part' => 'PART-X', 'nama_part' => 'Part X', 'status' => 'aktif']));

    return TrainingEnrollment::create(['training_id' => $training->id, 'manpower_id' => $manpower->id, 'status' => 'passed', 'ojt_status' => 'approved', 'ojt_assessed_at' => now()]);
}

test('kompetensi training bertahap tidak dikirim ke s2s sebelum s2s siap', function () {
    config()->set('services.s2s.competency_sync_enabled', true);
    config()->set('services.s2s.base_url', 'http://10.10.16.3');
    config()->set('services.s2s.competency_token', 'token-uji');
    Queue::fake();
    Http::fake();
    $enrollment = tahapEnrollmentLulus('receiving');

    app(S2sCompetencySyncService::class)->queueApprovedEnrollment($enrollment->id);

    $sync = S2sCompetencySync::firstOrFail();
    expect($sync->status)->toBe('disabled')->and($sync->last_error)->toContain('Training bertahap');
    Queue::assertNothingPushed();

    expect(fn () => app(S2sCompetencySyncService::class)->retry($sync))->toThrow(RuntimeException::class);

    app(S2sCompetencySyncService::class)->send($sync->id);
    Http::assertNothingSent();
});

test('kompetensi training bertahap dikirim dengan field proses setelah diaktifkan', function () {
    config()->set('services.s2s.competency_sync_enabled', true);
    config()->set('services.s2s.stage_sync_enabled', true);
    config()->set('services.s2s.base_url', 'http://10.10.16.3');
    config()->set('services.s2s.competency_token', 'token-uji');
    Queue::fake();
    Http::fake(['http://10.10.16.3/*' => Http::response(['data' => ['action' => 'updated']])]);
    $enrollment = tahapEnrollmentLulus('receiving');

    app(S2sCompetencySyncService::class)->queueApprovedEnrollment($enrollment->id);
    $sync = S2sCompetencySync::firstOrFail();
    expect($sync->status)->toBe('queued');
    Queue::assertPushed(SendS2sCompetency::class);

    app(S2sCompetencySyncService::class)->send($sync->id);
    Http::assertSent(fn ($request): bool => $request['proses'] === 'receiving' && $request['level'] === 1);
});

test('kompetensi training tanpa tahap tetap dikirim seperti biasa tanpa field proses', function () {
    config()->set('services.s2s.competency_sync_enabled', true);
    config()->set('services.s2s.base_url', 'http://10.10.16.3');
    config()->set('services.s2s.competency_token', 'token-uji');
    Queue::fake();
    Http::fake(['http://10.10.16.3/*' => Http::response(['data' => ['action' => 'created']])]);
    $enrollment = tahapEnrollmentLulus(null);

    app(S2sCompetencySyncService::class)->queueApprovedEnrollment($enrollment->id);
    $sync = S2sCompetencySync::firstOrFail();
    expect($sync->status)->toBe('queued');

    app(S2sCompetencySyncService::class)->send($sync->id);
    Http::assertSent(fn ($request): bool => ! isset($request['proses']));
});
