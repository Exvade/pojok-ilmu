@extends('layouts.app')

@section('title', 'Training & materi - Pojok Ilmu MWT')

@section('content')


<div class="page-shell" x-data>
    {{-- Legacy framework form retained temporarily for historical references.
    
    <!-- Page Header -->
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div>
            <h1 class="page-title">Kurikulum & modul</h1>
            <p class="text-sm text-gray-500 dark:text-gray-400">Susun pelatihan mandiri sebagai syarat kelulusan pada level framework.</p>
        </div>
        <div class="flex flex-wrap gap-2"><x-button :href="route('admin.imports.create', 'materials')" variant="outline" size="md">Impor materi</x-button><x-button :href="route('admin.imports.create', 'trainings')" variant="secondary" size="md">Impor sub-course</x-button><x-button @click="$dispatch('open-modal', 'add-training-modal')" variant="primary" size="md">Tambah pelatihan</x-button></div>
    </div>

    <div class="grid gap-4 rounded-lg border border-gray-200 bg-white p-5 dark:border-gray-700 dark:bg-gray-800 md:grid-cols-3">
        @foreach(['Masukkan ke level framework' => 'Training menjadi salah satu syarat lulus pada level tersebut.', 'Isi materi pembelajaran' => 'Tambahkan teks, video, gambar, atau PDF.', 'Siapkan evaluasi' => 'Susun pre-test, post-test, assessment, dan OJT bila diperlukan.'] as $label => $hint)
            <div class="flex gap-3"><span class="flex h-7 w-7 shrink-0 items-center justify-center rounded bg-green-50 text-xs font-semibold text-brand-dark dark:bg-green-950 dark:text-green-300">{{ $loop->iteration }}</span><div><p class="text-sm font-semibold">{{ $label }}</p><p class="mt-1 text-xs leading-5 text-gray-500">{{ $hint }}</p></div></div>
        @endforeach
    </div>
    <!-- Training List Cards -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
        @forelse($trainings as $tr)
            <x-card class="hover:shadow-none transition-all duration-300 flex flex-col justify-between">
                <x-slot name="header">
                    <div class="flex items-center justify-between">
                        <span class="px-2.5 py-1 text-xs font-mono font-bold rounded-lg bg-green-100 dark:bg-green-950/60 text-brand-dark dark:text-green-400">
                            {{ $tr->kode_training }}
                        </span>
                        <span class="px-2.5 py-1 text-xs font-bold rounded-lg bg-blue-100 dark:bg-blue-950/60 text-blue-700 dark:text-blue-300">
                            Syarat Level {{ $tr->level }}
                        </span>
                    </div>
                </x-slot>

                <div class="space-y-3">
                    <h3 class="font-bold font-heading text-lg text-gray-900 dark:text-gray-100 leading-snug">{{ $tr->judul }}</h3>
                    <p class="text-xs text-gray-500 dark:text-gray-400 line-clamp-2">{{ $tr->deskripsi ?? 'Tidak ada deskripsi' }}</p>
                    
                    <div class="flex items-center gap-4 text-xs font-semibold text-gray-600 dark:text-gray-300 pt-2 border-t border-gray-100 dark:border-gray-700">
                        <div>
                            <span class="text-gray-400">Skill:</span> {{ $tr->skill?->nama_skill ?? 'Kompetensi diarsipkan' }}
                        </div>
                    </div>
                    @if($tr->framework)<p class="text-xs text-gray-500">Masuk struktur: <strong>{{ $tr->framework->nama }}</strong></p>@else<p class="text-xs text-amber-700 dark:text-amber-300">Belum dimasukkan ke struktur leveling.</p>@endif
                    @if($tr->requires_ojt)<span class="inline-flex rounded-md bg-purple-50 px-2 py-1 text-xs font-semibold text-purple-700 dark:bg-purple-950 dark:text-purple-300">Memerlukan OJT</span>@endif

                    <div class="flex items-center justify-between text-xs text-gray-500 pt-1">
                        <div>Materi: <strong>{{ $tr->materials->count() }} Modul</strong></div>
                        <div>Nilai kelulusan: <strong>{{ $tr->passing_grade }}%</strong></div>
                    </div>
                </div>

                <x-slot name="footer">
                    <div class="flex items-center justify-between pt-2">
                        <a href="{{ route('admin.trainings.show', $tr->id) }}" class="inline-flex items-center text-xs font-bold text-brand-dark dark:text-green-400 hover:underline">
                            Kelola materi <x-icon name="arrow" class="h-4 w-4" />
                        </a>
                        <form action="{{ route('admin.trainings.destroy', $tr->id) }}" method="POST" data-confirm="Hapus program training ini?">
                            @csrf
                            @method('DELETE')
                            <x-button type="submit" variant="ghost" size="sm" class="text-red-600" aria-label="Hapus" title="Hapus"><x-icon name="trash" class="h-4 w-4" /></x-button>
                        </form>
                    </div>
                </x-slot>
            </x-card>
        @empty
            <div class="col-span-full">
                <x-empty-state title="Belum ada pelatihan" description="Klik tombol Tambah pelatihan untuk menambahkan modul." />
            </div>
        @endforelse
    </div>

    <!-- Modal Simpan pelatihan Baru -->
    <x-modal name="add-training-modal" :show="$errors->any() && old('_modal') === 'add-training-modal'" title="Tambah pelatihan">
        <form action="{{ route('admin.trainings.store') }}" method="POST" class="space-y-4" x-data="{ participantPickerOpen: false }">
            @csrf
            <input type="hidden" name="_modal" value="add-training-modal">
            <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1" for="add-training-modal-kode_training">Kode Training</label>
                <x-input type="text" name="kode_training" placeholder="MISAL: TRN-KZN-L1" required class="uppercase" id="add-training-modal-kode_training" />
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1" for="add-training-modal-framework_id">Masuk ke jalur kompetensi</label>
                <x-select name="framework_id" id="add-training-modal-framework_id">
                    <option value="">-- Pelatihan mandiri, belum masuk struktur --</option>
                    @foreach($frameworks as $framework)<option value="{{ $framework->id }}">{{ $framework->departemen }} — {{ $framework->nama }}</option>@endforeach
                </x-select>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1" for="add-training-modal-skill_id">Kompetensi terkait</label>
                <x-select name="skill_id" required id="add-training-modal-skill_id">
                    <option value="">-- Pilih Skill --</option>
                    @foreach($skills as $sk)
                        <option value="{{ $sk->id }}">{{ $sk->kode_skill }} - {{ $sk->nama_skill }}</option>
                    @endforeach
                </x-select>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1" for="add-training-modal-level">Syarat kelulusan untuk level</label>
                <x-select name="level" required id="add-training-modal-level">
                    <option value="1">Level 1 (Trainee / Pemula)</option>
                    <option value="2">Level 2 (Operator)</option>
                    <option value="3">Level 3 (Senior Operator)</option>
                </x-select>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1" for="add-training-modal-judul">Judul Training</label>
                <x-input type="text" name="judul" placeholder="MISAL: Modul 1: Konsep Dasar Kaizen & Eliminasi Waste" required id="add-training-modal-judul" />
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1" for="add-training-modal-deskripsi">Deskripsi Ringkas</label>
                <x-textarea name="deskripsi" rows="3" placeholder="Ringkasan isi pelatihan..." id="add-training-modal-deskripsi"></x-textarea>
            </div>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1" for="add-training-modal-passing_grade">Nilai kelulusan (%)</label>
                    <x-input type="number" name="passing_grade" value="80" min="50" max="100" required id="add-training-modal-passing_grade" />
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1" for="add-training-modal-max_retries">Batas percobaan</label>
                    <x-input type="number" name="max_retries" value="3" min="1" required id="add-training-modal-max_retries" />
                </div>
            </div>
            <label class="flex items-start gap-3 rounded-md border border-purple-200 bg-purple-50 p-3 text-sm text-purple-900 dark:border-purple-900 dark:bg-purple-950/30 dark:text-purple-100">
                <input type="checkbox" name="requires_ojt" value="1" class="mt-0.5">
                <span><strong>Wajib OJT setelah assessment.</strong><br><span class="text-xs">Level baru hanya tercapai setelah assessor menyetujui praktik kerja.</span></span>
            </label>
            <div class="flex justify-end gap-2 pt-4">
                <x-button type="button" @click="$dispatch('close-modal', 'add-training-modal')" variant="outline">Batal</x-button>
                <x-button type="submit" variant="primary">Simpan pelatihan</x-button>
            </div>
        </form>
    </x-modal>
    --}}

    <div class="flex flex-col gap-4 xl:flex-row xl:items-end xl:justify-between">
        <div class="min-w-0">
            <p class="text-xs font-semibold uppercase tracking-wider text-brand-dark dark:text-green-400">Pengaturan training</p>
            <h1 class="page-title">Training & materi</h1>
            <p class="page-description">Atur level, isi materi, lalu tugaskan manpower yang perlu mempelajari setiap training.</p>
        </div>
        <div class="flex flex-wrap gap-2 xl:shrink-0 xl:flex-nowrap">
            @if(auth()->user()->canManageCurriculum() || auth()->user()->canManageTraining())
                <div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape="open = false">
                    <x-button type="button" variant="outline" @click="open = !open" x-bind:aria-expanded="open.toString()"><x-icon name="download" class="h-4 w-4" />Impor<x-icon name="chevron-down" class="h-4 w-4" /></x-button>
                    <div x-show="open" x-cloak class="absolute left-0 z-20 mt-1 w-48 rounded-lg border border-gray-200 bg-white p-1 shadow-lg dark:border-gray-700 dark:bg-gray-800 xl:left-auto xl:right-0">
                        @if(auth()->user()->canManageCurriculum())
                            <a href="{{ route('admin.imports.create', 'trainings') }}" class="block rounded-md px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100 dark:text-gray-200 dark:hover:bg-gray-700">Impor training</a>
                            <a href="{{ route('admin.imports.create', 'materials') }}" class="block rounded-md px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100 dark:text-gray-200 dark:hover:bg-gray-700">Impor materi</a>
                        @endif
                        @if(auth()->user()->canManageTraining())
                            <a href="{{ route('admin.trainings.participants.import') }}" class="block rounded-md px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100 dark:text-gray-200 dark:hover:bg-gray-700">Impor peserta</a>
                        @endif
                    </div>
                </div>
            @endif
            @if(auth()->user()->canManageCurriculum())
                <div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape="open = false">
                    <x-button type="button" variant="outline" @click="open = !open" x-bind:aria-expanded="open.toString()"><x-icon name="clipboard" class="h-4 w-4" />Cek data<x-icon name="chevron-down" class="h-4 w-4" /></x-button>
                    <div x-show="open" x-cloak class="absolute left-0 z-20 mt-1 w-56 rounded-lg border border-gray-200 bg-white p-1 shadow-lg dark:border-gray-700 dark:bg-gray-800 xl:left-auto xl:right-0">
                            <a href="{{ route('admin.training-audit.index') }}" class="block rounded-md px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100 dark:text-gray-200 dark:hover:bg-gray-700">Audit master training</a>
                            <a href="{{ route('admin.s2s-product-mapping-audit.index') }}" class="block rounded-md px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100 dark:text-gray-200 dark:hover:bg-gray-700">Audit mapping Produk S2S</a>
                    </div>
                </div>
            @endif
            @if(auth()->user()->canManageCurriculum())<x-button @click="$dispatch('open-modal', 'add-product-modal')"><x-icon name="plus" class="h-4 w-4" />Tambah training</x-button>@endif
        </div>
    </div>

    <details class="rounded-lg border border-gray-200 bg-white px-4 py-3 dark:border-gray-700 dark:bg-gray-800">
        <summary class="cursor-pointer text-sm font-semibold text-gray-700 dark:text-gray-200">Cara membuat training (3 langkah)</summary>
        <div class="mt-4 grid gap-5 md:grid-cols-3">
            <div class="flex gap-3"><span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-md bg-green-100 text-xs font-bold text-brand-dark dark:bg-green-950 dark:text-green-300">1</span><div><p class="text-sm font-semibold">Buat training</p><p class="mt-1 text-xs leading-5 text-gray-500">Contoh: BOX BATTERY berada pada Level 1.</p></div></div>
            <div class="flex gap-3"><span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-md bg-green-100 text-xs font-bold text-brand-dark dark:bg-green-950 dark:text-green-300">2</span><div><p class="text-sm font-semibold">Isi training</p><p class="mt-1 text-xs leading-5 text-gray-500">Tambahkan pre-test, materi, dan post-test.</p></div></div>
            <div class="flex gap-3"><span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-md bg-green-100 text-xs font-bold text-brand-dark dark:bg-green-950 dark:text-green-300">3</span><div><p class="text-sm font-semibold">Pilih peserta</p><p class="mt-1 text-xs leading-5 text-gray-500">Tentukan peserta saat membuat training atau lewat tombol Kelola peserta.</p></div></div>
        </div>
    </details>

    <div class="flex flex-col gap-3 xl:flex-row xl:items-center xl:justify-between">
        <div class="flex flex-wrap items-center gap-2" aria-label="Filter kesiapan training">
            <a href="{{ route('admin.trainings.index', array_filter(['search' => $search])) }}" @class(['inline-flex min-h-9 items-center gap-2 rounded-full border px-3.5 text-sm font-semibold transition', 'border-brand-dark bg-brand-dark text-white' => ! $showNotReadyOnly, 'border-gray-200 bg-white text-gray-700 hover:border-gray-300 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200' => $showNotReadyOnly])>Semua training <span class="text-xs opacity-80">{{ $totalTrainingCount }}</span></a>
            <a href="{{ route('admin.trainings.index', array_filter(['kesiapan' => 'belum-siap', 'search' => $search])) }}" @class(['inline-flex min-h-9 items-center gap-2 rounded-full border px-3.5 text-sm font-semibold transition', 'border-amber-600 bg-amber-600 text-white' => $showNotReadyOnly, 'border-amber-200 bg-amber-50 text-amber-800 hover:border-amber-300 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200' => ! $showNotReadyOnly])>Belum siap <span class="text-xs opacity-80">{{ $notReadyCount }}</span></a>
            <p class="text-xs text-gray-500">Training siap bila sudah punya materi dan post-test berisi soal.</p>
        </div>
        <form action="{{ route('admin.trainings.index') }}" method="GET" data-auto-search class="flex w-full gap-2 sm:w-auto">
            @if($showNotReadyOnly)<input type="hidden" name="kesiapan" value="belum-siap">@endif
            <select name="proses" class="min-h-10 rounded-lg border border-gray-300 bg-white px-3 text-sm text-gray-900 focus:border-brand-dark focus:ring-brand-light dark:border-gray-600 dark:bg-gray-800 dark:text-gray-100 sm:w-44" aria-label="Filter tahap training" onchange="this.form.requestSubmit()">
                <option value="">Semua tahap</option>
                @foreach(\App\Models\Training::STAGES as $stageKey => $stage)<option value="{{ $stageKey }}" @selected($stageFilter === $stageKey)>{{ $stage['label'] }}</option>@endforeach
                <option value="tanpa" @selected($stageFilter === 'tanpa')>Tanpa tahap</option>
            </select>
            <div class="relative min-w-0 flex-1 sm:w-80">
                <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" />
                <x-input type="search" name="search" :value="$search" class="pl-10" placeholder="Cari kode, judul, atau departemen..." aria-label="Cari training" />
            </div>
            @if($search !== '')<x-button :href="route('admin.trainings.index', array_filter(['kesiapan' => $showNotReadyOnly ? 'belum-siap' : null]))" variant="outline" size="sm" aria-label="Hapus pencarian" title="Hapus pencarian"><x-icon name="close" class="h-4 w-4" /></x-button>@endif
        </form>
    </div>

    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        @forelse($trainingGroups as $trainingGroup)
            @if($trainingGroup['is_stage_group'])
                <div class="md:col-span-2 xl:col-span-3 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-blue-200 bg-blue-50 px-4 py-3 dark:border-blue-900 dark:bg-blue-950/30" data-training-group="{{ $trainingGroup['key'] }}">
                    <div><p class="text-sm font-semibold text-blue-900 dark:text-blue-100">{{ $trainingGroup['title'] }}</p><p class="mt-0.5 text-xs text-blue-800 dark:text-blue-200"><span class="font-mono">{{ $trainingGroup['key'] }}</span> · {{ $trainingGroup['members']->count() }} tahap: {{ $trainingGroup['members']->map(fn ($member) => $member->stageLabel())->implode(', ') }} · {{ $trainingGroup['members']->sum('enrollments_count') }} penugasan</p></div>
                    @if(auth()->user()->canManageTraining())<x-button :href="route('admin.trainings.group-participants.edit', $trainingGroup['key'])" variant="outline" size="sm"><x-icon name="user" class="h-4 w-4" />Tugaskan massal</x-button>@endif
                </div>
            @endif
            @foreach($trainingGroup['members'] as $training)
            @php($trainingDepartments = $training->departmentList())
            @php($readinessIssues = $training->readinessIssues())
            <x-card class="flex flex-col" bodyClass="flex flex-1 flex-col p-5" data-training-card="{{ $training->kode_training }}">
                <div class="flex items-center justify-between gap-3 text-xs">
                    <p class="min-w-0 truncate text-gray-500"><span class="font-mono font-semibold text-brand-dark dark:text-green-400">{{ $training->kode_training }}</span> · Level {{ $training->level }}@if($training->stageLabel()) · <span data-stage-badge>Tahap {{ $training->stageLabel() }}</span>@endif</p>
                    @if($readinessIssues !== [])<span class="inline-flex shrink-0 items-center gap-1.5 font-semibold text-amber-700 dark:text-amber-300" data-training-not-ready><span class="h-2 w-2 rounded-full bg-amber-500"></span>Belum siap</span>@else<span class="inline-flex shrink-0 items-center gap-1.5 font-semibold text-green-700 dark:text-green-300"><span class="h-2 w-2 rounded-full bg-green-500"></span>Siap</span>@endif
                </div>
                <h2 class="mt-2 text-base font-semibold leading-snug">{{ $training->judul }}</h2>
                <p class="mt-1 text-xs text-gray-500" title="{{ $training->departmentLabel() }}">{{ count($trainingDepartments) === 0 ? 'Semua departemen' : (count($trainingDepartments) === 1 ? $trainingDepartments[0] : count($trainingDepartments) . ' departemen') }} · {{ $training->enrollments_count }} peserta</p>
                <p class="mt-1 truncate text-xs text-gray-500" title="{{ $training->s2sProducts->pluck('kode_part')->implode(', ') }}">{{ $training->s2sProducts->isEmpty() ? 'Belum dihubungkan ke produk S2S' : 'Produk: ' . $training->s2sProducts->pluck('kode_part')->implode(', ') }}</p>
                @php($missing = 'bg-amber-50 text-amber-800 dark:bg-amber-950/40 dark:text-amber-200')
                @php($done = 'bg-green-50 text-green-800 dark:bg-green-950/40 dark:text-green-200')
                @php($postTestIssue = collect($readinessIssues)->first(fn ($issue) => str_starts_with($issue, 'Post-test')))
                <ul class="mt-4 flex flex-wrap gap-1.5 text-xs font-medium" aria-label="Kelengkapan isi training">
                    <li class="rounded-md px-2 py-1 {{ $training->materials->isEmpty() ? $missing : $done }}">{{ $training->materials->isEmpty() ? 'Belum ada materi' : '✓ ' . $training->materials->count() . ' materi' }}</li>
                    <li class="rounded-md px-2 py-1 {{ $postTestIssue ? $missing : $done }}">{{ $postTestIssue ?: '✓ Post-test' }}</li>
                    <li class="rounded-md px-2 py-1 {{ $training->preTest ? $done : 'bg-gray-100 text-gray-500 dark:bg-gray-700 dark:text-gray-300' }}">{{ $training->preTest ? '✓ Pre-test' : 'Tanpa pre-test' }}</li>
                </ul>
                @if($readinessIssues !== [] && $training->enrollments_count > 0)<p class="mt-2 text-xs text-amber-700 dark:text-amber-300">Peserta belum bisa memulai training ini.</p>@endif
                <div class="mt-auto flex items-center gap-2 pt-5">
                    @if(auth()->user()->canManageCurriculum())<x-button :href="route('admin.trainings.show', $training->id)" variant="secondary" size="sm" class="flex-1">Isi materi & soal <x-icon name="arrow" class="h-4 w-4" /></x-button>@endif
                    @if(auth()->user()->canManageTraining())<x-button :href="route('admin.trainings.participants.edit', $training)" variant="outline" size="sm">Peserta</x-button>@endif
                    @if(auth()->user()->canManageCurriculum())
                        <div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape="open = false">
                            <x-button type="button" variant="ghost" size="sm" @click="open = !open" x-bind:aria-expanded="open.toString()" aria-label="Aksi lain" title="Aksi lain"><span class="text-lg leading-none">⋯</span></x-button>
                            <div x-show="open" x-cloak class="absolute bottom-full right-0 z-20 mb-1 w-44 rounded-lg border border-gray-200 bg-white p-1 shadow-lg dark:border-gray-700 dark:bg-gray-800">
                                <button type="button" class="flex w-full items-center gap-2 rounded-md px-3 py-2 text-left text-sm font-medium text-gray-700 hover:bg-gray-100 dark:text-gray-200 dark:hover:bg-gray-700" @click="open = false; $dispatch('open-modal', 'edit-training-{{ $training->id }}')"><x-icon name="pencil" class="h-4 w-4" />Ubah training</button>
                                <form action="{{ route('admin.trainings.destroy', $training->id) }}" method="POST" data-confirm="Hapus training ini?">@csrf @method('DELETE')<button type="submit" class="flex w-full items-center gap-2 rounded-md px-3 py-2 text-left text-sm font-medium text-red-600 hover:bg-red-50 dark:hover:bg-red-950/40"><x-icon name="trash" class="h-4 w-4" />Hapus training</button></form>
                            </div>
                        </div>
                    @endif
                </div>
            </x-card>
            <x-modal name="edit-training-{{ $training->id }}" :show="($errors->any() && old('_modal') === 'edit-training-'.$training->id) || request('edit') === $training->id" title="Ubah training" maxWidth="xl">
                <form action="{{ route('admin.trainings.update', $training->id) }}" method="POST" class="space-y-4">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="_modal" value="edit-training-{{ $training->id }}">
                    <div class="grid gap-4 sm:grid-cols-2"><div><label class="mb-1 block text-sm font-medium" for="edit-{{ $training->id }}-kode">Kode training</label><x-input id="edit-{{ $training->id }}-kode" name="kode_training" :value="$training->kode_training" required class="uppercase" /></div><div><label class="mb-1 block text-sm font-medium" for="edit-{{ $training->id }}-departemen">Departemen</label><x-select-menu id="edit-{{ $training->id }}-departemen" name="departemens" :options="['__all__' => 'Semua departemen (training umum)'] + $departments->mapWithKeys(fn ($department) => [$department => $department])->all()" :selected="$training->departmentList()" placeholder="Pilih departemen" multiple /><p class="mt-1.5 text-xs text-gray-500">Pilih satu atau beberapa departemen. Gunakan opsi semua departemen untuk training umum.</p></div></div>
                    <div class="grid gap-4 sm:grid-cols-2"><div><label class="mb-1 block text-sm font-medium" for="edit-{{ $training->id }}-judul">Nama training</label><x-input id="edit-{{ $training->id }}-judul" name="judul" :value="$training->judul" required /></div><div><label class="mb-1 block text-sm font-medium" for="edit-{{ $training->id }}-level">Level training</label><x-select-menu id="edit-{{ $training->id }}-level" name="level" :options="[1 => 'Level 1', 2 => 'Level 2', 3 => 'Level 3']" :selected="$training->level" placeholder="Pilih level" /></div></div>
                    <div><label class="mb-1 block text-sm font-medium" for="edit-{{ $training->id }}-produk">Produk S2S terkait</label><x-select-menu id="edit-{{ $training->id }}-produk" name="s2s_product_ids" :options="$productOptions" :selected="$training->s2sProducts->pluck('id')->all()" placeholder="Pilih produk yang dikuasai melalui training ini" searchPlaceholder="Cari kode atau nama produk..." emptyMessage="Produk tidak ditemukan." multiple /><p class="mt-1.5 text-xs text-gray-500">Boleh dikosongkan untuk training umum. Kode part akan dipakai saat capaian kompetensi dikirim ke S2S.</p></div>
                    <div><label class="mb-1 block text-sm font-medium" for="edit-{{ $training->id }}-proses">Tahap proses</label><select id="edit-{{ $training->id }}-proses" name="proses" class="min-h-10 rounded-lg border border-gray-300 bg-white px-3 text-sm text-gray-900 focus:border-brand-dark focus:ring-brand-light dark:border-gray-600 dark:bg-gray-800 dark:text-gray-100 w-full sm:max-w-[14rem]"><option value="">Tanpa tahap</option>@foreach(\App\Models\Training::STAGES as $stageKey => $stage)<option value="{{ $stageKey }}" @selected((old('_modal') === 'edit-training-'.$training->id ? old('proses') : $training->proses) === $stageKey)>{{ $stage['label'] }}</option>@endforeach</select></div>
                    <label class="flex items-start gap-2.5 rounded-lg border border-gray-200 p-3 text-sm dark:border-gray-700" for="edit-{{ $training->id }}-umum"><input type="checkbox" id="edit-{{ $training->id }}-umum" name="is_general" value="1" @checked(old('_modal') === 'edit-training-'.$training->id ? old('is_general') : $training->is_general) class="mt-0.5 rounded border-gray-300 text-brand-dark focus:ring-brand-light"><span><span class="font-medium">Training umum (tanpa produk)</span><span class="mt-0.5 block text-xs text-gray-500">Contoh: Budaya Kerja 5R. Produk S2S yang dipilih akan dikosongkan dan training tidak dihitung sebagai belum dipetakan.</span></span></label>
                    <div><label class="mb-1 block text-sm font-medium" for="edit-{{ $training->id }}-deskripsi">Keterangan training</label><x-textarea id="edit-{{ $training->id }}-deskripsi" name="deskripsi" rows="3">{{ $training->deskripsi }}</x-textarea></div>
                    <div class="grid gap-4 sm:grid-cols-2"><div><label class="mb-1 block text-sm font-medium" for="edit-{{ $training->id }}-nilai">Nilai lulus post-test</label><x-input id="edit-{{ $training->id }}-nilai" type="number" name="passing_grade" :value="$training->passing_grade" min="50" max="100" required /></div><div><label class="mb-1 block text-sm font-medium" for="edit-{{ $training->id }}-percobaan">Batas percobaan</label><x-input id="edit-{{ $training->id }}-percobaan" type="number" name="max_retries" :value="$training->max_retries" min="1" required /></div></div>
                    <div><label class="mb-1 block text-sm font-medium" for="edit-{{ $training->id }}-acceptance">Acceptance level</label><x-input id="edit-{{ $training->id }}-acceptance" type="number" name="acceptance_level" :value="old('_modal') === 'edit-training-'.$training->id ? old('acceptance_level', $training->acceptance_level) : $training->acceptance_level" min="2" max="4" required class="sm:max-w-[12rem]" /><p class="mt-1.5 text-xs text-gray-500">Level kompetensi minimal agar manpower dinyatakan kompeten. Bawaan 2, bisa dinaikkan hingga 4.</p>@if(old('_modal') === 'edit-training-'.$training->id)@error('acceptance_level')<p class="mt-1.5 text-xs font-medium text-red-600">{{ $message }}</p>@enderror @endif</div>
                    <div class="flex justify-end gap-2 pt-2"><x-button type="button" variant="outline" @click="$dispatch('close-modal', 'edit-training-{{ $training->id }}')"><x-icon name="close" class="h-4 w-4" />Batal</x-button><x-button type="submit"><x-icon name="save" class="h-4 w-4" />Simpan perubahan</x-button></div>
                </form>
            </x-modal>
            @endforeach
        @empty
            <div class="md:col-span-2 xl:col-span-3">@if($search !== '')<x-empty-state title="Training tidak ditemukan" description="Coba gunakan kata kunci dari kode, judul, atau departemen training." />@elseif($showNotReadyOnly)<x-empty-state title="Semua training sudah siap" description="Setiap training sudah memiliki materi dan post-test berisi soal." />@else<x-empty-state title="Belum ada training" description="Tambahkan training pertama untuk memulai penyusunan materi." />@endif</div>
        @endforelse
    </div>

    @if(auth()->user()->canManageCurriculum())
    <x-modal name="add-product-modal" :show="$errors->any() && old('_modal') === 'add-product-modal'" title="Tambah training" maxWidth="xl">
        <form action="{{ route('admin.trainings.store') }}" method="POST" class="space-y-4" x-data="{ participantPickerOpen: false }">
            @csrf
            <input type="hidden" name="_modal" value="add-product-modal">
            <div class="grid gap-4 sm:grid-cols-2"><div><label class="mb-1 block text-sm font-medium" for="kode_training">Kode training</label><x-input id="kode_training" name="kode_training" placeholder="Contoh: TRN-BOX-01" required class="uppercase" /></div><div><label class="mb-1 block text-sm font-medium" for="departemen">Departemen</label><x-select-menu id="departemen" name="departemens" :options="['__all__' => 'Semua departemen (training umum)'] + $departments->mapWithKeys(fn ($department) => [$department => $department])->all()" placeholder="Pilih departemen" multiple /><p class="mt-1.5 text-xs text-gray-500">Bisa memilih beberapa departemen atau semua departemen untuk training umum.</p></div></div>
            <div class="grid gap-4 sm:grid-cols-2"><div><label class="mb-1 block text-sm font-medium" for="judul">Nama training</label><x-input id="judul" name="judul" placeholder="Contoh: BOX BATTERY" required /></div><div><label class="mb-1 block text-sm font-medium" for="level">Level training</label><x-select-menu id="level" name="level" :options="[1 => 'Level 1', 2 => 'Level 2', 3 => 'Level 3']" selected="1" placeholder="Pilih level" /></div></div>
            <div><label class="mb-1 block text-sm font-medium" for="produk-s2s">Produk S2S terkait</label><x-select-menu id="produk-s2s" name="s2s_product_ids" :options="$productOptions" placeholder="Pilih produk yang dikuasai melalui training ini" searchPlaceholder="Cari kode atau nama produk..." emptyMessage="Produk tidak ditemukan." multiple /><p class="mt-1.5 text-xs text-gray-500">Boleh dikosongkan untuk training umum seperti 5R. Sinkronkan produk S2S lebih dahulu jika pilihan belum tersedia.</p></div>
            <label class="flex items-start gap-2.5 rounded-lg border border-gray-200 p-3 text-sm dark:border-gray-700" for="is_general"><input type="checkbox" id="is_general" name="is_general" value="1" @checked(old('is_general')) class="mt-0.5 rounded border-gray-300 text-brand-dark focus:ring-brand-light"><span><span class="font-medium">Training umum (tanpa produk)</span><span class="mt-0.5 block text-xs text-gray-500">Contoh: Budaya Kerja 5R. Produk S2S yang dipilih akan dikosongkan dan training tidak dihitung sebagai belum dipetakan.</span></span></label>
            <fieldset class="rounded-lg border border-gray-200 p-4 dark:border-gray-700">
                <legend class="px-1 text-sm font-semibold">Tahap proses <span class="font-normal text-gray-500">(opsional)</span></legend>
                <p class="text-xs text-gray-500">Kosongkan untuk training tanpa tahapan, misalnya Kaizen. Bila dipilih, satu training dibuat untuk tiap tahap dengan kode berakhiran RCV, PRD, atau FG, dan peserta ditugaskan terpisah per training.</p>
                <div class="mt-3 flex flex-wrap gap-3">
                    @foreach(\App\Models\Training::STAGES as $stageKey => $stage)
                        <label class="flex items-center gap-2 rounded-lg border border-gray-200 px-3 py-2 text-sm font-medium dark:border-gray-700"><input type="checkbox" name="proses[]" value="{{ $stageKey }}" @checked(in_array($stageKey, (array) old('proses', []), true)) class="rounded border-gray-300 text-brand-dark focus:ring-brand-light">{{ $stage['label'] }}</label>
                    @endforeach
                </div>
            </fieldset>
            <div class="rounded-lg border border-gray-200 p-4 dark:border-gray-700"><div class="flex flex-wrap items-center justify-between gap-3"><div><p class="text-sm font-semibold">Peserta awal <span class="font-normal text-gray-500">(opsional)</span></p><p class="mt-1 text-xs text-gray-500">Tambahkan peserta sekarang, atau kelola setelah training dibuat.</p></div><button type="button" @click="participantPickerOpen = !participantPickerOpen" class="inline-flex min-h-10 items-center gap-2 rounded-lg border border-brand-dark px-3.5 py-2 text-sm font-semibold text-brand-dark transition hover:bg-green-50 dark:border-green-400 dark:text-green-300 dark:hover:bg-green-950/40"><x-icon name="user" class="h-4 w-4" /><span x-show="!participantPickerOpen">Tambah peserta</span><span x-show="participantPickerOpen">Selesai memilih</span></button></div><div x-show="participantPickerOpen" x-cloak x-transition class="mt-4 border-t border-gray-100 pt-4 dark:border-gray-700"><x-select-menu id="peserta-awal" name="manpower_ids" :options="$manpowerOptions" placeholder="Cari dan pilih peserta training" searchPlaceholder="Cari nama, NIK, atau departemen..." emptyMessage="Manpower tidak ditemukan." multiple /><p class="mt-2 text-xs text-gray-500">Departemen peserta akan otomatis ditambahkan ke cakupan training. NIK peserta menjadi acuan.</p></div></div>
            <div><label class="mb-1 block text-sm font-medium" for="deskripsi">Keterangan training</label><x-textarea id="deskripsi" name="deskripsi" rows="3" placeholder="Contoh: Training BOX BATTERY untuk lini produksi A."></x-textarea></div>
            <div class="grid gap-4 sm:grid-cols-2"><div><label class="mb-1 block text-sm font-medium" for="passing_grade">Nilai lulus post-test</label><x-input id="passing_grade" type="number" name="passing_grade" value="80" min="50" max="100" required /></div><div><label class="mb-1 block text-sm font-medium" for="max_retries">Batas percobaan</label><x-input id="max_retries" type="number" name="max_retries" value="3" min="1" required /></div></div>
            <div><label class="mb-1 block text-sm font-medium" for="acceptance_level">Acceptance level</label><x-input id="acceptance_level" type="number" name="acceptance_level" :value="old('acceptance_level', 2)" min="2" max="4" required class="sm:max-w-[12rem]" /><p class="mt-1.5 text-xs text-gray-500">Level kompetensi minimal agar manpower dinyatakan kompeten. Bawaan 2, bisa dinaikkan hingga 4.</p>@if(old('_modal') === 'add-product-modal')@error('acceptance_level')<p class="mt-1.5 text-xs font-medium text-red-600">{{ $message }}</p>@enderror @endif</div>
            <div class="rounded-md border border-green-200 bg-green-50 p-3 text-xs leading-5 text-gray-700 dark:border-green-900 dark:bg-green-950/30 dark:text-gray-300">Alur yang dipakai: pre-test, materi, post-test (level kompetensi 1), lalu OJT (level kompetensi 2). Level kompetensi 3–4 belum digunakan.</div>
            <div class="flex justify-end gap-2 pt-2"><x-button type="button" variant="outline" @click="$dispatch('close-modal', 'add-product-modal')"><x-icon name="close" class="h-4 w-4" />Batal</x-button><x-button type="submit"><x-icon name="save" class="h-4 w-4" />Simpan training</x-button></div>
        </form>
    </x-modal>
    @endif
</div>
@endsection
