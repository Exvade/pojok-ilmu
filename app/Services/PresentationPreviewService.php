<?php

namespace App\Services;

use App\Models\TrainingMaterial;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class PresentationPreviewService
{
    public function generate(TrainingMaterial $material): ?string
    {
        if ($material->tipe_media !== 'pptx' || blank($material->media_url)) {
            return null;
        }

        if (filled($material->preview_url)) {
            return $material->preview_url;
        }

        $sourcePath = $this->sourcePath($material->media_url);
        $previewDirectory = 'materials/previews';
        $outputDirectory = Storage::disk('public')->path($previewDirectory);
        File::ensureDirectoryExists($outputDirectory);

        $result = Process::timeout(90)->run([
            $this->binaryPath(),
            '--headless',
            '--convert-to',
            'pdf:impress_pdf_Export',
            '--outdir',
            $outputDirectory,
            $sourcePath,
        ]);
        $previewPath = $previewDirectory . '/' . pathinfo($sourcePath, PATHINFO_FILENAME) . '.pdf';

        if ($result->failed() || ! Storage::disk('public')->exists($previewPath)) {
            throw new RuntimeException('Presentasi tidak dapat dikonversi menjadi PDF untuk pratinjau.');
        }

        $previewUrl = Storage::url($previewPath);
        $material->update(['preview_url' => $previewUrl]);

        return $previewUrl;
    }

    private function sourcePath(string $mediaUrl): string
    {
        $path = parse_url($mediaUrl, PHP_URL_PATH) ?? $mediaUrl;
        $relativePath = ltrim(str_replace('/storage/', '', $path), '/');

        if (! str_starts_with($path, '/storage/') || ! Storage::disk('public')->exists($relativePath)) {
            throw new RuntimeException('Berkas presentasi untuk pratinjau tidak ditemukan.');
        }

        return Storage::disk('public')->path($relativePath);
    }

    private function binaryPath(): string
    {
        $path = 'C:\\Program Files\\LibreOffice\\program\\soffice.exe';

        if (! File::exists($path)) {
            throw new RuntimeException('LibreOffice belum tersedia untuk membuat pratinjau presentasi.');
        }

        return $path;
    }
}
