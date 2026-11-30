@extends('layouts.app')

@section('title', 'Edit Data Guru & Mapel')

@section('content')
<div class="max-w-4xl mx-auto space-y-6">

    <!-- Header Navigation -->
    <div class="flex items-center justify-between">
        <div class="flex items-center gap-3">
            <a href="{{ route('guru.index') }}" class="p-2 rounded-xl bg-white border border-gray-200 text-gray-500 hover:text-gray-900 hover:bg-gray-50 transition-colors">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
            </a>
            <div>
                <h1 class="text-2xl font-extrabold text-gray-900 tracking-tight">Edit Data Guru & Mapel</h1>
                <p class="text-sm text-gray-500">Perbarui biodata dan kelola penugasan mata pelajaran untuk <span class="font-bold text-gray-800">{{ $guru->nama }}</span>.</p>
            </div>
        </div>
        <div class="flex items-center gap-2">
            <a href="{{ route('guru.show', $guru->id) }}" class="px-3.5 py-2 rounded-xl bg-indigo-50 text-indigo-700 text-xs font-bold hover:bg-indigo-100 transition-colors">
                Lihat Profil Lengkap
            </a>
        </div>
    </div>

    <!-- Form Card 1: Biodata Guru & Tambah Penugasan Baru -->
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 sm:p-8">
        <h2 class="text-base font-extrabold text-gray-900 pb-3 border-b border-gray-100 mb-6">Informasi Biodata Guru</h2>
        <form action="{{ route('guru.update', $guru->id) }}" method="POST" class="space-y-6">
            @csrf
            @method('PUT')

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4" x-data="{ statusKepegawaian: '{{ old('status_kepegawaian', $guru->status_kepegawaian ?? 'pegawai_tetap') }}' }">
                <!-- Nama Guru -->
                <div class="sm:col-span-2">
                    <label for="nama" class="block text-sm font-bold text-gray-700 mb-1">Nama Lengkap & Gelar <span class="text-rose-500">*</span></label>
                    <input 
                        type="text" 
                        id="nama" 
                        name="nama" 
                        value="{{ old('nama', $guru->nama) }}" 
                        required 
                        maxlength="100"
                        class="w-full px-4 py-2.5 rounded-xl border @error('nama') border-rose-400 bg-rose-50/30 @else border-gray-200 bg-gray-50/50 @enderror text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500"
                    >
                    <p class="text-xs text-gray-500 mt-1">Maksimal 100 karakter (huruf, spasi, koma, titik).</p>
                    @error('nama')
                        <p class="text-xs text-rose-500 mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <!-- Status Kepegawaian -->
                <div>
                    <label for="status_kepegawaian" class="block text-sm font-bold text-gray-700 mb-1">Status Kepegawaian <span class="text-rose-500">*</span></label>
                    <select 
                        id="status_kepegawaian" 
                        name="status_kepegawaian" 
                        x-model="statusKepegawaian"
                        required
                        class="w-full px-4 py-2.5 rounded-xl border @error('status_kepegawaian') border-rose-400 bg-rose-50/30 @else border-gray-200 bg-gray-50/50 @enderror text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500"
                    >
                        <option value="pegawai_tetap">Pegawai Tetap</option>
                        <option value="honorer">Honorer</option>
                    </select>
                    <p class="text-xs text-gray-500 mt-1" x-text="statusKepegawaian === 'pegawai_tetap' ? 'Pegawai Tetap wajib mengisi NIP (18 digit).' : 'Guru Honorer boleh mengosongkan NIP.'"></p>
                    @error('status_kepegawaian')
                        <p class="text-xs text-rose-500 mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <!-- NIP Guru -->
                <div>
                    <label for="nip" class="block text-sm font-bold text-gray-700 mb-1">
                        Nomor Induk Pegawai (NIP)
                        <span x-show="statusKepegawaian === 'pegawai_tetap'" class="text-rose-500">*</span>
                        <span x-show="statusKepegawaian === 'honorer'" class="text-xs font-normal text-gray-400">(Opsional)</span>
                    </label>
                    <input 
                        type="text" 
                        id="nip" 
                        name="nip" 
                        inputmode="numeric"
                        pattern="[0-9]{18}"
                        minlength="18"
                        maxlength="18"
                        oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0, 18);"
                        value="{{ old('nip', $guru->nip) }}" 
                        :required="statusKepegawaian === 'pegawai_tetap'"
                        :placeholder="statusKepegawaian === 'pegawai_tetap' ? 'Contoh: 198501012010011005 (18 digit)' : 'Kosongkan jika belum memiliki NIP'"
                        class="w-full px-4 py-2.5 rounded-xl border @error('nip') border-rose-400 bg-rose-50/30 @else border-gray-200 bg-gray-50/50 @enderror text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500"
                    >
                    <p class="text-xs text-gray-500 mt-1" x-text="statusKepegawaian === 'pegawai_tetap' ? 'NIP harus tepat 18 digit angka.' : 'Boleh dikosongkan. Jika diisi, harus tepat 18 digit angka.'"></p>

                    @error('nip')
                        <p class="text-xs text-rose-500 mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <!-- Jenis Kelamin -->
                <div>
                    <label for="jenis_kelamin" class="block text-sm font-bold text-gray-700 mb-1">Jenis Kelamin</label>
                    <select 
                        id="jenis_kelamin" 
                        name="jenis_kelamin" 
                        class="w-full px-4 py-2.5 rounded-xl border border-gray-200 bg-gray-50/50 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500"
                    >
                        <option value="">-- Pilih Jenis Kelamin --</option>
                        <option value="Laki-laki" {{ in_array(old('jenis_kelamin', $guru->jenis_kelamin), ['Laki-laki', 'L']) ? 'selected' : '' }}>Laki-laki</option>
                        <option value="Perempuan" {{ in_array(old('jenis_kelamin', $guru->jenis_kelamin), ['Perempuan', 'P']) ? 'selected' : '' }}>Perempuan</option>
                    </select>
                    @error('jenis_kelamin')
                        <p class="text-xs text-rose-500 mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <!-- Nomor Telepon -->
                <div>
                    <label for="nomor_telepon" class="block text-sm font-bold text-gray-700 mb-1">Nomor Telepon / WhatsApp</label>
                    <input 
                        type="tel" 
                        id="nomor_telepon" 
                        name="nomor_telepon" 
                        value="{{ old('nomor_telepon', $guru->nomor_telepon) }}" 
                        placeholder="Contoh: 081234567890" 
                        maxlength="13"
                        minlength="10"
                        pattern="[0-9]{10,13}"
                        inputmode="numeric"
                        oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0, 13)"
                        class="w-full px-4 py-2.5 rounded-xl border @error('nomor_telepon') border-rose-400 bg-rose-50/30 @else border-gray-200 bg-gray-50/50 @enderror text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500"
                    >
                    <p class="text-[11px] text-gray-400 mt-1">Hanya angka, 10 - 13 digit.</p>
                    @error('nomor_telepon')
                        <p class="text-xs text-rose-500 mt-1">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div 
                class="p-4 rounded-xl bg-gray-50 border border-gray-200 space-y-4"
                x-data="{
                    selectedMapelId: '',
                    selectedClasses: [],
                    allPengampus: {{ $allExistingPengampus->toJson() }},
                    allClassIds: {{ $kelases->pluck('id')->toJson() }},
                    currentGuruId: {{ $guru->id }},

                    isAssignedToThisGuru(kelasId) {
                        if (!this.selectedMapelId) return false;
                        return this.allPengampus.some(p => p.mapel_id == this.selectedMapelId && p.kelas_id == kelasId && p.guru_id == this.currentGuruId);
                    },

                    getOtherGuruName(kelasId) {
                        if (!this.selectedMapelId) return null;
                        const found = this.allPengampus.find(p => p.mapel_id == this.selectedMapelId && p.kelas_id == kelasId && p.guru_id != this.currentGuruId);
                        return found ? found.guru_nama : null;
                    },

                    isDisabled(kelasId) {
                        if (!this.selectedMapelId) return true;
                        return this.isAssignedToThisGuru(kelasId) || Boolean(this.getOtherGuruName(kelasId));
                    },

                    getAvailableClassIds() {
                        if (!this.selectedMapelId) return [];
                        return this.allClassIds.filter(id => !this.isDisabled(id));
                    },

                    isAllAvailableSelected() {
                        const available = this.getAvailableClassIds();
                        return available.length > 0 && available.every(id => this.selectedClasses.includes(id));
                    },

                    toggleAll() {
                        const available = this.getAvailableClassIds();
                        if (available.length === 0) return;
                        if (this.isAllAvailableSelected()) {
                            this.selectedClasses = this.selectedClasses.filter(id => !available.includes(id));
                        } else {
                            const set = new Set([...this.selectedClasses, ...available]);
                            this.selectedClasses = Array.from(set);
                        }
                    },

                    onMapelChange() {
                        this.selectedClasses = this.selectedClasses.filter(id => !this.isDisabled(id));
                    }
                }"
            >
                <div class="flex items-center gap-2 text-gray-800">
                    <svg class="w-4 h-4 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"/></svg>
                    <span class="text-xs font-bold uppercase tracking-wider">Tambah Penugasan Mapel & Kelas Baru (Opsional)</span>
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-gray-500 uppercase mb-1">Mata Pelajaran</label>
                    <select 
                        name="new_mapel_id" 
                        x-model="selectedMapelId"
                        @change="onMapelChange()"
                        class="w-full px-3 py-2 rounded-lg border border-gray-200 bg-white text-xs font-semibold text-gray-800 focus:ring-2 focus:ring-indigo-500"
                    >
                        <option value="">-- Pilih Mata Pelajaran --</option>
                        @foreach($mapels as $m)
                            <option value="{{ $m->id }}">{{ $m->nama_mapel }} (KKM: {{ $m->kkm }})</option>
                        @endforeach
                    </select>
                </div>

                <!-- Multi-select Checkbox Kelas -->
                <div class="space-y-2">
                    <div class="flex items-center justify-between">
                        <label class="block text-[11px] font-bold text-gray-500 uppercase">Pilih Kelas yang Diampu</label>
                        <template x-if="selectedMapelId">
                            <button 
                                type="button" 
                                @click="toggleAll()" 
                                :disabled="getAvailableClassIds().length === 0"
                                :class="getAvailableClassIds().length === 0 ? 'opacity-40 cursor-not-allowed' : 'text-indigo-600 hover:text-indigo-800 hover:underline'"
                                class="text-[11px] font-bold transition-all">
                                <span x-text="getAvailableClassIds().length === 0 ? 'Semua Kelas Sudah Terisi' : (isAllAvailableSelected() ? 'Batalkan Semua' : 'Pilih Semua Kelas Tersedia')"></span>
                            </button>
                        </template>
                    </div>

                    <template x-if="!selectedMapelId">
                        <div class="p-3 bg-amber-50/70 border border-amber-200/80 rounded-xl text-xs text-amber-800">
                            Pilih mata pelajaran terlebih dahulu untuk melihat ketersediaan kelas.
                        </div>
                    </template>

                    <template x-if="selectedMapelId">
                        <div class="max-h-52 overflow-y-auto p-3 rounded-xl border border-gray-200 bg-white space-y-3">
                            @foreach($kelases->groupBy('tingkatan') as $tingkat => $kelasList)
                                <div>
                                    <p class="text-[10px] font-extrabold uppercase tracking-wider text-gray-400 mb-1.5">Tingkat {{ $tingkat }}</p>
                                    <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
                                        @foreach($kelasList as $kelas)
                                            <label 
                                                :class="isDisabled({{ $kelas->id }}) 
                                                    ? 'bg-gray-100 border-gray-200 text-gray-400 cursor-not-allowed select-none opacity-80' 
                                                    : (selectedClasses.includes({{ $kelas->id }}) ? 'bg-indigo-50/70 border-indigo-300 ring-1 ring-indigo-400/30' : 'bg-gray-50 border-gray-200 hover:border-indigo-300 hover:bg-indigo-50/30') + ' cursor-pointer text-gray-800'"
                                                class="flex items-center justify-between p-2 rounded-lg border transition-all text-xs font-medium"
                                            >
                                                <div class="flex items-center gap-2 truncate">
                                                    <template x-if="isDisabled({{ $kelas->id }})">
                                                        <span class="w-4 h-4 rounded bg-gray-200 text-gray-500 flex items-center justify-center shrink-0">
                                                            <svg class="w-2.5 h-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/></svg>
                                                        </span>
                                                    </template>
                                                    <template x-if="!isDisabled({{ $kelas->id }})">
                                                        <input 
                                                            type="checkbox" 
                                                            name="new_kelas_ids[]" 
                                                            value="{{ $kelas->id }}"
                                                            x-model="selectedClasses"
                                                            class="w-4 h-4 rounded text-indigo-600 focus:ring-indigo-500 border-gray-300">
                                                    </template>
                                                    <span :class="isDisabled({{ $kelas->id }}) ? 'text-gray-400 font-normal line-through' : 'text-gray-800 font-bold'">
                                                        {{ $kelas->nama_kelas }}
                                                    </span>
                                                </div>

                                                <div class="shrink-0 ml-1">
                                                    <template x-if="isAssignedToThisGuru({{ $kelas->id }})">
                                                        <span class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-indigo-100 text-indigo-700 whitespace-nowrap">
                                                            Sudah Diampu
                                                        </span>
                                                    </template>
                                                    <template x-if="!isAssignedToThisGuru({{ $kelas->id }}) && getOtherGuruName({{ $kelas->id }})">
                                                        <span 
                                                            class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-rose-100 text-rose-700 truncate max-w-[110px] inline-block align-middle"
                                                            :title="'Sudah diampu oleh ' + getOtherGuruName({{ $kelas->id }})"
                                                            x-text="'🔒 ' + getOtherGuruName({{ $kelas->id }})"
                                                        ></span>
                                                    </template>
                                                    <template x-if="!isDisabled({{ $kelas->id }})">
                                                        <span class="text-[9px] font-semibold text-emerald-700 bg-emerald-50 px-1.5 py-0.5 rounded border border-emerald-100">
                                                            Tersedia
                                                        </span>
                                                    </template>
                                                </div>
                                            </label>
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </template>
                    <div class="flex items-center gap-3 text-[11px] text-gray-500 pt-1">
                        <span class="inline-flex items-center gap-1">
                            <span class="w-2 h-2 rounded-full bg-emerald-500"></span> Tersedia
                        </span>
                        <span class="inline-flex items-center gap-1">
                            <span class="w-2 h-2 rounded-full bg-indigo-500"></span> Sudah Diampu Guru Ini
                        </span>
                        <span class="inline-flex items-center gap-1">
                            <span class="w-2 h-2 rounded-full bg-rose-500"></span> 🔒 Diampu Guru Lain (Tidak Dapat Dipilih)
                        </span>
                    </div>
                </div>
                <p class="text-[11px] text-gray-500">Pilih Mapel dan centang satu atau lebih Kelas yang tersedia untuk menambahkan tugas mengajar baru saat menekan tombol simpan.</p>
            </div>

            <!-- Action Buttons -->
            <div class="flex items-center justify-end gap-3 pt-4 border-t border-gray-100">
                <a href="{{ route('guru.index') }}" class="px-5 py-2.5 bg-gray-100 hover:bg-gray-200 text-gray-700 text-sm font-semibold rounded-xl transition-colors">
                    Batal
                </a>
                <button type="submit" class="px-6 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold rounded-xl shadow-md shadow-indigo-200 transition-all hover:shadow-lg">
                    Simpan Perubahan
                </button>
            </div>
        </form>
    </div>

    <!-- Section: Daftar Mapel yang Sedang Diampu Saat Ini -->
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="p-6 border-b border-gray-100 flex items-center justify-between">
            <div>
                <h3 class="text-base font-extrabold text-gray-900">Daftar Mapel & Kelas yang Sedang Diampu</h3>
                <p class="text-xs text-gray-500 mt-0.5">Penugasan mengajar aktif untuk guru {{ $guru->nama }}.</p>
            </div>
            <span class="px-3 py-1 bg-indigo-50 text-indigo-700 rounded-full text-xs font-bold">
                {{ $guru->guruMapels()->whereHas('pengampuKelases', fn ($q) => $q->currentPeriod())->count() }} Mata Pelajaran ({{ $guru->pengampuKelases->count() }} Kelas)
            </span>
        </div>

        @php
            $groupedPengampu = $guru->pengampuKelases->groupBy('guru_mapel_id');
        @endphp

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-sm">
                <thead>
                    <tr class="bg-gray-50/80 border-b border-gray-200 text-[11px] font-bold uppercase tracking-wider text-gray-500">
                        <th class="py-3 px-6">Mata Pelajaran</th>
                        <th class="py-3 px-4">KKM</th>
                        <th class="py-3 px-4">Kelas yang Diampu</th>
                        <th class="py-3 px-4 text-center">Total Kelas</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($groupedPengampu as $gmId => $items)
                        @php $first = $items->first(); @endphp
                        <tr class="hover:bg-gray-50/60 transition-colors">
                            <td class="py-3.5 px-6 font-bold text-gray-900">
                                {{ $first->mapel->nama_mapel ?? '-' }}
                            </td>
                            <td class="py-3.5 px-4 font-bold text-amber-600">
                                {{ $first->mapel->kkm ?? '-' }}
                            </td>
                            <td class="py-3.5 px-4">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    @foreach($items as $gm)
                                        <div class="inline-flex items-center gap-1.5 px-2.5 py-1 bg-indigo-50 text-indigo-800 font-bold text-xs rounded-lg border border-indigo-100">
                                            <span>{{ $gm->kelas->nama_kelas ?? '-' }}</span>
                                            <form action="{{ route('guru-mapel.destroy', $gm->id) }}" method="POST" data-confirm="Hapus penugasan mengajar mapel {{ $first->mapel->nama_mapel ?? '' }} di kelas {{ $gm->kelas->nama_kelas ?? '' }} untuk guru ini?" class="inline">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="text-indigo-400 hover:text-rose-600 transition-colors ml-0.5" title="Lepas kelas {{ $gm->kelas->nama_kelas ?? '' }}">
                                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                                                </button>
                                            </form>
                                        </div>
                                    @endforeach
                                </div>
                            </td>
                            <td class="py-3.5 px-4 text-center">
                                <span class="px-2.5 py-1 rounded-full text-xs font-bold bg-gray-100 text-gray-700">
                                    {{ $items->count() }} Kelas
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="py-8 text-center text-gray-400">
                                <p class="text-sm font-semibold">Guru ini belum ditugaskan mengajar mata pelajaran apa pun.</p>
                                <p class="text-xs text-gray-400 mt-1">Gunakan form di atas untuk menugaskan mapel dan kelas pertama bagi guru ini.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>

@endsection
