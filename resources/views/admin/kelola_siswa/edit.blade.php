@extends('layouts.app')

@section('title', 'Edit Data Siswa')

@section('content')
<div class="max-w-3xl mx-auto space-y-6">

    <!-- Header Navigation -->
    <div class="flex items-center gap-3">
        <a href="{{ route('siswa.index') }}" class="p-2 rounded-xl bg-white border border-gray-200 text-gray-500 hover:text-gray-900 hover:bg-gray-50 transition-colors">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
        </a>
        <div>
            <h1 class="text-2xl font-extrabold text-gray-900 tracking-tight">Edit Data Siswa</h1>
            <p class="text-sm text-gray-500">Perbarui biodata dan data kelas untuk siswa <span class="font-bold text-gray-800">{{ $siswa->nama_siswa }}</span>.</p>
        </div>
    </div>

    <!-- Form Card -->
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 sm:p-8">
        <form action="{{ route('siswa.update', $siswa->id) }}" method="POST" class="space-y-6">
            @csrf
            @method('PUT')

            <!-- Nama & NIS (Grid 2 Kolom) -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="nama_siswa" class="block text-sm font-bold text-gray-700 mb-1">Nama Lengkap Siswa <span class="text-rose-500">*</span></label>
                    <input
                        type="text"
                        id="nama_siswa"
                        name="nama_siswa"
                        value="{{ old('nama_siswa', $siswa->nama_siswa) }}"
                        required
                        maxlength="100"
                        class="w-full px-4 py-2.5 rounded-xl border @error('nama_siswa') border-rose-400 bg-rose-50/30 @else border-gray-200 bg-gray-50/50 @enderror text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500"
                    >
                    <p class="text-xs text-gray-500 mt-1">Maksimal 100 karakter (huruf, spasi, koma, titik).</p>
                    @error('nama_siswa')
                        <p class="text-xs text-rose-500 mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <!-- NIS Siswa (Min 4, Max 10 Digit) -->
                <div>
                    <label for="nis" class="block text-sm font-bold text-gray-700 mb-1">Nomor Induk Siswa (NIS) <span class="text-rose-500">*</span></label>
                    <input
                        type="text"
                        id="nis"
                        name="nis"
                        inputmode="numeric"
                        pattern="[0-9]{4,10}"
                        minlength="4"
                        maxlength="10"
                        oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0, 10)"
                        value="{{ old('nis', $siswa->nis) }}"
                        required
                        class="w-full px-4 py-2.5 rounded-xl border @error('nis') border-rose-400 bg-rose-50/30 @else border-gray-200 bg-gray-50/50 @enderror text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500"
                    >
                    <p class="text-xs text-gray-500 mt-1">NIS harus terdiri dari 4 hingga 10 digit angka.</p>
                    @error('nis')
                        <p class="text-xs text-rose-500 mt-1">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <!-- Kelas, Angkatan & Status (Grid 3 Kolom) -->
            @php
                $selectedAngkatan = (int) old('angkatan', $siswa->angkatan ?? \App\Models\AcademicPeriod::defaultAngkatan());
                $maxYear = max(\App\Models\Siswa::maxAngkatan(), \App\Models\AcademicPeriod::defaultAngkatan(), $selectedAngkatan);
                $minYear = min(\App\Models\Siswa::MIN_ANGKATAN, $selectedAngkatan > 0 ? $selectedAngkatan : \App\Models\Siswa::MIN_ANGKATAN);
                $minBirthYear = $selectedAngkatan - \App\Models\Siswa::MAX_ENTRY_AGE;
                $maxBirthYear = $selectedAngkatan - \App\Models\Siswa::MIN_ENTRY_AGE;
            @endphp
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div>
                    <label for="kelas_id" class="block text-sm font-bold text-gray-700 mb-1">Kelas ({{ \App\Models\AcademicPeriod::activeTahunAjaran() }})</label>
                    <select id="kelas_id" name="kelas_id" class="w-full px-4 py-2.5 rounded-xl border border-gray-200 bg-gray-50/50 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500 font-medium text-gray-800">
                        <option value="">-- Tanpa Kelas / Alumni --</option>
                        @foreach($kelases as $k)
                            <option value="{{ $k->id }}" {{ old('kelas_id', $siswa->kelas?->id) == $k->id ? 'selected' : '' }}>
                                {{ $k->nama_kelas }} (Tingkat {{ $k->tingkatan }})
                            </option>
                        @endforeach
                    </select>
                    @error('kelas_id')
                        <p class="text-xs text-rose-500 mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="angkatan" class="block text-sm font-bold text-gray-700 mb-1">Angkatan (Tahun Masuk) <span class="text-rose-500">*</span></label>
                    <div class="relative">
                        <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-gray-400">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                        </div>
                        <select
                            id="angkatan"
                            name="angkatan"
                            required
                            class="w-full pl-10 pr-4 py-2.5 rounded-xl border @error('angkatan') border-rose-400 bg-rose-50/30 @else border-gray-200 bg-gray-50/50 @enderror text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500 font-medium text-gray-800"
                        >
                            @for($yr = $maxYear; $yr >= $minYear; $yr--)
                                <option value="{{ $yr }}" {{ $selectedAngkatan === $yr ? 'selected' : '' }}>{{ $yr }}</option>
                            @endfor
                        </select>
                    </div>
                    <p class="text-xs text-gray-500 mt-1">Tahun masuk sekolah ({{ $minYear }}–{{ $maxYear }}).</p>
                    @error('angkatan')
                        <p class="text-xs text-rose-500 mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="status" class="block text-sm font-bold text-gray-700 mb-1">Status Siswa</label>
                    <select id="status" name="status" class="w-full px-4 py-2.5 rounded-xl border @error('status') border-rose-400 bg-rose-50/30 @else border-gray-200 bg-gray-50/50 @enderror text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500 font-medium text-gray-800">
                        @foreach(\App\Models\Siswa::STATUS_OPTIONS as $statusVal => $statusLabel)
                            <option value="{{ $statusVal }}" {{ old('status', $siswa->status ?? 'aktif') === $statusVal ? 'selected' : '' }}>{{ $statusLabel }}</option>
                        @endforeach
                    </select>
                    <p class="text-xs text-gray-500 mt-1">Akun login otomatis nonaktif jika selain Aktif.</p>
                    @error('status')
                        <p class="text-xs text-rose-500 mt-1">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <!-- Jenis Kelamin, Agama & Tanggal Lahir -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div>
                    <label for="jenis_kelamin" class="block text-sm font-bold text-gray-700 mb-1">Jenis Kelamin <span class="text-rose-500">*</span></label>
                    <select id="jenis_kelamin" name="jenis_kelamin" required class="w-full px-4 py-2.5 rounded-xl border border-gray-200 bg-gray-50/50 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500 font-medium text-gray-800">
                        <option value="L" {{ old('jenis_kelamin', $siswa->jenis_kelamin) == 'L' ? 'selected' : '' }}>Laki-laki (L)</option>
                        <option value="P" {{ old('jenis_kelamin', $siswa->jenis_kelamin) == 'P' ? 'selected' : '' }}>Perempuan (P)</option>
                    </select>
                    @error('jenis_kelamin')
                        <p class="text-xs text-rose-500 mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="agama" class="block text-sm font-bold text-gray-700 mb-1">Agama</label>
                    <select id="agama" name="agama" class="w-full px-4 py-2.5 rounded-xl border border-gray-200 bg-gray-50/50 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500 font-medium text-gray-800">
                        <option value="">-- Pilih Agama --</option>
                        @foreach(\App\Models\Siswa::AGAMA_OPTIONS as $agamaOpt)
                            <option value="{{ $agamaOpt }}" {{ old('agama', $siswa->agama) == $agamaOpt ? 'selected' : '' }}>{{ $agamaOpt }}</option>
                        @endforeach
                    </select>
                    @error('agama')
                        <p class="text-xs text-rose-500 mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="tanggal_lahir" class="block text-sm font-bold text-gray-700 mb-1">Tanggal Lahir <span class="text-xs font-normal text-gray-400">(Opsional)</span></label>
                    <input
                        type="date"
                        id="tanggal_lahir"
                        name="tanggal_lahir"
                        min="{{ $minBirthYear }}-01-01"
                        max="{{ $maxBirthYear }}-12-31"
                        value="{{ old('tanggal_lahir', $siswa->tanggal_lahir) }}"
                        class="w-full px-4 py-2.5 rounded-xl border @error('tanggal_lahir') border-rose-400 bg-rose-50/30 @else border-gray-200 bg-gray-50/50 @enderror text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500"
                    >
                    <p id="tanggal_lahir_hint" class="text-xs text-gray-500 mt-1">Usia masuk {{ \App\Models\Siswa::MIN_ENTRY_AGE }}–{{ \App\Models\Siswa::MAX_ENTRY_AGE }} tahun (lahir {{ $minBirthYear }}–{{ $maxBirthYear }} untuk angkatan {{ $selectedAngkatan }}).</p>
                    @error('tanggal_lahir')
                        <p class="text-xs text-rose-500 mt-1">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <!-- Wali wajib dipilih atau dibuat baru -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="wali_murid_id" class="block text-sm font-bold text-gray-700 mb-1">Pilih Wali Murid <span class="text-rose-500">*</span></label>
                    <select
                        id="wali_murid_id"
                        name="wali_murid_id"
                        class="w-full px-4 py-2.5 rounded-xl border @error('wali_murid_id') border-rose-400 bg-rose-50/30 @else border-gray-200 bg-gray-50/50 @enderror text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500 font-medium text-gray-800"
                    >
                        <option value="">-- Tambah Wali Baru di Bawah --</option>
                        @foreach($waliMurids as $wali)
                            <option value="{{ $wali->id }}" @selected(old('wali_murid_id', $siswa->wali_murid_id) == $wali->id)>
                                {{ $wali->nama }}{{ $wali->nomor_hp ? ' — ' . $wali->nomor_hp : '' }}
                            </option>
                        @endforeach
                    </select>
                    <p class="text-xs text-gray-500 mt-1">Wajib pilih wali terdaftar atau isi Nama Wali Baru.</p>
                    @error('wali_murid_id')
                        <p class="text-xs text-rose-500 mt-1">{{ $message }}</p>
                    @enderror
                </div>
                <div class="text-xs rounded-xl bg-slate-50 border border-slate-200 px-4 py-3 flex flex-col justify-between gap-2">
                    @if($siswa->email_google)
                        <div>
                            <span class="font-bold text-slate-700 block">Email Google Tertaut:</span>
                            <span class="font-semibold text-emerald-700 break-all">{{ $siswa->email_google }}</span>
                            <p class="text-[11px] text-slate-500 mt-0.5">
                                Siswa dapat mengganti email sendiri 1x per 14 hari. Jika mendesak, admin dapat memutus tautan di bawah.
                            </p>
                        </div>
                        <div>
                            <button
                                type="submit"
                                form="unlink-google-email-form"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 font-semibold text-[11px] transition-colors"
                            >
                                <i class="fa-solid fa-link-slash text-[11px]"></i>
                                <span>Putus Tautan Email Google</span>
                            </button>
                        </div>
                    @else
                        <span class="text-slate-500">Email Google belum ditautkan. Bersifat opsional dan dapat ditautkan sendiri oleh siswa setelah masuk ke aplikasi.</span>
                    @endif
                </div>
                <div>
                    <label for="wali_baru_nama" class="block text-sm font-bold text-gray-700 mb-1">Nama Wali Baru <span class="text-rose-500">*</span> <span class="text-xs font-normal text-gray-400">(Jika mengganti ke wali baru)</span></label>
                    <input
                        type="text"
                        id="wali_baru_nama"
                        name="wali_baru_nama"
                        maxlength="100"
                        value="{{ old('wali_baru_nama') }}"
                        placeholder="Contoh: Hendra Kusuma"
                        class="w-full px-4 py-2.5 rounded-xl border @error('wali_baru_nama') border-rose-400 bg-rose-50/30 @else border-gray-200 bg-gray-50/50 @enderror text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500"
                    >
                    @error('wali_baru_nama')
                        <p class="text-xs text-rose-500 mt-1">{{ $message }}</p>
                    @enderror
                </div>
                <div>
                    <label for="wali_baru_nomor_hp" class="block text-sm font-bold text-gray-700 mb-1">Nomor HP / WhatsApp Wali Baru <span class="text-rose-500">*</span> <span class="text-xs font-normal text-gray-400">(Wajib jika mengganti ke wali baru, 10–13 digit)</span></label>
                    <input
                        type="text"
                        id="wali_baru_nomor_hp"
                        name="wali_baru_nomor_hp"
                        inputmode="numeric"
                        pattern="[0-9]*"
                        minlength="10"
                        maxlength="13"
                        value="{{ old('wali_baru_nomor_hp') }}"
                        placeholder="Contoh: 081234567890"
                        class="w-full px-4 py-2.5 rounded-xl border @error('wali_baru_nomor_hp') border-rose-400 bg-rose-50/30 @else border-gray-200 bg-gray-50/50 @enderror text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500"
                    >
                    @error('wali_baru_nomor_hp')
                        <p class="text-xs text-rose-500 mt-1">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <!-- Alamat Lengkap -->
            <div>
                <label for="alamat" class="block text-sm font-bold text-gray-700 mb-1">Alamat Tempat Tinggal <span class="text-xs font-normal text-gray-400">(Opsional)</span></label>
                <textarea
                    id="alamat"
                    name="alamat"
                    rows="3"
                    class="w-full px-4 py-2.5 rounded-xl border @error('alamat') border-rose-400 bg-rose-50/30 @else border-gray-200 bg-gray-50/50 @enderror text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500"
                >{{ old('alamat', $siswa->alamat) }}</textarea>
                @error('alamat')
                    <p class="text-xs text-rose-500 mt-1">{{ $message }}</p>
                @enderror
            </div>

            <!-- Action Buttons -->
            <div class="flex items-center justify-end gap-3 pt-4 border-t border-gray-100">
                <a href="{{ route('siswa.index') }}" class="px-5 py-2.5 bg-gray-100 hover:bg-gray-200 text-gray-700 text-sm font-semibold rounded-xl transition-colors">
                    Batal
                </a>
                <button type="submit" class="px-6 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold rounded-xl shadow-md shadow-emerald-200 transition-all hover:shadow-lg">
                    Perbarui Siswa
                </button>
            </div>
        </form>
        @if($siswa->email_google)
            <form
                id="unlink-google-email-form"
                action="{{ route('siswa.unlink-google-email', $siswa->id) }}"
                method="POST"
                class="hidden"
                data-confirm="Reset/putus tautan Email Google ({{ $siswa->email_google }}) milik {{ $siswa->nama_siswa }} menjadi kosong? Siswa dapat menautkan email Google baru secara mandiri."
            >
                @csrf
                @method('DELETE')
            </form>
        @endif
    </div>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const angkatanEl = document.getElementById('angkatan');
    const tglEl = document.getElementById('tanggal_lahir');
    const hintEl = document.getElementById('tanggal_lahir_hint');
    if (!angkatanEl || !tglEl) return;

    const minAge = {{ \App\Models\Siswa::MIN_ENTRY_AGE }};
    const maxAge = {{ \App\Models\Siswa::MAX_ENTRY_AGE }};

    function syncBirthDateBounds() {
        const angkatan = parseInt(angkatanEl.value, 10);
        if (!angkatan) return;
        const minYear = angkatan - maxAge;
        const maxYear = angkatan - minAge;
        tglEl.min = `${minYear}-01-01`;
        tglEl.max = `${maxYear}-12-31`;
        if (hintEl) {
            hintEl.textContent = `Usia masuk ${minAge}–${maxAge} tahun (lahir ${minYear}–${maxYear} untuk angkatan ${angkatan}).`;
        }
    }

    angkatanEl.addEventListener('change', syncBirthDateBounds);
});
</script>
@endsection
