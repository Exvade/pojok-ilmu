<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class HarisDataQualityExport implements Export, WithMultipleSheets
{
    /**
     * @param  Collection<int, array<string, mixed>>  $plants
     * @param  Collection<int, array<string, mixed>>  $issues
     */
    public function __construct(
        private readonly Collection $plants,
        private readonly Collection $issues,
    ) {}

    /** @return array<int, HarisDataQualitySheet> */
    public function sheets(): array
    {
        return [
            new HarisDataQualitySheet('Rekap Plant', [
                'ID Plant', 'Plant', 'Karyawan aktif', 'Data bermasalah', 'Plant belum lengkap', 'Departemen belum lengkap',
                'Jabatan belum diisi', 'Jumlah kode departemen', 'Kode dengan nama ganda', 'Aktif di Pojok Ilmu', 'Kesiapan',
            ], $this->plants->map(fn (array $plant): array => [
                $plant['plant_id'] !== '' ? $plant['plant_id'] : '-',
                $plant['plant'] ?? 'Tanpa plant',
                $plant['active'],
                $plant['with_issues'],
                $plant['missing_plant'],
                $plant['missing_department'],
                $plant['missing_job_title'],
                $plant['departments']->count(),
                $plant['duplicate_departments']->pluck('kode')->implode(', '),
                $plant['enabled'] ? 'Ya' : 'Belum',
                $plant['ready'] ? 'Siap' : 'Perlu dirapikan',
            ])->all()),
            new HarisDataQualitySheet('Departemen', ['ID Plant', 'Plant', 'Kode departemen', 'Nama departemen', 'Karyawan aktif', 'Catatan'], $this->plants
                ->flatMap(fn (array $plant): Collection => $plant['departments']->map(fn (array $department): array => [
                    $plant['plant_id'] !== '' ? $plant['plant_id'] : '-',
                    $plant['plant'] ?? 'Tanpa plant',
                    $department['kode'],
                    implode(' / ', $department['names']) ?: '-',
                    $department['total'],
                    count($department['names']) > 1 ? 'Nama ganda pada kode yang sama' : '',
                ]))
                ->values()
                ->all()),
            new HarisDataQualitySheet('Perlu Diperbaiki', ['NIK', 'Nama', 'Kode departemen', 'Departemen', 'ID Plant', 'Plant', 'Jabatan', 'Perlu diperbaiki'], $this->issues
                ->map(fn (array $issue): array => [
                    $issue['nik'] ?? '-',
                    $issue['nama'] ?? '-',
                    $issue['kode_departemen'] ?? '-',
                    $issue['departemen'] ?? '-',
                    $issue['plant_id'] ?? '-',
                    $issue['plant'] ?? '-',
                    $issue['jabatan'] ?? '-',
                    implode(', ', $issue['problems']),
                ])
                ->all()),
        ];
    }
}
