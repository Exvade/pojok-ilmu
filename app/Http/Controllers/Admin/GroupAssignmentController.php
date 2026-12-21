<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MManpower;
use App\Models\Training;
use App\Models\TrainingEnrollment;
use App\Services\TrainingAssignmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Penugasan massal peserta ke satu atau beberapa training tahap dalam satu part.
 */
class GroupAssignmentController extends Controller
{
    public function __construct(private readonly TrainingAssignmentService $assignmentService) {}

    public function edit(string $group): View
    {
        $trainings = $this->members($group);
        $group = strtoupper($group);
        $manpowers = MManpower::query()
            ->where('status', true)
            ->whereNotNull('haris_synced_at')
            ->forActivePlant()
            ->orderBy('nama')
            ->get();
        $enrolledTrainings = TrainingEnrollment::query()
            ->whereIn('training_id', $trainings->pluck('id'))
            ->get(['training_id', 'manpower_id'])
            ->groupBy('manpower_id')
            ->map(fn (Collection $enrollments): array => $enrollments->pluck('training_id')->all());
        $departments = $manpowers
            ->map(fn (MManpower $manpower): ?string => $manpower->trainingDepartment())
            ->filter()
            ->unique()
            ->sort()
            ->values();

        return view('admin.trainings.group-participants', compact('group', 'trainings', 'manpowers', 'enrolledTrainings', 'departments'));
    }

    public function store(Request $request, string $group): RedirectResponse
    {
        $trainings = $this->members($group);

        $data = $request->validate([
            'training_ids' => ['required', 'array', 'min:1'],
            'training_ids.*' => ['string', Rule::in($trainings->pluck('id')->all())],
            'manpower_ids' => ['required', 'array', 'min:1'],
            'manpower_ids.*' => ['integer', 'exists:m_manpower,id'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ], [
            'training_ids.required' => 'Pilih minimal satu tahap training.',
            'training_ids.min' => 'Pilih minimal satu tahap training.',
            'manpower_ids.required' => 'Pilih minimal satu peserta.',
            'manpower_ids.min' => 'Pilih minimal satu peserta.',
        ]);

        $selected = $trainings->whereIn('id', $data['training_ids']);
        $before = TrainingEnrollment::query()->whereIn('training_id', $selected->pluck('id'))->count();

        try {
            DB::transaction(function () use ($selected, $data, $request): void {
                foreach ($selected as $training) {
                    $this->assignmentService->addParticipants($training, $data['manpower_ids'], $data['reason'] ?? null, $request->user());
                }
            });
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors())->withInput();
        }

        $added = TrainingEnrollment::query()->whereIn('training_id', $selected->pluck('id'))->count() - $before;

        return back()->with('success', $added . ' penugasan baru ditambahkan pada ' . $selected->count() . ' training tahap. Peserta yang sudah ditugaskan tidak diubah.');
    }

    /** @return Collection<int, Training> */
    private function members(string $group): Collection
    {
        $stageOrder = array_keys(Training::STAGES);
        $trainings = Training::query()->inStageGroup(strtoupper($group))->get()
            ->sortBy(fn (Training $training): int => (int) array_search($training->proses, $stageOrder, true))
            ->values();

        abort_if($trainings->isEmpty(), 404);

        return $trainings;
    }
}
