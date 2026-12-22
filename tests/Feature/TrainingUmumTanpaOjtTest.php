<?php

use App\Models\MManpower;
use App\Models\MSkill;
use App\Models\Quiz;
use App\Models\QuizQuestion;
use App\Models\Training;
use App\Models\TrainingEnrollment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function trainingUmum(bool $isGeneral): Training
{
    $skill = MSkill::firstOrCreate(['kode_skill' => 'UMUM-SKILL'], ['nama_skill' => 'Umum', 'kategori' => 'Umum']);

    return Training::create(['kode_training' => 'UMUM-1', 'skill_id' => $skill->id, 'level' => 1, 'judul' => 'Budaya Kerja 5R', 'is_general' => $isGeneral]);
}

function pesertaUmum(): MManpower
{
    return MManpower::create(['mp_id' => 'UMUM-OP', 'nik' => 'UMUM-OP', 'nama' => 'Operator Umum', 'departemen' => 'PRODUKSI PLASTIK A', 'bagian' => 'OPERATOR', 'status' => true]);
}

test('lulus post-test training umum langsung selesai tanpa OJT', function () {
    $training = trainingUmum(true);
    $user = User::create(['user_id' => 'UMUM-OP', 'name' => 'Operator Umum', 'role' => 0]);
    $quiz = Quiz::create(['training_id' => $training->id, 'tipe' => 'post_test', 'judul' => 'Post-test', 'durasi_menit' => 15, 'passing_grade' => 80, 'max_retries' => 3, 'cooldown_hours' => 24]);
    $question = QuizQuestion::create(['quiz_id' => $quiz->id, 'pertanyaan' => 'Soal', 'tipe_media' => 'none', 'opsi_a' => 'A', 'opsi_b' => 'B', 'opsi_c' => 'C', 'opsi_d' => 'D', 'kunci_jawaban' => 'a']);
    $enrollment = TrainingEnrollment::create(['training_id' => $training->id, 'manpower_id' => pesertaUmum()->id, 'status' => 'in_progress']);
    $enrollment->forceFill(['material_completed_at' => now()])->save();

    $this->actingAs($user)->get(route('operator.quizzes.show', $quiz->id))->assertOk();
    $this->post(route('operator.quizzes.submit', $quiz->id), ['answers' => [$question->id => 'a']])
        ->assertOk()->assertSee('tidak memerlukan OJT');

    expect($enrollment->fresh()->only(['status', 'ojt_status']))->toBe(['status' => 'passed', 'ojt_status' => 'approved']);
});

test('peserta yang menunggu OJT dianggap selesai saat training dijadikan umum', function () {
    $training = trainingUmum(false);
    $enrollment = TrainingEnrollment::create(['training_id' => $training->id, 'manpower_id' => pesertaUmum()->id, 'status' => 'in_progress']);
    $enrollment->forceFill(['post_test_completed_at' => now(), 'ojt_status' => 'pending'])->save();

    $training->update(['is_general' => true]);

    expect($enrollment->fresh()->only(['status', 'ojt_status']))->toBe(['status' => 'passed', 'ojt_status' => 'approved']);
});
