<?php

use App\Models\MManpower;
use App\Models\MSkill;
use App\Models\S2sCompetencySync;
use App\Models\S2sProduct;
use App\Models\Training;
use App\Models\TrainingEnrollment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function tahapTigaManager(string $userId, array $plants, array $permissions): User
{
    $user = User::create(['user_id' => $userId, 'name' => $userId, 'role' => 2, 'password' => Hash::make('rahasia-2026'), ...$permissions]);

    foreach ($plants as $plant) {
        $user->plants()->create(['plant' => $plant]);
    }

    return $user;
}

function tahapTigaSuperadmin(): User
{
    return User::create(['user_id' => 'SUPER-T3', 'name' => 'Super', 'role' => 1, 'is_superadmin' => true]);
}

function tahapTigaTraining(string $code, int $plant): Training
{
    $skill = MSkill::firstOrCreate(['kode_skill' => 'T3-SKILL'], ['nama_skill' => 'Skill tahap tiga', 'kategori' => 'Pengujian']);

    return Training::create([
        'kode_training' => $code, 'skill_id' => $skill->id, 'level' => 1, 'judul' => 'Training ' . $code . ' P' . $plant,
        'departemen' => 'PRODUKSI', 'requires_ojt' => true, 'plant' => $plant,
    ]);
}

function tahapTigaEnrollment(Training $training, string $nik, string $plant): TrainingEnrollment
{
    $manpower = MManpower::create([
        'mp_id' => $nik, 'nik' => $nik, 'nama' => 'Operator ' . $nik, 'departemen' => 'PRODUKSI', 'bagian' => 'OPERATOR',
        'status' => true, 'haris_synced_at' => now(), 'haris_plant_id' => $plant,
    ]);

    return TrainingEnrollment::create([
        'training_id' => $training->id, 'manpower_id' => $manpower->id, 'status' => 'in_progress',
        'ojt_status' => 'pending', 'post_test_completed_at' => now(),
    ]);
}

function tahapTigaPayload(string $code): array
{
    return [
        'kode_training' => $code, 'departemens' => ['PRODUKSI'], 'level' => 1, 'judul' => 'Training baru ' . $code,
        'max_retries' => 3, 'passing_grade' => 80,
    ];
}

test('kode training boleh sama di plant berbeda tetapi tidak dalam satu plant', function () {
    config(['app.active_plants' => [1, 3]]);
    $superadmin = tahapTigaSuperadmin();
    tahapTigaTraining('KODE-SAMA', 3);

    $this->actingAs($superadmin)->withSession(['active_plant' => 1])
        ->post('/admin/trainings', tahapTigaPayload('kode-sama'))->assertSessionDoesntHaveErrors();

    expect(Training::withoutGlobalScopes()->where('kode_training', 'KODE-SAMA')->pluck('plant')->sort()->values()->all())->toBe([1, 3]);
    expect(MSkill::pluck('kode_skill')->all())->toContain('P1-KODE-SAMA');

    $this->post('/admin/trainings', tahapTigaPayload('KODE-SAMA'))->assertSessionHasErrors('kode_training');
    expect(Training::withoutGlobalScopes()->where('kode_training', 'KODE-SAMA')->count())->toBe(2);
});

test('ubah kode training hanya bentrok dengan training di plant yang sama', function () {
    config(['app.active_plants' => [1, 3]]);
    $superadmin = tahapTigaSuperadmin();
    $training = tahapTigaTraining('KODE-LAMA', 1);
    tahapTigaTraining('KODE-BARU', 3);
    tahapTigaTraining('KODE-SATU', 1);

    $this->actingAs($superadmin)->withSession(['active_plant' => 1])
        ->put('/admin/trainings/' . $training->id, [...tahapTigaPayload('KODE-BARU')])->assertSessionDoesntHaveErrors();
    expect($training->fresh()->kode_training)->toBe('KODE-BARU');

    $this->put('/admin/trainings/' . $training->id, [...tahapTigaPayload('KODE-SATU')])->assertSessionHasErrors('kode_training');
});

