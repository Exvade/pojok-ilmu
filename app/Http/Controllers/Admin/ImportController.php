<?php

namespace App\Http\Controllers\Admin;

use App\Exports\SpreadsheetTemplateExport;
use App\Http\Controllers\Controller;
use App\Imports\SpreadsheetRowsImport;
use App\Models\MManpower;
use App\Models\MSkill;
use App\Models\Quiz;
use App\Models\QuizQuestion;
use App\Models\Training;
use App\Models\TrainingEnrollment;
use App\Models\TrainingMaterial;
use App\Services\DepartmentAliasResolver;
use App\Services\DepartmentGroupService;
use App\Services\PlantContext;
use App\Services\TrainingAssignmentTargetService;
use App\Support\TrustedMediaUrl;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class ImportController extends Controller
{
    public function __construct(
        private readonly DepartmentAliasResolver $departmentAliases,
        private readonly TrainingAssignmentTargetService $assignmentTargets,
    ) {}

    public function create(string $type): View
    {
        $types = $this->types();

        abort_unless(array_key_exists($type, $types), 404);

        return view('admin.imports.create', [
            'type' => $type,
            'definition' => $types[$type],
        ]);
    }

    public function createAssignments(): View
    {
        return $this->create('assignments');
    }

    public function template(string $type): BinaryFileResponse
    {
        $definition = $this->definition($type);

        return Excel::download(
            new SpreadsheetTemplateExport($definition),
            'template-' . $type . '.xlsx'
        );
    }

    public function assignmentTemplate(): BinaryFileResponse
    {
        return $this->template('assignments');
    }

    public function store(Request $request, string $type): View|RedirectResponse
    {
        $definition = $this->definition($type);
        $request->validate(['file' => 'required|file|mimes:xlsx,xls,csv|max:5120'], [
            'file.required' => 'Pilih file Excel atau CSV yang akan diimpor.',
            'file.file' => 'File yang dipilih tidak dapat dibaca. Pilih kembali file Anda.',
            'file.mimes' => 'Format file tidak didukung. Gunakan file XLSX, XLS, atau CSV.',
            'file.max' => 'Ukuran file terlalu besar. Maksimal 5 MB.',
        ]);

        try {
            $reader = new SpreadsheetRowsImport;
            Excel::import($reader, $request->file('file'));
            $rows = $this->normalizedRows($reader);
            if ($rows !== []) {
                $requiredHeadings = match ($type) {
                    'skills' => ['kode_skill', 'nama_skill', 'kategori'],
                    'trainings' => ['kode_training', 'departemen', 'level', 'judul'],
                    'materials' => ['kode_training', 'urutan', 'judul_materi', 'tipe_media'],
                    'questions' => ['kode_training', 'pertanyaan', 'opsi_a', 'opsi_b', 'opsi_c', 'opsi_d', 'kunci_jawaban'],
                    'assignments' => ['kode_training', 'nik'],
                };
                $missingHeadings = array_diff($requiredHeadings, array_keys($rows[0]));
                if ($missingHeadings !== []) {
                    return back()->withErrors(['file' => 'Kolom berikut tidak ditemukan: ' . implode(', ', $missingHeadings) . '. Gunakan baris judul dari template dan jangan mengubah nama kolom.']);
                }
                $rows = array_map(fn (array $row): array => array_replace(array_fill_keys($definition['headings'], null), $row), $rows);
            }
            $previewRows = $this->previewRows($type, $rows);
            $validRows = collect($previewRows)->where('is_valid', true)->pluck('data')->all();
            $token = (string) Str::uuid();

            Cache::put('import-preview:' . $token, ['type' => $type, 'rows' => $validRows], now()->addMinutes(30));

            return view('admin.imports.create', [
                'type' => $type,
                'definition' => $definition,
                'preview' => ['token' => $token, 'rows' => $previewRows, 'valid_count' => count($validRows)],
                'assignmentTargets' => $type === 'assignments' ? $this->assignmentTargets($previewRows) : collect(),
            ]);
        } catch (Throwable $exception) {
            report($exception);

            return back()->withErrors(['file' => 'File belum dapat diimpor. Pastikan format template tidak diubah dan coba kembali.']);
        }
    }

    public function storeAssignments(Request $request): View|RedirectResponse
    {
        return $this->store($request, 'assignments');
    }

    public function confirm(Request $request, string $type): RedirectResponse
    {
        $definition = $this->definition($type);
        $data = $request->validate(['preview_token' => 'required|uuid']);
        $preview = Cache::pull('import-preview:' . $data['preview_token']);

        if (! is_array($preview) || ($preview['type'] ?? null) !== $type || empty($preview['rows'])) {
            return redirect()
                ->route($type === 'assignments' ? 'admin.trainings.participants.import' : 'admin.imports.create', $type === 'assignments' ? [] : ['type' => $type])
                ->withErrors(['file' => 'Pratinjau impor sudah tidak tersedia. Unggah file kembali untuk divalidasi.']);
        }

        try {
            DB::transaction(function () use ($type, $preview): void {
                foreach ($preview['rows'] as $row) {
                    $this->saveRow($type, $row);
                }
            });
        } catch (Throwable $exception) {
            report($exception);

            return back()->withErrors(['file' => 'Data belum dapat disimpan. Silakan ulangi proses impor.']);
        }

        return redirect()
            ->route($type === 'assignments' ? 'admin.trainings.participants.import' : 'admin.imports.create', $type === 'assignments' ? [] : ['type' => $type])
            ->with('success', count($preview['rows']) . ' baris ' . strtolower($definition['label']) . ' berhasil diimpor.');
    }

    public function confirmAssignments(Request $request): RedirectResponse
    {
        return $this->confirm($request, 'assignments');
    }

    /** @return array<string, array{label: string, description: string, headings: array<int, string>, samples: array<int, array<int, string|int>>, notes: array<int, string>}> */
    private function types(): array
    {
        return [
            'skills' => [
                'label' => 'master kompetensi',
                'description' => 'Gunakan satu baris untuk setiap kompetensi atau kemampuan yang dipakai oleh sub-course.',
                'headings' => ['kode_skill', 'nama_skill', 'kategori', 'deskripsi'],
                'samples' => [['IT-SE-GIT', 'Dasar Pemrograman dan Git', 'Software Engineering', 'Pemahaman dasar pengelolaan source code.']],
                'notes' => ['Kode kompetensi harus unik.', 'Baris dengan kode yang sama akan diperbarui.'],
            ],
            'trainings' => [
                'label' => 'training',
                'description' => 'Satu baris adalah satu training yang wajib dipelajari. Level menunjukkan kelompok training, bukan tahapan di dalam training.',
                'headings' => ['kode_training', 'departemen', 'level', 'judul', 'deskripsi', 'nilai_lulus', 'batas_percobaan', 'proses'],
                'samples' => [['BOX-BATTERY', 'PRODUKSI PLASTIK A; PRODUKSI PLASTIK B', 1, 'BOX BATTERY', 'Training BOX BATTERY.', 80, 3, '']],
                'notes' => ['Departemen harus memakai nama resmi HaRis atau alias yang terdaftar. Pisahkan beberapa departemen dengan tanda titik koma (;).', 'Gunakan SEMUA pada kolom departemen untuk training umum.', 'Kolom proses bersifat opsional: isi receiving, production, atau finish_goods bila training khusus satu tahap, dan kosongkan untuk training tanpa tahapan. Kolom kosong tidak mengubah tahap training yang sudah ada; ubah atau hapus tahap melalui menu Ubah training.', 'Level kompetensi 1 berarti lulus post-test. level kompetensi 2 berarti mampu mengerjakan dengan bimbingan dan dibuktikan melalui OJT lulus.'],
            ],
            'materials' => [
                'label' => 'materi pembelajaran',
                'description' => 'Masukkan materi teks, video, gambar, atau PDF untuk sub-course yang sudah tersedia.',
                'headings' => ['kode_training', 'urutan', 'judul_materi', 'tipe_media', 'konten_teks', 'url_media'],
                'samples' => [['SE-L1-01', 1, 'Pengantar Git', 'text', 'Git digunakan untuk mengelola riwayat perubahan source code.', '']],
                'notes' => ['Tipe media: text, video_youtube, video_gdrive, image, atau pdf.', 'URL media wajib diisi untuk video, gambar, atau PDF.'],
            ],
            'questions' => [
                'label' => 'bank soal',
                'description' => 'Satu baris adalah satu soal bank. Peserta menerima soal acak dari bank ini saat pre-test dan post-test.',
                'headings' => ['kode_training', 'durasi_menit', 'nilai_lulus', 'batas_percobaan', 'masa_tunggu_jam', 'jumlah_soal', 'pertanyaan', 'opsi_a', 'opsi_b', 'opsi_c', 'opsi_d', 'kunci_jawaban'],
                'samples' => [['SE-L1-01', 15, 80, 3, 24, 5, 'Apa fungsi Git?', 'Mengelola versi source code', 'Membuat database', 'Mengirim email', 'Menghapus server', 'a']],
                'notes' => ['Soal yang sudah ada di bank soal ditolak agar tidak dobel.', 'Kolom pengaturan yang diisi akan mengubah pengaturan evaluasi training. Kosongkan bila tidak ingin mengubahnya.', 'Import dapat memuat lebih banyak soal daripada jumlah yang dikerjakan peserta.', 'Jumlah soal menentukan banyaknya soal acak yang sama untuk pre-test dan post-test pada setiap percobaan.', 'Kunci jawaban hanya boleh: a, b, c, atau d.'],
            ],
            'assignments' => [
                'label' => 'penugasan training',
                'description' => 'Tugaskan banyak manpower sekaligus menggunakan kode training dan NIK dari HaRis.',
                'headings' => ['kode_training', 'nik'],
                'samples' => [['BOX-BATTERY-L1', '4067.260721.CKR']],
                'notes' => ['NIK harus sama dengan data HaRis yang telah disinkronkan.', 'Untuk banyak manpower pada satu training, kosongkan kode_training pada baris berikutnya agar mengikuti kode di atasnya.', 'Manpower harus aktif dan berada pada departemen training yang sama.', 'Impor ulang tidak membuat penugasan ganda.'],
            ],
        ];
    }

    /** @return array{label: string, description: string, headings: array<int, string>, samples: array<int, array<int, string|int>>, notes: array<int, string>} */
    private function definition(string $type): array
    {
        $types = $this->types();
        abort_unless(array_key_exists($type, $types), 404);

        return $types[$type];
    }

    /** @return array<int, array<string, string|int|float|null>> */
    private function normalizedRows(SpreadsheetRowsImport $reader): array
    {
        return $reader->rows
            ->map(function ($row, int $index): array {
                $values = collect($row)
                    ->map(fn ($value): string|int|float|null => is_string($value) ? trim($value) : $value)
                    ->all();
                $values['_row'] = $index + 2;

                return $values;
            })
            ->filter(fn (array $row): bool => collect($row)->except('_row')->filter(fn ($value): bool => $value !== null && $value !== '')->isNotEmpty())
            ->values()
            ->all();
    }

    /** @param array<int, array<string, string|int|float|null>> $rows @return array<int, array{row: int, data: array<string, string|int|float|null>, errors: array<int, string>, is_valid: bool}> */
    private function previewRows(string $type, array $rows): array
    {
        if ($rows === []) {
            return [[
                'row' => 0,
                'data' => [],
                'errors' => ['File tidak memiliki baris data. Gunakan template yang disediakan.'],
                'is_valid' => false,
            ]];
        }

        $preview = [];
        $lastAssignmentTrainingCode = null;
        $existingQuestions = [];
        $fileSettings = [];
        foreach ($rows as $row) {
            $errors = [];
            $rowNumber = $row['_row'];
            $inheritedTraining = false;

            if ($type === 'assignments') {
                $trainingCode = trim((string) ($row['kode_training'] ?? ''));
                if ($trainingCode === '') {
                    if ($lastAssignmentTrainingCode === null) {
                        $errors[] = 'Isi kode training pada baris ini atau pada baris sebelumnya sebelum mencantumkan NIK.';
                    } else {
                        $row['_resolved_kode_training'] = $lastAssignmentTrainingCode;
                        $inheritedTraining = true;
                    }
                } else {
                    $lastAssignmentTrainingCode = strtoupper($trainingCode);
                    $row['_resolved_kode_training'] = $lastAssignmentTrainingCode;
                }
            }
            $required = match ($type) {
                'skills' => ['kode_skill', 'nama_skill', 'kategori'],
                'trainings' => ['kode_training', 'departemen', 'level', 'judul'],
                'materials' => ['kode_training', 'urutan', 'judul_materi', 'tipe_media'],
                'questions' => ['kode_training', 'pertanyaan', 'opsi_a', 'opsi_b', 'opsi_c', 'opsi_d', 'kunci_jawaban'],
                'assignments' => ['nik'],
            };
            foreach ($required as $field) {
                if (! isset($row[$field]) || $row[$field] === '') {
                    $errors[] = 'Kolom ' . ($field === 'nik' ? 'NIK' : str_replace('_', ' ', $field)) . ' wajib diisi.';
                }
            }
            if ($type === 'trainings') {
                if (filled($row['proses'] ?? null) && $this->stageKey($row['proses']) === null) {
                    $errors[] = 'Tahap proses tidak valid. Isi receiving, production, atau finish_goods, atau kosongkan kolom proses.';
                }
                if (isset($row['level']) && $row['level'] !== '' && ! in_array((string) $row['level'], ['1', '2', '3'], true)) {
                    $errors[] = 'Level harus berupa angka 1, 2, atau 3.';
                }

                $departmentResolution = $this->resolveDepartments($row['departemen'] ?? null);
                if ($departmentResolution === null) {
                    $unrecognized = collect(explode(';', (string) ($row['departemen'] ?? '')))
                        ->map(fn (string $department): string => trim($department))
                        ->filter(fn (string $department): bool => $department !== '' && $this->departmentAliases->resolve($department) === null)
                        ->implode(', ');
                    $errors[] = 'Departemen tidak dikenali: ' . $unrecognized . '. Gunakan nama HaRis atau alias terdaftar; pisahkan beberapa departemen dengan titik koma (;).';
                } else {
                    $row['_resolved_departemen'] = implode('; ', $departmentResolution);
                }
            }
            if (in_array($type, ['materials', 'questions'], true) && filled($row['kode_training'] ?? null) && ! Training::withCode((string) $row['kode_training'])->exists()) {
                $errors[] = 'Kode training tidak ditemukan. Periksa kode atau buat training terlebih dahulu.';
            }
            if ($type === 'materials') {
                $mediaType = $row['tipe_media'] ?? null;
                if (filled($mediaType) && ! in_array($mediaType, ['text', 'video_youtube', 'video_gdrive', 'image', 'pdf'], true)) {
                    $errors[] = 'Tipe media tidak valid. Pilih text, video_youtube, video_gdrive, image, atau pdf.';
                }
                if (in_array($mediaType, ['video_youtube', 'video_gdrive', 'image', 'pdf'], true) && blank($row['url_media'] ?? null)) {
                    $errors[] = 'Kolom URL media wajib diisi untuk video, gambar, atau PDF.';
                }
                if (in_array($mediaType, ['video_youtube', 'video_gdrive'], true)
                    && filled($row['url_media'] ?? null)
                    && ! TrustedMediaUrl::isTrustedEmbedUrl((string) $row['url_media'], $mediaType)) {
                    $errors[] = 'URL video harus berupa tautan HTTPS Google Drive atau YouTube yang valid.';
                }
            }
            if ($type === 'questions') {
                if (filled($row['kunci_jawaban'] ?? null) && ! in_array(strtolower((string) $row['kunci_jawaban']), ['a', 'b', 'c', 'd'], true)) {
                    $errors[] = 'Kunci jawaban harus berupa satu huruf: a, b, c, atau d.';
                }
                $code = strtoupper(trim((string) ($row['kode_training'] ?? '')));
                if ($code !== '' && filled($row['pertanyaan'] ?? null)) {
                    $existingQuestions[$code] ??= $this->existingQuestionKeys($code);
                    $questionKey = $this->questionKey($row);
                    if (isset($existingQuestions[$code][$questionKey])) {
                        $errors[] = 'Soal ini sudah ada di bank soal training tersebut, atau tertulis dua kali di file.';
                    }
                    $existingQuestions[$code][$questionKey] = true;
                }
                foreach (['durasi_menit', 'nilai_lulus', 'batas_percobaan', 'masa_tunggu_jam', 'jumlah_soal'] as $field) {
                    if (blank($row[$field] ?? null)) {
                        continue;
                    }
                    $fileSettings[$code][$field] ??= (string) $row[$field];
                    if ($fileSettings[$code][$field] !== (string) $row[$field]) {
                        $errors[] = 'Kolom ' . str_replace('_', ' ', $field) . ' berbeda dengan baris sebelumnya untuk training yang sama.';
                    }
                }
            }
            foreach (match ($type) {
                'trainings' => ['nilai_lulus', 'batas_percobaan'],
                'materials' => ['urutan'],
                'questions' => ['durasi_menit', 'nilai_lulus', 'batas_percobaan', 'masa_tunggu_jam', 'jumlah_soal'],
                default => [],
            } as $field) {
                $value = $row[$field] ?? null;
                if ($value === null || $value === '') {
                    continue;
                }
                $validInteger = filter_var($value, FILTER_VALIDATE_INT) !== false;
                if ($field === 'nilai_lulus' && (! $validInteger || (int) $value < 50 || (int) $value > 100)) {
                    $errors[] = 'Nilai lulus harus berupa angka bulat antara 50 dan 100.';
                } elseif ($field === 'masa_tunggu_jam' && (! $validInteger || (int) $value < 1 || (int) $value > 168)) {
                    $errors[] = 'Masa tunggu harus berupa angka bulat antara 1 dan 168 jam.';
                } elseif ($field !== 'nilai_lulus' && (! $validInteger || (int) $value < 1)) {
                    $errors[] = ucfirst(str_replace('_', ' ', $field)) . ' harus berupa angka bulat positif.';
                }
            }
            if ($type === 'assignments') {
                $resolvedTrainingCode = $row['_resolved_kode_training'] ?? null;
                $training = $resolvedTrainingCode ? Training::withCode($resolvedTrainingCode)->first() : null;
                $manpower = filled($row['nik'] ?? null) ? MManpower::forActivePlant()->where('nik', (string) $row['nik'])->first() : null;

                if ($resolvedTrainingCode && ! $training) {
                    $errors[] = 'Kode training ' . $resolvedTrainingCode . ' tidak ditemukan. Periksa kode atau buat training terlebih dahulu.';
                }
                if (filled($row['nik'] ?? null)) {
                    if (! $manpower) {
                        $errors[] = 'NIK ' . $row['nik'] . ' tidak ditemukan. Periksa NIK dan sinkronisasi HaRis.';
                    } elseif (! $manpower->status) {
                        $errors[] = 'Karyawan ' . $manpower->nama . ' tidak aktif dan tidak dapat ditugaskan.';
                    } elseif (! $manpower->haris_synced_at) {
                        $errors[] = 'Data karyawan ' . $manpower->nama . ' belum tersinkron dari HaRis.';
                    }
                }
                if ($training && $manpower && $manpower->status && $manpower->haris_synced_at && ! $training->appliesToDepartment($manpower->trainingDepartment())) {
                    $row['_participant_department_added'] = $manpower->trainingDepartment();
                }
            }

            $preview[] = [
                'row' => $rowNumber,
                'data' => $row,
                'errors' => $errors,
                'is_valid' => $errors === [],
                'department_resolution' => $row['_resolved_departemen'] ?? null,
                'inherited_training' => $inheritedTraining,
                'resolved_training_code' => $row['_resolved_kode_training'] ?? null,
            ];
        }

        return $preview;
    }

    /** @param array<int, array{data: array<string, string|int|null>, is_valid: bool}> $previewRows @return \Illuminate\Support\Collection<int, array{manpower: MManpower, summary: array{levels: array<int, int>, gaps: array<int, int>, total: int, meets_target: bool}}> */
    private function assignmentTargets(array $previewRows): Collection
    {
        $rows = collect($previewRows)->filter(fn (array $row): bool => $row['is_valid']);
        $manpowers = MManpower::query()
            ->forActivePlant()
            ->whereIn('nik', $rows->pluck('data.nik')->filter()->unique())
            ->get();
        $manpowersByNik = $manpowers->keyBy('nik');
        $trainingsByCode = Training::query()
            ->where('plant', PlantContext::plantForWrite())
            ->whereIn('kode_training', $rows->pluck('data._resolved_kode_training')->filter()->unique())
            ->get()
            ->keyBy('kode_training');
        $incomingTrainingIds = $rows
            ->map(function (array $row) use ($manpowersByNik, $trainingsByCode): ?array {
                $manpower = $manpowersByNik->get($row['data']['nik'] ?? '');
                $training = $trainingsByCode->get($row['data']['_resolved_kode_training'] ?? '');

                return $manpower && $training ? [$manpower->id, $training->id] : null;
            })
            ->filter()
            ->groupBy(0)
            ->map(fn (Collection $assignments): array => $assignments->pluck(1)->unique()->values()->all())
            ->all();
        $summaries = $this->assignmentTargets->summaries($manpowers, $incomingTrainingIds);

        return $manpowers
            ->map(fn (MManpower $manpower): array => ['manpower' => $manpower, 'summary' => $summaries->get($manpower->id)])
            ->sortBy('manpower.nama')
            ->values();
    }

    /** @param array<string, string|int> $row */
    private function saveRow(string $type, array $row): void
    {
        match ($type) {
            'skills' => $this->saveSkill($row),
            'trainings' => $this->saveTraining($row),
            'materials' => $this->saveMaterial($row),
            'questions' => $this->saveQuestion($row),
            'assignments' => $this->saveAssignment($row),
        };
    }

    /** @param array<string, string|int> $row */
    private function saveSkill(array $row): void
    {
        MSkill::updateOrCreate(['kode_skill' => strtoupper((string) $row['kode_skill'])], [
            'nama_skill' => $row['nama_skill'], 'kategori' => $row['kategori'], 'deskripsi' => $row['deskripsi'] ?? null,
        ]);
    }

    /** @param array<string, string|int> $row */
    private function saveTraining(array $row): void
    {
        $skill = MSkill::firstOrCreate(['kode_skill' => Training::skillCodeFor((string) $row['kode_training'], PlantContext::plantForWrite())], [
            'nama_skill' => $row['judul'],
            'kategori' => $row['departemen'],
            'deskripsi' => $row['deskripsi'] ?? null,
        ]);
        $departments = collect(explode(';', (string) ($row['_resolved_departemen'] ?? $row['departemen'])))
            ->map(fn (string $department): string => trim($department))
            ->reject(fn (string $department): bool => $department === '')
            ->map(fn (string $department): ?string => DepartmentGroupService::normalize($department))
            ->filter()
            ->unique()
            ->values()
            ->all();
        $isGeneralTraining = count($departments) === 1 && strtoupper($departments[0]) === 'SEMUA';

        Training::updateOrCreate(['plant' => PlantContext::plantForWrite(), 'kode_training' => strtoupper((string) $row['kode_training'])], [
            'skill_id' => $skill->id, ...(filled($row['proses'] ?? null) ? ['proses' => $this->stageKey($row['proses'])] : []), 'departemen' => $isGeneralTraining || count($departments) !== 1 ? null : $departments[0], 'departemens' => $isGeneralTraining ? [] : $departments, 'level' => (int) $row['level'], 'judul' => $row['judul'],
            'deskripsi' => $row['deskripsi'] ?? null, 'passing_grade' => (int) ($row['nilai_lulus'] ?: 80),
            'max_retries' => (int) ($row['batas_percobaan'] ?: 3), 'requires_ojt' => true,
        ]);
    }

    private function stageKey(mixed $value): ?string
    {
        $key = str_replace([' ', '-'], '_', strtolower(trim((string) $value)));

        return array_key_exists($key, Training::STAGES) ? $key : null;
    }

    /** @return array<int, string>|null */
    private function resolveDepartments(string|int|null $value): ?array
    {
        $departments = collect(explode(';', (string) $value))
            ->map(fn (string $department): string => trim($department))
            ->reject(fn (string $department): bool => $department === '')
            ->values();

        if ($departments->count() === 1 && $this->departmentAliases->key($departments->first()) === 'SEMUA') {
            return [];
        }

        $resolved = $departments
            ->map(fn (string $department): ?string => $this->departmentAliases->resolve($department));

        if ($resolved->contains(null)) {
            return null;
        }

        return $resolved->unique()->values()->all();
    }

    /** @param array<string, string|int> $row */
    private function saveMaterial(array $row): void
    {
        $training = Training::withCode((string) $row['kode_training'])->firstOrFail();
        TrainingMaterial::updateOrCreate(['training_id' => $training->id, 'urutan' => (int) $row['urutan']], [
            'judul' => $row['judul_materi'], 'tipe_media' => $row['tipe_media'], 'konten_teks' => $row['konten_teks'] ?? null, 'media_url' => $row['url_media'] ?? null,
        ]);
    }

    /** @return array<string, true> */
    private function existingQuestionKeys(string $trainingCode): array
    {
        $training = Training::withCode($trainingCode)->first();

        return QuizQuestion::query()
            ->whereIn('quiz_id', $training?->quizzes()->pluck('id') ?? [])
            ->get()
            ->mapWithKeys(fn (QuizQuestion $question): array => [$this->questionKey($question->toArray()) => true])
            ->all();
    }

    /**
     * Soal dianggap sama bila pertanyaan dan keempat pilihannya sama, tanpa membedakan huruf besar dan spasi.
     *
     * @param  array<string, mixed>  $question
     */
    private function questionKey(array $question): string
    {
        return collect(['pertanyaan', 'opsi_a', 'opsi_b', 'opsi_c', 'opsi_d'])
            ->map(fn (string $field): string => mb_strtolower(Str::squish((string) ($question[$field] ?? ''))))
            ->implode('|');
    }

    /** @param array<string, string|int> $row */
    private function saveQuestion(array $row): void
    {
        $training = Training::withCode((string) $row['kode_training'])->firstOrFail();
        $trainingSettings = array_filter([
            'passing_grade' => $row['nilai_lulus'] ?? null,
            'max_retries' => $row['batas_percobaan'] ?? null,
        ], fn ($value): bool => filled($value));
        if ($trainingSettings !== []) {
            $training->update(array_map('intval', $trainingSettings));
        }
        foreach (['pre_test', 'post_test'] as $type) {
            $quiz = Quiz::firstOrCreate(['training_id' => $training->id, 'tipe' => $type], [
                'judul' => ($type === 'pre_test' ? 'Pre-test' : 'Post-test') . ' ' . $training->judul,
                'durasi_menit' => (int) ($row['durasi_menit'] ?: 15), 'passing_grade' => $type === 'post_test' ? (int) ($row['nilai_lulus'] ?: $training->passing_grade) : 80,
                'max_retries' => (int) ($row['batas_percobaan'] ?: $training->max_retries), 'cooldown_hours' => (int) ($row['masa_tunggu_jam'] ?: 24),
                'question_count' => (int) ($row['jumlah_soal'] ?: 5),
            ]);
            $settings = array_filter([
                'durasi_menit' => $row['durasi_menit'] ?? null,
                'passing_grade' => $type === 'post_test' ? ($row['nilai_lulus'] ?? null) : null,
                'max_retries' => $row['batas_percobaan'] ?? null,
                'cooldown_hours' => $row['masa_tunggu_jam'] ?? null,
                'question_count' => $row['jumlah_soal'] ?? null,
            ], fn ($value): bool => filled($value));
            if ($settings !== []) {
                $quiz->update(array_map('intval', $settings));
            }
            QuizQuestion::create([
                'quiz_id' => $quiz->id, 'pertanyaan' => $row['pertanyaan'], 'tipe_media' => 'none', 'opsi_a' => $row['opsi_a'], 'opsi_b' => $row['opsi_b'],
                'opsi_c' => $row['opsi_c'], 'opsi_d' => $row['opsi_d'], 'kunci_jawaban' => strtolower((string) $row['kunci_jawaban']),
            ]);
        }
    }

    /** @param array<string, string|int> $row */
    private function saveAssignment(array $row): void
    {
        $training = Training::withCode((string) ($row['_resolved_kode_training'] ?? strtoupper((string) $row['kode_training'])))->firstOrFail();
        $manpower = MManpower::forActivePlant()->where('nik', (string) $row['nik'])->firstOrFail();

        $training->addParticipantDepartments([$manpower->trainingDepartment()]);

        TrainingEnrollment::firstOrCreate([
            'training_id' => $training->id,
            'manpower_id' => $manpower->id,
        ], [
            'status' => 'enrolled',
            'ojt_status' => 'not_started',
        ]);
    }
}
