<?php

use App\Models\MManpower;
use App\Models\MSkill;
use App\Models\Training;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('pengelola diperingatkan bila peserta belum punya training level di bawahnya', function () {
    $skill = MSkill::create(['kode_skill' => 'LVL-SKILL', 'nama_skill' => 'Produk', 'kategori' => 'Produksi']);
    $satu = Training::create(['kode_training' => 'LVL-1', 'skill_id' => $skill->id, 'level' => 1, 'judul' => 'Dasar', 'departemen' => 'PRODUKSI PLASTIK A']);
    $dua = Training::create(['kode_training' => 'LVL-2', 'skill_id' => $skill->id, 'level' => 2, 'judul' => 'Lanjutan', 'departemen' => 'PRODUKSI PLASTIK A']);
    $operator = MManpower::create(['mp_id' => 'LVL-OP', 'nik' => 'LVL-OP', 'nama' => 'Operator Level', 'departemen' => 'PRODUKSI PLASTIK A', 'bagian' => 'OPERATOR', 'status' => true, 'haris_synced_at' => now()]);
    $admin = User::create(['user_id' => 'ADMIN-LVL', 'name' => 'Admin', 'role' => 1, 'is_superadmin' => true]);
    $simpan = fn (Training $training) => $this->actingAs($admin)->post(route('admin.trainings.participants.store', $training), ['manpower_ids' => [$operator->id]]);

    $simpan($dua)->assertSessionHas('success', fn (string $pesan): bool => str_contains($pesan, 'masih terkunci'));
    $this->get(route('admin.trainings.participants.edit', $dua))->assertOk()->assertSee('data-locked-participants', false);

    $simpan($satu);
    $this->get(route('admin.trainings.participants.edit', $dua))->assertOk()->assertDontSee('data-locked-participants', false);
});
