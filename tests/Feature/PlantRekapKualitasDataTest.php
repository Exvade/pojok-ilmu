<?php

use App\Exports\HarisDataQualityExport;
use App\Models\Training;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Maatwebsite\Excel\Facades\Excel;

uses(RefreshDatabase::class);

function rekapSuperadmin(): User
{
    return User::create(['user_id' => 'SUPER-REKAP', 'name' => 'Super', 'role' => 1, 'is_superadmin' => true]);
}

function rekapFakeHaris(): void
{
    Cache::forget('haris-data-quality-report-v2');
    config()->set('services.haris.url', 'https://haris.test/api/employees');
    config()->set('services.haris.token', 'test-token');

    $employee = fn (string $nik, string $status, ?string $plantId, ?string $plantName, string $code, string $department, ?string $job = 'Operator'): array => [
        'namaLengkap' => 'Karyawan ' . $nik, 'nik' => $nik, 'jabatan' => $job, 'statusKaryawan' => $status,
        'departemen' => ['kode' => $code, 'nama' => $department], 'plant' => ['id' => $plantId, 'nama' => $plantName],
    ];

    Http::fake([
        'https://haris.test/api/employees*' => Http::response(['data' => [
            $employee('REKAP-P3-A', 'Aktif', '3', 'Pasir Gombong', 'PSG.PRD', 'Produksi - Pasir Gombong'),
            $employee('REKAP-P3-B', 'Aktif', '3', 'Pasir Gombong', 'PSG.PRD', 'Produksi - Pasir Gombong'),
            $employee('REKAP-P1-A', 'Aktif', '1', 'Cikarang', 'CKR.GDG', 'Gudang - Cikarang'),
            $employee('REKAP-P1-B', 'Aktif', '1', 'Cikarang', 'CKR.GDG', 'Warehouse Utama'),
            $employee('REKAP-P1-C', 'Aktif', '1', 'Cikarang', 'CKR.PRD', 'Produksi - Cikarang', null),
            $employee('REKAP-P4-NONAKTIF', 'Nonaktif', '4', 'Bandung', 'BDG.PRD', 'Produksi - Bandung'),
        ]]),
    ]);
}

test('rekap kualitas data menampilkan kesiapan tiap plant', function () {
    config(['app.active_plants' => [3]]);
    rekapFakeHaris();

    $this->actingAs(rekapSuperadmin())
        ->get(route('admin.haris-data-quality.index'))
        ->assertOk()
        ->assertSee('Kesiapan per plant')
        ->assertSee('PASIR GOMBONG')
        ->assertSee('Siap')
        ->assertSee('Perlu dirapikan')
        ->assertSee('CKR.GDG')
        ->assertSee('aktif di Pojok Ilmu')
        ->assertDontSee('BDG.PRD');
});

test('rekap kualitas data dapat diunduh sebagai Excel oleh superadmin saja', function () {
    config(['app.active_plants' => [3]]);
    rekapFakeHaris();
    Excel::fake();
    Carbon::setTestNow('2026-12-21 10:00:00');

    $manager = User::create(['user_id' => 'MANAGER-REKAP', 'name' => 'Manager', 'role' => 2, 'can_manage_competency' => true]);
    $this->actingAs($manager)->get(route('admin.haris-data-quality.export'))->assertRedirect(route('login'));

    $this->actingAs(rekapSuperadmin())->get(route('admin.haris-data-quality.export'))->assertOk();

    Excel::assertDownloaded(
        'rekap-kualitas-data-haris-20261221-100000.xlsx',
        fn (HarisDataQualityExport $export): bool => count($export->sheets()) === 3
            && $export->sheets()[0]->array()[1][10] === 'Perlu dirapikan'
            && $export->sheets()[0]->array()[2][1] === 'PASIR GOMBONG'
            && $export->sheets()[0]->array()[2][10] === 'Siap',
    );
});

test('pembuatan dan impor training ditolak pada mode semua plant di aplikasi multi-plant', function () {
    config(['app.active_plants' => [1, 3]]);
    $payload = ['kode_training' => 'MODE-ALL', 'departemens' => ['PRODUKSI'], 'level' => 1, 'judul' => 'Training mode semua plant', 'max_retries' => 3, 'passing_grade' => 80];

    $this->actingAs(rekapSuperadmin())->withSession(['active_plant' => 'all'])
        ->from('/admin/trainings')->post('/admin/trainings', $payload)
        ->assertRedirect('/admin/trainings')->assertSessionHas('error');
    $this->post('/admin/imports/trainings')->assertSessionHas('error');
    $this->post('/admin/imports/assignments/confirm')->assertSessionHas('error');

    expect(Training::withoutGlobalScopes()->where('kode_training', 'MODE-ALL')->exists())->toBeFalse();

    $this->withSession(['active_plant' => 1])->post('/admin/trainings', $payload)->assertSessionMissing('error');
    expect(Training::withoutGlobalScopes()->where('kode_training', 'MODE-ALL')->value('plant'))->toBe(1);
});

test('mode satu plant tetap mengizinkan superadmin membuat training', function () {
    config(['app.active_plants' => [3]]);
    $payload = ['kode_training' => 'MODE-SATU', 'departemens' => ['PRODUKSI'], 'level' => 1, 'judul' => 'Training satu plant', 'max_retries' => 3, 'passing_grade' => 80];

    $this->actingAs(rekapSuperadmin())->withSession(['active_plant' => 'all'])
        ->post('/admin/trainings', $payload)->assertSessionMissing('error');

    expect(Training::withoutGlobalScopes()->where('kode_training', 'MODE-SATU')->value('plant'))->toBe(3);
});
