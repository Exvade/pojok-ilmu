@extends('layouts.app')

@section('title', $training->judul . ' - Pojok Ilmu MWT')

@section('content')


<div class="page-shell" x-data="{ activeSection: 'materials', openQuestion() { this.$dispatch('open-modal', 'add-question-modal'); } }">
    
    <!-- Back & Header -->
    <div>
        <a href="{{ route('admin.trainings.index') }}" class="text-xs font-bold text-gray-500 hover:text-brand-dark flex items-center gap-1 mb-2">
            &larr; Kembali ke Daftar Training
        </a>
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
                <div class="flex items-center gap-2 flex-wrap">
                    <span class="px-2.5 py-1 text-xs font-mono font-bold rounded-lg bg-green-100 dark:bg-green-950/60 text-brand-dark dark:text-green-400">
                        {{ $training->kode_training }}
                    </span>
                    <span class="px-2.5 py-1 text-xs font-bold rounded-lg bg-blue-100 dark:bg-blue-950/60 text-blue-700 dark:text-blue-300">
                        Level {{ $training->level }}
                    </span>
                </div>
                <h1 class="page-title mt-2">{{ $training->judul }}</h1>
                <p class="text-sm text-gray-500 dark:text-gray-400">{{ $training->departmentLabel() }} &bull; Training Level {{ $training->level }} &bull; Nilai lulus post-test {{ $training->passing_grade }}%</p>
            </div>
            <div class="flex items-center gap-2 flex-wrap">
                <x-button @click="$dispatch('open-modal', 'add-material-modal')" variant="primary" size="md">
                    <x-icon name="plus" class="h-4 w-4" />Tambah materi
                </x-button>
                <x-button :href="route('admin.imports.create', 'questions')" variant="outline" size="md"><x-icon name="download" class="h-4 w-4" />Impor soal</x-button>
            </div>
        </div>
    </div>

    <div class="border-b border-gray-200 dark:border-gray-700">
        <nav class="flex gap-1 overflow-x-auto" aria-label="Bagian pengelolaan sub-course">
            <x-button type="button" variant="ghost" @click="activeSection = 'materials'" class="rounded-b-none border-b-2 px-4" x-bind:class="activeSection === 'materials' ? 'border-brand-dark text-brand-dark dark:border-green-400 dark:text-green-300' : 'border-transparent'">Materi ({{ $training->materials->count() }})</x-button>
            <x-button type="button" variant="ghost" @click="activeSection = 'bank'" class="rounded-b-none border-b-2 px-4" x-bind:class="activeSection === 'bank' ? 'border-brand-dark text-brand-dark dark:border-green-400 dark:text-green-300' : 'border-transparent'">Bank soal ({{ $training->postTest?->questions->count() ?? 0 }})</x-button>
            <x-button type="button" variant="ghost" @click="activeSection = 'settings'" class="rounded-b-none border-b-2 px-4" x-bind:class="activeSection === 'settings' ? 'border-brand-dark text-brand-dark dark:border-green-400 dark:text-green-300' : 'border-transparent'">Pengaturan evaluasi</x-button>
        </nav>
    </div>

    <section x-show="activeSection === 'materials'" x-cloak>
    <x-card>
        <x-slot name="header">
            <h3 class="font-bold font-heading text-lg">Modul Materi Pembelajaran ({{ $training->materials->count() }})</h3>
        </x-slot>

        <div class="space-y-4">
            @forelse($training->materials as $mat)
                <div class="p-4 rounded-lg bg-gray-50 dark:bg-gray-800/50 border border-gray-200 dark:border-gray-700 space-y-3">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-2 flex-wrap">
                            <span class="w-7 h-7 rounded-full bg-brand-dark text-white font-bold text-xs flex items-center justify-center">
                                {{ $mat->urutan }}
                            </span>
                            <h4 class="font-bold text-base text-gray-900 dark:text-gray-100">{{ $mat->judul }}</h4>
                            
                            <span class="px-2 py-0.5 text-[11px] font-semibold rounded-md 
                                {{ $mat->tipe_media === 'video_gdrive' ? 'bg-purple-100 text-purple-700' : '' }}
                                {{ $mat->tipe_media === 'text' ? 'bg-blue-100 text-blue-700' : '' }}
                                {{ $mat->tipe_media === 'image' ? 'bg-green-100 text-green-700' : '' }}
                            ">
                                {{ strtoupper(str_replace('_', ' ', $mat->tipe_media)) }}
                            </span>
                        </div>

                        <form action="{{ route('admin.materials.destroy', $mat->id) }}" method="POST" data-confirm="Hapus materi ini?">
                            @csrf
                            @method('DELETE')
                            <x-button type="submit" variant="ghost" size="sm" class="text-red-600" aria-label="Hapus" title="Hapus"><x-icon name="trash" class="h-4 w-4" /></x-button>
                        </form>
                    </div>

                    @if($mat->konten_teks)
                        <p class="text-xs text-gray-600 dark:text-gray-300 leading-relaxed pl-9">{{ $mat->konten_teks }}</p>
                    @endif

                    <!-- Video Preview (Google Drive / YouTube) -->
                    @if($mat->tipe_media === 'video_gdrive' || $mat->tipe_media === 'video_youtube')
                        <div class="pl-9 pt-2">
                            <div class="relative w-full max-w-xl aspect-video rounded-lg bg-black overflow-hidden shadow-none">
                                <iframe title="Video pembelajaran" loading="lazy" src="{{ $mat->embed_url }}" class="w-full h-full border-0" allow="autoplay" allowfullscreen></iframe>
                            </div>
                        </div>
                    @elseif($mat->tipe_media === 'image' && $mat->media_url)
                        <div class="pl-9 pt-2">
                            <img src="{{ $mat->media_url }}" alt="Media Gambar" class="max-h-48 rounded-lg object-cover shadow-sm border border-gray-200">
                        </div>
                    @elseif($mat->tipe_media === 'pdf' && $mat->media_url)
                        <x-button :href="$mat->media_url" target="_blank" rel="noopener" variant="outline" size="sm">Buka dokumen PDF <x-icon name="arrow" class="h-4 w-4" /></x-button>
                    @elseif($mat->tipe_media === 'pptx' && $mat->presentation_embed_url)
                        <div class="pl-9 pt-2">
                            <div class="max-w-xl overflow-hidden rounded-lg border border-gray-200 bg-white shadow-none dark:border-gray-700 dark:bg-gray-900">
                                <iframe title="Presentasi pembelajaran" loading="lazy" src="{{ $mat->presentation_embed_url }}" class="aspect-video w-full border-0" allowfullscreen></iframe>
                            </div>
                            <x-button :href="$mat->media_url" target="_blank" rel="noopener" variant="outline" size="sm" class="mt-3">Buka di tab baru <x-icon name="arrow" class="h-4 w-4" /></x-button>
                        </div>
                    @endif
                </div>
            @empty
            <x-empty-state title="Belum Ada Materi" description="Tambahkan materi teks, gambar, dokumen, atau video untuk training ini." />
            @endforelse
        </div>
    </x-card>
    </section>

    <section x-show="activeSection === 'settings'" x-cloak>
    <x-card>
        <x-slot name="header"><h3 class="font-bold font-heading text-lg">Pengaturan evaluasi</h3></x-slot>
        @if($training->postTest)
            <div class="rounded-lg border border-green-200 bg-green-50 p-4 dark:border-green-900 dark:bg-green-950/30">
                <p class="font-semibold text-brand-dark dark:text-green-300">Satu bank soal untuk dua tahap evaluasi</p>
                <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">Pre-test dan post-test menggunakan pertanyaan yang sama dari bank soal. Setiap peserta menerima {{ min($training->postTest->question_count, $training->postTest->questions->count()) }} soal acak dari {{ $training->postTest->questions->count() }} soal yang tersedia.</p>
                <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-2 xl:grid-cols-4">
                    <div class="rounded-md bg-white/70 p-3 dark:bg-gray-900/30"><dt class="text-gray-500 dark:text-gray-400">Durasi pre-test</dt><dd class="mt-1 font-bold">{{ $training->preTest?->durasi_menit ?? $training->postTest->durasi_menit }} menit</dd></div>
                    <div class="rounded-md bg-white/70 p-3 dark:bg-gray-900/30"><dt class="text-gray-500 dark:text-gray-400">Durasi post-test</dt><dd class="mt-1 font-bold">{{ $training->postTest->durasi_menit }} menit</dd></div>
                    <div class="rounded-md bg-white/70 p-3 dark:bg-gray-900/30"><dt class="text-gray-500 dark:text-gray-400">Nilai lulus post-test</dt><dd class="mt-1 font-bold">{{ $training->postTest->passing_grade }}%</dd></div>
                    <div class="rounded-md bg-white/70 p-3 dark:bg-gray-900/30"><dt class="text-gray-500 dark:text-gray-400">Batas percobaan</dt><dd class="mt-1 font-bold">{{ $training->postTest->max_retries }} kali</dd></div>
                </dl>
                <div class="mt-4 flex flex-wrap gap-2">
                    <x-button type="button" @click="$dispatch('open-modal', 'edit-evaluation-settings-modal')" variant="primary"><x-icon name="pencil" class="h-4 w-4" />Ubah pengaturan</x-button>
                    <x-button type="button" @click="activeSection = 'bank'" variant="outline">Kelola bank soal</x-button>
                </div>
            </div>
        @else
            <x-empty-state title="Bank soal belum tersedia" description="Tambahkan soal pada tab Bank soal untuk menyiapkan pre-test dan post-test otomatis." />
        @endif
    </x-card>

    @if($training->postTest)
        <x-modal name="edit-evaluation-settings-modal" :show="$errors->any() && old('_modal') === 'edit-evaluation-settings-modal'" title="Ubah pengaturan evaluasi">
            <form action="{{ route('admin.trainings.evaluation-settings.update', $training->id) }}" method="POST" class="space-y-4">
                @csrf
                @method('PUT')
                <input type="hidden" name="_modal" value="edit-evaluation-settings-modal">
                <p class="rounded-md border border-green-200 bg-green-50 px-3 py-2 text-sm text-brand-dark dark:border-green-900 dark:bg-green-950/30 dark:text-green-200">Jumlah soal berlaku sama untuk pre-test dan post-test. Pertanyaan tetap diambil acak dari satu bank soal.</p>
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div><label class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300" for="evaluation-duration-pre">Durasi pre-test (menit)</label><x-input type="number" name="durasi_pretest" id="evaluation-duration-pre" min="1" max="240" :value="old('durasi_pretest', $training->preTest?->durasi_menit ?? 10)" required /></div>
                    <div><label class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300" for="evaluation-duration-post">Durasi post-test (menit)</label><x-input type="number" name="durasi_posttest" id="evaluation-duration-post" min="1" max="240" :value="old('durasi_posttest', $training->postTest->durasi_menit)" required /></div>
                    <div><label class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300" for="evaluation-question-count">Jumlah soal acak</label><x-input type="number" name="jumlah_soal" id="evaluation-question-count" min="1" max="{{ $training->postTest->questions->count() }}" :value="old('jumlah_soal', min($training->postTest->question_count, $training->postTest->questions->count()))" required /><p class="mt-1 text-xs text-gray-500">Tidak boleh melebihi jumlah soal di bank.</p></div>
                    <div><label class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300" for="evaluation-passing-grade">Nilai lulus post-test (%)</label><x-input type="number" name="nilai_lulus" id="evaluation-passing-grade" min="50" max="100" :value="old('nilai_lulus', $training->postTest->passing_grade)" required /></div>
                    <div><label class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300" for="evaluation-max-retries">Batas percobaan</label><x-input type="number" name="batas_percobaan" id="evaluation-max-retries" min="1" max="20" :value="old('batas_percobaan', $training->postTest->max_retries)" required /></div>
                    <div><label class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300" for="evaluation-cooldown">Masa tunggu setelah gagal (jam)</label><x-input type="number" name="masa_tunggu_jam" id="evaluation-cooldown" min="1" max="168" :value="old('masa_tunggu_jam', $training->postTest->cooldown_hours)" required /></div>
                </div>
                <div class="flex justify-end gap-2 pt-2"><x-button type="button" @click="$dispatch('close-modal', 'edit-evaluation-settings-modal')" variant="outline">Batal</x-button><x-button type="submit" variant="primary"><x-icon name="save" class="h-4 w-4" />Simpan pengaturan</x-button></div>
            </form>
        </x-modal>
    @endif
    </section>

    <!-- Bank soal menjadi tempat utama untuk mengelola seluruh soal evaluasi. -->
    <section x-show="activeSection === 'bank'" x-cloak>
    <x-card>
        <x-slot name="header">
            <div class="flex items-center justify-between w-full">
                <div><h3 class="font-bold font-heading text-lg">Bank soal</h3><p class="mt-1 text-xs text-gray-500">Soal di bawah ini menjadi sumber acak untuk pre-test dan post-test.</p></div>
                <x-button @click="openQuestion()" variant="primary" size="sm"><x-icon name="plus" class="h-4 w-4" />Tambah soal</x-button>
            </div>
        </x-slot>

        @if($training->postTest)
            <div class="space-y-6">
                <div class="p-4 rounded-lg bg-green-50 dark:bg-green-950/30 border border-green-200 dark:border-green-800 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                    <div>
                        <h4 class="font-bold text-brand-dark dark:text-green-400 text-lg">{{ $training->postTest->judul }}</h4>
                        <p class="text-xs text-gray-600 dark:text-gray-300">Bank {{ $training->postTest->questions->count() }} soal &bull; Peserta menerima {{ min($training->postTest->question_count, $training->postTest->questions->count()) }} soal acak &bull; Nilai kelulusan {{ $training->postTest->passing_grade }}% &bull; Masa tunggu {{ $training->postTest->cooldown_hours }} jam</p>
                    </div>
                </div>

                <!-- List Question Bank -->
                <div class="space-y-4">
                    @forelse($training->postTest->questions as $idx => $q)
                        <div class="p-4 rounded-lg bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 shadow-sm space-y-3">
                            <div class="flex items-start justify-between">
                                <div class="font-semibold text-sm text-gray-900 dark:text-gray-100 flex gap-2">
                                    <span>{{ $idx + 1 }}.</span>
                                    <div>{!! nl2br(e($q->pertanyaan)) !!}</div>
                                </div>
                                <div class="flex items-center gap-1">
                                    <x-button type="button" variant="ghost" size="sm" class="text-brand-dark" @click="$dispatch('open-modal', 'edit-question-{{ $q->id }}')" aria-label="Ubah soal" title="Ubah soal"><x-icon name="pencil" class="h-4 w-4" /></x-button>
                                    <form action="{{ route('admin.questions.destroy', $q->id) }}" method="POST" data-confirm="Hapus soal ini?">
                                        @csrf
                                        @method('DELETE')
                                        <x-button type="submit" variant="ghost" size="sm" class="text-red-600" aria-label="Hapus" title="Hapus"><x-icon name="trash" class="h-4 w-4" /></x-button>
                                    </form>
                                </div>
                            </div>

                            <!-- Media preview if any -->
                            @if($q->tipe_media === 'video_gdrive' || $q->tipe_media === 'video_youtube')
                                <div class="w-full max-w-sm aspect-video rounded-lg overflow-hidden shadow-sm my-2">
                                    <iframe title="Video pembelajaran" loading="lazy" src="{{ $q->embed_url }}" class="w-full h-full border-0" allowfullscreen></iframe>
                                </div>
                            @elseif($q->tipe_media === 'image' && $q->media_url)
                                <img src="{{ $q->media_url }}" class="max-h-36 rounded-lg border border-gray-200 my-2" alt="Gambar Soal">
                            @endif

                            <!-- Options A, B, C, D -->
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-xs pt-2">
                                <div class="p-2.5 rounded-lg border {{ $q->kunci_jawaban === 'a' ? 'bg-green-100 dark:bg-green-950/60 border-green-500 font-bold text-brand-dark dark:text-green-300' : 'bg-gray-50 dark:bg-gray-700/50 border-gray-200 dark:border-gray-700' }}">
                                    <strong>A.</strong> {{ $q->opsi_a }}
                                </div>
                                <div class="p-2.5 rounded-lg border {{ $q->kunci_jawaban === 'b' ? 'bg-green-100 dark:bg-green-950/60 border-green-500 font-bold text-brand-dark dark:text-green-300' : 'bg-gray-50 dark:bg-gray-700/50 border-gray-200 dark:border-gray-700' }}">
                                    <strong>B.</strong> {{ $q->opsi_b }}
                                </div>
                                <div class="p-2.5 rounded-lg border {{ $q->kunci_jawaban === 'c' ? 'bg-green-100 dark:bg-green-950/60 border-green-500 font-bold text-brand-dark dark:text-green-300' : 'bg-gray-50 dark:bg-gray-700/50 border-gray-200 dark:border-gray-700' }}">
                                    <strong>C.</strong> {{ $q->opsi_c }}
                                </div>
                                <div class="p-2.5 rounded-lg border {{ $q->kunci_jawaban === 'd' ? 'bg-green-100 dark:bg-green-950/60 border-green-500 font-bold text-brand-dark dark:text-green-300' : 'bg-gray-50 dark:bg-gray-700/50 border-gray-200 dark:border-gray-700' }}">
                                    <strong>D.</strong> {{ $q->opsi_d }}
                                </div>
                            </div>
                        </div>
                        <x-modal name="edit-question-{{ $q->id }}" :show="$errors->any() && old('_modal') === 'edit-question-'.$q->id" title="Ubah soal bank">
                            <form action="{{ route('admin.questions.update', $q->id) }}" method="POST" enctype="multipart/form-data" class="space-y-4">
                                @csrf
                                @method('PUT')
                                <input type="hidden" name="_modal" value="edit-question-{{ $q->id }}">
                                <input type="hidden" name="existing_media_url" value="{{ $q->media_url }}">
                                <p class="rounded-md border border-green-200 bg-green-50 px-3 py-2 text-sm text-brand-dark dark:border-green-900 dark:bg-green-950/30 dark:text-green-200">Perubahan ini otomatis diterapkan pada soal yang sama di pre-test dan post-test.</p>
                                <div><label class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300" for="edit-question-{{ $q->id }}-pertanyaan">Pertanyaan</label><x-textarea name="pertanyaan" rows="3" required id="edit-question-{{ $q->id }}-pertanyaan">{{ old('_modal') === 'edit-question-'.$q->id ? old('pertanyaan') : $q->pertanyaan }}</x-textarea></div>
                                <div>
                                    <label class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300" for="edit-question-{{ $q->id }}-tipe-media">Media pendukung (opsional)</label>
                                    <x-select-menu name="tipe_media" id="edit-question-{{ $q->id }}-tipe-media" :options="['none' => 'Tanpa media', 'video_gdrive' => 'Video Google Drive Embed', 'video_youtube' => 'Video YouTube', 'image' => 'Unggah foto gambar']" :selected="old('_modal') === 'edit-question-'.$q->id ? old('tipe_media') : $q->tipe_media" />
                                    <label class="mb-1 mt-3 block text-sm text-gray-600 dark:text-gray-300" for="edit-question-{{ $q->id }}-media-url">URL video</label>
                                    <x-input type="text" name="media_url" :value="old('_modal') === 'edit-question-'.$q->id ? old('media_url') : $q->media_url" placeholder="URL Google Drive / YouTube" id="edit-question-{{ $q->id }}-media-url" />
                                    <label class="mb-1 mt-3 block text-sm text-gray-600 dark:text-gray-300" for="edit-question-{{ $q->id }}-file">Ganti gambar</label>
                                    <x-input type="file" name="file_upload" accept="image/*" id="edit-question-{{ $q->id }}-file" />
                                </div>
                                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                    @foreach(['a', 'b', 'c', 'd'] as $option)
                                        <div><label class="mb-1 block text-xs font-bold text-gray-600" for="edit-question-{{ $q->id }}-opsi-{{ $option }}">Pilihan {{ strtoupper($option) }}</label><x-input type="text" name="opsi_{{ $option }}" :value="old('_modal') === 'edit-question-'.$q->id ? old('opsi_'.$option) : $q->{'opsi_'.$option}" required id="edit-question-{{ $q->id }}-opsi-{{ $option }}" /></div>
                                    @endforeach
                                </div>
                                <div><label class="mb-1 block text-sm font-bold text-brand-dark dark:text-green-400" for="edit-question-{{ $q->id }}-kunci">Kunci jawaban</label><x-select-menu name="kunci_jawaban" id="edit-question-{{ $q->id }}-kunci" :options="['a' => 'Jawaban A', 'b' => 'Jawaban B', 'c' => 'Jawaban C', 'd' => 'Jawaban D']" :selected="old('_modal') === 'edit-question-'.$q->id ? old('kunci_jawaban') : $q->kunci_jawaban" /></div>
                                <div class="flex justify-end gap-2 pt-2"><x-button type="button" @click="$dispatch('close-modal', 'edit-question-{{ $q->id }}')" variant="outline">Batal</x-button><x-button type="submit" variant="primary"><x-icon name="save" class="h-4 w-4" />Simpan perubahan</x-button></div>
                            </form>
                        </x-modal>
                    @empty
                        <x-empty-state title="Belum Ada Soal" description="Klik Tambah Soal Kuis untuk membuat soal pilihan ganda." />
                    @endforelse
                </div>
            </div>
        @else
            <x-empty-state title="Belum ada soal post-test" description="Klik Tambah soal. Sistem akan langsung membuat pre-test dan post-test." />
        @endif
    </x-card>
    </section>

    <section x-show="false" x-cloak aria-hidden="true">
    <x-card>
        <x-slot name="header"><div class="flex items-center justify-between w-full"><h3 class="font-bold font-heading text-lg">Assessment level</h3>@if($training->assessment)<x-button @click="openQuestion('{{ $training->assessment->id }}', 'Assessment')" variant="primary" size="sm">Tambah soal</x-button>@endif</div></x-slot>
        @if($training->assessment)
            <div class="rounded-lg border border-amber-200 bg-amber-50 p-4 dark:border-amber-900 dark:bg-amber-950/30">
                <p class="font-semibold text-amber-950 dark:text-amber-100">{{ $training->assessment->judul }}</p>
                <p class="mt-1 text-xs text-amber-800 dark:text-amber-200">Penentu kenaikan level &bull; Durasi {{ $training->assessment->durasi_menit }} menit &bull; {{ $training->assessment->questions->count() }} soal &bull; Maksimal {{ $training->assessment->max_retries }} percobaan.</p>
            </div>
            <div class="mt-4 space-y-2">
                @forelse($training->assessment->questions as $index => $question)
                    <div class="flex items-start justify-between gap-3 rounded-md border border-gray-200 p-3 text-sm dark:border-gray-700">
                        <span><strong>{{ $index + 1 }}.</strong> {{ $question->pertanyaan }}</span>
                        <form action="{{ route('admin.questions.destroy', $question->id) }}" method="POST" data-confirm="Hapus soal ini?">@csrf @method('DELETE')<x-button type="submit" variant="ghost" size="sm" class="text-red-600" aria-label="Hapus"><x-icon name="trash" class="h-4 w-4" /></x-button></form>
                    </div>
                @empty
                    <x-empty-state title="Belum ada soal assessment" description="Tambahkan soal penentu kelulusan sub-course." />
                @endforelse
            </div>
        @else
            <x-empty-state title="Assessment level belum dibuat" description="Assessment ini menentukan kelulusan level setelah post-test." />
        @endif
    </x-card>
    </section>

    <!-- Modal Tambah Materi -->
    <x-modal name="add-material-modal" :show="$errors->any() && old('_modal') === 'add-material-modal'" title="Tambah Materi Pembelajaran">
        <form action="{{ route('admin.trainings.materials.store', $training->id) }}" method="POST" enctype="multipart/form-data" class="space-y-4">
            @csrf
            <input type="hidden" name="_modal" value="add-material-modal">
            <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1" for="add-material-modal-judul">Judul Materi</label>
                <x-input type="text" name="judul" placeholder="MISAL: Video SOP Pengoperasian Mesin" required id="add-material-modal-judul" />
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1" for="add-material-modal-tipe_media">Tipe Media</label>
                <x-select-menu name="tipe_media" id="add-material-modal-tipe_media" :options="['text' => 'Teks', 'video_gdrive' => 'Video Google Drive Embed (Rekomendasi)', 'video_youtube' => 'Video YouTube Link', 'image' => 'Gambar', 'pdf' => 'Dokumen PDF', 'pptx' => 'Presentasi PPTX']" selected="text" />
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1" for="add-material-modal-konten_teks">Penjelasan Teks / Instruksi</label>
                <x-textarea name="konten_teks" rows="3" placeholder="Instruksi kerja / penjelas materi..." id="add-material-modal-konten_teks"></x-textarea>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1" for="add-material-modal-media_url">Link Media Video (Google Drive / YouTube URL)</label>
                <x-input type="text" name="media_url" placeholder="https://drive.google.com/file/d/1A2B3C.../view" id="add-material-modal-media_url" />
                <p class="text-[11px] text-gray-400 mt-1">Gunakan link Google Drive dengan izin "Anyone with the link can view".</p>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1" for="add-material-modal-file_upload">Unggah gambar, PDF, atau PPTX (maksimal 5 MB)</label>
                <x-input type="file" name="file_upload" accept="image/*,.pdf,.pptx,application/vnd.openxmlformats-officedocument.presentationml.presentation" id="add-material-modal-file_upload" />
            </div>
            <div class="flex justify-end gap-2 pt-4">
                <x-button type="button" @click="$dispatch('close-modal', 'add-material-modal')" variant="outline"><x-icon name="close" class="h-4 w-4" />Batal</x-button>
                <x-button type="submit" variant="primary"><x-icon name="save" class="h-4 w-4" />Simpan Materi</x-button>
            </div>
        </form>
    </x-modal>

    <!-- Modal Tambah evaluasi -->
    @if(!$training->preTest || !$training->postTest)
        <x-modal name="add-quiz-modal" :show="$errors->any() && old('_modal') === 'add-quiz-modal'" title="Buat pre-test atau post-test">
            <form action="{{ route('admin.quizzes.store') }}" method="POST" class="space-y-4">
                @csrf
            <input type="hidden" name="_modal" value="add-quiz-modal">
                <input type="hidden" name="training_id" value="{{ $training->id }}">
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1" for="add-quiz-modal-tipe">Jenis evaluasi</label>
                    @php
                        $evaluationTypes = [];
                        if (! $training->preTest) {
                            $evaluationTypes['pre_test'] = 'Pre-test (pemetaan awal)';
                        }
                        if (! $training->postTest) {
                            $evaluationTypes['post_test'] = 'Post-test (validasi materi)';
                        }
                    @endphp
                    <x-select-menu name="tipe" id="add-quiz-modal-tipe" :options="$evaluationTypes" :selected="old('tipe', !$training->preTest ? 'pre_test' : 'post_test')" />
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1" for="add-quiz-modal-judul">Judul Kuis</label>
                    <x-input type="text" name="judul" :value="old('judul', 'Evaluasi '.$training->judul)" required id="add-quiz-modal-judul" />
                </div>
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1" for="add-quiz-modal-durasi_menit">Durasi (Menit)</label>
                        <x-input type="number" name="durasi_menit" value="15" min="1" required id="add-quiz-modal-durasi_menit" />
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1" for="add-quiz-modal-passing_grade">Nilai kelulusan (%)</label>
                        <x-input type="number" name="passing_grade" :value="old('passing_grade', $training->passing_grade)" min="50" max="100" required id="add-quiz-modal-passing_grade" />
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1" for="add-quiz-modal-max_retries">Batas percobaan</label>
                        <x-input type="number" name="max_retries" :value="old('max_retries', $training->max_retries)" min="1" required id="add-quiz-modal-max_retries" />
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1" for="add-quiz-modal-cooldown_hours">Masa tunggu (jam)</label>
                        <x-input type="number" name="cooldown_hours" :value="old('cooldown_hours', 24)" min="1" max="168" required id="add-quiz-modal-cooldown_hours" />
                    </div>
                </div>
                <div class="flex justify-end gap-2 pt-4">
                    <x-button type="button" @click="$dispatch('close-modal', 'add-quiz-modal')" variant="outline"><x-icon name="close" class="h-4 w-4" />Batal</x-button>
                    <x-button type="submit" variant="primary"><x-icon name="plus" class="h-4 w-4" />Tambah evaluasi</x-button>
                </div>
            </form>
        </x-modal>
    @endif

    <!-- Modal Tambah Soal Kuis -->
        <x-modal name="add-question-modal" :show="$errors->any() && old('_modal') === 'add-question-modal'" title="Tambah soal pre-test & post-test">
            <form action="{{ route('admin.questions.store') }}" method="POST" enctype="multipart/form-data" class="space-y-4">
                @csrf
             <input type="hidden" name="_modal" value="add-question-modal">
                <input type="hidden" name="training_id" value="{{ $training->id }}">
                <div class="rounded-md border border-green-200 bg-green-50 px-3 py-2 text-sm text-brand-dark dark:border-green-900 dark:bg-green-950/30 dark:text-green-200">
                    <span class="font-semibold">Bank soal bersama:</span> Satu soal otomatis digunakan untuk pre-test dan post-test.
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1" for="add-question-modal-quiz_id">Jenis evaluasi</label>
                    <x-select name="quiz_id" id="add-question-modal-quiz_id" class="hidden">
                        @if($training->preTest)<option value="{{ $training->preTest->id }}">Pre-test — {{ $training->preTest->judul }}</option>@endif
                        @if($training->postTest)<option value="{{ $training->postTest->id }}">Post-test — {{ $training->postTest->judul }}</option>@endif
                    </x-select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1" for="add-question-modal-pertanyaan">Pertanyaan Soal</label>
                    <x-textarea name="pertanyaan" rows="3" required placeholder="Tuliskan pertanyaan..." id="add-question-modal-pertanyaan"></x-textarea>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1" for="add-question-modal-tipe_media">Media Pendukung Soal (Opsional)</label>
                    <x-select-menu name="tipe_media" id="add-question-modal-tipe_media" :options="['none' => 'Tanpa Media', 'video_gdrive' => 'Video Google Drive Embed', 'video_youtube' => 'Video YouTube', 'image' => 'Unggah Foto Gambar']" selected="none" />
                    <label for="add-question-modal-media_url" class="mt-3 mb-1 block text-sm text-gray-600 dark:text-gray-300">URL video (jika menggunakan video)</label>
                    <x-input type="text" name="media_url" placeholder="URL Google Drive / YouTube" class="mb-2" id="add-question-modal-media_url" />
                    <label for="add-question-modal-file_upload" class="mb-1 block text-sm text-gray-600 dark:text-gray-300">Unggah gambar (opsional)</label>
                    <x-input type="file" name="file_upload" accept="image/*" id="add-question-modal-file_upload" />
                </div>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label class="block text-xs font-bold text-gray-600 mb-1" for="add-question-modal-opsi_a">Pilihan Opsi A</label>
                        <x-input type="text" name="opsi_a" required id="add-question-modal-opsi_a" />
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-600 mb-1" for="add-question-modal-opsi_b">Pilihan Opsi B</label>
                        <x-input type="text" name="opsi_b" required id="add-question-modal-opsi_b" />
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-600 mb-1" for="add-question-modal-opsi_c">Pilihan Opsi C</label>
                        <x-input type="text" name="opsi_c" required id="add-question-modal-opsi_c" />
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-600 mb-1" for="add-question-modal-opsi_d">Pilihan Opsi D</label>
                        <x-input type="text" name="opsi_d" required id="add-question-modal-opsi_d" />
                    </div>
                </div>
                <div>
                    <label class="block text-sm font-bold text-brand-dark dark:text-green-400 mb-1" for="add-question-modal-kunci_jawaban">Kunci Jawaban Benar</label>
                    <x-select-menu name="kunci_jawaban" id="add-question-modal-kunci_jawaban" :options="['a' => 'Jawaban A', 'b' => 'Jawaban B', 'c' => 'Jawaban C', 'd' => 'Jawaban D']" selected="a" />
                </div>
                <div class="flex justify-end gap-2 pt-4">
                    <x-button type="button" @click="$dispatch('close-modal', 'add-question-modal')" variant="outline"><x-icon name="close" class="h-4 w-4" />Batal</x-button>
                    <x-button type="submit" variant="primary"><x-icon name="save" class="h-4 w-4" />Simpan Soal</x-button>
                </div>
            </form>
        </x-modal>
</div>
@endsection
