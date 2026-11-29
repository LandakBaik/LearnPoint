@extends('layouts.app')

@section('title', 'Edit Materi: ' . $firstMateri->judul)

@section('content')
@php
    $isAlreadyPublished = $firstMateri->isEffectivelyPublished();
    $origStatus = $isAlreadyPublished ? 'published' : ($firstMateri->status ?? 'published');
    $origPublishedAt = $firstMateri->published_at ? $firstMateri->published_at->format('Y-m-d\TH:i') : '';
    $origKelasIds = array_values(array_map('strval', $selectedKelasIds));
    sort($origKelasIds);

    $initialStatus = old('status', $origStatus);
    $initialPublishedAt = old('published_at', $origPublishedAt);
@endphp
<div class="max-w-7xl mx-auto space-y-6 text-slate-900" x-data="{
    kelasPerMapel: {{ Js::from($kelasPerMapel) }},

    {{-- Nilai Awal (Original) untuk deteksi perubahan --}}
    origJudul: {{ Js::from((string) ($firstMateri->judul ?? '')) }},
    origDeskripsi: {{ Js::from((string) ($firstMateri->deskripsi ?? '')) }},
    origUrlYoutube: {{ Js::from((string) ($firstMateri->url_youtube ?? '')) }},
    origMapelId: '{{ (string) ($selectedMapelId ?? '') }}',
    origTingkatan: '{{ (string) ($selectedTingkatan ?? '') }}',
    origKelasIds: {{ Js::from($origKelasIds) }},
    origStatus: '{{ $origStatus }}',
    origPublishedAt: '{{ $origPublishedAt }}',

    {{-- State Form Saat Ini --}}
    judul: {{ Js::from((string) old('judul', $firstMateri->judul ?? '')) }},
    deskripsi: {{ Js::from((string) old('deskripsi', $firstMateri->deskripsi ?? '')) }},
    urlYoutube: {{ Js::from((string) old('url_youtube', $firstMateri->url_youtube ?? '')) }},
    selectedMapelId: '{{ old('mapel_id', $selectedMapelId) }}',
    selectedTingkatan: '{{ old('tingkatan', $selectedTingkatan) }}',
    selectedKelasIds: {{ Js::from(array_values(array_map('strval', old('pengampu_kelas_ids', $selectedKelasIds)))) }},
    isLockedPublished: {{ Js::from($isAlreadyPublished) }},
    status: '{{ $initialStatus }}',
    publishedAt: '{{ $initialPublishedAt }}',
    hasExistingFile: {{ Js::from(!empty($firstMateri->file_materi)) }},
    tingkatans: [],
    kelases: [],
    isSubmitting: false,

    fileName: '',
    fileSize: '',
    hasNewFile: false,

    init() {
        this.updateTingkatan(false);
        this.loadKelas();

        @if($errors->any())
            Swal.fire({
                icon: 'error',
                title: 'Gagal Menyimpan Perubahan',
                html: `{!! implode('<br>', $errors->all()) !!}`,
                confirmButtonColor: '#ef4444',
                confirmButtonText: 'Perbaiki'
            });
        @endif
    },

    hasChanges() {
        if (this.hasNewFile) return true;
        if (this.judul.trim() !== this.origJudul.trim()) return true;
        if ((this.deskripsi || '').trim() !== (this.origDeskripsi || '').trim()) return true;
        if ((this.urlYoutube || '').trim() !== (this.origUrlYoutube || '').trim()) return true;
        if (String(this.selectedMapelId || '') !== String(this.origMapelId || '')) return true;
        if (String(this.selectedTingkatan || '') !== String(this.origTingkatan || '')) return true;
        if (String(this.status || '') !== String(this.origStatus || '')) return true;
        if (this.status === 'scheduled' && String(this.publishedAt || '') !== String(this.origPublishedAt || '')) return true;

        const currKelas = [...this.selectedKelasIds].map(String).sort();
        const origKelas = [...this.origKelasIds].map(String).sort();
        if (currKelas.length !== origKelas.length) return true;
        for (let i = 0; i < currKelas.length; i++) {
            if (currKelas[i] !== origKelas[i]) return true;
        }

        return false;
    },

    validateAndSubmit(event) {
        if (!this.hasChanges()) {
            event.preventDefault();
            Swal.fire({
                icon: 'info',
                title: 'Belum Ada Perubahan',
                text: 'Anda belum melakukan perubahan apa pun pada data materi ini.',
                confirmButtonColor: '#2563eb',
                confirmButtonText: 'Mengerti'
            });
            return;
        }

        if (!this.judul.trim()) {
            event.preventDefault();
            Swal.fire({
                icon: 'warning',
                title: 'Judul Wajib Diisi',
                text: 'Silakan isi judul materi pembelajaran terlebih dahulu.',
                confirmButtonColor: '#f59e0b'
            });
            return;
        }

        if (this.status !== 'draft') {
            if (!this.selectedMapelId || !this.selectedTingkatan) {
                event.preventDefault();
                Swal.fire({
                    icon: 'warning',
                    title: 'Mata Pelajaran & Tingkatan Belum Dipilih',
                    text: 'Silakan pilih mata pelajaran dan tingkatan kelas sasaran.',
                    confirmButtonColor: '#f59e0b'
                });
                return;
            }

            if (this.selectedKelasIds.length === 0) {
                event.preventDefault();
                Swal.fire({
                    icon: 'error',
                    title: 'Kelas Sasaran Tidak Boleh Kosong',
                    text: 'Pilih minimal satu kelas sasaran. Jika Anda ingin menghapus materi dari seluruh kelas, gunakan tombol Hapus di halaman daftar materi.',
                    confirmButtonColor: '#ef4444',
                    confirmButtonText: 'Pilih Kelas'
                });
                return;
            }

            if (!this.hasExistingFile && !this.hasNewFile) {
                event.preventDefault();
                Swal.fire({
                    icon: 'warning',
                    title: 'Berkas Materi Belum Diunggah',
                    text: 'Dokumen materi (PDF/PPT/PPTX) wajib diunggah untuk materi yang dipublikasikan atau dijadwalkan.',
                    confirmButtonColor: '#f59e0b'
                });
                return;
            }

            if (this.status === 'scheduled' && !this.publishedAt) {
                event.preventDefault();
                Swal.fire({
                    icon: 'warning',
                    title: 'Jadwal Peluncuran Belum Diisi',
                    text: 'Silakan tentukan tanggal dan jam peluncuran materi.',
                    confirmButtonColor: '#f59e0b'
                });
                return;
            }
        }

        this.isSubmitting = true;
    },

    updateTingkatan(resetSelection = true) {
        if (this.kelasPerMapel[this.selectedMapelId]) {
            this.tingkatans = Object.keys(this.kelasPerMapel[this.selectedMapelId]).sort();
        } else {
            this.tingkatans = [];
        }

        if (resetSelection) {
            this.selectedKelasIds = [];
            if (!this.tingkatans.includes(String(this.selectedTingkatan))) {
                this.selectedTingkatan = this.tingkatans.length > 0 ? this.tingkatans[0] : '';
            }
            this.loadKelas();
        }
    },

    onTingkatanChange() {
        this.selectedKelasIds = [];
        this.loadKelas();
    },

    loadKelas() {
        if (this.kelasPerMapel[this.selectedMapelId] && this.kelasPerMapel[this.selectedMapelId][this.selectedTingkatan]) {
            this.kelases = this.kelasPerMapel[this.selectedMapelId][this.selectedTingkatan];
        } else {
            this.kelases = [];
        }
    },

    isChecked(pkId) {
        return this.selectedKelasIds.includes(String(pkId));
    },

    toggleAllKelas(checked) {
        if (checked) {
            this.selectedKelasIds = this.kelases.map(k => String(k.pengampu_kelas_id));
        } else {
            this.selectedKelasIds = [];
        }
    },

    isAllChecked() {
        return this.kelases.length > 0 && this.kelases.every(k => this.selectedKelasIds.includes(String(k.pengampu_kelas_id)));
    },

    handleFileChange(event) {
        const file = event.target.files[0];
        if (file) {
            this.fileName = file.name;
            this.fileSize = (file.size / (1024 * 1024)).toFixed(1) + ' MB • Siap diunggah';
            this.hasNewFile = true;
        } else {
            this.hasNewFile = false;
            this.fileName = '';
            this.fileSize = '';
        }
    }
}">

    {{-- HEADER HALAMAN (KONSISTEN DENGAN TUGAS & UJIAN) --}}
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight">Edit Materi</h1>
            <p class="text-sm text-slate-500 mt-1">Perbarui informasi materi, mata pelajaran, kelas sasaran, atau jadwal peluncuran.</p>
        </div>
        <a href="{{ route('guru.materi') }}"
            class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl border border-slate-200 bg-white text-slate-700 font-semibold text-sm hover:bg-slate-50 transition-colors shadow-xs">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
            </svg>
            Kembali
        </a>
    </div>

    {{-- KARTU FORM UTAMA --}}
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-hidden">
        <form action="{{ route('guru.materi.update', $id_grub_materi) }}" method="POST" enctype="multipart/form-data" class="p-6 sm:p-8 space-y-6" novalidate @submit="validateAndSubmit($event)">
            @csrf
            @method('PUT')
            <input type="hidden" name="status" :value="status">

            {{-- JUDUL MATERI --}}
            <div class="space-y-1.5">
                <label for="judul" class="block text-sm font-semibold text-slate-700">
                    Judul Materi <span class="text-red-500">*</span>
                </label>
                <input
                    type="text"
                    name="judul"
                    id="judul"
                    x-model="judul"
                    placeholder="Contoh: Sistem Persamaan Linear"
                    maxlength="200"
                    required
                    class="w-full rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-800 outline-none transition placeholder:text-slate-400 focus:border-blue-500 focus:bg-white focus:ring-2 focus:ring-blue-100"
                >
                @error('judul')
                    <p class="text-xs font-semibold text-red-600 mt-1">{{ $message }}</p>
                @enderror
            </div>

            {{-- DESKRIPSI --}}
            <div class="space-y-1.5">
                <label for="deskripsi" class="block text-sm font-semibold text-slate-700">
                    Deskripsi / Petunjuk Belajar <span class="text-xs font-normal text-slate-400">(Opsional)</span>
                </label>
                <textarea
                    name="deskripsi"
                    id="deskripsi"
                    rows="3"
                    x-model="deskripsi"
                    placeholder="Tambahkan penjelasan singkat atau petunjuk belajar untuk siswa..."
                    maxlength="1000"
                    class="w-full rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-800 outline-none transition placeholder:text-slate-400 focus:border-blue-500 focus:bg-white focus:ring-2 focus:ring-blue-100"
                ></textarea>
            </div>

            {{-- MODE PUBLIKASI --}}
            <div class="space-y-2">
                <label class="block text-sm font-semibold text-slate-700">
                    Status &amp; Mode Peluncuran <span class="text-red-500">*</span>
                </label>

                @if($isAlreadyPublished)
                    <div class="p-4 rounded-xl bg-emerald-50/70 border border-emerald-200 flex items-center gap-3">
                        <div class="w-10 h-10 rounded-xl bg-emerald-100 text-emerald-700 flex items-center justify-center shrink-0">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                        </div>
                        <div>
                            <p class="text-sm font-bold text-emerald-900">Materi Telah Dipublikasikan</p>
                            <p class="text-xs text-emerald-700 mt-0.5">
                                Diterbitkan pada {{ ($firstMateri->published_at ?? $firstMateri->created_at)?->format('d M Y, H:i') }} WIB. Materi yang sudah terbit tidak dapat dikembalikan ke Draft atau dijadwalkan ulang.
                            </p>
                        </div>
                    </div>
                @else
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                        {{-- PUBLIKASI SEKARANG --}}
                        <button type="button" @click="status = 'published'"
                            :class="status === 'published' ? 'border-emerald-500 bg-emerald-50/70 ring-2 ring-emerald-100' : 'border-slate-200 bg-white hover:border-emerald-200 hover:bg-slate-50'"
                            class="rounded-xl border p-3.5 text-left transition cursor-pointer">
                            <div class="flex items-start gap-3">
                                <div :class="status === 'published' ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-500'"
                                    class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl">
                                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                                    </svg>
                                </div>
                                <div class="min-w-0 flex-1">
                                    <p class="text-sm font-bold text-slate-800">Publikasikan Sekarang</p>
                                    <p class="mt-0.5 text-xs leading-5 text-slate-500">Luncurkan materi ke siswa sekarang.</p>
                                </div>
                                <svg x-show="status === 'published'" class="h-5 w-5 shrink-0 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="m5 12 4 4L19 6" />
                                </svg>
                            </div>
                        </button>

                        {{-- JADWALKAN --}}
                        <button type="button" @click="status = 'scheduled'"
                            :class="status === 'scheduled' ? 'border-amber-500 bg-amber-50/70 ring-2 ring-amber-100' : 'border-slate-200 bg-white hover:border-amber-200 hover:bg-slate-50'"
                            class="rounded-xl border p-3.5 text-left transition cursor-pointer">
                            <div class="flex items-start gap-3">
                                <div :class="status === 'scheduled' ? 'bg-amber-100 text-amber-700' : 'bg-slate-100 text-slate-500'"
                                    class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl">
                                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                                    </svg>
                                </div>
                                <div class="min-w-0 flex-1">
                                    <p class="text-sm font-bold text-slate-800">Jadwalkan Peluncuran</p>
                                    <p class="mt-0.5 text-xs leading-5 text-slate-500">Atur tanggal &amp; jam rilis otomatis.</p>
                                </div>
                                <svg x-show="status === 'scheduled'" class="h-5 w-5 shrink-0 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="m5 12 4 4L19 6" />
                                </svg>
                            </div>
                        </button>

                        {{-- SIMPAN DRAFT --}}
                        <button type="button" @click="status = 'draft'"
                            :class="status === 'draft' ? 'border-blue-500 bg-blue-50/70 ring-2 ring-blue-100' : 'border-slate-200 bg-white hover:border-blue-200 hover:bg-slate-50'"
                            class="rounded-xl border p-3.5 text-left transition cursor-pointer">
                            <div class="flex items-start gap-3">
                                <div :class="status === 'draft' ? 'bg-blue-100 text-blue-600' : 'bg-slate-100 text-slate-500'"
                                    class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl">
                                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                    </svg>
                                </div>
                                <div class="min-w-0 flex-1">
                                    <p class="text-sm font-bold text-slate-800">Simpan sebagai Draft</p>
                                    <p class="mt-0.5 text-xs leading-5 text-slate-500">Simpan sementara tanpa terlihat siswa.</p>
                                </div>
                                <svg x-show="status === 'draft'" class="h-5 w-5 shrink-0 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="m5 12 4 4L19 6" />
                                </svg>
                            </div>
                        </button>
                    </div>

                    <div x-show="status === 'scheduled'" x-cloak class="mt-3 rounded-xl border border-amber-200 bg-amber-50/50 p-4 space-y-2">
                        <label for="published_at" class="block text-xs font-bold uppercase tracking-wider text-amber-800">
                            Waktu Peluncuran Terjadwal <span class="text-red-500">*</span>
                        </label>
                        <input
                            type="datetime-local"
                            name="published_at"
                            id="published_at"
                            x-model="publishedAt"
                            min="{{ now()->addMinutes(1)->format('Y-m-d\TH:i') }}"
                            :required="status === 'scheduled'"
                            class="w-full sm:w-80 rounded-xl border border-amber-300 bg-white px-4 py-2.5 text-sm font-medium text-slate-800 outline-none transition focus:border-amber-500 focus:ring-2 focus:ring-amber-100"
                        >
                        @error('published_at')
                            <p class="text-xs font-semibold text-red-600 mt-1">{{ $message }}</p>
                        @enderror
                    </div>
                @endif

                @error('status')
                    <p class="text-xs font-semibold text-red-600 mt-1">{{ $message }}</p>
                @enderror
            </div>

            <div class="border-t border-slate-100"></div>

            {{-- MATA PELAJARAN & TARGET KELAS --}}
            <div class="space-y-3">
                <div class="flex items-center justify-between">
                    <div>
                        <label class="block text-sm font-semibold text-slate-800">
                            Mata Pelajaran &amp; Target Kelas <span class="text-red-500" x-show="status !== 'draft'">*</span>
                        </label>
                        <p class="mt-0.5 text-xs text-slate-400">Hapus centang untuk menarik materi dari kelas tertentu.</p>
                    </div>
                    <span x-show="status === 'draft'" class="rounded-full bg-blue-50 border border-blue-200 px-2.5 py-1 text-xs font-semibold text-blue-700">
                        Opsional untuk Draft
                    </span>
                </div>

                <div class="rounded-xl border border-slate-200 bg-slate-50/50 p-4 space-y-4">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        {{-- 1. MATA PELAJARAN --}}
                        <div>
                            <label for="mapel_id" class="block text-xs font-semibold text-slate-700 mb-1.5">
                                1. Mata Pelajaran <span class="text-red-500" x-show="status !== 'draft'">*</span>
                            </label>
                            <select
                                name="mapel_id"
                                id="mapel_id"
                                x-model="selectedMapelId"
                                @change="updateTingkatan(true)"
                                :required="status !== 'draft'"
                                class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm text-slate-700 outline-none transition focus:border-blue-500 focus:ring-2 focus:ring-blue-100 cursor-pointer"
                            >
                                <option value="">-- Pilih Mata Pelajaran --</option>
                                @foreach($mapels as $mapel)
                                    <option value="{{ $mapel->id }}">{{ $mapel->nama_mapel }}</option>
                                @endforeach
                            </select>
                            @error('mapel_id')
                                <p class="text-xs font-semibold text-red-600 mt-1">{{ $message }}</p>
                            @enderror
                        </div>

                        {{-- 2. TINGKATAN --}}
                        <div>
                            <label for="tingkatan" class="block text-xs font-semibold text-slate-700 mb-1.5">
                                2. Tingkatan Kelas <span class="text-red-500" x-show="status !== 'draft'">*</span>
                            </label>
                            <select
                                name="tingkatan"
                                id="tingkatan"
                                x-model="selectedTingkatan"
                                @change="onTingkatanChange()"
                                :disabled="!selectedMapelId || tingkatans.length === 0"
                                :required="status !== 'draft'"
                                class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm text-slate-700 outline-none transition disabled:bg-slate-100 disabled:text-slate-400 focus:border-blue-500 focus:ring-2 focus:ring-blue-100 cursor-pointer"
                            >
                                <option value="">-- Pilih Tingkatan --</option>
                                <template x-for="tingkat in tingkatans" :key="tingkat">
                                    <option :value="tingkat" :selected="String(tingkat) === String(selectedTingkatan)" x-text="'Tingkat ' + tingkat"></option>
                                </template>
                            </select>
                            @error('tingkatan')
                                <p class="text-xs font-semibold text-red-600 mt-1">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    {{-- 3. PILIH KELAS --}}
                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <label class="block text-xs font-semibold text-slate-700">
                                3. Pilih Kelas Sasaran <span class="text-red-500" x-show="status !== 'draft'">*</span>
                            </label>
                            <span x-show="kelases.length > 0" class="text-xs font-semibold text-blue-600"
                                x-text="selectedKelasIds.length + ' kelas dipilih'"></span>
                        </div>

                        <div x-show="kelases.length > 0" class="space-y-2.5">
                            <label x-show="kelases.length > 1" class="flex cursor-pointer items-center gap-3 rounded-lg bg-blue-50/80 border border-blue-100 p-2.5 transition hover:bg-blue-100/70">
                                <input type="checkbox" :checked="isAllChecked()" @change="toggleAllKelas($event.target.checked)"
                                    class="h-4 w-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                                <span class="text-xs font-bold text-blue-700">Pilih Semua Kelas di Tingkat Ini</span>
                            </label>

                            <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-2.5">
                                <template x-for="kelas in kelases" :key="kelas.pengampu_kelas_id">
                                    <label class="flex items-center gap-2.5 p-3 rounded-xl border cursor-pointer transition"
                                        :class="isChecked(kelas.pengampu_kelas_id) ? 'border-blue-500 bg-blue-50' : 'border-slate-200 bg-white hover:border-blue-300 hover:bg-blue-50/50'">
                                        <input
                                            type="checkbox"
                                            name="pengampu_kelas_ids[]"
                                            :value="kelas.pengampu_kelas_id"
                                            :checked="isChecked(kelas.pengampu_kelas_id)"
                                            @change="
                                                if ($event.target.checked) {
                                                    if (!selectedKelasIds.includes(String(kelas.pengampu_kelas_id))) {
                                                        selectedKelasIds.push(String(kelas.pengampu_kelas_id));
                                                    }
                                                } else {
                                                    selectedKelasIds = selectedKelasIds.filter(id => id !== String(kelas.pengampu_kelas_id));
                                                }
                                            "
                                            class="h-4 w-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500"
                                        >
                                        <span class="text-xs font-semibold text-slate-800" x-text="kelas.nama_kelas"></span>
                                    </label>
                                </template>
                            </div>
                        </div>

                        <p class="text-xs text-red-600 flex items-center gap-1 font-semibold mt-2" x-show="status !== 'draft' && selectedKelasIds.length === 0">
                            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                            </svg>
                            Pilih minimal satu kelas sasaran sebelum menyimpan perubahan.
                        </p>

                        @error('pengampu_kelas_ids')
                            <p class="text-xs font-semibold text-red-600 mt-1.5">{{ $message }}</p>
                        @enderror
                    </div>
                </div>
            </div>

            <div class="border-t border-slate-100"></div>

            {{-- BERKAS MATERI & VIDEO YOUTUBE --}}
            <div class="space-y-4">
                @if($firstMateri->file_materi)
                    <div class="rounded-xl border border-amber-200 bg-amber-50/70 p-3.5 flex items-center justify-between gap-3">
                        <div class="flex items-center gap-3 min-w-0">
                            <div class="w-9 h-9 rounded-lg bg-amber-100 text-amber-700 flex items-center justify-center shrink-0">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M7 21h10a2 2 0 002-2V7.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 1H7a2 2 0 00-2 2v16a2 2 0 002 2z" />
                                </svg>
                            </div>
                            <div class="min-w-0">
                                <p class="text-[11px] font-bold uppercase tracking-wider text-amber-700">Berkas Saat Ini</p>
                                <p class="text-sm font-bold text-slate-800 truncate">{{ basename($firstMateri->file_materi) }}</p>
                            </div>
                        </div>
                        <a href="{{ route('file.materi', $firstMateri->id) }}" target="_blank" rel="noopener"
                            class="shrink-0 px-3 py-1.5 rounded-lg bg-white border border-amber-200 text-xs font-semibold text-amber-800 hover:bg-amber-100 transition">
                            Lihat Berkas
                        </a>
                    </div>
                @endif

                <div class="space-y-2">
                    <label class="block text-sm font-semibold text-slate-700">
                        {{ $firstMateri->file_materi ? 'Ganti Dokumen Materi (PDF / PPT / PPTX)' : 'Unggah Dokumen Materi (PDF / PPT / PPTX)' }}
                        <span class="text-red-500" x-show="!hasExistingFile && status !== 'draft'">*</span>
                        <span class="text-xs font-normal text-slate-400" x-show="hasExistingFile || status === 'draft'">(Opsional)</span>
                    </label>

                    <div class="relative overflow-hidden rounded-xl border-2 border-dashed border-blue-200 bg-slate-50 p-5 text-center transition hover:border-blue-400 hover:bg-blue-50/40">
                        <input
                            type="file"
                            id="file_materi"
                            name="file_materi"
                            accept=".pdf,.ppt,.pptx"
                            @change="handleFileChange($event)"
                            class="absolute inset-0 z-10 h-full w-full cursor-pointer opacity-0"
                        >
                        <div class="pointer-events-none flex flex-col items-center">
                            <div class="mb-3 flex h-14 w-14 items-center justify-center rounded-full bg-blue-100 text-blue-600">
                                <svg class="h-7 w-7" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 16V4m0 0L7 9m5-5 5 5M5 14v5a1 1 0 001 1h12a1 1 0 001-1v-5" />
                                </svg>
                            </div>
                            <p class="text-sm font-bold text-slate-800">Klik atau tarik berkas ke sini</p>
                            <p class="mt-1 text-xs text-slate-400">Maksimal ukuran file: 10 MB (.pdf, .ppt, .pptx)</p>
                        </div>
                    </div>

                    @error('file_materi')
                        <p class="text-xs font-semibold text-red-600 mt-1">{{ $message }}</p>
                    @enderror

                    <template x-if="hasNewFile">
                        <div class="flex items-center justify-between gap-3 rounded-xl border border-blue-100 bg-blue-50 p-3">
                            <div class="flex min-w-0 items-center gap-3">
                                <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-white text-blue-600">
                                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M7 3h7l5 5v13H7a2 2 0 01-2-2V5a2 2 0 012-2zM14 3v5h5M9 13h6M9 17h6" />
                                    </svg>
                                </div>
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-bold text-slate-800" x-text="fileName"></p>
                                    <p class="mt-0.5 text-xs text-slate-500" x-text="fileSize"></p>
                                </div>
                            </div>
                            <button type="button"
                                @click="hasNewFile=false; fileName=''; fileSize=''; document.getElementById('file_materi').value=''"
                                class="relative z-20 shrink-0 rounded-lg p-2 text-red-500 transition hover:bg-red-50 hover:text-red-700 cursor-pointer">
                                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                </svg>
                            </button>
                        </div>
                    </template>
                </div>

                {{-- YOUTUBE --}}
                <div class="space-y-1.5 pt-2">
                    <label for="url_youtube" class="block text-sm font-semibold text-slate-700">
                        Tautan Video YouTube <span class="text-xs font-normal text-slate-400">(Opsional)</span>
                    </label>
                    <input
                        type="url"
                        name="url_youtube"
                        id="url_youtube"
                        x-model="urlYoutube"
                        placeholder="Contoh: https://www.youtube.com/watch?v=..."
                        maxlength="2048"
                        class="w-full rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-800 outline-none transition placeholder:text-slate-400 focus:border-blue-500 focus:bg-white focus:ring-2 focus:ring-blue-100"
                    >
                </div>
            </div>

            {{-- TOMBOL AKSI --}}
            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-5">
                <p class="text-xs" :class="hasChanges() ? 'text-blue-600 font-semibold' : 'text-slate-400'">
                    <span x-show="!hasChanges()">Belum ada perubahan pada data materi.</span>
                    <span x-show="hasChanges()" x-cloak>Terdapat perubahan yang siap disimpan.</span>
                </p>

                <div class="flex items-center gap-3 ml-auto">
                    <a href="{{ route('guru.materi') }}"
                        class="rounded-xl border border-slate-200 bg-white px-5 py-2.5 text-sm font-semibold text-slate-600 transition hover:bg-slate-50">
                        Batal
                    </a>
                    <button
                        type="submit"
                        :disabled="isSubmitting || !hasChanges()"
                        :class="hasChanges()
                            ? 'bg-blue-600 text-white shadow-sm shadow-blue-200 hover:bg-blue-700 active:scale-[0.98] cursor-pointer'
                            : 'bg-slate-200 text-slate-400 cursor-not-allowed'"
                        class="inline-flex items-center justify-center gap-2 rounded-xl px-6 py-2.5 text-sm font-bold transition disabled:opacity-70"
                    >
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                        </svg>
                        Simpan Perubahan
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>
@endsection
