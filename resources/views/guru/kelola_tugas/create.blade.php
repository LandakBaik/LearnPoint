@extends('layouts.app')

@section('title', 'Tambah Tugas')

@section('content')
<div class="mx-auto max-w-7xl space-y-5" x-data="{
    jenisTugas: @js(old('tipe', 'upload')),
    daftarSoal: [{
        pertanyaan: '',
        tipe_soal: 'single_choice',
        pilihan: { a: '', b: '', c: '', d: '', e: '' },
        pilihanAktif: ['a', 'b', 'c', 'd', 'e'],
        kunci_jawaban: '',
        kunci_kompleks: [],
        pasangan_pertanyaan: [
            { id: 'p1', teks: '' },
            { id: 'p2', teks: '' }
        ],
        pasangan_jawaban: [
            { id: 'j1', teks: '' },
            { id: 'j2', teks: '' }
        ],
        kunci_matching: { p1: '', p2: '' }
    }],
    hasFile: false,
    fileName: '',
    fileSize: '',
    waktuMulai: @js(old('waktu_mulai', '')),
    deadline: @js(old('deadline', '')),

    bobotPerSoal() {
        return this.daftarSoal.length > 0
            ? 100 / this.daftarSoal.length
            : 0;
    },

    bobotPerKomponen(soal) {
        const bobot = this.bobotPerSoal();

        if (soal.tipe_soal === 'multiple_choice') {
            const jumlahKunci = soal.kunci_kompleks.length;

            return jumlahKunci > 0
                ? bobot / jumlahKunci
                : 0;
        }

        if (soal.tipe_soal === 'matching') {
            const jumlahPasangan = Object.values(soal.kunci_matching)
                .filter(value => value !== '').length;

            return jumlahPasangan > 0
                ? bobot / jumlahPasangan
                : 0;
        }

        return bobot;
    },

    handleFileChange(event) {
        const file = event.target.files[0];

        if (file) {
            const maksimalUkuran = 10 * 1024 * 1024;

            if (file.size > maksimalUkuran) {
                alert('Ukuran file terlalu besar! Maksimal ukuran file adalah 10 MB.');
                event.target.value = '';
                this.fileName = '';
                this.fileSize = '';
                this.hasFile = false;
                return;
            }

            this.fileName = file.name;
            this.fileSize = (file.size / (1024 * 1024)).toFixed(1) + ' MB • Siap diunggah';
            this.hasFile = true;
        } else {
            this.hasFile = false;
            this.fileName = '';
            this.fileSize = '';
        }
    },

    hapusFile() {
        this.hasFile = false;
        this.fileName = '';
        this.fileSize = '';

        const input = document.getElementById('file_tugas_input');
        if (input) input.value = '';
    },

    buatSoalBaru() {
        return {
            pertanyaan: '',
            tipe_soal: 'single_choice',
            pilihan: { a: '', b: '', c: '', d: '', e: '' },
            pilihanAktif: ['a', 'b', 'c', 'd', 'e'],
            kunci_jawaban: '',
            kunci_kompleks: [],
            pasangan_pertanyaan: [
                { id: 'p1', teks: '' },
                { id: 'p2', teks: '' }
            ],
            pasangan_jawaban: [
                { id: 'j1', teks: '' },
                { id: 'j2', teks: '' }
            ],
            kunci_matching: { p1: '', p2: '' }
        };
    },

    tambahSoal() {
        this.daftarSoal.push(this.buatSoalBaru());
    },

    hapusSoal(index) {
        if (this.daftarSoal.length > 1) {
            this.daftarSoal.splice(index, 1);
        }
    },

    tambahPilihan(index) {
        const soal = this.daftarSoal[index];
        const semuaHuruf = ['a', 'b', 'c', 'd', 'e'];

        if (soal.pilihanAktif.length >= 5) return;

        const hurufBaru = semuaHuruf.find(
            huruf => !soal.pilihanAktif.includes(huruf)
        );

        if (hurufBaru) {
            soal.pilihanAktif.push(hurufBaru);
            soal.pilihan[hurufBaru] = '';
        }
    },

    hapusPilihan(index, huruf) {
        const soal = this.daftarSoal[index];

        if (soal.pilihanAktif.length <= 2) return;

        soal.pilihanAktif = soal.pilihanAktif.filter(
            item => item !== huruf
        );

        soal.pilihan[huruf] = '';

        soal.kunci_kompleks = soal.kunci_kompleks.filter(
            item => item !== huruf
        );

        if (soal.kunci_jawaban === huruf) {
            soal.kunci_jawaban = '';
        }
    },

    tambahPasangan(index) {
        const soal = this.daftarSoal[index];

        if (soal.pasangan_pertanyaan.length >= 5) return;

        const nomor = Date.now().toString() +
            Math.random().toString(36).slice(2, 6);

        soal.pasangan_pertanyaan.push({
            id: 'p' + nomor,
            teks: ''
        });

        soal.pasangan_jawaban.push({
            id: 'j' + nomor,
            teks: ''
        });
    },

    hapusPasangan(index, pairIndex) {
        const soal = this.daftarSoal[index];

        if (soal.pasangan_pertanyaan.length <= 2) return;

        const idPertanyaan = soal.pasangan_pertanyaan[pairIndex].id;
        const idJawaban = soal.pasangan_jawaban[pairIndex].id;

        soal.pasangan_pertanyaan.splice(pairIndex, 1);
        soal.pasangan_jawaban.splice(pairIndex, 1);

        delete soal.kunci_matching[idPertanyaan];

        Object.keys(soal.kunci_matching).forEach(key => {
            if (soal.kunci_matching[key] === idJawaban) {
                soal.kunci_matching[key] = '';
            }
        });
    }
}">
    <!-- HEADER -->
    <div class="flex items-center gap-3">
        <a href="{{ route('guru.tugas') }}"
            aria-label="Kembali ke daftar tugas"
            title="Kembali"
            class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-600 shadow-sm transition hover:border-slate-300 hover:bg-slate-50">
            <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m15 18-6-6 6-6" />
            </svg>
        </a>

        <div>
            <h1 class="text-xl font-extrabold tracking-tight text-slate-900 sm:text-2xl">Tambah Tugas</h1>
            <p class="mt-0.5 text-xs text-slate-500">Buat tugas baru dan tentukan judul, kelas, jenis tugas, serta batas waktu.</p>
        </div>
    </div>

    @if ($errors->any())
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            Swal.fire({
                icon: 'error',
                title: 'Form Belum Valid!',
                text: document.querySelector('.border-rose-200 li')?.textContent.trim() || 'Periksa kembali isian formulir.',
                confirmButtonText: 'Mengerti',
                confirmButtonColor: '#4f46e5',
                customClass: {
                    popup: 'rounded-2xl',
                    confirmButton: 'rounded-lg px-5'
                }
            });
        });
    </script>
    @endif

    <div class="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">
        <form action="{{ route('guru.tugas.store') }}" method="POST" enctype="multipart/form-data" id="formBuatTugas" novalidate class="space-y-5 p-5 sm:p-6">
            @csrf
            <input type="hidden" name="tipe" :value="jenisTugas">

            <!-- JUDUL TUGAS -->
            <div class="space-y-1.5">
                <label class="block text-sm font-semibold text-slate-700">Judul Tugas <span class="text-red-500">*</span></label>
                <input type="text" name="judul" value="{{ old('judul') }}" required placeholder="Contoh: Tugas Praktikum Pemrograman Web"
                    class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5 text-sm text-slate-800 outline-none transition placeholder:text-slate-400 focus:border-blue-500 focus:bg-white focus:ring-2 focus:ring-blue-100">
                <p class="text-xs text-slate-400">Masukkan judul tugas yang singkat dan mudah dipahami.</p>
            </div>

            <!-- DESKRIPSI TUGAS -->
            <div class="space-y-1.5">
                <label class="block text-sm font-semibold text-slate-700">Deskripsi Tugas <span class="text-xs font-normal text-slate-400">(Opsional)</span></label>
                <textarea name="deskripsi" rows="3" placeholder="Tambahkan penjelasan atau instruksi pengerjaan tugas..."
                    class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5 text-sm text-slate-800 outline-none transition placeholder:text-slate-400 focus:border-blue-500 focus:bg-white focus:ring-2 focus:ring-blue-100">{{ old('deskripsi') }}</textarea>
            </div>

            <!-- JENIS TUGAS -->
            <div class="space-y-2">
                <label class="block text-sm font-semibold text-slate-700">Jenis Tugas <span class="text-red-500">*</span></label>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <!-- UPLOAD FILE -->
                    <button type="button" @click="jenisTugas='upload'"
                        :class="jenisTugas==='upload' ? 'border-blue-500 bg-blue-50 ring-2 ring-blue-100' : 'border-slate-200 bg-white hover:border-blue-200 hover:bg-slate-50'"
                        class="rounded-xl border p-3 text-left transition">
                        <div class="flex items-start gap-3">
                            <div :class="jenisTugas==='upload' ? 'bg-blue-100 text-blue-600' : 'bg-slate-100 text-slate-500'"
                                class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg">
                                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 16V4m0 0L7 9m5-5 5 5M5 14v5a1 1 0 001 1h12a1 1 0 001-1v-5" />
                                </svg>
                            </div>
                            <div class="min-w-0 flex-1">
                                <p class="text-sm font-bold text-slate-800">Upload File</p>
                                <p class="mt-1 text-xs leading-5 text-slate-500">Siswa mengumpulkan dokumen atau berkas tugas.</p>
                            </div>
                            <svg x-show="jenisTugas==='upload'" class="h-5 w-5 shrink-0 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="m5 12 4 4L19 6" />
                            </svg>
                        </div>
                    </button>

                    <!-- SOAL -->
                    <button type="button" @click="jenisTugas='pilihan_ganda'"
                        :class="jenisTugas==='pilihan_ganda' ? 'border-blue-500 bg-blue-50 ring-2 ring-blue-100' : 'border-slate-200 bg-white hover:border-blue-200 hover:bg-slate-50'"
                        class="rounded-xl border p-3 text-left transition">
                        <div class="flex items-start gap-3">
                            <div :class="jenisTugas==='pilihan_ganda' ? 'bg-blue-100 text-blue-600' : 'bg-slate-100 text-slate-500'"
                                class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg">
                                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 5h10M9 12h10M9 19h10M4 5h.01M4 12h.01M4 19h.01" />
                                </svg>
                            </div>
                            <div class="min-w-0 flex-1">
                                <p class="text-sm font-bold text-slate-800">Soal</p>
                                <p class="mt-1 text-xs leading-5 text-slate-500">Buat soal dengan berbagai jenis pertanyaan dalam satu tugas.</p>
                            </div>
                            <svg x-show="jenisTugas==='pilihan_ganda'" class="h-5 w-5 shrink-0 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="m5 12 4 4L19 6" />
                            </svg>
                        </div>
                    </button>
                </div>
            </div>

            <div class="border-t border-slate-100"></div>

            <!-- MATA PELAJARAN DAN KELAS -->
            <div class="space-y-3">
                <div>
                    <label class="block text-sm font-semibold text-slate-800">Mata Pelajaran & Kelas <span class="text-red-500">*</span></label>
                    <p class="mt-1 text-xs text-slate-400">Pilih mata pelajaran dan kelas sasaran tugas ini.</p>
                </div>

                <div class="grid grid-cols-1 gap-3 rounded-xl border border-slate-200 bg-slate-50/50 p-3 md:grid-cols-2">
                    <div class="space-y-1.5">
                        <label class="block text-xs font-semibold text-slate-700">Mata Pelajaran <span class="text-red-500">*</span></label>
                        <select id="filterMapel" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-700 outline-none transition focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">-- Pilih Mata Pelajaran --</option>
                            @foreach($mapels as $mapel)
                            <option value="{{ (string) $mapel->id }}">{{ $mapel->nama_mapel }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="space-y-1.5">
                        <label class="block text-xs font-semibold text-slate-700">Kelas <span class="text-red-500">*</span></label>
                        <button type="button" id="btnBukaKelas" class="flex w-full items-center justify-between rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-500 transition hover:border-blue-300">
                            <span id="teksPilihKelas">Pilih Kelas</span>
                            <svg id="iconKelas" class="h-4 w-4 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m19 9-7 7-7-7" />
                            </svg>
                        </button>
                    </div>

                    <div id="dropdownKelas" class="hidden space-y-3 md:col-span-2">
                        <p id="pesanPilihMapel" class="py-3 text-center text-xs font-medium text-slate-400">Silakan pilih mata pelajaran terlebih dahulu.</p>

                        <select id="filterTingkat" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-700 outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Semua Tingkat</option>
                        </select>

                        <label class="flex cursor-pointer items-center gap-3 rounded-lg bg-blue-50 p-3 transition hover:bg-blue-100/70">
                            <input type="checkbox" id="pilihSemua" class="h-4 w-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                            <span class="text-sm font-semibold text-blue-700">Pilih Semua</span>
                        </label>

                        <div id="daftarPengampu" class="grid max-h-48 grid-cols-2 gap-2.5 overflow-y-auto sm:grid-cols-3">
                            @foreach($pengampuKelases as $pk)
                            <label class="item-pengampu flex cursor-pointer items-center rounded-xl border border-slate-200 bg-white p-3 transition hover:border-blue-300 hover:bg-blue-50/70"
                                data-tingkat="{{ preg_replace('/\D/', '', $pk->kelas?->nama_kelas ?? '') }}"
                                data-mapel="{{ (string) ($pk->guruMapel?->mapel_id ?? '') }}">
                                <input type="checkbox" name="pengampu_kelas_id[]" value="{{ $pk->id }}" class="checkbox-pengampu h-4 w-4 shrink-0 rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                                <span class="ml-2.5 text-xs font-semibold text-slate-800">{{ $pk->kelas?->nama_kelas ?? 'Nama kelas tidak tersedia' }}</span>
                            </label>
                            @endforeach
                        </div>

                        <p id="pesanKelasKosong" class="hidden py-3 text-center text-xs text-slate-400">Tidak ada kelas untuk mata pelajaran ini. Periksa data pengampu kelas.</p>
                        <p id="jumlahTerpilih" class="border-t border-slate-100 pt-3 text-xs font-medium text-slate-500">0 kelas dipilih</p>
                    </div>
                </div>
            </div>

            <!-- LAMPIRAN UPLOAD -->
            <template x-if="jenisTugas==='upload'">
                <div class="space-y-3">
                    <div>
                        <label class="block text-sm font-semibold text-slate-700">Lampiran Lembar Kerja / Dokumen Pendukung</label>
                        <p class="mt-1 text-xs text-slate-400">Unggah dokumen pendukung untuk membantu siswa mengerjakan tugas.</p>
                    </div>

                    <div class="relative overflow-hidden rounded-xl border-2 border-dashed p-5 text-center transition"
                        :class="hasFile ? 'border-blue-300 bg-blue-50' : 'border-blue-200 bg-slate-50 hover:border-blue-400 hover:bg-blue-50/40'">

                        <input type="file" name="file_tugas_input" id="file_tugas_input"
                            accept=".pdf,.docx,.jpg,.jpeg,.png"
                            @change="handleFileChange($event)"
                            class="absolute inset-0 z-10 h-full w-full cursor-pointer opacity-0">

                        <div x-show="!hasFile" class="pointer-events-none flex flex-col items-center">
                            <div class="mb-3 flex h-12 w-12 items-center justify-center rounded-full bg-blue-100 text-blue-600">
                                <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 16V4m0 0L7 9m5-5 5 5M5 14v5a1 1 0 001 1h12a1 1 0 001-1v-5" />
                                </svg>
                            </div>
                            <p class="text-sm font-bold text-slate-800">Klik atau tarik berkas ke sini</p>
                            <p class="mt-2 text-xs text-slate-400">Maksimal ukuran file: 10 MB (.pdf, .docx, .jpg, .png)</p>
                            <p class="mt-3 text-xs font-semibold text-blue-600">Pilih berkas dari perangkat</p>
                        </div>

                        <div x-show="hasFile" class="pointer-events-none flex flex-col items-center">
                            <div class="mb-3 flex h-12 w-12 items-center justify-center rounded-full bg-white text-blue-600 shadow-sm">
                                <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M7 3h7l5 5v13H7a2 2 0 01-2-2V5a2 2 0 012-2zM14 3v5h5M9 13h6M9 17h6" />
                                </svg>
                            </div>
                            <p class="text-xs font-semibold text-blue-600">File berhasil dipilih</p>
                            <p class="mt-1 max-w-full truncate text-sm font-bold text-slate-800" x-text="fileName"></p>
                            <p class="mt-1 text-xs text-slate-500" x-text="fileSize"></p>
                            <p class="mt-2 text-xs text-blue-600">Klik area ini untuk mengganti file</p>
                        </div>

                        <button type="button" x-show="hasFile" @click.stop="hapusFile()"
                            class="absolute right-3 top-3 z-20 rounded-lg bg-white p-2 text-red-500 shadow-sm transition hover:bg-red-50 hover:text-red-700"
                            title="Hapus file">
                            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>
                </div>
            </template>

            <!-- DAFTAR SOAL -->
            <template x-if="jenisTugas==='pilihan_ganda'">
                <div class="space-y-4">
                    <div class="border-b border-slate-100 pb-3">
                        <h4 class="text-sm font-bold text-slate-800">Daftar Soal</h4>
                        <p class="mt-1 text-xs text-slate-500">Dalam satu tugas, kamu bisa menggabungkan Pilihan Ganda, Pilihan Ganda Kompleks, dan Menjodohkan.</p>
                    </div>

                    <div class="rounded-xl border border-blue-100 bg-blue-50 p-3">
                        <div class="flex items-start gap-3">
                            <svg class="mt-0.5 h-5 w-5 shrink-0 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 9v3m0 4h.01M10.3 3.86L1.82 18.14A2 2 0 003.53 21h16.94a2 2 0 001.71-2.86L13.7 3.86a2 2 0 00-3.4 0z" />
                            </svg>
                            <div class="flex-1">
                                <p class="text-xs font-bold text-blue-800">Penilaian Otomatis</p>
                                <p class="mt-1 text-xs leading-5 text-blue-700">
                                    Total nilai maksimal adalah 100. Bobot setiap soal dibagi rata berdasarkan jumlah seluruh soal.
                                    Untuk soal kompleks dan menjodohkan, bobot dibagi rata berdasarkan jumlah kunci jawaban atau pasangan benar.
                                </p>

                                <div class="mt-2 flex items-center justify-between border-t border-blue-200 pt-2">
                                    <span class="text-xs font-medium text-blue-700">Bobot per soal saat ini</span>
                                    <span class="text-sm font-extrabold text-blue-800"
                                        x-text="bobotPerSoal().toFixed(2) + ' poin'"></span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <template x-for="(soal,index) in daftarSoal" :key="index">
                        <div class="space-y-4 rounded-xl border border-slate-200 bg-white p-4">
                            <div class="flex flex-wrap items-center justify-between gap-3">
                                <h5 class="text-sm font-bold text-slate-800" x-text="'Pertanyaan '+(index+1)"></h5>
                                <button type="button" x-show="daftarSoal.length>1" @click="hapusSoal(index)"
                                    class="rounded-lg px-3 py-1.5 text-xs font-semibold text-red-500 transition hover:bg-red-50">
                                    Hapus Soal
                                </button>
                            </div>

                            <div class="flex flex-wrap items-center gap-2">
                                <span class="rounded-lg bg-blue-50 px-2.5 py-1 text-xs font-bold text-blue-700">
                                    Bobot soal:
                                    <span x-text="bobotPerSoal().toFixed(2)"></span> poin
                                </span>
                                <span class="rounded-lg bg-slate-100 px-2.5 py-1 text-xs font-medium text-slate-600">
                                    <span x-text="daftarSoal.length"></span> soal · Nilai maksimal 100
                                </span>
                            </div>

                            <!-- TIPE SOAL -->
                            <div class="space-y-1.5">
                                <label class="block text-xs font-semibold text-slate-700">
                                    Jenis Pertanyaan <span class="text-red-500">*</span>
                                </label>

                                <select
                                    :name="'soal['+index+'][tipe_soal]'"
                                    x-model="soal.tipe_soal"
                                    required
                                    class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-700 outline-none transition focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                                    <option value="single_choice">Pilihan Ganda</option>
                                    <option value="multiple_choice">Pilihan Ganda Kompleks</option>
                                    <option value="matching">Menjodohkan</option>
                                </select>
                            </div>

                            <!-- PERTANYAAN -->
                            <div class="space-y-1.5">
                                <label class="block text-xs font-semibold text-slate-700">Pertanyaan <span class="text-red-500">*</span></label>
                                <textarea :name="'soal['+index+'][pertanyaan]'" x-model="soal.pertanyaan"
                                    required rows="3" placeholder="Tuliskan pertanyaan..."
                                    class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm outline-none transition focus:border-blue-500 focus:bg-white focus:ring-2 focus:ring-blue-100"></textarea>
                            </div>

                            <!-- GAMBAR SOAL -->
                            <div class="space-y-1.5">
                                <label class="block text-xs font-semibold text-slate-700">
                                    Gambar Soal <span class="font-normal text-slate-400">(Opsional)</span>
                                </label>
                                <input type="file" :name="'soal['+index+'][gambar]'"
                                    accept="image/png,image/jpeg"
                                    class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm file:mr-3 file:rounded-lg file:border-0 file:bg-blue-100 file:px-3 file:py-2 file:text-xs file:font-bold file:text-blue-700">
                                <p class="text-xs text-slate-400">Format JPG, JPEG, atau PNG. Maksimal 2 MB.</p>
                            </div>

                            <!-- Pilihan Ganda -->
                            <div x-show="soal.tipe_soal==='single_choice'" x-cloak class="space-y-3">
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700">Pilihan Jawaban</label>
                                    <p class="mt-1 text-xs text-slate-400">Siswa hanya dapat memilih satu jawaban. Minimal 2 pilihan.</p>
                                </div>

                                <div class="space-y-2.5">
                                    <template x-for="huruf in soal.pilihanAktif" :key="huruf">
                                        <div class="flex items-center gap-3">
                                            <input type="radio"
                                                :value="huruf"
                                                :name="'soal['+index+'][kunci_jawaban]'"
                                                x-model="soal.kunci_jawaban"
                                                :disabled="soal.tipe_soal!=='single_choice' || !soal.pilihan[huruf] || !soal.pilihan[huruf].trim()"
                                                required
                                                class="h-5 w-5 shrink-0 cursor-pointer border-slate-300 text-blue-600 focus:ring-blue-500">

                                            <input type="text"
                                                :name="'soal['+index+'][pilihan]['+huruf+']'"
                                                x-model="soal.pilihan[huruf]"
                                                :placeholder="'Pilihan '+huruf.toUpperCase()"
                                                :disabled="soal.tipe_soal!=='single_choice'"
                                                required
                                                class="min-w-0 flex-1 rounded-2xl border border-slate-300 bg-white px-4 py-3 text-sm text-slate-700 outline-none transition placeholder:text-slate-400 focus:border-blue-500 focus:ring-2 focus:ring-blue-100">

                                            <button type="button"
                                                @click="hapusPilihan(index,huruf)"
                                                :disabled="soal.pilihanAktif.length<=2"
                                                class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-xl font-bold leading-none text-red-500 transition hover:bg-red-50 hover:text-red-600 disabled:cursor-not-allowed disabled:text-slate-300 disabled:hover:bg-transparent"
                                                title="Hapus pilihan"
                                                aria-label="Hapus pilihan">
                                                ×
                                            </button>
                                        </div>
                                    </template>
                                </div>

                                <button type="button" @click="tambahPilihan(index)"
                                    :disabled="soal.pilihanAktif.length>=5"
                                    class="inline-flex items-center gap-1.5 rounded-lg border border-blue-200 px-3 py-2 text-xs font-semibold text-blue-600 transition hover:bg-blue-50 disabled:cursor-not-allowed disabled:opacity-40">
                                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 5v14m-7-7h14" />
                                    </svg>
                                    Tambah Pilihan
                                </button>
                            </div>

                            <!-- Pilihan Ganda Kompleks -->
                            <div x-show="soal.tipe_soal==='multiple_choice'" x-cloak class="space-y-3">
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700">Pilihan Jawaban</label>
                                    <p class="mt-1 text-xs text-slate-400">Siswa dapat memilih lebih dari satu jawaban. Centang semua pilihan yang benar.</p>
                                    <p class="mt-1 text-xs font-semibold text-blue-600">
                                        Bobot setiap jawaban benar:
                                        <span x-text="bobotPerKomponen(soal).toFixed(2)"></span> poin
                                    </p>
                                </div>

                                <div class="space-y-2.5">
                                    <template x-for="huruf in soal.pilihanAktif" :key="huruf">
                                        <div class="flex items-center gap-3">
                                            <input type="checkbox"
                                                :value="huruf"
                                                x-model="soal.kunci_kompleks"
                                                :name="'soal['+index+'][kunci_jawaban][]'"
                                                :disabled="soal.tipe_soal!=='multiple_choice' || !soal.pilihan[huruf] || !soal.pilihan[huruf].trim()"
                                                class="h-5 w-5 shrink-0 cursor-pointer rounded border-slate-300 text-blue-600 focus:ring-blue-500">

                                            <input type="text"
                                                :name="'soal['+index+'][pilihan]['+huruf+']'"
                                                x-model="soal.pilihan[huruf]"
                                                :placeholder="'Pilihan '+huruf.toUpperCase()"
                                                :disabled="soal.tipe_soal!=='multiple_choice'"
                                                required
                                                class="min-w-0 flex-1 rounded-2xl border border-slate-300 bg-white px-4 py-3 text-sm text-slate-700 outline-none transition placeholder:text-slate-400 focus:border-blue-500 focus:ring-2 focus:ring-blue-100">

                                            <button type="button"
                                                @click="hapusPilihan(index,huruf)"
                                                :disabled="soal.pilihanAktif.length<=2"
                                                class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-xl font-bold leading-none text-red-500 transition hover:bg-red-50 hover:text-red-600 disabled:cursor-not-allowed disabled:text-slate-300 disabled:hover:bg-transparent"
                                                title="Hapus pilihan"
                                                aria-label="Hapus pilihan">
                                                ×
                                            </button>
                                        </div>
                                    </template>
                                </div>

                                <button type="button" @click="tambahPilihan(index)"
                                    :disabled="soal.pilihanAktif.length>=5"
                                    class="inline-flex items-center gap-1.5 rounded-lg border border-blue-200 px-3 py-2 text-xs font-semibold text-blue-600 transition hover:bg-blue-50 disabled:cursor-not-allowed disabled:opacity-40">
                                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 5v14m-7-7h14" />
                                    </svg>
                                    Tambah Pilihan
                                </button>
                            </div>

                            <!-- MATCHING -->
                            <div x-show="soal.tipe_soal==='matching'" x-cloak class="space-y-3">
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700">Pasangan Pertanyaan dan Jawaban</label>
                                    <p class="mt-1 text-xs text-slate-400">Isi kedua kolom, lalu tentukan pasangan yang benar. Minimal 2 pasangan.</p>
                                    <p class="mt-1 text-xs font-semibold text-blue-600">
                                        Bobot setiap pasangan benar:
                                        <span x-text="bobotPerKomponen(soal).toFixed(2)"></span> poin
                                    </p>
                                </div>

                                <div class="grid grid-cols-1 gap-3 md:grid-cols-2">
                                    <div class="space-y-2">
                                        <p class="text-xs font-bold text-slate-700">Kolom Pertanyaan</p>

                                        <template x-for="(pasangan,pairIndex) in soal.pasangan_pertanyaan" :key="pasangan.id">
                                            <div class="flex items-center gap-2">
                                                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-blue-50 text-xs font-bold text-blue-700" x-text="pairIndex+1"></span>

                                                <input type="hidden" :name="'soal['+index+'][pilihan][pertanyaan]['+pairIndex+'][id]'" :value="pasangan.id" :disabled="soal.tipe_soal!=='matching'">

                                                <input type="text"
                                                    :name="'soal['+index+'][pilihan][pertanyaan]['+pairIndex+'][teks]'"
                                                    x-model="pasangan.teks"
                                                    :disabled="soal.tipe_soal!=='matching'"
                                                    placeholder="Masukkan pertanyaan"
                                                    required
                                                    class="min-w-0 flex-1 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm outline-none focus:border-blue-500 focus:bg-white">

                                                <button type="button" @click="hapusPasangan(index,pairIndex)"
                                                    :disabled="soal.pasangan_pertanyaan.length<=2"
                                                    class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-lg font-bold text-red-500 transition hover:bg-red-50 disabled:cursor-not-allowed disabled:text-slate-300"
                                                    title="Hapus pasangan">
                                                    ×
                                                </button>
                                            </div>
                                        </template>
                                    </div>

                                    <div class="space-y-2">
                                        <p class="text-xs font-bold text-slate-700">Kolom Jawaban</p>

                                        <template x-for="(pasangan,pairIndex) in soal.pasangan_jawaban" :key="pasangan.id">
                                            <div class="flex items-center gap-2">
                                                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-emerald-50 text-xs font-bold text-emerald-700" x-text="String.fromCharCode(65+pairIndex)"></span>

                                                <input type="hidden" :name="'soal['+index+'][pilihan][jawaban]['+pairIndex+'][id]'" :value="pasangan.id" :disabled="soal.tipe_soal!=='matching'">

                                                <input type="text"
                                                    :name="'soal['+index+'][pilihan][jawaban]['+pairIndex+'][teks]'"
                                                    x-model="pasangan.teks"
                                                    :disabled="soal.tipe_soal!=='matching'"
                                                    placeholder="Masukkan jawaban"
                                                    required
                                                    class="min-w-0 flex-1 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm outline-none focus:border-blue-500 focus:bg-white">
                                            </div>
                                        </template>
                                    </div>
                                </div>

                                <div class="flex justify-end">
                                    <button type="button" @click="tambahPasangan(index)"
                                        :disabled="soal.pasangan_pertanyaan.length>=5"
                                        class="rounded-lg border border-blue-200 px-3 py-2 text-xs font-semibold text-blue-600 transition hover:bg-blue-50 disabled:cursor-not-allowed disabled:opacity-40">
                                        + Tambah Pasangan
                                    </button>
                                </div>

                                <div class="space-y-2 rounded-xl bg-slate-50 p-3">
                                    <p class="text-xs font-bold text-slate-700">Kunci Pasangan</p>

                                    <template x-for="(pasangan,pairIndex) in soal.pasangan_pertanyaan" :key="pasangan.id">
                                        <div class="grid grid-cols-1 items-center gap-2 sm:grid-cols-2">
                                            <label class="text-xs font-medium text-slate-600" x-text="'Pertanyaan '+(pairIndex+1)"></label>

                                            <select
                                                :name="'soal['+index+'][kunci_jawaban]['+pasangan.id+']'"
                                                x-model="soal.kunci_matching[pasangan.id]"
                                                :disabled="soal.tipe_soal!=='matching'"
                                                required
                                                class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs outline-none focus:border-blue-500">
                                                <option value="">Pilih pasangannya</option>
                                                <template x-for="(jawaban,jawabanIndex) in soal.pasangan_jawaban" :key="jawaban.id">
                                                    <option :value="jawaban.id" x-text="String.fromCharCode(65+jawabanIndex)+' - '+(jawaban.teks || 'Jawaban '+(jawabanIndex+1))"></option>
                                                </template>
                                            </select>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </div>
                    </template>

                    <button type="button" @click="tambahSoal()"
                        class="flex w-full items-center justify-center gap-2 rounded-xl border-2 border-dashed border-blue-200 py-3 text-sm font-bold text-blue-600 transition hover:border-blue-400 hover:bg-blue-50">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 5v14m-7-7h14" />
                        </svg>
                        Tambah Pertanyaan
                    </button>
                </div>
            </template>

            <!-- WAKTU MULAI DAN DEADLINE -->
            <div class="space-y-3">
                <div class="border-t border-slate-100 pt-4">
                    <h4 class="text-sm font-semibold text-slate-800">Pengaturan Waktu Tugas</h4>
                    <p class="mt-1 text-xs text-slate-400">Tentukan kapan tugas mulai dipublikasikan dan batas akhir pengumpulannya.</p>
                </div>

                <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <div class="space-y-1.5">
                        <label for="waktu_mulai" class="block text-sm font-semibold text-slate-700">Waktu Mulai <span class="text-red-500">*</span></label>
                        <input type="datetime-local" name="waktu_mulai" id="waktu_mulai" x-model="waktuMulai" step="60" required
                            class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5 text-sm text-slate-700 outline-none transition focus:border-blue-500 focus:bg-white focus:ring-2 focus:ring-blue-100">
                        <p class="text-xs text-slate-400">Kapan tugas mulai ditampilkan kepada siswa.</p>
                        <p id="waktuMulaiError" class="hidden text-xs font-medium text-red-500">Waktu mulai tidak boleh lebih awal dari waktu sekarang.</p>
                    </div>

                    <div class="space-y-1.5">
                        <label for="deadline" class="block text-sm font-semibold text-slate-700">Deadline <span class="text-red-500">*</span></label>
                        <input type="datetime-local" name="deadline" id="deadline" x-model="deadline" step="60" required
                            class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5 text-sm text-slate-700 outline-none transition focus:border-blue-500 focus:bg-white focus:ring-2 focus:ring-blue-100">
                        <p class="text-xs text-slate-400">Batas terakhir siswa mengumpulkan tugas.</p>
                        <p id="deadlineError" class="hidden text-xs font-medium text-red-500">Deadline tidak boleh sebelum waktu sekarang dan harus setelah waktu mulai.</p>
                    </div>
                </div>
            </div>

            <!-- TOMBOL AKSI -->
            <div class="flex flex-wrap items-center justify-end gap-2.5 border-t border-slate-100 pt-4">
                <a href="{{ route('guru.tugas') }}"
                    class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-sm font-semibold text-slate-600 transition hover:bg-slate-50">
                    Batal
                </a>

                <button type="submit" name="aksi" value="draft"
                    class="inline-flex items-center justify-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-2 text-sm font-bold text-slate-700 transition hover:bg-slate-50 active:scale-[0.98]">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 5h14v14H5zM9 5v5h6V5M9 19v-5h6v5" />
                    </svg>
                    Simpan sebagai Draft
                </button>

                <button type="submit" name="aksi" value="publish"
                    class="inline-flex items-center justify-center gap-2 rounded-xl bg-blue-600 px-4 py-2 text-sm font-bold text-white shadow-sm shadow-blue-200 transition hover:bg-blue-700 active:scale-[0.98]">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                    </svg>
                    Publikasikan Tugas
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        const filterMapel = document.getElementById('filterMapel');
        const btnBukaKelas = document.getElementById('btnBukaKelas');
        const dropdownKelas = document.getElementById('dropdownKelas');
        const teksPilihKelas = document.getElementById('teksPilihKelas');
        const iconKelas = document.getElementById('iconKelas');
        const filterTingkat = document.getElementById('filterTingkat');
        const pilihSemua = document.getElementById('pilihSemua');
        const daftarPengampu = document.getElementById('daftarPengampu');
        const pesanPilihMapel = document.getElementById('pesanPilihMapel');
        const pesanKelasKosong = document.getElementById('pesanKelasKosong');
        const jumlahTerpilih = document.getElementById('jumlahTerpilih');
        const form = document.getElementById('formBuatTugas');

        const waktuMulaiInput = document.getElementById('waktu_mulai');
        const deadlineInput = document.getElementById('deadline');
        const waktuMulaiError = document.getElementById('waktuMulaiError');
        const deadlineError = document.getElementById('deadlineError');

        if (
            !filterMapel || !btnBukaKelas || !dropdownKelas ||
            !daftarPengampu || !filterTingkat || !pilihSemua ||
            !pesanPilihMapel || !pesanKelasKosong ||
            !jumlahTerpilih || !teksPilihKelas || !form ||
            !waktuMulaiInput || !deadlineInput ||
            !waktuMulaiError || !deadlineError
        ) {
            console.error('Elemen form tugas tidak ditemukan.');
            return;
        }

        const semuaItem = Array.from(
            daftarPengampu.querySelectorAll('.item-pengampu')
        );

        const semuaCheckbox = Array.from(
            daftarPengampu.querySelectorAll('.checkbox-pengampu')
        );

        function getWaktuLokalSekarang() {
            const sekarang = new Date();

            const tahun = sekarang.getFullYear();
            const bulan = String(sekarang.getMonth() + 1).padStart(2, '0');
            const hari = String(sekarang.getDate()).padStart(2, '0');
            const jam = String(sekarang.getHours()).padStart(2, '0');
            const menit = String(sekarang.getMinutes()).padStart(2, '0');

            return `${tahun}-${bulan}-${hari}T${jam}:${menit}`;
        }

        function perbaruiMinimalWaktuMulai() {
            waktuMulaiInput.min = getWaktuLokalSekarang();
        }

        function perbaruiMinimalDeadline() {
            const sekarang = getWaktuLokalSekarang();
            const waktuMulai = waktuMulaiInput.value;

            deadlineInput.min =
                waktuMulai && waktuMulai > sekarang ?
                waktuMulai :
                sekarang;
        }

        function validasiWaktu(tampilkanPopup = false) {
            const sekarang = getWaktuLokalSekarang();
            const waktuMulai = waktuMulaiInput.value;
            const deadline = deadlineInput.value;

            const waktuMulaiTidakValid =
                waktuMulai !== '' && waktuMulai < sekarang;

            const deadlineSebelumSekarang =
                deadline !== '' && deadline < sekarang;

            const deadlineSamaDenganMulai =
                waktuMulai !== '' &&
                deadline !== '' &&
                deadline === waktuMulai;

            const deadlineSebelumMulai =
                waktuMulai !== '' &&
                deadline !== '' &&
                deadline < waktuMulai;

            const deadlineTidakValid =
                deadlineSebelumSekarang ||
                deadlineSamaDenganMulai ||
                deadlineSebelumMulai;

            waktuMulaiError.classList.toggle(
                'hidden',
                !waktuMulaiTidakValid
            );

            deadlineError.classList.toggle(
                'hidden',
                !deadlineTidakValid
            );

            if (tampilkanPopup) {
                if (!waktuMulai) {
                    Swal.fire({
                        icon: 'warning',
                        title: 'Waktu Mulai Belum Diisi',
                        text: 'Silakan isi waktu mulai terlebih dahulu.',
                        confirmButtonText: 'Mengerti',
                        confirmButtonColor: '#4f46e5',
                        customClass: {
                            popup: 'rounded-2xl',
                            title: 'text-lg font-bold',
                            confirmButton: 'rounded-xl px-6'
                        }
                    }).then(() => waktuMulaiInput.focus());

                    return false;
                }

                if (waktuMulaiTidakValid) {
                    Swal.fire({
                        icon: 'warning',
                        title: 'Waktu Mulai Tidak Valid',
                        text: 'Waktu mulai tidak boleh lebih awal dari waktu sekarang. Silakan pilih waktu mulai yang sesuai.',
                        confirmButtonText: 'Pilih Ulang',
                        confirmButtonColor: '#4f46e5',
                        customClass: {
                            popup: 'rounded-2xl',
                            title: 'text-lg font-bold',
                            confirmButton: 'rounded-xl px-6'
                        }
                    }).then(() => waktuMulaiInput.focus());

                    return false;
                }

                if (!deadline) {
                    Swal.fire({
                        icon: 'warning',
                        title: 'Deadline Belum Diisi',
                        text: 'Silakan tentukan deadline pengumpulan tugas.',
                        confirmButtonText: 'Mengerti',
                        confirmButtonColor: '#4f46e5',
                        customClass: {
                            popup: 'rounded-2xl',
                            title: 'text-lg font-bold',
                            confirmButton: 'rounded-xl px-6'
                        }
                    }).then(() => deadlineInput.focus());

                    return false;
                }

                if (deadlineSamaDenganMulai) {
                    Swal.fire({
                        icon: 'warning',
                        title: 'Deadline Tidak Valid',
                        text: 'Deadline tidak boleh sama dengan waktu mulai. Deadline harus setelah waktu mulai.',
                        confirmButtonText: 'Pilih Ulang',
                        confirmButtonColor: '#4f46e5',
                        customClass: {
                            popup: 'rounded-2xl',
                            title: 'text-lg font-bold',
                            confirmButton: 'rounded-xl px-6'
                        }
                    }).then(() => deadlineInput.focus());

                    return false;
                }

                if (deadlineSebelumMulai) {
                    Swal.fire({
                        icon: 'warning',
                        title: 'Deadline Tidak Valid',
                        text: 'Deadline tidak boleh lebih awal dari waktu mulai. Silakan pilih deadline setelah waktu mulai.',
                        confirmButtonText: 'Pilih Ulang',
                        confirmButtonColor: '#4f46e5',
                        customClass: {
                            popup: 'rounded-2xl',
                            title: 'text-lg font-bold',
                            confirmButton: 'rounded-xl px-6'
                        }
                    }).then(() => deadlineInput.focus());

                    return false;
                }

                if (deadlineSebelumSekarang) {
                    Swal.fire({
                        icon: 'warning',
                        title: 'Deadline Sudah Terlewat',
                        text: 'Deadline tidak boleh lebih awal dari waktu sekarang. Silakan pilih deadline yang masih akan datang.',
                        confirmButtonText: 'Pilih Ulang',
                        confirmButtonColor: '#4f46e5',
                        customClass: {
                            popup: 'rounded-2xl',
                            title: 'text-lg font-bold',
                            confirmButton: 'rounded-xl px-6'
                        }
                    }).then(() => deadlineInput.focus());

                    return false;
                }
            }

            return !waktuMulaiTidakValid && !deadlineTidakValid;
        }

        waktuMulaiInput.addEventListener('focus', function() {
            perbaruiMinimalWaktuMulai();
        });

        waktuMulaiInput.addEventListener('input', function() {
            perbaruiMinimalDeadline();
            validasiWaktu(false);
        });

        waktuMulaiInput.addEventListener('change', function() {
            perbaruiMinimalWaktuMulai();
            perbaruiMinimalDeadline();
            validasiWaktu(true);
        });

        deadlineInput.addEventListener('focus', function() {
            perbaruiMinimalDeadline();
        });

        deadlineInput.addEventListener('input', function() {
            validasiWaktu(false);
        });

        deadlineInput.addEventListener('change', function() {
            validasiWaktu(true);
        });

        btnBukaKelas.addEventListener('click', function() {
            dropdownKelas.classList.toggle('hidden');

            if (iconKelas) {
                iconKelas.classList.toggle('rotate-180');
            }
        });

        function getItemMapel() {
            const mapelId = filterMapel.value;

            return semuaItem.filter(item =>
                item.dataset.mapel === mapelId && mapelId !== ''
            );
        }

        function isiFilterTingkat(items) {
            const tingkat = [
                ...new Set(
                    items
                    .map(item => item.dataset.tingkat)
                    .filter(value => value !== '')
                )
            ].sort((a, b) => Number(a) - Number(b));

            filterTingkat.innerHTML =
                '<option value="">Semua Tingkat</option>';

            tingkat.forEach(value => {
                const option = document.createElement('option');

                option.value = value;
                option.textContent = 'Kelas ' + value;

                filterTingkat.appendChild(option);
            });
        }

        function tampilkanKelas() {
            const mapelId = filterMapel.value;
            const tingkatId = filterTingkat.value;

            pesanPilihMapel.classList.toggle(
                'hidden',
                mapelId !== ''
            );

            if (mapelId === '') {
                filterTingkat.classList.add('hidden');
                pilihSemua.closest('label').classList.add('hidden');
            } else {
                filterTingkat.classList.remove('hidden');
                pilihSemua.closest('label').classList.remove('hidden');
            }

            let jumlahTampil = 0;

            semuaItem.forEach(item => {
                const sesuaiMapel = item.dataset.mapel === mapelId;

                const sesuaiTingkat =
                    tingkatId === '' ||
                    item.dataset.tingkat === tingkatId;

                const tampil =
                    mapelId !== '' &&
                    sesuaiMapel &&
                    sesuaiTingkat;

                item.classList.toggle('hidden', !tampil);

                if (tampil) {
                    jumlahTampil++;
                }
            });

            pesanKelasKosong.classList.toggle(
                'hidden',
                mapelId === '' || jumlahTampil > 0
            );

            pilihSemua.checked =
                jumlahTampil > 0 &&
                semuaItem
                .filter(item => !item.classList.contains('hidden'))
                .every(item => item.querySelector('input').checked);

            perbaruiJumlah();
        }

        function perbaruiJumlah() {
            const checkboxTerpilih = semuaCheckbox.filter(cb => cb.checked);
            const jumlah = checkboxTerpilih.length;

            jumlahTerpilih.textContent = jumlah + ' kelas dipilih';

            if (jumlah === 0) {
                teksPilihKelas.textContent = 'Pilih Kelas';
                teksPilihKelas.classList.add('text-slate-500');
                teksPilihKelas.classList.remove('text-blue-700');
            } else {
                const namaKelas = checkboxTerpilih.map(cb => {
                    return cb.closest('.item-pengampu')
                        .querySelector('span.ml-2\\.5')
                        ?.textContent.trim() || 'Kelas';
                });

                teksPilihKelas.textContent =
                    namaKelas.length <= 2 ?
                    namaKelas.join(', ') :
                    namaKelas.slice(0, 2).join(', ') +
                    ' + ' + (namaKelas.length - 2) + ' lainnya';

                teksPilihKelas.classList.remove('text-slate-500');
                teksPilihKelas.classList.add('text-blue-700');
            }
        }

        filterMapel.addEventListener('change', function() {
            semuaCheckbox.forEach(cb => cb.checked = false);

            filterTingkat.value = '';

            isiFilterTingkat(getItemMapel());
            tampilkanKelas();
        });

        filterTingkat.addEventListener('change', tampilkanKelas);

        pilihSemua.addEventListener('change', function() {
            const itemTerlihat = semuaItem.filter(
                item => !item.classList.contains('hidden')
            );

            itemTerlihat.forEach(item => {
                item.querySelector('.checkbox-pengampu').checked =
                    pilihSemua.checked;
            });

            perbaruiJumlah();
        });

        semuaCheckbox.forEach(cb => {
            cb.addEventListener('change', function() {
                perbaruiJumlah();

                const itemTerlihat = semuaItem.filter(
                    item => !item.classList.contains('hidden')
                );

                pilihSemua.checked =
                    itemTerlihat.length > 0 &&
                    itemTerlihat.every(
                        item => item.querySelector('.checkbox-pengampu').checked
                    );
            });
        });

        form.addEventListener('submit', function(event) {
            const mapelId = filterMapel.value;

            const kelasTerpilih = semuaCheckbox.filter(
                cb => cb.checked
            );

            if (!mapelId) {
                event.preventDefault();

                alert('Silakan pilih mata pelajaran terlebih dahulu.');

                filterMapel.focus();
                return;
            }

            if (kelasTerpilih.length === 0) {
                event.preventDefault();

                alert('Silakan pilih minimal satu kelas.');

                dropdownKelas.classList.remove('hidden');
                filterTingkat.classList.remove('hidden');
                btnBukaKelas.focus();

                return;
            }

            const kelasTidakSesuai = kelasTerpilih.some(cb => {
                return cb.closest('.item-pengampu').dataset.mapel !== mapelId;
            });

            if (kelasTidakSesuai) {
                event.preventDefault();

                alert(
                    'Kelas yang dipilih harus berasal dari mata pelajaran yang sama.'
                );

                return;
            }

            perbaruiMinimalWaktuMulai();
            perbaruiMinimalDeadline();

            if (!validasiWaktu(true)) {
                event.preventDefault();
                return;
            }
        });

        perbaruiMinimalWaktuMulai();
        perbaruiMinimalDeadline();

        isiFilterTingkat(getItemMapel());
        tampilkanKelas();
    });
</script>
@endsection