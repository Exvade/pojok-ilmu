<?php

namespace App\Http\Controllers\Admin;

use App\Exports\HarisDataQualityExport;
use App\Http\Controllers\Controller;
use App\Services\HarisDataQualityService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class HarisDataQualityController extends Controller
{
    private const CACHE_KEY = 'haris-data-quality-report-v2';

    public function index(HarisDataQualityService $harisDataQualityService): View
    {
        try {
            $report = $this->report($harisDataQualityService);
            $error = null;
        } catch (RuntimeException) {
            $report = ['total' => 0, 'issues' => collect(), 'plants' => collect()];
            $error = 'Data kualitas HaRis belum dapat dimuat. Periksa konfigurasi dan koneksi API, lalu coba lagi.';
        }

        $summary = [
            'plant' => $report['issues']->filter(fn (array $issue): bool => in_array(HarisDataQualityService::PROBLEM_PLANT, $issue['problems'], true))->count(),
            'department' => $report['issues']->filter(fn (array $issue): bool => in_array(HarisDataQualityService::PROBLEM_DEPARTMENT, $issue['problems'], true))->count(),
            'jobTitle' => $report['issues']->filter(fn (array $issue): bool => in_array(HarisDataQualityService::PROBLEM_JOB_TITLE, $issue['problems'], true))->count(),
        ];

        return view('admin.haris-data-quality.index', compact('report', 'summary', 'error'));
    }

    public function export(HarisDataQualityService $harisDataQualityService): BinaryFileResponse|RedirectResponse
    {
        try {
            $report = $this->report($harisDataQualityService);
        } catch (RuntimeException) {
            return back()->with('error', 'Rekap kualitas data HaRis belum dapat diunduh. Periksa konfigurasi dan koneksi API, lalu coba lagi.');
        }

        return Excel::download(
            new HarisDataQualityExport($report['plants'], $report['issues']),
            'rekap-kualitas-data-haris-' . now()->format('Ymd-His') . '.xlsx',
        );
    }

    /** @return array{total: int, issues: Collection<int, array<string, mixed>>, plants: Collection<int, array<string, mixed>>} */
    private function report(HarisDataQualityService $harisDataQualityService): array
    {
        return Cache::remember(self::CACHE_KEY, now()->addMinutes(10), fn (): array => $harisDataQualityService->inspect());
    }
}