test('halaman tindak lanjut hanya menampilkan enrollment plant aktif', function () {
    config(['app.active_plants' => [1, 3]]);
    $manager = tahapTigaManager('ADMIN-FU', [3], ['can_manage_competency' => true]);
    tahapTigaEnrollment(tahapTigaTraining('FU-PSG', 3), 'OP-FU-PSG', '3');
    tahapTigaEnrollment(tahapTigaTraining('FU-CKR', 1), 'OP-FU-CKR', '1');

    $this->actingAs($manager)->withSession(['active_plant' => 3])
        ->get('/admin/training-follow-ups')->assertOk()->assertSee('OP-FU-PSG')->assertDontSee('OP-FU-CKR');
});

test('audit training tidak menghitung manpower plant lain', function () {
    config(['app.active_plants' => [1, 3]]);
    $manager = tahapTigaManager('ADMIN-AUDIT', [3], ['can_manage_curriculum' => true]);
    tahapTigaEnrollment(tahapTigaTraining('AUD-PSG', 3), 'OP-AUD-PSG', '3');
    tahapTigaEnrollment(tahapTigaTraining('AUD-CKR', 1), 'OP-AUD-CKR', '1');
    MManpower::where('nik', 'OP-AUD-CKR')->update(['nama' => 'Operator Cikarang Audit']);

    $this->actingAs($manager)->withSession(['active_plant' => 3])
        ->get('/admin/training-audit')->assertOk()->assertSee('AUD-PSG')->assertDontSee('AUD-CKR')->assertDontSee('Operator Cikarang Audit');
});

test('antrean sinkronisasi S2S dan kirim ulang dibatasi pada plant aktif', function () {
    config(['app.active_plants' => [1, 3]]);
    $manager = tahapTigaManager('ADMIN-S2S', [3], ['can_manage_competency' => true]);
    $product = S2sProduct::create(['kode_part' => 'PART-T3', 'nama_part' => 'Part tahap tiga', 'status' => 'aktif']);
    $syncs = collect([['SYNC-PSG', 3, '3'], ['SYNC-CKR', 1, '1']])->mapWithKeys(function (array $row) use ($product): array {
        [$code, $plant, $plantId] = $row;
        $enrollment = tahapTigaEnrollment(tahapTigaTraining($code, $plant), 'OP-' . $code, $plantId);
        $sync = S2sCompetencySync::create([
            'enrollment_id' => $enrollment->id, 's2s_product_id' => $product->id, 'nik' => 'OP-' . $code, 'kode_part' => 'PART-T3',
            'kode_training' => $code, 'judul_training' => 'Training ' . $code, 'level' => 2, 'idempotency_key' => (string) Str::uuid(),
            'status' => 'failed',
        ]);

        return [$code => $sync];
    });

    $this->actingAs($manager)->withSession(['active_plant' => 3])
        ->get('/admin/s2s-competency-syncs')->assertOk()->assertSee('SYNC-PSG')->assertDontSee('SYNC-CKR');
    $this->post('/admin/s2s-competency-syncs/' . $syncs['SYNC-CKR']->id . '/retry')->assertNotFound();
});

test('superadmin mengatur akses plant pengelola', function () {
    config(['app.active_plants' => [1, 3, 4]]);
    $superadmin = tahapTigaSuperadmin();
    $manpower = MManpower::create([
        'mp_id' => 'LEADER-AKSES', 'nik' => 'LEADER-AKSES', 'nama' => 'Leader Akses', 'departemen' => 'PRODUKSI', 'bagian' => 'LEADER',
        'status' => true, 'haris_synced_at' => now(), 'haris_plant_id' => '3',
    ]);
    $payload = ['can_assess_ojt' => 1, 'password' => 'rahasia-2026'];

    $this->actingAs($superadmin)->get('/admin/roles/' . $manpower->id . '/edit')->assertOk()->assertSee('Akses plant')->assertSee('Plant 4');

    $this->put('/admin/roles/' . $manpower->id, $payload)->assertSessionHasErrors('plants');
    $this->put('/admin/roles/' . $manpower->id, [...$payload, 'plants' => [9]])->assertSessionHasErrors('plants.0');

    $this->put('/admin/roles/' . $manpower->id, [...$payload, 'plants' => [1, 4]])->assertSessionHasNoErrors();
    expect(User::where('user_id', 'LEADER-AKSES')->first()->plantIds())->toBe([1, 4]);

    $this->put('/admin/roles/' . $manpower->id, [...$payload, 'plants' => [3]])->assertSessionHasNoErrors();
    expect(User::where('user_id', 'LEADER-AKSES')->first()->plantIds())->toBe([3]);
});
