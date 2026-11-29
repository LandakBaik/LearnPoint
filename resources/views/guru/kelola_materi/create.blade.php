@extends('layouts.app')

@section('title', 'Tambah Materi Pembelajaran')

@section('content')
<div class="max-w-7xl mx-auto space-y-6 text-slate-900" x-data="{
    mapelData: {{ Js::from(array_values($mapelData)) }},
    selectedMapel: '{{ old('mapel_id') }}',
    selectedTingkatan: '{{ old('tingkatan') }}',
    selectedKelasIds: {{ Js::from(array_map('strval', old('pengampu_kelas_ids', []))) }},
    status: '{{ old('status', 'published') }}',
    publishedAt: '{{ old('published_at') }}',
    tingkatans: [],
    kelases: [],
    isSubmitting: false,

    fileName: '',
    fileSize: '',
    hasFile: false,

    init() {
        if (this.selectedMapel) {
            this.updateTingkatan(false);
            if (this.selectedTingkatan) {
                this.updateKelas();
            }
        }

        @if($errors->any())
            Swal.fire({
                icon: 'error',
                title: 'Gagal Menyimpan Materi',
                html: `{!! implode('<br>', $errors->all()) !!}`,
                confirmButtonColor: '#ef4444',
                confirmButtonText: 'Perbaiki'
            });
        @endif
    },

    validateAndSubmit(event) {
        if (this.status !== 'draft') {
            if (!this.selectedMapel || !this.selectedTingkatan) {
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
                    title: 'Kelas Sasaran Belum Dipilih',
                    text: 'Pilih minimal satu kelas sasaran untuk materi yang akan dipublikasikan atau dijadwalkan.',
                    confirmButtonColor: '#ef4444',
                    confirmButtonText: 'Pilih Kelas'
                });
                return;
            }

            if (!this.hasFile) {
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

    updateTingkatan(resetKelas = true) {
        let mapel = this.mapelData.find(m => String(m.id) === String(this.selectedMapel));
        if (mapel && mapel.tingkatans) {
            this.tingkatans = Object.keys(mapel.tingkatans).sort();
        } else {
            this.tingkatans = [];
        }

        if (resetKelas) {
            this.selectedKelasIds = [];
        }

        if (!this.selectedTingkatan || !this.tingkatans.includes(String(this.selectedTingkatan))) {
            this.selectedTingkatan = '';
            this.kelases = [];
        } else {
            this.updateKelas();
        }
    },

    updateKelas() {
        let mapel = this.mapelData.find(m => String(m.id) === String(this.selectedMapel));
        if (mapel && this.selectedTingkatan && mapel.tingkatans[this.selectedTingkatan]) {
            this.kelases = mapel.tingkatans[this.selectedTingkatan];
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
            this.hasFile = true;
        } else {
            this.hasFile = false;
            this.fileName = '';
            this.fileSize = '';
        }
    }
}">

    {{-- HEADER HALAMAN (KONSISTEN DENGAN TUGAS & UJIAN) --}}
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight">Tambah Materi</h1>
            <p class="text-sm text-slate-500 mt-1">Buat materi pembelajaran baru, tentukan kelas sasaran, dan atur jadwal peluncuran.</p>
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
        <form action="{{ route('guru.materi.store') }}" method="POST" enctype="multipart/form-data" class="p-6 sm:p-8 space-y-6" @submit="validateAndSubmit($event)">
            @csrf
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
                    value="{{ old('judul') }}"
                    placeholder="Contoh: Sistem Persamaan Linear Satu Variabel"
                    maxlength="200"
                    required
                    class="w-full rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-800 outline-none transition placeholder:text-slate-400 focus:border-blue-500 focus:bg-white focus:ring-2 focus:ring-blue-100"
                >
                <p class="text-xs text-slate-400">Masukkan judul materi yang singkat dan jelas (maksimal 200 karakter).</p>
                @error('judul')
                    <p class="text-xs font-semibold text-red-600 mt-1">{{ $message }}</p>
                @enderror
            </div>

            {{-- DESKRIPSI MATERI --}}
            <div class="space-y-1.5">
                <label for="deskripsi" class="block text-sm font-semibold text-slate-700">
                    Deskripsi / Petunjuk Belajar <span class="text-xs font-normal text-slate-400">(Opsional)</span>
                </label>
                <textarea
                    name="deskripsi"
                    id="deskripsi"
                    rows="3"
                    placeholder="Tambahkan penjelasan singkat atau petunjuk belajar untuk siswa..."
                    maxlength="1000"
                    class="w-full rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-800 outline-none transition placeholder:text-slate-400 focus:border-blue-500 focus:bg-white focus:ring-2 focus:ring-blue-100"
                >{{ old('deskripsi') }}</textarea>
            </div>

            {{-- MODE PUBLIKASI (GAYA CARD BUTTON SEPERTI JENIS TUGAS) --}}
            <div class="space-y-2">
                <label class="block text-sm font-semibold text-slate-700">
                    Mode Peluncuran Materi <span class="text-red-500">*</span>
                </label>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    {{-- PUBLIKASI LANGSUNG --}}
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
                                <p class="mt-0.5 text-xs leading-5 text-slate-500">Materi langsung tampil di siswa &amp; kirim notifikasi.</p>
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
                                <p class="mt-0.5 text-xs leading-5 text-slate-500">Tentukan tanggal &amp; jam rilis otomatis ke siswa.</p>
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
                                <p class="mt-0.5 text-xs leading-5 text-slate-500">Simpan sementara (kelas &amp; file boleh dikosongkan).</p>
                            </div>
                            <svg x-show="status === 'draft'" class="h-5 w-5 shrink-0 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="m5 12 4 4L19 6" />
                            </svg>
                        </div>
                    </button>
                </div>

                {{-- INPUT WAKTU JADWAL PELUNCURAN --}}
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
                    <p class="text-xs text-amber-700">Materi akan otomatis dipublikasikan dan mengirim notifikasi ke siswa tepat pada jadwal di atas.</p>
                    @error('published_at')
                        <p class="text-xs font-semibold text-red-600 mt-1">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div class="border-t border-slate-100"></div>

            {{-- MATA PELAJARAN & TARGET KELAS (KONSISTEN DENGAN UJIAN & TUGAS) --}}
            <div class="space-y-3">
                <div class="flex items-center justify-between">
                    <div>
                        <label class="block text-sm font-semibold text-slate-800">
                            Mata Pelajaran &amp; Target Kelas <span class="text-red-500" x-show="status !== 'draft'">*</span>
                        </label>
                        <p class="mt-0.5 text-xs text-slate-400">Pilih mata pelajaran, tingkatan, lalu centang satu atau beberapa kelas sasaran.</p>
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
                                x-model="selectedMapel"
                                @change="updateTingkatan(true)"
                                :required="status !== 'draft'"
                                class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm text-slate-700 outline-none transition focus:border-blue-500 focus:ring-2 focus:ring-blue-100 cursor-pointer"
                            >
                                <option value="">-- Pilih Mata Pelajaran --</option>
                                <template x-for="mapel in mapelData" :key="mapel.id">
                                    <option :value="mapel.id" :selected="String(mapel.id) === String(selectedMapel)" x-text="mapel.nama"></option>
                                </template>
                            </select>
                            @error('mapel_id')
                                <p class="text-xs font-semibold text-red-600 mt-1">{{ $message }}</p>
                            @enderror
                        </div>

                        {{-- 2. TINGKATAN KELAS --}}
                        <div>
                            <label for="tingkatan" class="block text-xs font-semibold text-slate-700 mb-1.5">
                                2. Tingkatan Kelas <span class="text-red-500" x-show="status !== 'draft'">*</span>
                            </label>
                            <select
                                name="tingkatan"
                                id="tingkatan"
                                x-model="selectedTingkatan"
                                @change="selectedKelasIds = []; updateKelas()"
                                :disabled="!selectedMapel || tingkatans.length === 0"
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

                        <div x-show="!selectedMapel" class="p-4 bg-white border border-dashed border-slate-300 rounded-xl text-center text-xs text-slate-500">
                            Pilih mata pelajaran terlebih dahulu.
                        </div>

                        <div x-show="selectedMapel && !selectedTingkatan" style="display: none;" class="p-4 bg-white border border-dashed border-slate-300 rounded-xl text-center text-xs text-slate-500">
                            Pilih tingkatan kelas untuk menampilkan daftar kelas.
                        </div>

                        <div x-show="selectedMapel && selectedTingkatan" style="display: none;" class="space-y-2.5">
                            {{-- Pilih Semua --}}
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

                        @error('pengampu_kelas_ids')
                            <p class="text-xs font-semibold text-red-600 mt-1.5">{{ $message }}</p>
                        @enderror
                    </div>
                </div>
            </div>

            <div class="border-t border-slate-100"></div>

            {{-- BERKAS MATERI & VIDEO YOUTUBE (KONSISTEN DENGAN UPLOAD TUGAS) --}}
            <div class="space-y-4">
                <div class="space-y-2">
                    <div class="flex items-center justify-between">
                        <div>
                            <label class="block text-sm font-semibold text-slate-700">
                                Dokumen Materi (PDF / PPT / PPTX) <span class="text-red-500" x-show="status !== 'draft'">*</span>
                            </label>
                            <p class="mt-0.5 text-xs text-slate-400">Unggah modul atau slide presentasi pembelajaran untuk siswa.</p>
                        </div>
                        <span x-show="status === 'draft'" class="rounded-full bg-blue-50 border border-blue-200 px-2.5 py-1 text-xs font-semibold text-blue-700">
                            Opsional untuk Draft
                        </span>
                    </div>

                    <div class="relative overflow-hidden rounded-xl border-2 border-dashed border-blue-200 bg-slate-50 p-5 text-center transition hover:border-blue-400 hover:bg-blue-50/40">
                        <input
                            type="file"
                            id="file_materi"
                            name="file_materi"
                            accept=".pdf,.ppt,.pptx"
                            @change="handleFileChange($event)"
                            :required="status !== 'draft'"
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
                            <p class="mt-2.5 text-xs font-semibold text-blue-600">Pilih berkas dari perangkat</p>
                        </div>
                    </div>

                    @error('file_materi')
                        <p class="text-xs font-semibold text-red-600 mt-1">{{ $message }}</p>
                    @enderror

                    <template x-if="hasFile">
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
                                @click="hasFile=false; fileName=''; fileSize=''; document.getElementById('file_materi').value=''"
                                class="relative z-20 shrink-0 rounded-lg p-2 text-red-500 transition hover:bg-red-50 hover:text-red-700 cursor-pointer">
                                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                </svg>
                            </button>
                        </div>
                    </template>
                </div>

                {{-- TAUTAN YOUTUBE --}}
                <div class="space-y-1.5 pt-2">
                    <label for="url_youtube" class="block text-sm font-semibold text-slate-700">
                        Tautan Video YouTube <span class="text-xs font-normal text-slate-400">(Opsional)</span>
                    </label>
                    <input
                        type="url"
                        name="url_youtube"
                        id="url_youtube"
                        value="{{ old('url_youtube') }}"
                        placeholder="Contoh: https://www.youtube.com/watch?v=..."
                        maxlength="2048"
                        class="w-full rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-800 outline-none transition placeholder:text-slate-400 focus:border-blue-500 focus:bg-white focus:ring-2 focus:ring-blue-100"
                    >
                    @error('url_youtube')
                        <p class="text-xs font-semibold text-red-600 mt-1">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            {{-- TOMBOL AKSI --}}
            <div class="flex flex-wrap items-center justify-end gap-3 border-t border-slate-100 pt-5">
                <a href="{{ route('guru.materi') }}"
                    class="rounded-xl border border-slate-200 bg-white px-5 py-2.5 text-sm font-semibold text-slate-600 transition hover:bg-slate-50">
                    Batal
                </a>
                <button
                    type="submit"
                    :disabled="isSubmitting"
                    class="inline-flex items-center justify-center gap-2 rounded-xl bg-blue-600 px-6 py-2.5 text-sm font-bold text-white shadow-sm shadow-blue-200 transition hover:bg-blue-700 active:scale-[0.98] disabled:opacity-50 cursor-pointer"
                >
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                    </svg>
                    <span x-text="status === 'draft' ? 'Simpan Draft' : (status === 'scheduled' ? 'Jadwalkan Materi' : 'Publikasikan Materi')">Simpan Materi</span>
                </button>
            </div>
        </form>
    </div>
</div>
@endsection
