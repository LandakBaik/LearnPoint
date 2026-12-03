@php
    $initialWaliId = old('wali_murid_id', $selectedWaliId ?? '');
    // Jika terjadi validation error pada input wali baru dan wali_murid_id kosong, pastikan mode wali baru aktif
    if ($errors->has('wali_baru_nama') || $errors->has('wali_baru_nomor_hp')) {
        $initialWaliId = old('wali_murid_id', '');
    }

    $waliOptions = $waliMurids->map(function ($w) {
        return [
            'id' => (string) $w->id,
            'nama' => $w->nama,
            'nomor_hp' => $w->nomor_hp ?? '',
            'siswas_count' => (int) ($w->siswas_count ?? 0),
        ];
    })->values();
@endphp

<div
    x-data="{
        open: false,
        search: '',
        selectedId: @js((string) $initialWaliId),
        walis: @js($waliOptions),
        get isNewWali() {
            return this.selectedId === '' || this.selectedId === null;
        },
        get selectedWali() {
            if (this.isNewWali) return null;
            return this.walis.find(w => w.id === String(this.selectedId)) || null;
        },
        get filteredWalis() {
            const q = this.search.trim().toLowerCase();
            if (!q) return this.walis;
            return this.walis.filter(w =>
                w.nama.toLowerCase().includes(q) ||
                w.nomor_hp.toLowerCase().includes(q)
            );
        },
        get visibleWalis() {
            return this.filteredWalis.slice(0, 60);
        },
        toggleDropdown() {
            this.open = !this.open;
            if (this.open) {
                this.$nextTick(() => {
                    if (this.$refs.waliSearch) {
                        this.$refs.waliSearch.focus();
                    }
                });
            }
        },
        selectWali(id) {
            this.selectedId = String(id);
            this.open = false;
            this.search = '';
        },
        selectNewWali(prefill = '') {
            this.selectedId = '';
            this.open = false;
            const trimmed = prefill.trim();
            this.search = '';
            this.$nextTick(() => {
                if (trimmed !== '') {
                    const onlyDigits = trimmed.replace(/[^0-9]/g, '');
                    if (onlyDigits.length >= 4 && onlyDigits.length === trimmed.replace(/[\s\-+]/g, '').length) {
                        if (this.$refs.waliBaruHp) {
                            this.$refs.waliBaruHp.value = onlyDigits.slice(0, 13);
                            this.$refs.waliBaruHp.focus();
                        }
                    } else if (this.$refs.waliBaruNama) {
                        this.$refs.waliBaruNama.value = trimmed;
                        this.$refs.waliBaruNama.focus();
                    }
                } else if (this.$refs.waliBaruNama) {
                    this.$refs.waliBaruNama.focus();
                }
            });
        }
    }"
    @keydown.escape.window="open = false"
    class="space-y-4 rounded-2xl border border-slate-200 bg-slate-50/60 p-4 sm:p-5"
