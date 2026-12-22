<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('menu superadmin memakai nama yang menjelaskan isinya', function () {
    $superadmin = User::create(['user_id' => 'SUPERADMIN', 'name' => 'Superadmin', 'role' => 1, 'is_superadmin' => true]);

    $this->actingAs($superadmin)->get(route('admin.trainings.index'))
        ->assertOk()
        ->assertSee([
            'Training & materi',
            'Lihat sebagai operator',
            'Penilaian OJT',
            'Kirim kompetensi ke S2S',
            'Data karyawan (HaRis)',
        ]);
});
