@props(['url', 'label' => 'Dokumen pembelajaran'])

<div x-data="documentCarousel(@js($url))" class="overflow-hidden rounded-xl border border-gray-200 bg-gray-50 dark:border-gray-700 dark:bg-gray-900" data-document-carousel>
    <div x-ref="stage" @touchstart.passive="touchStart = $event.changedTouches[0]?.screenX ?? null" @touchend="endTouch($event)" class="relative flex min-h-64 items-center justify-center overflow-hidden bg-white p-4 dark:bg-gray-950 sm:p-6">
        <canvas x-ref="canvas" x-show="!loading && !error && !nativeViewer" x-cloak class="max-w-full rounded-sm shadow-sm"></canvas>
        <div x-show="nativeViewer" x-cloak class="h-[42rem] w-full overflow-hidden rounded-lg border border-gray-200 bg-white dark:border-gray-700 dark:bg-gray-950">
            <iframe x-bind:src="url" class="h-full w-full" title="{{ $label }}" loading="lazy"></iframe>
        </div>
        <div x-show="loading" class="flex flex-col items-center gap-3 text-sm font-medium text-gray-500 dark:text-gray-400">
            <span class="h-8 w-8 animate-spin rounded-full border-2 border-brand-light border-t-transparent"></span>
            Memuat halaman dokumen...
        </div>
        <div x-show="error" x-cloak class="flex max-w-sm flex-col items-center gap-3 text-center text-sm text-red-700 dark:text-red-300">
            <x-icon name="close-circle" class="h-10 w-10 text-red-600" />
            <span x-text="error"></span>
        </div>
    </div>

    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-gray-200 bg-gray-50 px-4 py-3 dark:border-gray-700 dark:bg-gray-900">
        <div x-show="!nativeViewer" class="flex items-center gap-2">
            <x-button type="button" variant="outline" size="sm" @click="previous()" x-bind:disabled="page <= 1 || loading" aria-label="Halaman sebelumnya">
                <x-icon name="chevron-left" class="h-4 w-4" />Sebelumnya
            </x-button>
            <x-button type="button" variant="outline" size="sm" @click="next()" x-bind:disabled="page >= totalPages || loading" aria-label="Halaman berikutnya">
                Berikutnya<x-icon name="chevron-right" class="h-4 w-4" />
            </x-button>
        </div>
        <p class="text-xs font-semibold text-gray-600 dark:text-gray-300" x-show="totalPages && !nativeViewer" x-cloak>
            <span x-text="page"></span> / <span x-text="totalPages"></span>
        </p>
        <x-button :href="$url" target="_blank" rel="noopener" variant="ghost" size="sm">Buka di tab baru <x-icon name="arrow" class="h-4 w-4" /></x-button>
    </div>
    <p x-show="!nativeViewer" class="border-t border-gray-200 px-4 py-2 text-center text-xs text-gray-500 dark:border-gray-700 dark:text-gray-400">Geser ke kiri atau kanan pada layar sentuh untuk berpindah halaman.</p>
    <p x-show="nativeViewer" x-cloak class="border-t border-gray-200 px-4 py-2 text-center text-xs text-gray-500 dark:border-gray-700 dark:text-gray-400">Dokumen ditampilkan dengan pembaca bawaan browser.</p>
</div>