>
    <!-- Header Section Wali Murid -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
        <div>
            <h3 class="text-sm font-extrabold text-slate-800 flex items-center gap-2">
                <span class="w-6 h-6 rounded-lg bg-emerald-100 text-emerald-700 flex items-center justify-center text-xs">
                    <i class="fa-solid fa-user-shield"></i>
                </span>
                Data Orang Tua / Wali Murid <span class="text-rose-500">*</span>
            </h3>
            <p class="text-xs text-slate-500 mt-0.5">
                Pilih wali murid yang sudah terdaftar (1 wali dapat memiliki lebih dari 1 anak) atau tambah wali murid baru.
            </p>
        </div>
        <span
            class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-bold self-start sm:self-center border"
            :class="isNewWali ? 'bg-amber-50 text-amber-700 border-amber-200' : 'bg-emerald-50 text-emerald-700 border-emerald-200'"
        >
            <span class="w-1.5 h-1.5 rounded-full" :class="isNewWali ? 'bg-amber-500' : 'bg-emerald-500'"></span>
            <span x-text="isNewWali ? 'Mode: Wali Murid Baru' : 'Mode: Wali Terdaftar'"></span>
        </span>
    </div>

    <!-- Hidden input untuk mengirim wali_murid_id ke server -->
    <input type="hidden" id="wali_murid_id" name="wali_murid_id" :value="selectedId">

    <!-- Searchable Dropdown Trigger & Panel -->
    <div class="relative" @click.outside="open = false">
        <label class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">
            Pilih Wali Murid <span class="text-rose-500">*</span>
        </label>

        <button
            type="button"
            @click="toggleDropdown()"
            class="w-full px-4 py-2.5 rounded-xl border bg-white text-left text-sm flex items-center justify-between gap-3 transition-all focus:outline-none focus:ring-2 focus:ring-emerald-500 @error('wali_murid_id') border-rose-400 bg-rose-50/30 @else border-gray-200 hover:border-emerald-300 @enderror"
        >
            <div class="flex items-center gap-2.5 min-w-0">
                <template x-if="isNewWali">
                    <span class="inline-flex items-center gap-2 text-emerald-700 font-bold truncate">
                        <span class="w-6 h-6 rounded-lg bg-emerald-100 text-emerald-700 flex items-center justify-center shrink-0 text-xs">
                            <i class="fa-solid fa-plus"></i>
                        </span>
                        <span>+ Tambah Wali Murid Baru</span>
                    </span>
                </template>
                <template x-if="!isNewWali && selectedWali">
                    <div class="flex items-center gap-2.5 min-w-0">
                        <span class="w-6 h-6 rounded-lg bg-blue-100 text-blue-700 flex items-center justify-center shrink-0 text-xs">
                            <i class="fa-solid fa-user-check"></i>
                        </span>
                        <div class="min-w-0 truncate">
                            <span class="font-bold text-slate-800" x-text="selectedWali.nama"></span>
                            <span class="text-slate-400 mx-1">&bull;</span>
                            <span class="text-slate-600 font-medium" x-text="selectedWali.nomor_hp"></span>
                        </div>
                        <span
                            x-show="selectedWali.siswas_count > 0"
                            class="hidden sm:inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold bg-slate-100 text-slate-600 shrink-0"
                            x-text="selectedWali.siswas_count + ' anak'"
                        ></span>
                    </div>
                </template>
            </div>

            <svg
                class="w-4 h-4 text-slate-400 shrink-0 transition-transform duration-150"
                :class="open ? 'rotate-180 text-emerald-600' : ''"
                fill="none" stroke="currentColor" viewBox="0 0 24 24"
            >
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
            </svg>
        </button>

        @error('wali_murid_id')
            <p class="text-xs text-rose-500 mt-1">{{ $message }}</p>
        @enderror

        <!-- Dropdown Panel -->
        <div
            x-show="open"
            x-cloak
            x-transition:enter="transition ease-out duration-150"
            x-transition:enter-start="opacity-0 -translate-y-1"
            x-transition:enter-end="opacity-100 translate-y-0"
            x-transition:leave="transition ease-in duration-100"
            x-transition:leave-start="opacity-100 translate-y-0"
            x-transition:leave-end="opacity-0 -translate-y-1"
            class="absolute z-30 mt-2 w-full rounded-2xl bg-white border border-slate-200 shadow-xl overflow-hidden"
        >
            <!-- Search Input -->
            <div class="p-2.5 border-b border-slate-100 bg-slate-50/70">
                <div class="relative">
                    <span class="absolute inset-y-0 left-0 pl-3 flex items-center text-slate-400 pointer-events-none">
                        <i class="fa-solid fa-magnifying-glass text-xs"></i>
                    </span>
                    <input
                        type="text"
                        x-ref="waliSearch"
                        x-model="search"
                        placeholder="Cari nama atau nomor HP wali murid..."
                        class="w-full pl-9 pr-8 py-2 rounded-xl border border-slate-200 bg-white text-sm text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-emerald-500 focus:border-emerald-400"
                    >
                    <button
                        type="button"
                        x-show="search.length > 0"
                        @click="search = ''; $refs.waliSearch.focus()"
                        class="absolute inset-y-0 right-0 pr-3 flex items-center text-slate-400 hover:text-slate-600"
                        title="Hapus pencarian"
                    >
                        <i class="fa-solid fa-xmark text-xs"></i>
                    </button>
                </div>
            </div>

            <!-- Pinned Option: Tambah Wali Murid Baru -->
            <div class="p-1.5 border-b border-slate-100 bg-emerald-50/40">
                <button
                    type="button"
                    @click="selectNewWali(search)"
                    class="w-full px-3 py-2.5 rounded-xl text-left text-sm flex items-center justify-between gap-2 transition-colors"
                    :class="isNewWali ? 'bg-emerald-600 text-white font-bold shadow-xs' : 'text-emerald-800 hover:bg-emerald-100/70 font-semibold'"
                >
                    <span class="flex items-center gap-2">
                        <i class="fa-solid fa-user-plus text-xs"></i>
                        <span>+ Tambah Wali Murid Baru</span>
                    </span>
                    <span class="text-[11px] opacity-85">Isi form di bawah</span>
                </button>
            </div>

            <!-- List Existing Wali Murid -->
            <div class="max-h-60 overflow-y-auto divide-y divide-slate-100">
                <template x-for="wali in visibleWalis" :key="wali.id">
                    <button
                        type="button"
                        @click="selectWali(wali.id)"
                        class="w-full px-4 py-2.5 text-left text-sm flex items-center justify-between gap-3 transition-colors hover:bg-slate-50"
                        :class="String(selectedId) === wali.id ? 'bg-blue-50/70' : ''"
                    >
                        <div class="min-w-0">
                            <div class="font-bold text-slate-800 truncate" x-text="wali.nama"></div>
                            <div class="text-xs text-slate-500 flex items-center gap-1.5 mt-0.5">
                                <i class="fa-solid fa-phone text-[10px] text-slate-400"></i>
                                <span x-text="wali.nomor_hp || '-'"></span>
                            </div>
                        </div>
                        <div class="flex items-center gap-2 shrink-0">
                            <span
                                class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold"
                                :class="wali.siswas_count > 1 ? 'bg-indigo-50 text-indigo-700 border border-indigo-200/70' : 'bg-slate-100 text-slate-600'"
                                x-text="wali.siswas_count + ' anak'"
                            ></span>
                            <i
                                x-show="String(selectedId) === wali.id"
                                class="fa-solid fa-circle-check text-blue-600 text-sm"
                            ></i>
                        </div>
                    </button>
                </template>

                <!-- Empty Search State -->
                <div x-show="filteredWalis.length === 0" class="px-4 py-6 text-center">
                    <p class="text-sm font-semibold text-slate-700">Wali murid tidak ditemukan</p>
                    <p class="text-xs text-slate-500 mt-1">
                        Tidak ada hasil untuk "<span class="font-bold text-slate-700" x-text="search"></span>".
                    </p>
                    <button
                        type="button"
                        @click="selectNewWali(search)"
                        class="mt-3 inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold transition-colors"
                    >
                        <i class="fa-solid fa-plus"></i>
                        <span>Tambah Wali Murid Baru</span>
                    </button>
                </div>
            </div>

            <!-- Footer Info Count -->
            <div
                x-show="filteredWalis.length > 0"
                class="px-3.5 py-2 bg-slate-50 border-t border-slate-100 text-[11px] text-slate-500 flex items-center justify-between"
            >
                <span x-text="filteredWalis.length > 60 ? ('Menampilkan 60 dari ' + filteredWalis.length + ' wali — ketik untuk mempersempit') : ('Total ' + filteredWalis.length + ' wali murid tersedia')"></span>
            </div>
        </div>
    </div>

    <!-- Ringkasan Wali Terpilih (Muncul saat Wali Murid yang sudah ada dipilih) -->
    <div
        x-show="!isNewWali && selectedWali"
        x-cloak
        x-transition
        class="rounded-xl bg-emerald-50/80 border border-emerald-200 px-4 py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-3"
    >
        <div class="flex items-start gap-3">
            <div class="w-9 h-9 rounded-xl bg-emerald-600 text-white flex items-center justify-center shrink-0 mt-0.5">
                <i class="fa-solid fa-link text-sm"></i>
            </div>
            <div>
                <p class="text-xs font-extrabold uppercase tracking-wider text-emerald-800">Terhubung ke Wali Murid Terdaftar</p>
                <p class="text-sm font-bold text-slate-900 mt-0.5" x-text="selectedWali?.nama"></p>
                <p class="text-xs text-emerald-800/80 mt-0.5">
                    No. HP: <strong x-text="selectedWali?.nomor_hp || '-'"></strong>
                    &bull;
                    Saat ini terkait dengan <strong x-text="(selectedWali?.siswas_count ?? 0) + ' siswa'"></strong>.
                </p>
            </div>
        </div>
        <button
            type="button"
            @click="selectNewWali()"
            class="inline-flex items-center justify-center gap-1.5 px-3 py-1.5 rounded-lg bg-white hover:bg-emerald-100/70 text-emerald-800 border border-emerald-200 text-xs font-bold transition-colors shrink-0"
        >
            <i class="fa-solid fa-user-plus text-[11px]"></i>
            <span>Buat Wali Baru</span>
        </button>
    </div>

    <!-- Form Data Wali Murid Baru (Hanya tampil & WAJIB diisi saat opsi "Tambah Wali Murid Baru" dipilih) -->
    <div
        x-show="isNewWali"
        x-cloak
        x-transition
        class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-2 border-t border-slate-200/80"
    >
        <div>
            <label for="wali_baru_nama" class="block text-sm font-bold text-gray-700 mb-1">
                Nama Wali Murid Baru <span class="text-rose-500">*</span>
            </label>
            <input
                type="text"
                id="wali_baru_nama"
                name="wali_baru_nama"
                x-ref="waliBaruNama"
                maxlength="100"
                value="{{ old('wali_baru_nama') }}"
                :required="isNewWali"
                :disabled="!isNewWali"
                placeholder="Contoh: Hendra Kusuma"
                class="w-full px-4 py-2.5 rounded-xl border @error('wali_baru_nama') border-rose-400 bg-rose-50/30 @else border-gray-200 bg-white @enderror text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500"
            >
            <p class="text-xs text-gray-500 mt-1">Wajib diisi saat menambahkan wali murid baru.</p>
            @error('wali_baru_nama')
                <p class="text-xs text-rose-500 mt-1">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="wali_baru_nomor_hp" class="block text-sm font-bold text-gray-700 mb-1">
                Nomor HP / WhatsApp Wali Baru <span class="text-rose-500">*</span>
            </label>
            <input
                type="text"
                id="wali_baru_nomor_hp"
                name="wali_baru_nomor_hp"
                x-ref="waliBaruHp"
                inputmode="numeric"
                pattern="[0-9]{10,13}"
                minlength="10"
                maxlength="13"
                oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0, 13)"
                value="{{ old('wali_baru_nomor_hp') }}"
                :required="isNewWali"
                :disabled="!isNewWali"
                placeholder="Contoh: 081234567890"
                class="w-full px-4 py-2.5 rounded-xl border @error('wali_baru_nomor_hp') border-rose-400 bg-rose-50/30 @else border-gray-200 bg-white @enderror text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500"
            >
            <p class="text-xs text-gray-500 mt-1">Wajib 10–13 digit angka (hanya angka).</p>
            @error('wali_baru_nomor_hp')
                <p class="text-xs text-rose-500 mt-1">{{ $message }}</p>
            @enderror
        </div>
    </div>
</div>
