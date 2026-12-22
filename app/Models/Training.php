<?php

namespace App\Models;

use App\Models\Concerns\IsolatesPlant;
use App\Services\DepartmentGroupService;
use App\Services\PlantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Training extends BaseModel
{
    use HasFactory, HasUuids, IsolatesPlant, SoftDeletes;

    /** Level kompetensi tertinggi yang dapat dicapai manpower pada satu training. */
    public const MAX_COMPETENCY_LEVEL = 4;

    /** Acceptance level paling rendah yang boleh ditetapkan pada training. */
    public const MIN_ACCEPTANCE_LEVEL = 2;

    /** Level kompetensi tertinggi yang saat ini dapat dicapai (lulus OJT), sehingga menjadi batas acceptance level. */
    public const MAX_ACCEPTANCE_LEVEL = 2;

    /**
     * Tahap proses yang dapat dipilih. Kunci disimpan di kolom `proses`; training tanpa tahapan (misalnya Kaizen) dikosongkan.
     *
     * @var array<string, array{label: string, suffix: string}>
     */
    public const STAGES = [
        'receiving' => ['label' => 'Receiving', 'suffix' => 'RCV'],
        'production' => ['label' => 'Production', 'suffix' => 'PRD'],
        'finish_goods' => ['label' => 'Finish Goods', 'suffix' => 'FG'],
    ];

    protected $table = 'trainings';

    protected static function booted(): void
    {
        // Training umum tidak memerlukan OJT: peserta yang sedang menunggu OJT langsung dianggap selesai.
        static::saved(function (Training $training): void {
            if ($training->is_general && $training->wasChanged('is_general')) {
                $training->enrollments()->whereNotNull('post_test_completed_at')->update(['status' => 'passed', 'ojt_status' => 'approved']);
            }
        });

        static::deleting(function (Training $training): void {
            if ($training->isForceDeleting() || $training->trashed()) {
                return;
            }

            $suffix = '--DIHAPUS--' . $training->id;
            $originalCode = strtoupper(trim((string) $training->kode_training));
            $archivedCode = Str::substr($originalCode, 0, 255 - Str::length($suffix)) . $suffix;

            // Soft delete menyimpan riwayat, tetapi kode aktif harus dapat dipakai ulang.
            $training->forceFill(['kode_training' => $archivedCode])->saveQuietly();
        });
    }

    protected function casts(): array
    {
        return [
            'departemens' => 'array',
            'departemen_otomatis' => 'array',
            'requires_ojt' => 'boolean',
            'plant' => 'integer',
            'is_general' => 'boolean',
        ];
    }

    /**
     * Kode training hanya unik di dalam satu plant, sehingga pencarian berdasarkan
     * kode harus selalu dibatasi pada plant tempat data ditulis.
     */
    public function scopeWithCode(Builder $query, string $code): Builder
    {
        return $query
            ->where($query->qualifyColumn('plant'), PlantContext::plantForWrite())
            ->where($query->qualifyColumn('kode_training'), $code);
    }

    /**
     * Kunci grup part: kode dasar tanpa akhiran tahap (RCV, PRD, FG) bagi training bertahap, atau kode training itu sendiri.
     */
    public function groupKey(): string
    {
        $code = (string) $this->kode_training;
        $suffix = '-' . (self::STAGES[$this->proses]['suffix'] ?? '');

        return $this->proses !== null && $suffix !== '-' && str_ends_with($code, $suffix) && strlen($code) > strlen($suffix)
            ? substr($code, 0, -strlen($suffix))
            : $code;
    }

    /** Training bertahap yang membentuk satu grup part dengan kode dasar tertentu. */
    public function scopeInStageGroup(Builder $query, string $groupKey): Builder
    {
        return $query
            ->whereNotNull($query->qualifyColumn('proses'))
            ->whereIn($query->qualifyColumn('kode_training'), collect(self::STAGES)->map(fn (array $stage): string => $groupKey . '-' . $stage['suffix'])->values()->all());
    }

    public function stageLabel(): ?string
    {
        return self::STAGES[$this->proses]['label'] ?? null;
    }

    /**
     * Label tahap untuk lencana, kecuali judul training sudah memuat nama tahapnya.
     */
    public function stageBadgeLabel(): ?string
    {
        $label = $this->stageLabel();

        return $label !== null && ! Str::contains((string) $this->judul, $label, ignoreCase: true) ? $label : null;
    }

    /**
     * Kode kompetensi (m_skills) bersifat global. Plant bawaan memakai kode training apa adanya
     * agar data lama tetap sama; plant lain diberi awalan agar tidak bertabrakan.
     */
    public static function skillCodeFor(string $trainingCode, int $plant): string
    {
        $code = strtoupper(trim($trainingCode));

        return $plant === PlantContext::defaultPlant() ? $code : "P{$plant}-{$code}";
    }

    /** @return array<int, string> */
    public function departmentList(): array
    {
        return collect(filled($this->departemens) ? $this->departemens : array_filter([$this->departemen]))
            ->map(fn (string $department): ?string => DepartmentGroupService::normalize($department))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Menambahkan departemen peserta ke cakupan training dan mencatatnya sebagai tambahan otomatis.
     * Training untuk semua departemen tidak diubah.
     *
     * @param  iterable<int, ?string>  $participantDepartments
     */
    public function addParticipantDepartments(iterable $participantDepartments): void
    {
        $current = $this->departmentList();
        $added = collect($participantDepartments)
            ->map(fn (?string $department): ?string => DepartmentGroupService::normalize($department))
            ->filter()->unique()->diff($current)->values();

        if ($current === [] || $added->isEmpty()) {
            return;
        }

        $this->saveDepartments([...$current, ...$added], [...($this->departemen_otomatis ?? []), ...$added]);
    }

    /**
     * Menghapus departemen tambahan otomatis yang sudah tidak memiliki peserta. Departemen pilihan
     * pengelola tetap dipertahankan, dan cakupan tidak pernah dikosongkan karena kosong berarti semua departemen.
     */
    public function releaseUnusedParticipantDepartments(): void
    {
        $automatic = $this->departemen_otomatis ?? [];

        if ($automatic === []) {
            return;
        }

        $inUse = MManpower::query()->whereIn('id', $this->enrollments()->pluck('manpower_id'))->get()
            ->map(fn (MManpower $manpower): ?string => DepartmentGroupService::normalize($manpower->trainingDepartment()))
            ->filter()->all();
        $unused = array_diff($automatic, $inUse);
        $remaining = array_values(array_diff($this->departmentList(), $unused));

        if ($unused === [] || $remaining === []) {
            return;
        }

        $this->saveDepartments($remaining, array_diff($automatic, $unused));
    }

    /**
     * @param  array<int, string>  $departments
     * @param  array<int, string>  $automatic
     */
    private function saveDepartments(array $departments, array $automatic): void
    {
        $this->update([
            'departemen' => count($departments) === 1 ? $departments[0] : null,
            'departemens' => $departments,
            'departemen_otomatis' => array_values(array_unique(array_intersect($automatic, $departments))),
        ]);
    }

    /** Data lama di atas batas tetap dibaca sebagai batas, agar peserta masih dapat dinyatakan kompeten. */
    protected function acceptanceLevel(): Attribute
    {
        return Attribute::get(fn (mixed $value): ?int => $value === null ? null : min((int) $value, self::MAX_ACCEPTANCE_LEVEL));
    }

    /** Alasan kompetensi training ini tidak dikirim ke S2S, atau null bila dikirim atau memang tidak perlu (training umum). */
    public function s2sBlockReason(): ?string
    {
        if ($this->is_general) {
            return null;
        }

        if ($this->s2sProducts->isEmpty()) {
            return 'belum dihubungkan ke produk S2S';
        }

        return $this->proses !== null && ! config('services.s2s.stage_sync_enabled')
            ? 'training bertahap belum didukung S2S'
            : null;
    }

    public function departmentLabel(): string
    {
        $departments = $this->departmentList();

        if ($departments === []) {
            return 'Semua departemen';
        }

        return implode(', ', $departments);
    }

    public function appliesToDepartment(?string $department): bool
    {
        return $this->departmentList() === [] || in_array(DepartmentGroupService::normalize($department), $this->departmentList(), true);
    }

    public function scopeForDepartment(Builder $query, string $department): Builder
    {
        $department = DepartmentGroupService::normalize($department);

        return $query->where(function (Builder $query) use ($department): void {
            $query->whereJsonContains('departemens', $department)
                ->orWhereJsonLength('departemens', 0)
                ->orWhere(function (Builder $legacyQuery) use ($department): void {
                    $legacyQuery->whereNull('departemens')->where('departemen', $department);
                });
        });
    }

    public function skill(): BelongsTo
    {
        return $this->belongsTo(MSkill::class, 'skill_id', 'id');
    }
    public function materials(): HasMany
    {
        return $this->hasMany(TrainingMaterial::class, 'training_id', 'id')->orderBy('urutan', 'asc');
    }

    public function quiz(): HasOne
    {
        return $this->postTest();
    }

    /** Post-test menentukan tercapainya level kompetensi 1. */
    public function postTest(): HasOne
    {
        return $this->hasOne(Quiz::class, 'training_id', 'id')->where('tipe', 'post_test');
    }

    /**
     * Hal yang masih kurang agar training bisa dikerjakan operator sampai level kompetensi 1.
     *
     * @return array<int, string>
     */
    public function readinessIssues(): array
    {
        $postTestQuestionCount = $this->postTest
            ? ($this->postTest->questions_count ?? $this->postTest->questions()->count())
            : 0;

        return array_values(array_filter([
            $this->materials->isEmpty() ? 'Belum ada materi' : null,
            ! $this->postTest ? 'Post-test belum ada' : null,
            $this->postTest && $postTestQuestionCount === 0 ? 'Post-test belum memiliki soal' : null,
        ]));
    }

    public function isReady(): bool
    {
        return $this->readinessIssues() === [];
    }

    public function preTest(): HasOne
    {
        return $this->hasOne(Quiz::class, 'training_id', 'id')->where('tipe', 'pre_test');
    }

    /** Legacy assessment data remains readable but is not used in the active product flow. */
    public function assessment(): HasOne
    {
        return $this->hasOne(Quiz::class, 'training_id', 'id')->where('tipe', 'assessment');
    }

    public function quizzes(): HasMany
    {
        return $this->hasMany(Quiz::class, 'training_id', 'id');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(TrainingEnrollment::class, 'training_id', 'id');
    }

    public function assignmentLogs(): HasMany
    {
        return $this->hasMany(TrainingAssignmentLog::class, 'training_id', 'id');
    }

    public function s2sProducts(): BelongsToMany
    {
        return $this->belongsToMany(S2sProduct::class, 's2s_product_training');
    }
}
