<?php

use App\Models\MManpower;
use App\Models\MSkill;
use App\Models\Training;
use App\Models\TrainingEnrollment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('training tanpa produk ditandai tidak terkirim ke S2S, training umum tidak', function () {
    $skill = MSkill::create(['kode_skill' => 'S2S-SKILL', 'nama_skill' => 'Produk', 'kategori' => 'Produksi']);
    $tanpaProduk = Training::create(['kode_training' => 'S2S-1', 'skill_id' => $skill->id, 'level' => 1, 'judul' => 'Tanpa Produk']);
    $umum = Training::create(['kode_training' => 'S2S-2', 'skill_id' => $skill->id, 'level' => 1, 'judul' => 'Umum', 'is_general' => true]);
    $operator = MManpower::create(['mp_id' => 'S2S-OP', 'nik' => 'S2S-OP', 'nama' => 'Operator', 'departemen' => 'PRODUKSI', 'bagian' => 'OPERATOR', 'status' => true]);
    foreach ([$tanpaProduk, $umum] as $training) {
        TrainingEnrollment::create(['training_id' => $training->id, 'manpower_id' => $operator->id, 'status' => 'passed', 'ojt_status' => 'approved']);
    }
    $admin = User::create(['user_id' => 'ADMIN-S2S', 'name' => 'Admin', 'role' => 1, 'is_superadmin' => true]);

    expect($tanpaProduk->s2sBlockReason())->toBe('belum dihubungkan ke produk S2S')
        ->and($umum->s2sBlockReason())->toBeNull();

    $this->actingAs($admin)->get(route('admin.trainings.index'))->assertOk()->assertSee('Tidak terkirim ke S2S');
    $this->get(route('admin.s2s-competency-syncs.index'))->assertOk()
        ->assertSee('data-unsent-competencies', false)
        ->assertSee('S2S-1')
        ->assertDontSee('S2S-2');
});
