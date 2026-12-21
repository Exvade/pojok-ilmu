@extends('layouts.app')

@section('title', 'Tugaskan Massal Training - Pojok Ilmu')

@section('content')
<div class="page-shell max-w-5xl" x-data="{
    query: '',
    department: '',
    normalize(value) { return String(value).toLocaleLowerCase('id-ID') },
    matches(value) { return this.normalize(value).includes(this.normalize(this.query)) },
    visibleInputs() { return [...this.$refs.people.querySelectorAll('label')].filter((label) => label.offsetParent !== null).map((label) => label.querySelector('input[type=checkbox]')) },
    selectVisible() { this.visibleInputs().forEach((input) => input.checked = true) },
    clearAll() { this.$refs.people.querySelectorAll('input[type=checkbox]').forEach((input) => input.checked = false) },
}">
    <a href="{{ route('admin.trainings.index') }}" class="mb-4 inline-flex items-center gap-1 text-sm font-semibold text-brand-dark hover:underline">&larr; Kembali ke training</a>
    <div>
        <p class="text-xs font-semibold uppercase tracking-wider text-brand-dark dark:text-green-400">Penugasan massal</p>
        <h1 class="page-title">{{ $trainings->first()->judul ? \Illuminate\Support\Str::chopEnd($trainings->first()->judul, ' - '.$trainings->first()->stageLabel()) : $group }}</h1>
        <p class="page-description"><span class="font-mono">{{ $group }}</span> · Level {{ $trainings->first()->level }} · {{ $trainings->count() }} tahap</p>
    </div>
    <x-card bodyClass="p-5" class="mt-5">
        <form action="{{ route('admin.trainings.group-participants.store', $group) }}" method="POST" class="space-y-5">
            @csrf
            <fieldset>
                <legend class="text-sm font-semibold">1. Pilih tahap yang ditugaskan</legend>
                <p class="mt-1 text-xs text-gray-500">Peserta ditambahkan ke tahap yang dicentang. Peserta yang sudah ditugaskan tidak diubah atau dibatalkan.</p>
                <div class="mt-3 flex flex-wrap gap-3">
                    @foreach($trainings as $training)
                        <label class="flex items-center gap-2 rounded-lg border border-gray-200 px-3 py-2 text-sm font-medium dark:border-gray-700"><input type="checkbox" name="training_ids[]" value="{{ $training->id }}" @checked(in_array($training->id, (array) old('training_ids', []), true)) class="rounded border-gray-300 text-brand-dark focus:ring-brand-light">{{ $training->stageLabel() }} <span class="font-mono text-xs text-gray-500">{{ $training->kode_training }}</span></label>
                    @endforeach
                </div>
                @error('training_ids')<p class="mt-2 text-sm text-red-600">{{ $message }}</p>@enderror
                @error('training_ids.*')<p class="mt-2 text-sm text-red-600">{{ $message }}</p>@enderror
            </fieldset>

            <fieldset>
                <legend class="text-sm font-semibold">2. Pilih peserta</legend>
                <div class="mt-3 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-gray-200 bg-gray-50 p-3 dark:border-gray-700 dark:bg-gray-800">
                    <span class="text-sm text-gray-600 dark:text-gray-300">{{ $manpowers->count() }} manpower aktif tersedia</span>
                    <div class="flex gap-2"><x-button type="button" size="sm" variant="secondary" @click="selectVisible()">Pilih semua yang tampil</x-button><x-button type="button" size="sm" variant="outline" @click="clearAll()">Kosongkan</x-button></div>
                </div>
                <div class="mt-3 grid gap-3 sm:grid-cols-2">
                    <div><label for="participant-search" class="mb-1.5 block text-sm font-medium">Cari peserta</label><x-input id="participant-search" x-model="query" placeholder="Cari nama, NIK, atau bagian..." autocomplete="off" /></div>
                    <div><label for="participant-department" class="mb-1.5 block text-sm font-medium">Departemen</label>
                        <select id="participant-department" x-model="department" class="min-h-10 w-full rounded-lg border border-gray-300 bg-white px-3 text-sm text-gray-900 focus:border-brand-dark focus:ring-brand-light dark:border-gray-600 dark:bg-gray-800 dark:text-gray-100">
                            <option value="">Semua departemen</option>
                            @foreach($departments as $departmentName)<option value="{{ $departmentName }}">{{ $departmentName }}</option>@endforeach
                        </select>
                    </div>
                </div>
                <div x-ref="people" class="mt-3 max-h-[28rem] space-y-2 overflow-y-auto rounded-lg border border-gray-200 p-3 dark:border-gray-700">
                    @forelse($manpowers as $manpower)
                        @php($manpowerDepartment = $manpower->trainingDepartment())
                        @php($doneStages = $trainings->whereIn('id', $enrolledTrainings->get($manpower->id, []))->map(fn ($training) => $training->stageLabel())->implode(', '))
                        @php($searchValue = implode(' ', [$manpower->nama, $manpower->nik, $manpower->bagian, $manpowerDepartment]))
                        <label x-show="matches(@js($searchValue)) && (department === '' || department === @js($manpowerDepartment))" class="flex items-center gap-3 rounded-md p-3 hover:bg-gray-50 dark:hover:bg-gray-800">
                            <input type="checkbox" name="manpower_ids[]" value="{{ $manpower->id }}" @checked(in_array($manpower->id, array_map('intval', (array) old('manpower_ids', [])), true)) class="rounded border-gray-300 text-brand-dark focus:ring-brand-light">
                            <span><span class="block text-sm font-semibold">{{ $manpower->nama }}</span><span class="text-xs text-gray-500">{{ $manpower->nik }} - {{ $manpower->bagian }}{{ $manpowerDepartment ? ' - '.$manpowerDepartment : '' }}@if($doneStages !== '') - Sudah ditugaskan: {{ $doneStages }}@endif</span></span>
                        </label>
                    @empty
                        <p class="p-4 text-center text-sm text-gray-500">Tidak ada manpower aktif yang tersedia.</p>
                    @endforelse
                </div>
                @error('manpower_ids')<p class="mt-2 text-sm text-red-600">{{ $message }}</p>@enderror
                @error('manpower_ids.*')<p class="mt-2 text-sm text-red-600">{{ $message }}</p>@enderror
            </fieldset>

            <div><label for="reason" class="mb-1 block text-sm font-medium">Catatan penugasan <span class="font-normal text-gray-500">(opsional)</span></label><x-textarea id="reason" name="reason" rows="2" placeholder="Contoh: operator Finish Goods lini A.">{{ old('reason') }}</x-textarea></div>
            <div class="flex justify-end"><x-button type="submit"><x-icon name="save" class="h-4 w-4" />Tugaskan peserta</x-button></div>
        </form>
    </x-card>
</div>
@endsection
