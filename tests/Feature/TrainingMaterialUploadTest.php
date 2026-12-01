<?php

use App\Models\MSkill;
use App\Models\Training;
use App\Models\TrainingMaterial;
use App\Models\User;
use App\Services\PresentationPreviewService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

test('pengelola dapat mengunggah presentasi PPTX sebagai materi training', function () {
    Storage::fake('public');
    $previewService = Mockery::mock(PresentationPreviewService::class);
    app()->instance(PresentationPreviewService::class, $previewService);
    $admin = User::create([
        'user_id' => 'PPTX-ADMIN',
        'name' => 'Pengelola Kurikulum',
        'role' => 1,
        'can_manage_curriculum' => true,
    ]);
    $skill = MSkill::create(['kode_skill' => 'PPTX-SKILL', 'nama_skill' => 'Presentasi kerja', 'kategori' => 'PRODUKSI']);
    $training = Training::create(['kode_training' => 'PPTX-TRN', 'skill_id' => $skill->id, 'level' => 1, 'judul' => 'Materi presentasi']);
    $file = UploadedFile::fake()->create('panduan-kerja.pptx', 512, 'application/vnd.openxmlformats-officedocument.presentationml.presentation');

    $previewService->shouldReceive('generate')
        ->once()
        ->andReturn('/storage/materials/previews/panduan-kerja.pdf');

    $this->actingAs($admin)
        ->post(route('admin.trainings.materials.store', $training), [
            'judul' => 'Panduan kerja',
            'tipe_media' => 'pptx',
            'file_upload' => $file,
        ])
        ->assertSessionHas('success');

    $material = TrainingMaterial::query()->where('training_id', $training->id)->sole();

    expect($material->tipe_media)->toBe('pptx')
        ->and($material->media_url)->toStartWith('/storage/materials/');
    Storage::disk('public')->assertExists(str_replace('/storage/', '', $material->media_url));
});
