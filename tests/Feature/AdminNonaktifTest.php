<?php

use App\Models\MManpower;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

function adminKaryawan(): array
{
    $manpower = MManpower::create(['mp_id' => 'ADM-1', 'nik' => 'ADM-1', 'nama' => 'Admin Karyawan', 'departemen' => 'IT', 'bagian' => 'STAFF', 'status' => true]);
    $user = User::create(['user_id' => 'ADM-1', 'name' => 'Admin Karyawan', 'role' => 1, 'is_superadmin' => true, 'password' => Hash::make('rahasia-uji')]);

    return [$manpower, $user];
}

test('admin yang karyawannya nonaktif tidak bisa login', function () {
    [$manpower] = adminKaryawan();
    $manpower->update(['status' => false]);

    $this->post('/login', ['user_id' => 'ADM-1', 'password' => 'rahasia-uji'])->assertSessionHas('error', 'Akun Anda tidak aktif. Silakan hubungi HR.');
    $this->assertGuest();
});

test('sesi admin terputus saat karyawannya dinonaktifkan atau dihapus', function (string $cara) {
    [$manpower, $user] = adminKaryawan();
    $this->actingAs($user)->get(route('admin.dashboard'))->assertOk();

    $cara === 'hapus' ? $manpower->delete() : $manpower->update(['status' => false]);

    $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();
})->with(['nonaktif', 'hapus']);
