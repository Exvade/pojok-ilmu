<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MManpower;
use App\Models\MSkill;
use App\Models\S2sProduct;
use App\Models\Training;
use App\Models\TrainingMaterial;
use App\Services\DepartmentGroupService;
use App\Services\PlantContext;
use App\Services\TrainingAssignmentService;
use App\Support\TrustedMediaUrl;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

class TrainingController extends Controller
{
    public function __construct(private readonly TrainingAssignmentService $assignmentService) {}

    public function index(Request $request)
    {
        $search = trim($request->string('search')->toString());
        $stageFilter = $request->string('proses')->toString();
        $trainings = Training::with(['materials', 'preTest', 'postTest' => fn ($query) => $query->withCount('questions'), 's2sProducts'])
            ->withCount('enrollments')
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('kode_training', 'like', "%{$search}%")
                        ->orWhere('judul', 'like', "%{$search}%")
                        ->orWhere('deskripsi', 'like', "%{$search}%")
                        ->orWhere('departemen', 'like', "%{$search}%");
                });
            })
            ->when($stageFilter === 'tanpa', fn ($query) => $query->whereNull('proses'))
            ->when(array_key_exists($stageFilter, Training::STAGES), fn ($query) => $query->where('proses', $stageFilter))
            ->orderBy('kode_training')
            ->get();
        $departments = MManpower::query()
            ->where('status', true)
            ->whereNotNull('haris_synced_at')
            ->forActivePlant()
            ->get()
            ->map(fn (MManpower $manpower): ?string => $manpower->trainingDepartment())
            ->filter()
            ->unique()
            ->sort()
            ->values();
        $productOptions = S2sProduct::query()
            ->orderBy('status')
            ->orderBy('kode_part')
            ->get()
            ->mapWithKeys(fn (S2sProduct $product): array => [
                $product->id => $product->kode_part . ($product->nama_part ? ' - ' . $product->nama_part : '') . ($product->status === 'aktif' ? '' : ' (nonaktif)'),
            ])
            ->all();

        $manpowerOptions = MManpower::query()
            ->where('status', true)
            ->whereNotNull('haris_synced_at')
            ->forActivePlant()
            ->orderBy('nama')
            ->get()
            ->mapWithKeys(fn (MManpower $manpower): array => [
                $manpower->id => trim($manpower->nama . ' · ' . $manpower->nik . ' · ' . ($manpower->trainingDepartment() ?: 'Tanpa departemen')),
            ])
            ->all();

        $totalTrainingCount = $trainings->count();
        $notReadyCount = $trainings->reject(fn (Training $training): bool => $training->isReady())->count();
        $showNotReadyOnly = request('kesiapan') === 'belum-siap';

        if ($showNotReadyOnly) {
            $trainings = $trainings->reject(fn (Training $training): bool => $training->isReady())->values();
        }

        $trainingGroups = $trainings
            ->groupBy(fn (Training $training): string => $training->groupKey())
            ->map(function (Collection $members, string|int $key): array {
                $stageOrder = array_keys(Training::STAGES);
                $members = $members->sortBy(fn (Training $training): int => (int) array_search($training->proses, $stageOrder, true))->values();
                $isStageGroup = $members->count() > 1 && $members->every(fn (Training $training): bool => $training->proses !== null);
                $first = $members->first();

                return [
                    'key' => (string) $key,
                    'is_stage_group' => $isStageGroup,
                    'title' => $isStageGroup ? Str::chopEnd((string) $first->judul, ' - ' . $first->stageLabel()) : $first->judul,
                    'members' => $members,
                ];
            })
            ->values();

        return view('admin.trainings.index', compact('trainings', 'trainingGroups', 'departments', 'productOptions', 'manpowerOptions', 'totalTrainingCount', 'notReadyCount', 'showNotReadyOnly', 'search', 'stageFilter'));
    }

    public function store(Request $request)
    {
        $request->merge(['kode_training' => strtoupper(trim($request->string('kode_training')->toString()))]);
        $stages = array_values(array_filter(array_unique((array) $request->input('proses')), 'is_string'));

        $data = $request->validate([
            'kode_training' => array_filter(['required', 'string', 'max:255', $stages === [] ? Rule::unique('trainings', 'kode_training')->where('plant', PlantContext::plantForWrite())->whereNull('deleted_at') : null]),
            'proses' => ['nullable', 'array'],
            'proses.*' => ['string', Rule::in(array_keys(Training::STAGES))],
            'departemens' => ['required', 'array', 'min:1'],
            'departemens.*' => ['string', 'max:255'],
            'level' => 'required|integer|min:1|max:3',
            'acceptance_level' => ['nullable', 'integer', 'min:' . Training::MIN_ACCEPTANCE_LEVEL, 'max:' . Training::MAX_ACCEPTANCE_LEVEL],
            'judul' => 'required|string',
            'deskripsi' => 'nullable|string',
            'max_retries' => 'required|integer|min:1',
            'passing_grade' => 'required|integer|min:50|max:100',
            's2s_product_ids' => ['nullable', 'array'],
            's2s_product_ids.*' => ['uuid', 'exists:s2s_products,id'],
            'is_general' => ['nullable', 'boolean'],
            'manpower_ids' => ['nullable', 'array'],
            'manpower_ids.*' => ['integer', 'exists:m_manpower,id'],
        ], $this->acceptanceLevelMessages());

        $isGeneral = $request->boolean('is_general');

        if ($stages !== []) {
            if (! empty($data['manpower_ids'])) {
                return back()->withErrors(['manpower_ids' => 'Peserta awal tidak dapat dipilih saat membuat training per tahap. Tugaskan peserta pada tiap training tahap melalui Kelola peserta.'])->withInput();
            }

            $codes = collect($stages)->mapWithKeys(fn (string $stage): array => [$stage => $data['kode_training'] . '-' . Training::STAGES[$stage]['suffix']]);
            $taken = Training::query()->where('plant', PlantContext::plantForWrite())->whereIn('kode_training', $codes->values())->pluck('kode_training');

            if ($taken->isNotEmpty()) {
                return back()->withErrors(['kode_training' => 'Kode training sudah dipakai: ' . $taken->implode(', ') . '.'])->withInput();
            }
        }

        DB::transaction(function () use ($data, $isGeneral, $stages, $request): void {
            if ($stages === []) {
                $this->createTraining($request, $data, $data['kode_training'], $data['judul'], null, $isGeneral);

                return;
            }

            foreach ($stages as $stage) {
                $this->createTraining($request, $data, $data['kode_training'] . '-' . Training::STAGES[$stage]['suffix'], $data['judul'] . ' - ' . Training::STAGES[$stage]['label'], $stage, $isGeneral);
            }
        });

        return back()->with('success', $stages === []
            ? 'Training dan penugasan awal berhasil disimpan.'
            : count($stages) . ' training per tahap berhasil dibuat. Tugaskan peserta pada tiap training melalui Kelola peserta.');
    }

    /** @param array<string, mixed> $data */
    private function createTraining(Request $request, array $data, string $code, string $title, ?string $stage, bool $isGeneral): void
    {
        $skill = MSkill::firstOrCreate(
            ['kode_skill' => Training::skillCodeFor($code, PlantContext::plantForWrite())],
            [
                'nama_skill' => $title,
                'kategori' => $this->departmentLabel($data['departemens']),
                'deskripsi' => $data['deskripsi'] ?? null,
            ]
        );

        $training = Training::create([
            'kode_training' => $code,
            'skill_id' => $skill->id,
            'proses' => $stage,
            ...$this->departmentAttributes($data['departemens']),
            'level' => $data['level'],
            'acceptance_level' => $data['acceptance_level'] ?? Training::MIN_ACCEPTANCE_LEVEL,
            'is_general' => $isGeneral,
            'judul' => $title,
            'deskripsi' => $data['deskripsi'] ?? null,
            'max_retries' => $data['max_retries'],
            'passing_grade' => $data['passing_grade'],
            'requires_ojt' => true,
        ]);
        $training->s2sProducts()->sync($isGeneral ? [] : ($data['s2s_product_ids'] ?? []));
        $this->assignmentService->sync($training, $data['manpower_ids'] ?? [], 'Penugasan awal saat training dibuat.', $request->user());
    }

    public function show(string $id)
    {
        $training = Training::with(['skill', 'materials', 'preTest.questions', 'postTest.questions'])->findOrFail($id);

        return view('admin.trainings.show', compact('training'));
    }

    public function update(Request $request, string $id): RedirectResponse
    {
        $training = Training::findOrFail($id);
        $request->merge(['kode_training' => strtoupper(trim($request->string('kode_training')->toString()))]);
        $data = $request->validate([
            'kode_training' => ['required', 'string', 'max:255', Rule::unique('trainings', 'kode_training')->ignore($training->id)->where('plant', $training->plant)->whereNull('deleted_at')],
            'proses' => ['nullable', 'string', Rule::in(array_keys(Training::STAGES))],
            'departemens' => ['required', 'array', 'min:1'],
            'departemens.*' => ['string', 'max:255'],
            'level' => 'required|integer|min:1|max:3',
            'acceptance_level' => ['nullable', 'integer', 'min:' . Training::MIN_ACCEPTANCE_LEVEL, 'max:' . Training::MAX_ACCEPTANCE_LEVEL],
            'judul' => 'required|string',
            'deskripsi' => 'nullable|string',
            'max_retries' => 'required|integer|min:1',
            'passing_grade' => 'required|integer|min:50|max:100',
            's2s_product_ids' => ['nullable', 'array'],
            's2s_product_ids.*' => ['uuid', 'exists:s2s_products,id'],
            'is_general' => ['nullable', 'boolean'],
        ], $this->acceptanceLevelMessages());

        $isGeneral = $request->boolean('is_general');

        try {
            DB::transaction(function () use ($training, $data, $isGeneral): void {
                $departments = $this->departmentsWithParticipants($training, $data['departemens']);
                $training->update([
                    'kode_training' => strtoupper($data['kode_training']),
                    'proses' => $data['proses'] ?? null,
                    ...$this->departmentAttributes($departments),
                    'departemen_otomatis' => array_values(array_unique([
                        ...array_intersect($training->departemen_otomatis ?? [], $data['departemens']),
                        ...array_diff($this->departmentAttributes($departments)['departemens'], $this->departmentAttributes($data['departemens'])['departemens']),
                    ])),
                    'level' => $data['level'],
                    'acceptance_level' => $data['acceptance_level'] ?? $training->acceptance_level,
                    'is_general' => $isGeneral,
                    'judul' => $data['judul'],
                    'deskripsi' => $data['deskripsi'] ?? null,
                    'max_retries' => $data['max_retries'],
                    'passing_grade' => $data['passing_grade'],
                ]);
                $training->quizzes()->update([
                    'max_retries' => $data['max_retries'],
                ]);
                $training->postTest()->update([
                    'passing_grade' => $data['passing_grade'],
                ]);
                $training->s2sProducts()->sync($isGeneral ? [] : ($data['s2s_product_ids'] ?? []));
            });
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('error', 'Data training belum dapat diubah. Silakan coba kembali.');
        }

        return back()->with('success', 'Data training berhasil diubah.');
    }

    public function storeMaterial(Request $request, string $trainingId)
    {
        $training = Training::findOrFail($trainingId);

        $request->validate([
            'judul' => 'required|string',
            'tipe_media' => 'required|in:text,image,video_gdrive,video_youtube,pdf',
            'konten_teks' => 'nullable|string',
            'media_url' => [
                'nullable',
                'string',
                'max:2048',
                function (string $attribute, mixed $value, \Closure $fail) use ($request): void {
                    $type = $request->input('tipe_media');
                    if (in_array($type, ['video_gdrive', 'video_youtube'], true) && ! TrustedMediaUrl::isTrustedEmbedUrl((string) $value, $type)) {
                        $fail('URL video harus berupa tautan HTTPS Google Drive atau YouTube yang valid.');
                    }
                },
            ],
            'file_upload' => 'nullable|file|mimes:jpg,jpeg,png,webp,pdf|max:5120',
        ]);

        $mediaUrl = $request->media_url;

        // Process File Upload if provided (Image / PDF)
        if ($request->hasFile('file_upload')) {
            $file = $request->file('file_upload');
            $path = $file->store('materials', 'public');
            $mediaUrl = Storage::url($path);
        }

        $nextUrutan = $training->materials()->count() + 1;

        TrainingMaterial::create([
            'training_id' => $training->id,
            'urutan' => $nextUrutan,
            'judul' => $request->judul,
            'tipe_media' => $request->tipe_media,
            'konten_teks' => $request->konten_teks,
            'media_url' => $mediaUrl,
        ]);

        return back()->with('success', 'Materi pembelajaran berhasil ditambahkan.');
    }

    public function destroyMaterial(string $id)
    {
        $material = TrainingMaterial::findOrFail($id);
        $material->delete();

        return back()->with('success', 'Materi berhasil dihapus.');
    }

    public function destroy(string $id)
    {
        $training = Training::findOrFail($id);
        $training->delete();

        return redirect()->route('admin.trainings.index')->with('success', 'Program training berhasil dihapus.');
    }

    /** @param array<int, string> $departmentValues @return array{departemen: ?string, departemens: array<int, string>} */
    private function departmentAttributes(array $departmentValues): array
    {
        $departments = collect($departmentValues)
            ->reject(fn (string $department): bool => $department === '__all__')
            ->map(fn (string $department): ?string => DepartmentGroupService::normalize($department))
            ->filter()
            ->unique()
            ->values()
            ->all();

        return [
            'departemen' => count($departments) === 1 ? $departments[0] : null,
            'departemens' => $departments,
        ];
    }

    /** @param array<int, string> $departmentValues */
    private function departmentLabel(array $departmentValues): string
    {
        $departments = $this->departmentAttributes($departmentValues)['departemens'];

        return $departments === [] ? 'Semua departemen' : implode(', ', $departments);
    }

    /** @param array<int, string> $departments */
    private function departmentsWithParticipants(Training $training, array $departments): array
    {
        if (in_array('__all__', $departments, true)) {
            return $departments;
        }

        $participantDepartments = MManpower::query()
            ->whereIn('id', $training->enrollments()->pluck('manpower_id'))
            ->get()
            ->map(fn (MManpower $manpower): ?string => $manpower->trainingDepartment())
            ->filter()
            ->all();

        return collect($departments)->merge($participantDepartments)->unique()->values()->all();
    }

    /** @return array<string, string> */
    private function acceptanceLevelMessages(): array
    {
        return [
            'acceptance_level.min' => 'Acceptance level minimal ' . Training::MIN_ACCEPTANCE_LEVEL . '. Nilai di bawah ' . Training::MIN_ACCEPTANCE_LEVEL . ' tidak diperbolehkan.',
            'acceptance_level.max' => 'Acceptance level maksimal ' . Training::MAX_ACCEPTANCE_LEVEL . '.',
        ];
    }
}
