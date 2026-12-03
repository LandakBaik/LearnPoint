@extends('layouts.app')

@section('title', 'Edit Tugas')

@section('content')
@php
$bolehEditWaktuMulai = !$tugas->waktu_mulai ||
now()->lt(\Carbon\Carbon::parse($tugas->waktu_mulai));

// Relasi pengampuKelas adalah relasi tunggal, bukan collection.
$pengampuKelasAktif = $tugas->pengampuKelas ?? null;
@endphp

<div
    x-data="{
        showEditModal: true,
        editData: {},
        jenisTugas: 'upload',
        hasFileEdit: false,
        fileNameEdit: '',
        fileSizeEdit: '',

        buatIdPasangan() {
            return 'pasangan_' + Math.random().toString(36).substring(2, 10);
        },

        bukaModal(data, formattedDeadline = '') {
            this.editData = JSON.parse(JSON.stringify(data || {}));

            let tipe = String(
                data.tipe ?? data.tipe_tugas ?? data.jenis_tugas ?? ''
            ).toLowerCase().trim();

            this.jenisTugas = [
                'pilgan',
                'pilihan_ganda',
                'pilihan ganda'
            ].includes(tipe) ? 'pilihan_ganda' : 'upload';

            // Jenis tugas mengikuti data tersimpan dan tidak bisa diganti.
            this.editData.tipe = this.jenisTugas;
            this.editData.deskripsi = this.editData.deskripsi ?? '';

            this.editData.deadline = formattedDeadline
                ? String(formattedDeadline).replace(' ', 'T').substring(0, 16)
                : '';

            if (this.jenisTugas === 'pilihan_ganda') {
                let soals = Array.isArray(this.editData.soals)
                    ? this.editData.soals
                    : [];

                this.editData.soals = soals.map(soal => {
                    let pilihan = soal.pilihan || {};

                    if (typeof pilihan === 'string') {
                        try {
                            pilihan = JSON.parse(pilihan);
                        } catch (e) {
                            pilihan = {};
                        }
                    }

                    let tipeSoal = soal.tipe_soal || 'single_choice';
                    let kunci = soal.kunci_jawaban ?? [];

                    if (typeof kunci === 'string') {
                        try {
                            kunci = JSON.parse(kunci);
                        } catch (e) {
                            kunci = kunci ? [kunci] : [];
                        }
                    }

                    let kunciMatching = {};

                    if (
                        tipeSoal === 'matching' &&
                        kunci &&
                        typeof kunci === 'object' &&
                        !Array.isArray(kunci)
                    ) {
                        kunciMatching = kunci;
                    } else if (!Array.isArray(kunci)) {
                        kunci = kunci ? [kunci] : [];
                    }

                    let pilihanAktif = ['a', 'b', 'c', 'd', 'e']
                        .filter(huruf =>
                            pilihan[huruf] !== undefined &&
                            pilihan[huruf] !== null
                        );

                    if (pilihanAktif.length < 2) {
                        pilihanAktif = ['a', 'b'];
                    }

                    let pasanganPertanyaan = Array.isArray(pilihan.pertanyaan)
                        ? pilihan.pertanyaan
                        : Object.values(pilihan.pertanyaan || {});

                    let pasanganJawaban = Array.isArray(pilihan.jawaban)
                        ? pilihan.jawaban
                        : Object.values(pilihan.jawaban || {});

                    pasanganPertanyaan = pasanganPertanyaan.map(item => ({
                        id: item.id ?? this.buatIdPasangan(),
                        teks: item.teks ?? item.pertanyaan ?? ''
                    }));

                    pasanganJawaban = pasanganJawaban.map(item => ({
                        id: item.id ?? this.buatIdPasangan(),
                        teks: item.teks ?? item.jawaban ?? ''
                    }));

                    if (pasanganPertanyaan.length < 2) {
                        pasanganPertanyaan = [
                            { id: this.buatIdPasangan(), teks: '' },
                            { id: this.buatIdPasangan(), teks: '' }
                        ];
                    }

                    if (pasanganJawaban.length < 2) {
                        pasanganJawaban = [
                            { id: this.buatIdPasangan(), teks: '' },
                            { id: this.buatIdPasangan(), teks: '' }
                        ];
                    }

                    return {
                        ...soal,
                        pertanyaan: soal.pertanyaan ?? '',
                        tipe_soal: tipeSoal,

                        pilihan: {
                            a: pilihan.a ?? '',
                            b: pilihan.b ?? '',
                            c: pilihan.c ?? '',
                            d: pilihan.d ?? '',
                            e: pilihan.e ?? ''
                        },

                        pilihanAktif,

                        kunci_jawaban: tipeSoal === 'single_choice'
                            ? (kunci[0] ?? '')
                            : '',

                        kunci_multiple: tipeSoal === 'multiple_choice'
                            ? kunci
                            : [],

                        pasangan_pertanyaan: pasanganPertanyaan,
                        pasangan_jawaban: pasanganJawaban,
                        kunci_matching: kunciMatching,
                        gambar: soal.gambar ?? ''
                    };
                });

                if (this.editData.soals.length === 0) {
                    this.tambahSoalEdit();
                }
            }

            this.hasFileEdit = false;
            this.fileNameEdit = '';
            this.fileSizeEdit = '';

            let fileLama =
                data.file_tugas ??
                data.file_tugas_input ??
                data.file_lampiran ??
                data.lampiran ??
                data.file ??
                '';

            if (fileLama) {
                this.hasFileEdit = true;
                this.fileNameEdit = String(fileLama).split('/').pop();
                this.fileSizeEdit = 'File lampiran tersimpan';
            }

            // Menggunakan relasi tunggal pengampuKelas.
            let idKelas =
                data.pengampu_kelas_id ??
                data.pengampu_kelas?.id ??
                data.pengampuKelas?.id ??
                data.pengampu_kelas?.pivot?.pengampu_kelas_id ??
                data.pengampuKelas?.pivot?.pengampu_kelas_id ??
                '';

            this.editData.kelasTerpilih = idKelas
                ? String(idKelas)
                : '';

            this.showEditModal = true;

            this.$nextTick(() => {
                const selectMapel = document.getElementById('editFilterMapel');
                const selectTingkat = document.getElementById('editFilterTingkat');
                const dropdown = document.getElementById('editDropdownKelas');

                if (dropdown) dropdown.classList.add('hidden');
                if (selectTingkat) selectTingkat.value = '';

                document.querySelectorAll('.radioPengampuEdit').forEach(radio => {
                    radio.checked =
                        String(radio.value) === this.editData.kelasTerpilih;
                });

                if (this.editData.kelasTerpilih) {
                    window.setMapelKelasEdit?.(this.editData.kelasTerpilih);
                } else {
                    if (selectMapel) selectMapel.value = '';
                    window.resetFilterKelasEdit?.();
                }

                window.updateJumlahEdit?.();

                const error = document.getElementById('editDeadlineError');
                const deadline = document.getElementById('edit_deadline');

                if (error) error.classList.add('hidden');
                if (deadline) deadline.classList.remove('border-red-500');
            });
        },

        tambahSoalEdit() {
            if (!this.editData.soals) {
                this.editData.soals = [];
            }

            this.editData.soals.push({
                pertanyaan: '',
                tipe_soal: 'single_choice',

                pilihan: {
                    a: '',
                    b: '',
                    c: '',
                    d: '',
                    e: ''
                },

                pilihanAktif: ['a', 'b', 'c', 'd', 'e'],
                kunci_jawaban: '',
                kunci_multiple: [],

                pasangan_pertanyaan: [
                    { id: this.buatIdPasangan(), teks: '' },
                    { id: this.buatIdPasangan(), teks: '' }
                ],

                pasangan_jawaban: [
                    { id: this.buatIdPasangan(), teks: '' },
                    { id: this.buatIdPasangan(), teks: '' }
                ],

                kunci_matching: {},
                gambar: ''
            });
        },

        hapusSoalEdit(index) {
            if (this.editData.soals.length <= 1) return;

            this.editData.soals.splice(index, 1);
        },

        tambahPilihanEdit(soal) {
            const tersedia = ['a', 'b', 'c', 'd', 'e']
                .find(huruf => !soal.pilihanAktif.includes(huruf));

            if (!tersedia || soal.pilihanAktif.length >= 5) return;

            soal.pilihanAktif.push(tersedia);
        },

        hapusPilihanEdit(soal, huruf) {
            if (soal.pilihanAktif.length <= 2) return;

            soal.pilihanAktif = soal.pilihanAktif.filter(
                item => item !== huruf
            );

            soal.pilihan[huruf] = '';

            if (soal.kunci_jawaban === huruf) {
                soal.kunci_jawaban = '';
            }

            soal.kunci_multiple = (soal.kunci_multiple || [])
                .filter(item => item !== huruf);
        },

        tambahPasanganEdit(soal) {
            if (soal.pasangan_pertanyaan.length >= 5) return;

            soal.pasangan_pertanyaan.push({
                id: this.buatIdPasangan(),
                teks: ''
            });

            soal.pasangan_jawaban.push({
                id: this.buatIdPasangan(),
                teks: ''
            });
        },

        hapusPasanganEdit(soal, index) {
            if (soal.pasangan_pertanyaan.length <= 2) return;

            const id = soal.pasangan_pertanyaan[index]?.id;

            soal.pasangan_pertanyaan.splice(index, 1);
            soal.pasangan_jawaban.splice(index, 1);

            if (id) {
                delete soal.kunci_matching[id];
            }
        },

        hapusLampiranEdit() {
            this.hasFileEdit = false;
            this.fileNameEdit = '';
            this.fileSizeEdit = '';

            const input = document.getElementById('edit_file_tugas_input');

            if (input) input.value = '';

            const hapusInput = document.getElementById('hapus_lampiran_edit');

            if (hapusInput) hapusInput.value = '1';
        },

        pilihFileEdit(event) {
            const file = event.target.files?.[0];

            if (!file) return;

            this.hasFileEdit = true;
            this.fileNameEdit = file.name;
            this.fileSizeEdit =
                (file.size / 1024 / 1024).toFixed(2) + ' MB';

            const hapusInput = document.getElementById('hapus_lampiran_edit');

            if (hapusInput) hapusInput.value = '0';
        }
    }"
    x-init="bukaModal(
        @js($tugas),
        @js(old('deadline', $tugas->deadline?->format('Y-m-d\TH:i') ?? ''))
    )"
    class="mx-auto max-w-7xl space-y-6 text-slate-900">

    {{-- HEADER --}}
    <div class="flex items-center gap-3">
        <a href="{{ route('guru.tugas') }}"
            aria-label="Kembali ke daftar tugas"
            title="Kembali"
            class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-600 shadow-sm transition hover:border-slate-300 hover:bg-slate-50">

            <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="m15 18-6-6 6-6" />
            </svg>
        </a>

        <div>
            <h1 class="text-2xl font-extrabold tracking-tight text-slate-900 sm:text-3xl">
                Edit Tugas
            </h1>

            <p class="mt-0.5 text-sm text-slate-500">
                Perbarui judul, deskripsi, serta batas waktu pengumpulan.
            </p>
        </div>
    </div>

    @if ($errors->any())
    <div id="editValidationErrors" class="hidden">
        @foreach ($errors->all() as $error)
        <span>{{ $error }}</span>
        @endforeach
    </div>
    @endif

    <div class="w-full overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-sm">

        <form action="{{ route('guru.tugas.update', $tugas->id) }}"
            method="POST"
            enctype="multipart/form-data"
            id="formEditTugas"
            class="space-y-5 p-6 sm:p-8">

            @csrf
            @method('PUT')

            <input type="hidden" name="tipe" :value="jenisTugas">

            {{-- JUDUL --}}
            <div class="space-y-1.5">
                <label class="block text-sm font-semibold text-slate-700">
                    Judul Tugas <span class="text-red-500">*</span>
                </label>

                <input type="text"
                    name="judul"
                    value="{{ old('judul', $tugas->judul) }}"
                    required
                    placeholder="Contoh: Tugas Praktikum Pemrograman Web"
                    class="w-full rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-800 outline-none transition placeholder:text-slate-400 focus:border-blue-500 focus:bg-white focus:ring-2 focus:ring-blue-100">

                <p class="text-xs text-slate-400">
                    Masukkan judul tugas yang singkat dan mudah dipahami.
                </p>
            </div>

            {{-- DESKRIPSI --}}
            <div class="space-y-2">
                <label class="block text-sm font-semibold text-slate-700">
                    Deskripsi Tugas
                    <span class="text-xs font-normal text-slate-400">(Opsional)</span>
                </label>

                <textarea name="deskripsi"
                    rows="3"
                    placeholder="Tambahkan penjelasan atau instruksi pengerjaan tugas..."
                    class="w-full rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-800 outline-none transition placeholder:text-slate-400 focus:border-blue-500 focus:bg-white focus:ring-2 focus:ring-blue-100">{{ old('deskripsi', $tugas->deskripsi) }}</textarea>
            </div>

            {{-- JENIS TUGAS (READ ONLY) --}}
            <div class="space-y-2">
                <label class="block text-sm font-semibold text-slate-700">
                    Jenis Tugas
                </label>

                <div class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                    <div class="flex items-center gap-3">

                        {{-- UPLOAD FILE --}}
                        <template x-if="jenisTugas === 'upload'">
                            <div class="flex w-full items-center gap-3">
                                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-blue-100 text-blue-600">
                                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                                            d="M12 16V4m0 0L7 9m5-5 5 5M5 14v5a1 1 0 001 1h12a1 1 0 001-1v-5" />
                                    </svg>
                                </div>

                                <div class="min-w-0 flex-1">
                                    <p class="text-sm font-bold text-slate-800">
                                        Upload File
                                    </p>
                                    <p class="mt-1 text-xs text-slate-500">
                                        Siswa mengumpulkan dokumen atau berkas tugas.
                                    </p>
                                </div>

                                <span class="text-xs font-semibold text-slate-400">
                                    Tersimpan
                                </span>
                            </div>
                        </template>

                        {{-- PILIHAN GANDA --}}
                        <template x-if="jenisTugas === 'pilihan_ganda'">
                            <div class="flex w-full items-center gap-3">
                                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-blue-100 text-blue-600">
                                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                                            d="M9 5h10M9 12h10M9 19h10M4 5h.01M4 12h.01M4 19h.01" />
                                    </svg>
                                </div>

                                <div class="min-w-0 flex-1">
                                    <p class="text-sm font-bold text-slate-800">
                                        Pilihan Ganda
                                    </p>
                                    <p class="mt-1 text-xs text-slate-500">
                                        Siswa mengerjakan soal dengan pilihan jawaban.
                                    </p>
                                </div>

                                <span class="text-xs font-semibold text-slate-400">
                                    Tersimpan
                                </span>
                            </div>
                        </template>

                    </div>
                </div>

                <p class="text-xs text-slate-400">
                    Jenis tugas tidak dapat diubah setelah tugas dibuat.
                </p>
            </div>

            <div class="border-t border-slate-100"></div>

            {{-- MAPEL DAN KELAS --}}
            <div class="space-y-3">
                <div>
                    <label class="block text-sm font-semibold text-slate-800">
                        Mata Pelajaran & Kelas
                    </label>

                    <p class="mt-1 text-xs text-slate-400">
                        Mata pelajaran dan kelas tugas ini tidak dapat diubah.
                    </p>
                </div>

                <div class="grid grid-cols-1 gap-3 rounded-xl border border-slate-200 bg-slate-50/50 p-3 md:grid-cols-2">

                    <div class="space-y-2">
                        <label class="block text-xs font-semibold text-slate-700">
                            Mata Pelajaran
                        </label>

                        <select id="editFilterMapel"
                            disabled
                            class="w-full cursor-not-allowed rounded-xl border border-slate-200 bg-slate-100 px-3 py-3 text-sm text-slate-600 outline-none">

                            <option value="">-- Mata Pelajaran --</option>

                            @foreach(($mapels ?? []) as $mapel)
                            <option value="{{ (string) $mapel->id }}">
                                {{ $mapel->nama_mapel }}
                            </option>
                            @endforeach

                        </select>
                    </div>

                    <div class="space-y-2">
                        <label class="block text-xs font-semibold text-slate-700">
                            Kelas
                        </label>

                        <button type="button"
                            id="editBtnBukaKelas"
                            disabled
                            class="flex w-full cursor-not-allowed items-center justify-between rounded-xl border border-slate-200 bg-slate-100 px-3 py-3 text-sm text-slate-600">

                            <span id="editTeksPilihKelas" class="truncate">
                                Kelas tugas
                            </span>

                            <svg id="editIconKelas" class="h-4 w-4 shrink-0"
                                fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="m19 9-7 7-7-7" />
                            </svg>
                        </button>
                    </div>

                    <div id="editDropdownKelas" class="hidden">
                        <select id="editFilterTingkat">
                            <option value="">Semua Tingkat</option>
                        </select>

                        <div id="editDaftarPengampu">

                            @foreach(($pengampuKelases ?? []) as $pk)
                            <label
                                class="itemPengampuEdit"
                                data-tingkat="{{ $pk->kelas?->tingkatan ?? preg_replace('/\D/', '', $pk->kelas?->nama_kelas ?? '') }}"
                                data-mapel="{{ (string) ($pk->guruMapel?->mapel_id ?? '') }}">

                                <input type="radio"
                                    name="radio_pengampu_kelas_edit"
                                    value="{{ $pk->id }}"
                                    class="radioPengampuEdit"
                                    disabled>

                                <span class="namaKelasEdit">
                                    {{ $pk->kelas?->nama_kelas ?? 'Nama kelas tidak tersedia' }}
                                </span>
                            </label>
                            @endforeach

                        </div>

                        <p id="editPesanPilihMapel"></p>
                        <p id="editPesanKelasKosong"></p>
                        <p id="editJumlahTerpilih"></p>
                    </div>
                </div>

                <input type="hidden"
                    name="pengampu_kelas_id"
                    :value="editData.kelasTerpilih || ''">
            </div>

            {{-- LAMPIRAN --}}
            <template x-if="jenisTugas === 'upload'">
                <div class="space-y-3">

                    <div>
                        <label class="block text-sm font-semibold text-slate-700">
                            Lampiran Lembar Kerja / Dokumen Pendukung
                        </label>

                        <p class="mt-1 text-xs text-slate-400">
                            Unggah dokumen pendukung untuk membantu siswa mengerjakan tugas.
                        </p>
                    </div>

                    <div class="relative overflow-hidden rounded-xl border-2 border-dashed border-blue-200 bg-slate-50 p-5 text-center transition hover:border-blue-400 hover:bg-blue-50/40">

                        <input type="file"
                            name="file_tugas_input"
                            id="edit_file_tugas_input"
                            accept=".pdf,.docx,.jpg,.jpeg,.png"
                            @change="pilihFileEdit($event)"
                            class="absolute inset-0 z-10 h-full w-full cursor-pointer opacity-0">

                        <div class="pointer-events-none flex flex-col items-center">

                            <div class="mb-3 flex h-14 w-14 items-center justify-center rounded-full bg-blue-100 text-blue-600">
                                <svg class="h-7 w-7" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                                        d="M12 16V4m0 0L7 9m5-5 5 5M5 14v5a1 1 0 001 1h12a1 1 0 001-1v-5" />
                                </svg>
                            </div>

                            <p class="text-sm font-bold text-slate-800">
                                Klik atau tarik berkas ke sini
                            </p>

                            <p class="mt-2 text-xs text-slate-400">
                                Maksimal ukuran file: 10 MB (.pdf, .docx, .jpg, .png)
                            </p>

                            <p class="mt-3 text-xs font-semibold text-blue-600">
                                Pilih berkas dari perangkat
                            </p>
                        </div>
                    </div>

                    <template x-if="hasFileEdit">
                        <div class="flex items-center justify-between gap-3 rounded-xl border border-blue-100 bg-blue-50 p-3">

                            <div class="flex min-w-0 items-center gap-3">
                                <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-white text-blue-600">
                                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                                            d="M7 3h7l5 5v13H7a2 2 0 01-2-2V5a2 2 0 012-2zM14 3v5h5M9 13h6M9 17h6" />
                                    </svg>
                                </div>

                                <div class="min-w-0">
                                    <p class="truncate text-sm font-bold text-slate-800"
                                        x-text="fileNameEdit"></p>

                                    <p class="mt-1 text-xs text-slate-500"
                                        x-text="fileSizeEdit"></p>
                                </div>
                            </div>

                            <button type="button"
                                @click="hapusLampiranEdit()"
                                class="relative z-20 shrink-0 rounded-lg p-2 text-red-500 transition hover:bg-red-50 hover:text-red-700">

                                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M6 18L18 6M6 6l12 12" />
                                </svg>
                            </button>
                        </div>
                    </template>

                    <input type="hidden"
                        name="hapus_lampiran"
                        id="hapus_lampiran_edit"
                        value="0">

                    <p class="text-xs text-slate-400">
                        Kosongkan jika tidak ingin mengganti lampiran sebelumnya.
                    </p>
                </div>
            </template>

            {{-- PILIHAN GANDA --}}
            <template x-if="jenisTugas === 'pilihan_ganda'">
                <div class="space-y-3">

                    <div class="border-b border-slate-100 pb-3">
                        <h4 class="text-sm font-bold text-slate-800">
                            Daftar Soal Pilihan Ganda
                        </h4>

                        <p class="mt-1 text-xs text-slate-500">
                            Tambahkan atau perbarui pertanyaan dan pilihan jawaban.
                        </p>
                    </div>

                    <div class="rounded-xl border border-blue-100 bg-blue-50 p-3">
                        <div class="flex items-start gap-3">

                            <svg class="mt-0.5 h-5 w-5 shrink-0 text-blue-600"
                                fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                                    d="M12 9v3m0 4h.01M10.3 3.86L1.82 18.14A2 2 0 003.53 21h16.94a2 2 0 001.71-2.86L13.7 3.86a2 2 0 00-3.4 0z" />
                            </svg>

                            <div>
                                <p class="text-xs font-bold text-blue-800">
                                    Penilaian Otomatis
                                </p>

                                <p class="mt-1 text-xs leading-5 text-blue-700">
                                    Total nilai maksimal adalah 100. Bobot setiap soal dihitung otomatis berdasarkan jumlah soal.
                                </p>
                            </div>
                        </div>
                    </div>

                    <template x-for="(soal,index) in editData.soals"
                        :key="soal.id || index">

                        <div class="space-y-3 rounded-xl border border-slate-200 bg-white p-3">

                            <div class="flex items-center justify-between">
                                <h5 class="text-sm font-bold text-slate-800"
                                    x-text="'Pertanyaan ' + (index + 1)"></h5>

                                <button type="button"
                                    x-show="editData.soals.length > 1"
                                    @click="hapusSoalEdit(index)"
                                    class="rounded-lg p-1.5 text-red-500 transition hover:bg-red-50"
                                    title="Hapus soal">

                                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                                            d="M6 7h12m-10 0V5h8v2m-9 0 1 13h6l1-13M10 11v5m4-5v5" />
                                    </svg>
                                </button>
                            </div>

                            <input type="hidden"
                                :name="'soal[' + index + '][id]'"
                                :value="soal.id || ''">

                            {{-- JENIS SOAL --}}
                            <div class="space-y-1.5">
                                <label class="block text-xs font-semibold text-slate-700">
                                    Jenis Pertanyaan
                                </label>

                                <select
                                    :name="'soal[' + index + '][tipe_soal]'"
                                    x-model="soal.tipe_soal"
                                    @change="soal.kunci_jawaban=''; soal.kunci_multiple=[]; soal.kunci_matching={};"
                                    class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm outline-none focus:border-blue-500 focus:bg-white focus:ring-2 focus:ring-blue-100">

                                    <option value="single_choice">Pilihan Tunggal</option>
                                    <option value="multiple_choice">Pilihan Lebih dari Satu</option>
                                    <option value="matching">Menjodohkan</option>
                                </select>
                            </div>

                            {{-- PERTANYAAN --}}
                            <div class="space-y-1.5">
                                <label class="block text-xs font-semibold text-slate-700">
                                    Pertanyaan <span class="text-red-500">*</span>
                                </label>

                                <textarea
                                    :name="'soal[' + index + '][pertanyaan]'"
                                    x-model="soal.pertanyaan"
                                    required
                                    rows="3"
                                    placeholder="Tuliskan pertanyaan..."
                                    class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm outline-none transition focus:border-blue-500 focus:bg-white focus:ring-2 focus:ring-blue-100"></textarea>
                            </div>

                            {{-- GAMBAR SOAL --}}
                            <div class="space-y-2">
                                <label class="block text-xs font-semibold text-slate-700">
                                    Gambar Soal
                                    <span class="font-normal text-slate-400">(Opsional)</span>
                                </label>

                                <template x-if="soal.gambar">
                                    <div class="rounded-xl border border-slate-200 bg-slate-50 p-3">

                                        <p class="mb-2 text-xs font-medium text-slate-500">
                                            Gambar yang sudah tersimpan
                                        </p>

                                        <img
                                            :src="'{{ asset('storage') }}/' + soal.gambar"
                                            alt="Gambar soal"
                                            class="max-h-48 rounded-lg object-contain">

                                        <p class="mt-2 text-xs text-slate-400">
                                            Upload gambar baru jika ingin mengganti gambar sebelumnya.
                                        </p>
                                    </div>
                                </template>

                                <input type="file"
                                    :name="'soal[' + index + '][gambar]'"
                                    accept="image/png,image/jpeg"
                                    class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm file:mr-3 file:rounded-lg file:border-0 file:bg-blue-100 file:px-3 file:py-2 file:text-xs file:font-bold file:text-blue-700">

                                <p class="text-xs text-slate-400">
                                    Format JPG, JPEG, atau PNG. Maksimal 2 MB.
                                </p>
                            </div>

                            {{-- PILIHAN SINGLE / MULTIPLE --}}
                            <template x-if="
                                soal.tipe_soal === 'single_choice' ||
                                soal.tipe_soal === 'multiple_choice'
                            ">
                                <div class="space-y-3">

                                    <div class="flex items-center justify-between gap-2">
                                        <label class="block text-xs font-semibold text-slate-700">
                                            Pilihan Jawaban
                                            <span class="font-normal text-slate-400">
                                                (Minimal 2 pilihan)
                                            </span>
                                        </label>

                                        <button type="button"
                                            @click="tambahPilihanEdit(soal)"
                                            :disabled="soal.pilihanAktif.length >= 5"
                                            class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1.5 text-xs font-bold text-blue-600 transition hover:bg-blue-50 disabled:cursor-not-allowed disabled:opacity-40">

                                            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                    d="M12 5v14m-7-7h14" />
                                            </svg>

                                            Tambah
                                        </button>
                                    </div>

                                    <template x-for="huruf in soal.pilihanAktif"
                                        :key="huruf">

                                        <div class="flex items-center gap-2">

                                            <span
                                                class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-blue-50 text-xs font-bold text-blue-700"
                                                x-text="huruf.toUpperCase()"></span>

                                            <input type="text"
                                                :name="'soal[' + index + '][pilihan][' + huruf + ']'"
                                                x-model="soal.pilihan[huruf]"
                                                required
                                                :placeholder="'Pilihan ' + huruf.toUpperCase()"
                                                class="min-w-0 flex-1 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm outline-none transition focus:border-blue-500 focus:bg-white focus:ring-2 focus:ring-blue-100">

                                            <button type="button"
                                                @click="hapusPilihanEdit(soal, huruf)"
                                                :disabled="soal.pilihanAktif.length <= 2"
                                                class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-slate-400 transition hover:bg-red-50 hover:text-red-500 disabled:cursor-not-allowed disabled:opacity-30"
                                                title="Hapus pilihan">

                                                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                                                        d="M6 7h12m-10 0V5h8v2m-9 0 1 13h6l1-13M10 11v5m4-5v5" />
                                                </svg>
                                            </button>
                                        </div>
                                    </template>

                                    {{-- KUNCI SINGLE --}}
                                    <template x-if="soal.tipe_soal === 'single_choice'">
                                        <div class="space-y-1.5">

                                            <label class="block text-xs font-semibold text-slate-700">
                                                Kunci Jawaban
                                            </label>

                                            <select
                                                :name="'soal[' + index + '][kunci_jawaban]'"
                                                x-model="soal.kunci_jawaban"
                                                required
                                                class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm outline-none focus:border-blue-500 focus:bg-white focus:ring-2 focus:ring-blue-100">

                                                <option value="">Pilih Kunci Jawaban</option>

                                                <template x-for="huruf in soal.pilihanAktif"
                                                    :key="huruf">

                                                    <option
                                                        :value="huruf"
                                                        :disabled="!soal.pilihan[huruf]?.trim()"
                                                        x-text="huruf.toUpperCase()"></option>
                                                </template>
                                            </select>
                                        </div>
                                    </template>

                                    {{-- KUNCI MULTIPLE --}}
                                    <template x-if="soal.tipe_soal === 'multiple_choice'">
                                        <div class="space-y-2">

                                            <label class="block text-xs font-semibold text-slate-700">
                                                Kunci Jawaban
                                                <span class="font-normal text-slate-400">
                                                    (Pilih satu atau lebih)
                                                </span>
                                            </label>

                                            <template x-for="huruf in soal.pilihanAktif"
                                                :key="huruf">

                                                <label class="flex cursor-pointer items-center gap-2 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2">

                                                    <input type="checkbox"
                                                        :name="'soal[' + index + '][kunci_jawaban][]'"
                                                        :value="huruf"
                                                        x-model="soal.kunci_multiple"
                                                        :disabled="!soal.pilihan[huruf]?.trim()"
                                                        class="rounded border-slate-300 text-blue-600 focus:ring-blue-500">

                                                    <span class="text-xs font-semibold text-slate-700"
                                                        x-text="huruf.toUpperCase()"></span>
                                                </label>
                                            </template>
                                        </div>
                                    </template>

                                </div>
                            </template>

                            {{-- MENJODOHKAN --}}
                            <template x-if="soal.tipe_soal === 'matching'">
                                <div class="space-y-3">

                                    <div class="flex items-center justify-between gap-2">
                                        <label class="block text-xs font-semibold text-slate-700">
                                            Pasangan Pertanyaan dan Jawaban
                                        </label>

                                        <button type="button"
                                            @click="tambahPasanganEdit(soal)"
                                            :disabled="soal.pasangan_pertanyaan.length >= 5"
                                            class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1.5 text-xs font-bold text-blue-600 transition hover:bg-blue-50 disabled:opacity-40">

                                            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                    d="M12 5v14m-7-7h14" />
                                            </svg>

                                            Tambah Pasangan
                                        </button>
                                    </div>

                                    <p class="text-xs text-slate-400">
                                        Isi minimal 2 pasangan. Setiap pertanyaan dipasangkan dengan satu jawaban.
                                    </p>

                                    <template x-for="(pasangan,pairIndex) in soal.pasangan_pertanyaan"
                                        :key="pasangan.id">

                                        <div class="grid grid-cols-1 gap-2 rounded-xl border border-slate-200 bg-slate-50 p-3">

                                            <div class="space-y-1">
                                                <label class="text-xs font-semibold text-slate-600">
                                                    Pertanyaan
                                                    <span x-text="pairIndex + 1"></span>
                                                </label>

                                                <input type="hidden"
                                                    :name="'soal[' + index + '][pilihan][pertanyaan][' + pairIndex + '][id]'"
                                                    :value="pasangan.id">

                                                <input type="text"
                                                    :name="'soal[' + index + '][pilihan][pertanyaan][' + pairIndex + '][teks]'"
                                                    x-model="pasangan.teks"
                                                    required
                                                    placeholder="Masukkan pertanyaan"
                                                    class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                                            </div>

                                            <div class="space-y-1">
                                                <label class="text-xs font-semibold text-slate-600">
                                                    Jawaban
                                                    <span x-text="pairIndex + 1"></span>
                                                </label>

                                                <input type="hidden"
                                                    :name="'soal[' + index + '][pilihan][jawaban][' + pairIndex + '][id]'"
                                                    :value="soal.pasangan_jawaban[pairIndex].id">

                                                <input type="text"
                                                    :name="'soal[' + index + '][pilihan][jawaban][' + pairIndex + '][teks]'"
                                                    x-model="soal.pasangan_jawaban[pairIndex].teks"
                                                    required
                                                    placeholder="Masukkan jawaban"
                                                    class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                                            </div>

                                            <button type="button"
                                                x-show="soal.pasangan_pertanyaan.length > 2"
                                                @click="hapusPasanganEdit(soal, pairIndex)"
                                                class="flex items-center gap-1 text-xs font-semibold text-red-500 hover:text-red-700 sm:col-span-2">

                                                <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                        d="M6 7h12m-10 0V5h8v2m-9 0 1 13h6l1-13" />
                                                </svg>

                                                Hapus pasangan
                                            </button>
                                        </div>
                                    </template>

                                    {{-- KUNCI MATCHING --}}
                                    <div class="space-y-2">

                                        <label class="block text-xs font-semibold text-slate-700">
                                            Kunci Pasangan Jawaban
                                        </label>

                                        <template x-for="(pasangan,pairIndex) in soal.pasangan_pertanyaan"
                                            :key="pasangan.id">

                                            <div class="grid grid-cols-1 items-center gap-2 sm:grid-cols-2">

                                                <span
                                                    class="rounded-lg bg-blue-50 px-3 py-2 text-xs font-semibold text-blue-700"
                                                    x-text="pasangan.teks || 'Pertanyaan ' + (pairIndex + 1)"></span>

                                                <select
                                                    :name="'soal[' + index + '][kunci_jawaban][' + pasangan.id + ']'"
                                                    x-model="soal.kunci_matching[pasangan.id]"
                                                    required
                                                    class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs outline-none focus:border-blue-500 focus:bg-white focus:ring-2 focus:ring-blue-100">

                                                    <option value="">Pilih pasangan jawaban</option>

                                                    <template x-for="jawaban in soal.pasangan_jawaban"
                                                        :key="jawaban.id">

                                                        <option
                                                            :value="jawaban.id"
                                                            x-text="jawaban.teks || 'Jawaban'"></option>
                                                    </template>
                                                </select>
                                            </div>
                                        </template>
                                    </div>
                                </div>
                            </template>

                        </div>
                    </template>

                    {{-- TAMBAH SOAL --}}
                    <button type="button"
                        @click="tambahSoalEdit()"
                        class="flex w-full items-center justify-center gap-2 rounded-xl border-2 border-dashed border-blue-200 py-2.5 text-sm font-bold text-blue-600 transition hover:border-blue-400 hover:bg-blue-50">

                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M12 5v14m-7-7h14" />
                        </svg>

                        Tambah Pertanyaan
                    </button>
                </div>
            </template>

            {{-- WAKTU MULAI DAN DEADLINE --}}
            <div class="grid grid-cols-1 gap-5 border-t border-slate-100 pt-4 md:grid-cols-2">

                {{-- WAKTU MULAI --}}
                <div class="space-y-2">

                    <label class="block text-sm font-semibold text-slate-700">
                        Waktu Mulai

                        @if ($bolehEditWaktuMulai)
                        <span class="text-red-500">*</span>
                        @endif
                    </label>

                    <input type="datetime-local"
                        @if ($bolehEditWaktuMulai)
                        name="waktu_mulai"
                        @else
                        disabled
                        @endif
                        value="{{ old('waktu_mulai', $tugas->waktu_mulai?->format('Y-m-d\TH:i') ?? '') }}"
                        class="w-full rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-700 outline-none transition focus:border-blue-500 focus:bg-white focus:ring-2 focus:ring-blue-100 disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-500">

                    <p class="text-xs text-slate-400">
                        @if ($bolehEditWaktuMulai)
                        Kapan tugas mulai ditampilkan kepada siswa.
                        @else
                        Waktu mulai terkunci karena tugas sudah dimulai.
                        @endif
                    </p>

                    @if (!$bolehEditWaktuMulai)
                    <p class="text-xs font-medium text-amber-600">
                        Waktu mulai tidak dapat diubah setelah tugas dimulai.
                    </p>
                    @endif
                </div>

                {{-- DEADLINE --}}
                <div class="space-y-2">

                    <label class="block text-sm font-semibold text-slate-700">
                        Deadline <span class="text-red-500">*</span>
                    </label>

                    <input type="datetime-local"
                        name="deadline"
                        id="edit_deadline"
                        x-model="editData.deadline"
                        required
                        class="w-full rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-700 outline-none transition focus:border-blue-500 focus:bg-white focus:ring-2 focus:ring-blue-100">

                    <p class="text-xs text-slate-400">
                        Batas terakhir siswa mengumpulkan tugas.
                    </p>

                    <p id="editDeadlineError" class="hidden text-xs text-red-500">
                        Deadline harus setelah waktu sekarang.
                    </p>
                </div>
            </div>

            {{-- TOMBOL --}}
            <div class="flex flex-col-reverse items-stretch justify-between gap-3 border-t border-slate-100 pt-4 sm:flex-row sm:items-center">

                <button
                    type="button"
                    onclick="konfirmasiHapusTugasEdit()"
                    class="inline-flex cursor-pointer items-center justify-center rounded-xl border border-rose-200 bg-rose-50 px-5 py-2.5 text-sm font-semibold text-rose-600 transition hover:bg-rose-100">

                    Hapus Tugas
                </button>

                <div class="flex flex-col-reverse gap-3 sm:flex-row">

                    <a href="{{ route('guru.tugas') }}"
                        class="inline-flex items-center justify-center rounded-xl border border-slate-200 bg-white px-5 py-2.5 text-sm font-semibold text-slate-600 transition hover:bg-slate-50">

                        Batal
                    </a>

                    <button type="submit"
                        class="inline-flex cursor-pointer items-center justify-center gap-2 rounded-xl bg-blue-600 px-5 py-2.5 text-sm font-bold text-white shadow-sm shadow-blue-200 transition hover:bg-blue-700 active:scale-[0.98]">

                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M5 13l4 4L19 7" />
                        </svg>

                        Simpan Perubahan
                    </button>
                </div>
            </div>

        </form>

        {{-- FORM DELETE DI LUAR FORM UPDATE --}}
        <form id="formHapusTugasEdit"
            action="{{ route('guru.tugas.destroy', $tugas->id) }}"
            method="POST"
            class="hidden">

            @csrf
            @method('DELETE')
        </form>

    </div>

    {{-- SCRIPT FILTER KELAS --}}
    <script>
        (function() {
            const mapel = document.getElementById('editFilterMapel');
            const tombol = document.getElementById('editBtnBukaKelas');
            const dropdown = document.getElementById('editDropdownKelas');
            const teksTombol = document.getElementById('editTeksPilihKelas');
            const tingkat = document.getElementById('editFilterTingkat');
            const daftar = document.getElementById('editDaftarPengampu');
            const pesanMapel = document.getElementById('editPesanPilihMapel');
            const pesanKosong = document.getElementById('editPesanKelasKosong');
            const jumlah = document.getElementById('editJumlahTerpilih');

            if (!mapel || !tombol || !dropdown || !daftar) return;

            const semuaItem = Array.from(
                daftar.querySelectorAll('.itemPengampuEdit')
            );

            const semuaRadio = Array.from(
                daftar.querySelectorAll('.radioPengampuEdit')
            );

            function itemSesuaiMapel() {
                return semuaItem.filter(item =>
                    item.dataset.mapel === mapel.value &&
                    mapel.value !== ''
                );
            }

            function isiTingkat(items) {
                const nilaiTingkat = [...new Set(
                    items.map(item => item.dataset.tingkat).filter(Boolean)
                )].sort((a, b) => Number(a) - Number(b));

                tingkat.innerHTML =
                    '<option value="">Semua Tingkat</option>';

                nilaiTingkat.forEach(nilai => {
                    const option = document.createElement('option');

                    option.value = nilai;
                    option.textContent = 'Tingkat ' + nilai;

                    tingkat.appendChild(option);
                });
            }

            function updateJumlah() {
                const terpilih = semuaRadio.find(radio => radio.checked);

                if (!terpilih) {
                    teksTombol.textContent = 'Kelas tugas';
                    jumlah.textContent = '';
                    return;
                }

                const item = terpilih.closest('.itemPengampuEdit');

                const nama = item
                    ?.querySelector('.namaKelasEdit')
                    ?.textContent.trim();

                teksTombol.textContent = nama || 'Kelas tugas';
                jumlah.textContent = '';
            }

            function tampilkanKelas() {
                const mapelId = mapel.value;

                semuaItem.forEach(item => {
                    item.classList.toggle(
                        'hidden',
                        item.dataset.mapel !== mapelId
                    );
                });

                if (pesanMapel) {
                    pesanMapel.classList.toggle(
                        'hidden',
                        mapelId !== ''
                    );
                }

                if (pesanKosong) {
                    pesanKosong.classList.add('hidden');
                }

                updateJumlah();
            }

            window.resetFilterKelasEdit = function() {
                tingkat.value = '';
                isiTingkat(itemSesuaiMapel());
                tampilkanKelas();
            };

            window.updateJumlahEdit = updateJumlah;

            window.setMapelKelasEdit = function(id) {
                const selectedItem = semuaItem.find(item => {
                    const radio = item.querySelector(
                        '.radioPengampuEdit'
                    );

                    return radio &&
                        String(radio.value) === String(id);
                });

                if (selectedItem) {
                    mapel.value = selectedItem.dataset.mapel || '';

                    const radio = selectedItem.querySelector(
                        '.radioPengampuEdit'
                    );

                    if (radio) {
                        radio.checked = true;
                    }
                }

                isiTingkat(itemSesuaiMapel());
                tampilkanKelas();
            };

            isiTingkat(itemSesuaiMapel());
            tampilkanKelas();
        })();
    </script>

    {{-- SWEETALERT KONFIRMASI HAPUS TUGAS --}}
    <script>
        function konfirmasiHapusTugasEdit() {
            Swal.fire({
                icon: 'warning',
                title: 'Hapus Tugas?',
                text: 'Apakah kamu yakin ingin menghapus tugas ini? Tindakan ini tidak dapat dibatalkan.',
                showCancelButton: true,
                confirmButtonText: 'Ya, Hapus',
                cancelButtonText: 'Batal',
                confirmButtonColor: '#e11d48',
                cancelButtonColor: '#64748b',
                reverseButtons: true,
                focusCancel: true,
                customClass: {
                    popup: 'rounded-2xl',
                    title: 'text-lg font-bold',
                    confirmButton: 'rounded-xl px-6',
                    cancelButton: 'rounded-xl px-6'
                }
            }).then((result) => {
                if (result.isConfirmed) {
                    document.getElementById('formHapusTugasEdit').submit();
                }
            });
        }
    </script>

    {{-- SWEETALERT VALIDASI DEADLINE DAN ERROR LARAVEL --}}
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const form = document.getElementById('formEditTugas');
            const deadline = document.getElementById('edit_deadline');
            const deadlineError = document.getElementById('editDeadlineError');

            const errorLaravel = document.querySelectorAll(
                '#editValidationErrors span'
            );

            if (errorLaravel.length) {
                Swal.fire({
                    icon: 'error',
                    title: 'Form Belum Valid!',
                    text: errorLaravel[0].textContent.trim(),
                    confirmButtonText: 'Mengerti',
                    confirmButtonColor: '#4f46e5',
                    customClass: {
                        popup: 'rounded-2xl',
                        title: 'text-lg font-bold',
                        confirmButton: 'rounded-xl px-6'
                    }
                });
            }

            if (!form || !deadline) return;

            form.addEventListener('submit', function(event) {
                const nilaiDeadline = deadline.value;

                if (!nilaiDeadline) {
                    event.preventDefault();

                    Swal.fire({
                        icon: 'warning',
                        title: 'Deadline Belum Diisi',
                        text: 'Silakan tentukan batas waktu pengumpulan tugas.',
                        confirmButtonText: 'Pilih Ulang',
                        confirmButtonColor: '#4f46e5',
                        customClass: {
                            popup: 'rounded-2xl',
                            title: 'text-lg font-bold',
                            confirmButton: 'rounded-xl px-6'
                        }
                    }).then(() => deadline.focus());

                    return;
                }

                const waktuDeadline = new Date(nilaiDeadline);
                const sekarang = new Date();

                if (waktuDeadline <= sekarang) {
                    event.preventDefault();

                    if (deadlineError) {
                        deadlineError.classList.remove('hidden');
                    }

                    deadline.classList.add('border-red-500');

                    Swal.fire({
                        icon: 'warning',
                        title: 'Deadline Tidak Valid',
                        text: 'Deadline tidak boleh lebih awal atau sama dengan waktu sekarang. Silakan pilih deadline yang masih akan datang.',
                        confirmButtonText: 'Pilih Ulang',
                        confirmButtonColor: '#4f46e5',
                        customClass: {
                            popup: 'rounded-2xl',
                            title: 'text-lg font-bold',
                            confirmButton: 'rounded-xl px-6'
                        }
                    }).then(() => deadline.focus());
                }
            });

            deadline.addEventListener('change', function() {
                if (deadlineError) {
                    deadlineError.classList.add('hidden');
                }

                deadline.classList.remove('border-red-500');
            });
        });
    </script>

    @endsection