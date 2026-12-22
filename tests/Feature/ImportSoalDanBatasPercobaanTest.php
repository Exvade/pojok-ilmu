<?php

use App\Models\MManpower;
use App\Models\MSkill;
use App\Models\Quiz;
use App\Models\QuizQuestion;
use App\Models\Training;
use App\Models\TrainingEnrollment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;

uses(RefreshDatabase::class);

beforeEach(function () {
    $skill = MSkill::create(['kode_skill' => 'SOAL-SKILL', 'nama_skill' => 'Produk', 'kategori' => 'Produksi']);
    $this->training = Training::create(['kode_training' => 'SOAL-1', 'skill_id' => $skill->id, 'level' => 1, 'judul' => 'Training Soal', 'departemen' => 'PRODUKSI PLASTIK A']);
    $this->admin = User::create(['user_id' => 'ADMIN-SOAL', 'name' => 'Admin', 'role' => 1, 'is_superadmin' => true]);
});

function imporSoal(array $rows): array
{
    $file = UploadedFile::fake()->createWithContent('soal.csv', implode("\n", [
        'kode_training,durasi_menit,nilai_lulus,batas_percobaan,masa_tunggu_jam,jumlah_soal,pertanyaan,opsi_a,opsi_b,opsi_c,opsi_d,kunci_jawaban',
        ...$rows,
    ]));
    $preview = test()->actingAs(test()->admin)->post(route('admin.imports.store', 'questions'), ['file' => $file])->assertOk()->viewData('preview');
    if ($preview['valid_count'] > 0) {
        test()->post(route('admin.imports.confirm', 'questions'), ['preview_token' => $preview['token']]);
    }

    return $preview;
}

test('impor ulang tidak menggandakan soal dan pengaturan yang diisi diterapkan', function () {
    imporSoal(['SOAL-1,15,80,3,24,5,Apa itu 5R?,A,B,C,D,a']);
    $preview = imporSoal([
        'SOAL-1,30,90,2,12,10,Apa itu 5R?,A,B,C,D,a',
        'SOAL-1,30,90,2,12,10,Apa itu Kaizen?,A,B,C,D,b',
    ]);

    $postTest = Quiz::where('training_id', $this->training->id)->where('tipe', 'post_test')->first();
    expect($preview['valid_count'])->toBe(1)
        ->and($postTest->questions()->count())->toBe(2)
        ->and($postTest->only(['durasi_menit', 'passing_grade', 'max_retries', 'cooldown_hours', 'question_count']))
        ->toBe(['durasi_menit' => 30, 'passing_grade' => 90, 'max_retries' => 2, 'cooldown_hours' => 12, 'question_count' => 10])
        ->and($this->training->fresh()->max_retries)->toBe(2);
});

test('pengaturan yang berbeda dalam satu file ditolak', function () {
    $preview = imporSoal([
        'SOAL-1,15,80,3,24,5,Soal satu,A,B,C,D,a',
        'SOAL-1,15,80,3,24,10,Soal dua,A,B,C,D,a',
    ]);

    expect($preview['valid_count'])->toBe(1);
});

test('batas percobaan mengunci ujian sampai dibuka pengelola', function () {
    $operator = MManpower::create(['mp_id' => 'OP-1', 'nik' => 'OP-1', 'nama' => 'Operator', 'departemen' => 'PRODUKSI PLASTIK A', 'bagian' => 'OPERATOR', 'status' => true, 'haris_synced_at' => now()]);
    $user = User::create(['user_id' => 'OP-1', 'name' => 'Operator', 'role' => 0]);
    $quiz = Quiz::create(['training_id' => $this->training->id, 'tipe' => 'post_test', 'judul' => 'Post-test', 'durasi_menit' => 15, 'passing_grade' => 80, 'max_retries' => 1, 'cooldown_hours' => 24]);
    QuizQuestion::create(['quiz_id' => $quiz->id, 'pertanyaan' => 'Soal', 'tipe_media' => 'none', 'opsi_a' => 'A', 'opsi_b' => 'B', 'opsi_c' => 'C', 'opsi_d' => 'D', 'kunci_jawaban' => 'a']);
    $enrollment = TrainingEnrollment::create(['training_id' => $this->training->id, 'manpower_id' => $operator->id, 'status' => 'in_progress']);
    $enrollment->forceFill(['material_completed_at' => now()])->save();

    $this->actingAs($user)->get(route('operator.quizzes.show', $quiz->id))->assertOk();
    $this->post(route('operator.quizzes.submit', $quiz->id), ['answers' => []])->assertOk()->assertSee('Status Eskalasi');
    expect($enrollment->fresh()->status)->toBe('failed_escalated');

    $this->actingAs($this->admin)->get(route('admin.training-follow-ups.index'))->assertOk()->assertSee('Buka ujian');
    $this->post(route('admin.training-follow-ups.reset-attempts', $enrollment->id))->assertSessionHas('success');
    expect($enrollment->fresh()->only(['status', 'current_retry_count', 'next_attempt_at']))
        ->toBe(['status' => 'in_progress', 'current_retry_count' => 0, 'next_attempt_at' => null]);
});
