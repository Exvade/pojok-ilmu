<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class HarisDataQualityService
{
    public const PROBLEM_PLANT = 'Plant belum lengkap';

    public const PROBLEM_DEPARTMENT = 'Departemen belum lengkap';

    public const PROBLEM_JOB_TITLE = 'Jabatan belum diisi';

    /**
     * @return array{total: int, issues: Collection<int, array{nik: ?string, nama: ?string, kode_departemen: ?string, departemen: ?string, jabatan: ?string, plant_id: ?string, plant: ?string, problems: array<int, string>}>, plants: Collection<int, array<string, mixed>>}
     */
    public function inspect(): array
    {
        $url = config('services.haris.url');
        $token = config('services.haris.token');

        if (blank($url) || blank($token)) {
            throw new RuntimeException('Konfigurasi HaRis belum lengkap.');
        }

        $response = Http::acceptJson()
            ->connectTimeout(10)
            ->timeout(60)
            ->retry(
                (int) config('services.haris.retry_times'),
                (int) config('services.haris.retry_delay_ms'),
            )
            ->get($url, ['token' => $token]);

        $response->throw();

        $employees = collect($response->json('data'))
            ->filter(fn (mixed $employee): bool => is_array($employee));

        if ($employees->isEmpty()) {
            throw new RuntimeException('HaRis tidak mengirim data karyawan yang valid.');
        }

        $issues = $employees
            ->map(function (array $employee): ?array {
                $problems = $this->problemsFor($employee);

                if ($problems === []) {
                    return null;
                }

                return [
                    'nik' => $this->value($employee['nik'] ?? null),
                    'nama' => $this->value($employee['namaLengkap'] ?? null),
                    'kode_departemen' => $this->value(data_get($employee, 'departemen.kode')),
                    'departemen' => $this->value(data_get($employee, 'departemen.nama')),
                    'jabatan' => $this->value($employee['jabatan'] ?? null),
                    'plant_id' => $this->value(data_get($employee, 'plant.id')),
                    'plant' => $this->value(data_get($employee, 'plant.nama')),
                    'problems' => $problems,
                ];
            })
            ->filter()
            ->sortBy(['kode_departemen', 'nama'])
            ->values();

        return [
            'total' => $employees->count(),
            'issues' => $issues,
            'plants' => $this->summarizePlants($employees),
        ];
    }

    /**
     * Rekap kesiapan data per plant, hanya dari karyawan berstatus Aktif karena hanya mereka yang disinkronkan.
     * Plant dianggap siap bila tidak ada data yang bermasalah dan tidak ada kode departemen dengan nama ganda.
     *
     * @param  Collection<int, array<string, mixed>>  $employees
     * @return Collection<int, array<string, mixed>>
     */
    private function summarizePlants(Collection $employees): Collection
    {
        $normalizer = app(DepartmentNameNormalizer::class);

        return $employees
            ->filter(fn (array $employee): bool => strcasecmp((string) $this->value($employee['statusKaryawan'] ?? null), 'Aktif') === 0)
            ->groupBy(fn (array $employee): string => $this->value(data_get($employee, 'plant.id')) ?? '')
            ->map(function (Collection $group, string|int $plantId) use ($normalizer): array {
                $plantId = (string) $plantId;
                $problems = $group->map(fn (array $employee): array => $this->problemsFor($employee));
                $plantName = $group
                    ->map(fn (array $employee): ?string => $normalizer->normalizePlant($this->value(data_get($employee, 'plant.nama'))))
                    ->filter()
                    ->first();

                $departments = $group
                    ->groupBy(fn (array $employee): string => $this->value(data_get($employee, 'departemen.kode')) ?? '')
                    ->reject(fn (Collection $employees, string|int $code): bool => (string) $code === '')
                    ->map(fn (Collection $employees, string|int $code): array => [
                        'kode' => (string) $code,
                        'names' => $employees
                            ->map(fn (array $employee): ?string => $this->value(data_get($employee, 'departemen.nama')) === null ? null : $normalizer->normalize(
                                $this->value(data_get($employee, 'departemen.nama')),
                                (string) $code,
                                $this->value(data_get($employee, 'plant.nama')),
                            ))
                            ->filter()
                            ->unique()
                            ->sort()
                            ->values()
                            ->all(),
                        'total' => $employees->count(),
                    ])
                    ->sortKeys()
                    ->values();

                $duplicateDepartments = $departments->filter(fn (array $department): bool => count($department['names']) > 1)->values();
                $withIssues = $problems->filter(fn (array $employeeProblems): bool => $employeeProblems !== [])->count();

                return [
                    'plant_id' => $plantId,
                    'plant' => $plantName,
                    'active' => $group->count(),
                    'with_issues' => $withIssues,
                    'missing_plant' => $problems->filter(fn (array $employeeProblems): bool => in_array(self::PROBLEM_PLANT, $employeeProblems, true))->count(),
                    'missing_department' => $problems->filter(fn (array $employeeProblems): bool => in_array(self::PROBLEM_DEPARTMENT, $employeeProblems, true))->count(),
                    'missing_job_title' => $problems->filter(fn (array $employeeProblems): bool => in_array(self::PROBLEM_JOB_TITLE, $employeeProblems, true))->count(),
                    'departments' => $departments,
                    'duplicate_departments' => $duplicateDepartments,
                    'enabled' => $plantId !== '' && in_array((int) $plantId, PlantContext::activePlants(), true),
                    'ready' => $plantId !== '' && $withIssues === 0 && $duplicateDepartments->isEmpty(),
                ];
            })
            ->sortBy(fn (array $plant): string => $plant['plant_id'] === '' ? 'zzz' : str_pad($plant['plant_id'], 6, '0', STR_PAD_LEFT))
            ->values();
    }

    /**
     * @param  array<string, mixed>  $employee
     * @return array<int, string>
     */
    private function problemsFor(array $employee): array
    {
        $problems = [];

        if ($this->value(data_get($employee, 'plant.id')) === null || $this->value(data_get($employee, 'plant.nama')) === null) {
            $problems[] = self::PROBLEM_PLANT;
        }

        if ($this->value(data_get($employee, 'departemen.kode')) === null || $this->value(data_get($employee, 'departemen.nama')) === null) {
            $problems[] = self::PROBLEM_DEPARTMENT;
        }

        if ($this->value($employee['jabatan'] ?? null) === null) {
            $problems[] = self::PROBLEM_JOB_TITLE;
        }

        return $problems;
    }

    private function value(mixed $value): ?string
    {
        if (! is_string($value) && ! is_numeric($value)) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
