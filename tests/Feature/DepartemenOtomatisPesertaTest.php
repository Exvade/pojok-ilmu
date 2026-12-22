<?php

use App\Models\MManpower;
use App\Models\MSkill;
use App\Models\Training;
use App\Models\User;
use App\Services\TrainingAssignmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function pesertaDepartemen(string $nik, string $departemen): MManpower
{
    return MManpower::create(['mp_id' => $nik, 'nik' => $nik, 'nama' => $nik, 'departemen' => $departemen, 'bagian' => 'OPERATOR', 'status' => true, 'haris_synced_at' => now()]);
}

function trainingPlastik(): Training
{
    $skill = MSkill::create(['kode_skill' => 'DEPT-SKILL', 'nama_skill' => 'Produk', 'kategori' => 'Produksi']);

    return Training::create(['kode_training' => 'DEPT-1', 'skill_id' => $skill->id, 'level' => 1, 'judul' => 'Training Departemen', 'departemen' => 'PRODUKSI PLASTIK A', 'departemens' => ['PRODUKSI PLASTIK A']]);
}

beforeEach(function () {
    $this->admin = User::create(['user_id' => 'ADMIN-DEPT', 'name' => 'Admin', 'role' => 1, 'is_superadmin' => true]);
    $this->service = app(TrainingAssignmentService::class);
});

test('departemen otomatis ikut terhapus saat pesertanya dibatalkan', function () {
    $training = trainingPlastik();
    $sendiri = pesertaDepartemen('P-1', 'PRODUKSI PLASTIK A');
    $lain = pesertaDepartemen('P-2', 'QUALITY CONTROL');

    $this->service->sync($training, [$sendiri->id, $lain->id], null, $this->admin);
    expect($training->fresh()->departmentList())->toHaveCount(2);

    $this->service->sync($training->fresh(), [$sendiri->id], null, $this->admin);
    expect($training->fresh()->departmentList())->toBe(['PRODUKSI PLASTIK A']);
});

test('departemen pilihan pengelola tetap ada walaupun semua pesertanya dibatalkan', function () {
    $training = trainingPlastik();
    $sendiri = pesertaDepartemen('P-1', 'PRODUKSI PLASTIK A');

    $this->service->sync($training, [$sendiri->id], null, $this->admin);
    $this->service->sync($training->fresh(), [], null, $this->admin);

    expect($training->fresh()->departmentList())->toBe(['PRODUKSI PLASTIK A']);
});

test('departemen otomatis bertahan selama masih ada peserta lain dari departemen itu', function () {
    $training = trainingPlastik();
    $satu = pesertaDepartemen('P-1', 'QUALITY CONTROL');
    $dua = pesertaDepartemen('P-2', 'QUALITY CONTROL');

    $this->service->sync($training, [$satu->id, $dua->id], null, $this->admin);
    $this->service->sync($training->fresh(), [$dua->id], null, $this->admin);

    expect($training->fresh()->departmentList())->toHaveCount(2);
});
