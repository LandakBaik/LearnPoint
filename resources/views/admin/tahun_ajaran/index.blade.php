@extends('layouts.app')

@section('title', 'Kelola Tahun Ajaran & Kenaikan Kelas')

@section('content')
@php
    $defaultMapping = [];
    foreach ($kelases as $k) {
        if ((int) $k->tingkatan >= 9) {
            $defaultMapping[$k->id] = 'lulus';
            continue;
        }
        $matchedId = '';
        foreach ($kelases as $targetK) {
            if (
                ((int) $targetK->tingkatan === (int) $k->tingkatan + 1)
                && (preg_replace('/^\d+/', '', $targetK->nama_kelas) === preg_replace('/^\d+/', '', $k->nama_kelas))
            ) {
                $matchedId = (string) $targetK->id;
                break;
            }
        }
        $defaultMapping[$k->id] = $matchedId;
    }

    $defaultPromoteTa = $suggestedNext['semester'] === 'ganjil'
        ? $suggestedNext['tahun_ajaran']
        : (explode('/', $activePeriod->tahun_ajaran)[1] ?? date('Y')) . '/' . (((int) (explode('/', $activePeriod->tahun_ajaran)[1] ?? date('Y'))) + 1);
@endphp

<div class="space-y-6 max-w-7xl mx-auto" x-data="academicPeriodManager()">

    <!-- Header & Action Button -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight">Tahun Ajaran &amp; Kenaikan Kelas</h1>
            <p class="text-sm text-slate-500 mt-1">Kelola periode akademik aktif, koreksi data periode, pergantian semester, dan kenaikan kelas siswa.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <button type="button"
                    @click="createModalOpen = true"
                    class="inline-flex items-center gap-2 px-5 py-2.5 bg-blue-600 hover:bg-blue-700 text-white text-xs sm:text-sm font-semibold rounded-xl shadow-md shadow-blue-500/20 hover:shadow-lg hover:shadow-blue-500/30 transition-all cursor-pointer">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                </svg>
                <span>Tambah Periode</span>
            </button>
        </div>
    </div>

    <!-- Banner Periode Aktif Terkunci -->
    @if($activePeriod->is_locked)
        <div class="p-4 rounded-2xl bg-amber-50 border border-amber-200 text-amber-900 text-xs sm:text-sm flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div class="flex items-start gap-2.5">
                <svg class="w-5 h-5 text-amber-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                <div>
                    <span class="font-bold">Mode Arsip Read-Only Aktif:</span>
                    Periode <strong>{{ $activePeriod->label }}</strong> saat ini sedang <strong>dikunci</strong>. Seluruh perubahan data akademik (materi, tugas, kuis, ujian, nilai, kelas, pengampu, dan jadwal) dinonaktifkan sampai kunci dibuka atau Anda beralih ke periode lain.
                </div>
            </div>
            <form method="POST" action="{{ route('admin.tahun-ajaran.toggle-lock', $activePeriod) }}" class="shrink-0">
                @csrf
                @method('PATCH')
                <button type="submit" class="px-3.5 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 text-white text-xs font-bold transition cursor-pointer">
                    Buka Kunci Periode
                </button>
            </form>
        </div>
    @endif

    <!-- Validation Error Banner -->
    @if($errors->any())
        <div class="p-4 rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 text-xs sm:text-sm space-y-1">
            <div class="font-bold flex items-center gap-2">
                <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <span>Terdapat kesalahan validasi:</span>
            </div>
            <ul class="list-disc list-inside space-y-0.5 text-xs">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <!-- 4 Highlight Stat Cards -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs hover:shadow-xs transition-all">
            <div class="flex items-center justify-between mb-3">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Periode Aktif</span>
                <div class="w-9 h-9 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                </div>
            </div>
            <div class="text-lg sm:text-xl font-black text-slate-900 tracking-tight">{{ $activePeriod->tahun_ajaran }}</div>
            <div class="text-[11px] font-semibold text-emerald-600 mt-1 capitalize">Semester {{ $activePeriod->semester }}</div>
        </div>

        <div class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs hover:shadow-xs transition-all">
            <div class="flex items-center justify-between mb-3">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Total Periode</span>
                <div class="w-9 h-9 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center shrink-0">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                </div>
            </div>
            <div class="text-2xl sm:text-3xl font-black text-slate-900 tracking-tight">{{ $totalPeriods }}</div>
            <div class="text-[11px] font-medium text-slate-500 mt-1">Tercatat di sistem</div>
        </div>

        <div class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs hover:shadow-xs transition-all">
            <div class="flex items-center justify-between mb-3">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Siswa Periode Ini</span>
                <div class="w-9 h-9 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center shrink-0">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
                </div>
            </div>
            <div class="text-2xl sm:text-3xl font-black text-slate-900 tracking-tight">{{ $activeStudentCount }}</div>
            <div class="text-[11px] font-medium text-slate-500 mt-1">Siswa aktif di rombel</div>
        </div>

        <div class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs hover:shadow-xs transition-all">
            <div class="flex items-center justify-between mb-3">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Pengampu Mapel</span>
                <div class="w-9 h-9 rounded-xl bg-purple-50 text-purple-600 flex items-center justify-center shrink-0">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/></svg>
                </div>
            </div>
            <div class="text-2xl sm:text-3xl font-black text-slate-900 tracking-tight">{{ $activePengampuCount }}</div>
            <div class="text-[11px] font-medium text-slate-500 mt-1">Alokasi kelas periode ini</div>
        </div>
    </div>

    <!-- Tabel Daftar Periode Akademik -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
            <div>
                <h2 class="text-base font-bold text-slate-900">Daftar Periode Akademik</h2>
                <p class="text-xs text-slate-500">Anda dapat mengedit nama/tanggal periode jika terjadi salah input, atau beralih ke periode lain.</p>
            </div>
            <span class="text-xs font-medium text-slate-500">Saran berikutnya: <strong class="text-blue-600">{{ $suggestedNext['label'] }}</strong></span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-slate-50/80 border-b border-slate-200/80 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                        <th class="py-3.5 px-5">Tahun Ajaran</th>
                        <th class="py-3.5 px-4">Semester</th>
                        <th class="py-3.5 px-4">Rentang Tanggal</th>
                        <th class="py-3.5 px-4">Data Terkait</th>
                        <th class="py-3.5 px-4">Status</th>
                        <th class="py-3.5 px-5 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-xs sm:text-sm">
                    @foreach($periods as $p)
                        @php
                            $isPast = !$p->is_active && ($p->sort_rank < $activePeriod->sort_rank);
                            $canDelete = !$p->is_active && !$p->is_locked && $p->anggota_kelases_count === 0 && $p->pengampu_kelases_count === 0 && $p->kelas_periods_count === 0;
                        @endphp
                        <tr class="transition-colors {{ $p->is_active ? 'bg-blue-50/30' : 'hover:bg-slate-50/60' }}">
                            <td class="py-3.5 px-5 font-bold text-slate-900">{{ $p->tahun_ajaran }}</td>
                            <td class="py-3.5 px-4 capitalize font-semibold text-slate-700">{{ $p->semester }}</td>
                            <td class="py-3.5 px-4 text-xs text-slate-500">
                                {{ $p->tanggal_mulai ? $p->tanggal_mulai->format('d M Y') : '-' }}
                                &ndash;
                                {{ $p->tanggal_selesai ? $p->tanggal_selesai->format('d M Y') : '-' }}
                            </td>
                            <td class="py-3.5 px-4 text-xs text-slate-600">
                                <span class="font-semibold">{{ $p->anggota_kelases_count }}</span> riwayat siswa &bull;
                                <span class="font-semibold">{{ $p->pengampu_kelases_count }}</span> pengampu &bull;
                                <span class="font-semibold">{{ $p->kelas_periods_count }}</span> wali/jadwal
                            </td>
                            <td class="py-3.5 px-4">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    @if($p->is_active)
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200/60">
                                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                            Aktif
                                        </span>
                                    @elseif($isPast)
                                        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-slate-100 text-slate-600">
                                            Arsip (Selesai)
                                        </span>
                                    @else
                                        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-blue-50 text-blue-700 border border-blue-100">
                                            Mendatang
                                        </span>
                                    @endif

                                    @if($p->is_locked)
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-bold bg-amber-100 text-amber-800 border border-amber-200" title="Periode dikunci (Read-Only)">
                                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                                            Terkunci
                                        </span>
                                    @endif
                                </div>
                            </td>
                            <td class="py-3.5 px-5 text-right">
                                <div class="inline-flex items-center justify-end gap-1.5">
                                    @if(!$p->is_locked)
                                        <button type="button"
                                                @click='openEditModal({
                                                    id: {{ $p->id }},
                                                    action: "{{ route("admin.tahun-ajaran.update", $p) }}",
                                                    tahun_ajaran: @json($p->tahun_ajaran),
                                                    semester: @json($p->semester),
                                                    tanggal_mulai: @json($p->tanggal_mulai?->format("Y-m-d")),
                                                    tanggal_selesai: @json($p->tanggal_selesai?->format("Y-m-d"))
                                                })'
                                                class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold transition cursor-pointer">
                                            Edit
                                        </button>
                                    @endif

                                    <form method="POST" action="{{ route('admin.tahun-ajaran.toggle-lock', $p) }}"
                                          onsubmit="return confirm('{{ $p->is_locked ? 'Buka kunci periode ' . $p->label . ' agar perubahan data diizinkan kembali?' : 'Kunci periode ' . $p->label . ' (Mode Arsip Read-Only)? Saat terkunci, data akademik periode ini tidak dapat diubah.' }}');"
                                          class="inline">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit"
                                                class="px-2.5 py-1.5 rounded-lg text-xs font-semibold transition cursor-pointer {{ $p->is_locked ? 'bg-amber-100 hover:bg-amber-200 text-amber-800 border border-amber-200' : 'bg-slate-100 hover:bg-slate-200 text-slate-600' }}">
                                            {{ $p->is_locked ? 'Buka Kunci' : 'Kunci' }}
                                        </button>
                                    </form>

                                    @if(!$p->is_active)
                                        <form method="POST" action="{{ route('admin.tahun-ajaran.activate', $p) }}"
                                              onsubmit="return confirm('{{ $isPast ? 'PERHATIAN: Periode ini adalah Arsip. Mengaktifkan kembali periode ini akan mengembalikan konteks kelas aktif ke periode ini (catatan: siswa yang sudah berstatus Lulus tidak otomatis kembali Aktif). Lanjutkan?' : 'Aktifkan periode ' . $p->label . ' sekarang?' }}');"
                                              class="inline">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit"
                                                    class="px-2.5 py-1.5 rounded-lg text-xs font-semibold transition cursor-pointer {{ $isPast ? 'bg-amber-50 hover:bg-amber-100 text-amber-700 border border-amber-200' : 'bg-blue-600 hover:bg-blue-700 text-white' }}">
                                                {{ $isPast ? 'Pulihkan' : 'Aktifkan' }}
                                            </button>
                                        </form>
                                    @endif

                                    @if($canDelete)
                                        <form method="POST" action="{{ route('admin.tahun-ajaran.destroy', $p) }}"
                                              onsubmit="return confirm('Hapus periode {{ $p->label }}?');"
                                              class="inline">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="px-2.5 py-1.5 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-600 text-xs font-semibold transition cursor-pointer">
                                                Hapus
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <!-- Transisi Akademik: Pergantian Semester vs Kenaikan Kelas -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5 sm:p-6 space-y-5">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 border-b border-slate-100 pb-4">
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" @click="tab = 'semester'"
                    :class="tab === 'semester' ? 'bg-blue-600 text-white shadow-xs' : 'bg-slate-100 text-slate-700 hover:bg-slate-200'"
                    class="px-4 py-2 rounded-xl text-xs font-bold transition cursor-pointer">
                    1. Pergantian Semester (Ganjil &rarr; Genap)
                </button>
                <button type="button" @click="tab = 'kenaikan'"
                    :class="tab === 'kenaikan' ? 'bg-emerald-600 text-white shadow-xs' : 'bg-slate-100 text-slate-700 hover:bg-slate-200'"
                    class="px-4 py-2 rounded-xl text-xs font-bold transition cursor-pointer">
                    2. Kenaikan Kelas &amp; Kelulusan (Tahun Ajaran Baru)
                </button>
            </div>
            <span class="text-[11px] font-medium text-slate-500">
                Periode tujuan harus lebih baru dari periode asal.
            </span>
        </div>

        <!-- Tab 1: Pergantian Semester -->
        <div x-show="tab === 'semester'" class="space-y-4">
            <div class="p-4 rounded-xl bg-blue-50/70 border border-blue-100 text-xs text-blue-900 leading-relaxed flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    Gunakan fitur ini saat berpindah dari semester <strong>Ganjil ke Genap</strong> di tahun ajaran yang sama. Seluruh siswa aktif pada kelas asal akan disalin ke periode semester baru tanpa menghapus histori semester sebelumnya.
                </div>
                <div class="shrink-0 inline-flex items-center gap-2 px-3 py-1.5 rounded-lg bg-white border border-blue-200/80 text-[11px] font-semibold text-blue-800">
                    <span>Sumber:</span>
                    <strong x-text="semesterSourceMeta.active_students + ' siswa aktif'"></strong>
                    <span>&bull;</span>
                    <strong x-text="semesterSourceMeta.pengampu_count + ' pengampu'"></strong>
                </div>
            </div>

            <form x-ref="semesterForm" method="POST" action="{{ route('admin.tahun-ajaran.copy-semester') }}" class="space-y-4">
                @csrf
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Dari Periode Asal</label>
                        <select name="source_period_id" x-model="semesterSourceId" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50/50 text-sm">
                            @foreach($periods as $p)
                                <option value="{{ $p->id }}">{{ $p->label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Tahun Ajaran Tujuan</label>
                        <input type="text" name="tahun_ajaran" x-model="semesterTargetTa" placeholder="2026/2027" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50/50 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Semester Tujuan</label>
                        <select name="semester" x-model="semesterTargetSem" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50/50 text-sm">
                            <option value="genap">Genap</option>
                            <option value="ganjil">Ganjil</option>
                        </select>
                    </div>
                </div>

                <!-- Opsi Semester -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3 pt-1">
                    <label class="flex items-start gap-2.5 p-3.5 rounded-xl border border-slate-200 bg-slate-50/40 hover:bg-slate-50 transition cursor-pointer">
                        <input type="checkbox" name="copy_pengampu" value="1" x-model="semesterCopyPengampu" class="mt-0.5 rounded border-slate-300 text-blue-600">
                        <span class="text-xs">
                            <span class="font-bold text-slate-800 block">Salin Penugasan Guru Pengampu Mapel</span>
                            <span class="text-slate-500">Pengampu kelas yang sudah terisi di periode tujuan akan dilewati secara otomatis tanpa bentrok.</span>
                        </span>
                    </label>

                    <label class="flex items-start gap-2.5 p-3.5 rounded-xl border border-amber-200/80 bg-amber-50/40 hover:bg-amber-50/70 transition cursor-pointer">
                        <input type="checkbox" name="reset_gamification" value="1" x-model="semesterResetGamification" class="mt-0.5 rounded border-amber-400 text-amber-600">
                        <span class="text-xs">
                            <span class="font-bold text-slate-800 block">Reset Gamifikasi Periode Baru (Opsional)</span>
                            <span class="text-slate-600">Reset Koin, Pity Gacha, dan stok Power siswa aktif ke stok awal. Koleksi Banner tetap tersimpan.</span>
                        </span>
                    </label>
                </div>

                <div class="flex justify-end pt-2">
                    <button type="button" @click="semesterConfirmOpen = true"
                        class="py-2.5 px-5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold shadow-sm transition cursor-pointer">
                        Tinjau &amp; Salin Semester
                    </button>
                </div>
            </form>
        </div>

        <!-- Tab 2: Kenaikan Kelas -->
        <div x-show="tab === 'kenaikan'" style="display: none;" class="space-y-5">
            <div class="p-4 rounded-xl bg-emerald-50/70 border border-emerald-100 text-xs text-emerald-900 leading-relaxed flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    Gunakan fitur ini saat pergantian <strong>Tahun Ajaran Baru</strong> (misal <code>2026/2027 Genap &rarr; 2027/2028 Ganjil</code>). Petakan setiap kelas ke tingkat berikutnya atau pilih <strong>Lulus / Alumni</strong> untuk kelas akhir. Siswa yang dicentang <em>Tinggal Kelas</em> akan tetap di kelas asalnya (termasuk siswa kelas 9 yang tidak lulus).
                </div>
                <div class="shrink-0 inline-flex items-center gap-2 px-3 py-1.5 rounded-lg bg-white border border-emerald-200/80 text-[11px] font-semibold text-emerald-800">
                    <span>Sumber:</span>
                    <strong x-text="promoteSourceMeta.active_students + ' siswa aktif'"></strong>
                </div>
            </div>

            <form x-ref="promoteForm" method="POST" action="{{ route('admin.tahun-ajaran.promote') }}" class="space-y-5">
                @csrf

                <!-- Hidden inputs agar seluruh siswa tinggal kelas yang dipilih tetap terkirim meski sedang difilter -->
                <template x-for="sid in stayStudentIds" :key="'stay-hidden-' + sid">
                    <input type="hidden" name="stay_student_ids[]" :value="sid">
                </template>

                <!-- Step 1: Periode Asal & Tujuan -->
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Dari Periode Asal</label>
                        <select name="source_period_id" x-model="promoteSourceId" @change="onPromoteSourceChange()" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50/50 text-sm">
                            @foreach($periods as $p)
                                <option value="{{ $p->id }}">{{ $p->label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Tahun Ajaran Tujuan</label>
                        <input type="text" name="tahun_ajaran" x-model="promoteTargetTa" placeholder="2027/2028" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50/50 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Semester Tujuan</label>
                        <select name="semester" x-model="promoteTargetSem" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50/50 text-sm">
                            <option value="ganjil">Ganjil</option>
                            <option value="genap">Genap</option>
                        </select>
                    </div>
                </div>

                <!-- Step 2: Pemetaan Kelas -->
                <div class="space-y-2">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500">Pemetaan Kenaikan Kelas</h3>
                        <template x-if="promoteSummary.skipped > 0">
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-amber-50 border border-amber-200 text-[11px] font-bold text-amber-800">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M5.07 19h13.86c1.54 0 2.5-1.67 1.73-3L13.73 4c-.77-1.33-2.69-1.33-3.46 0L3.34 16c-.77 1.33.19 3 1.73 3z"/></svg>
                                <span x-text="promoteSummary.skipped + ' siswa belum dipetakan (akan dilewati)'"></span>
                            </span>
                        </template>
                    </div>

                    <div class="overflow-x-auto rounded-xl border border-slate-200">
                        <table class="w-full text-left border-collapse text-xs">
                            <thead>
                                <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-bold uppercase text-slate-500">
                                    <th class="py-3 px-4">Kelas Asal</th>
                                    <th class="py-3 px-4">Siswa Aktif</th>
                                    <th class="py-3 px-4">Tujuan di Tahun Baru</th>
                                    <th class="py-3 px-4">Status Pemetaan</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach($kelases as $k)
                                    <tr :class="(getClassCount({{ $k->id }}) > 0 && !mapping[{{ $k->id }}]) ? 'bg-amber-50/40' : ''">
                                        <td class="py-3 px-4 font-bold text-slate-900">
                                            {{ $k->nama_kelas }}
                                            <span class="text-slate-400 font-normal">(Tingkat {{ $k->tingkatan }})</span>
                                        </td>
                                        <td class="py-3 px-4 font-semibold text-slate-700">
                                            <span x-text="getClassCount({{ $k->id }}) + ' siswa'"></span>
                                        </td>
                                        <td class="py-3 px-4">
                                            <select name="mapping[{{ $k->id }}]" x-model="mapping[{{ $k->id }}]" class="w-full max-w-xs px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs">
                                                <option value="">-- Lewati / Jangan Pindahkan --</option>
                                                <option value="lulus">Lulus / Alumni (Nonaktifkan dari Rombel Aktif)</option>
                                                @foreach($kelases as $targetK)
                                                    <option value="{{ $targetK->id }}">
                                                        {{ $targetK->nama_kelas }} (Tingkat {{ $targetK->tingkatan }})
                                                    </option>
                                                @endforeach
                                            </select>
                                        </td>
                                        <td class="py-3 px-4">
                                            <template x-if="mapping[{{ $k->id }}] === 'lulus'">
                                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold bg-indigo-50 text-indigo-700">Lulus / Alumni</span>
                                            </template>
                                            <template x-if="mapping[{{ $k->id }}] && mapping[{{ $k->id }}] !== 'lulus'">
                                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-50 text-emerald-700">Naik Kelas</span>
                                            </template>
                                            <template x-if="!mapping[{{ $k->id }}] && getClassCount({{ $k->id }}) > 0">
                                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold bg-amber-100 text-amber-800">Dilewati (Ada Siswa)</span>
                                            </template>
                                            <template x-if="!mapping[{{ $k->id }}] && getClassCount({{ $k->id }}) === 0">
                                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-medium bg-slate-100 text-slate-500">Kosong</span>
                                            </template>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Step 3: Pengecualian Siswa Tinggal Kelas (dengan Search & Filter Kelas) -->
                <div class="rounded-xl border border-slate-200 bg-slate-50/50 p-4 space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h3 class="text-xs font-bold text-slate-800">
                                Pengecualian Siswa Tinggal Kelas / Tidak Lulus (Opsional)
                            </h3>
                            <p class="text-[11px] text-slate-500">
                                Siswa yang dicentang akan tetap di kelas asalnya pada tahun ajaran baru, termasuk jika kelasnya dipetakan ke <em>Lulus</em>.
                            </p>
                        </div>
                        <div class="flex items-center gap-2">
                            <span class="px-2.5 py-1 rounded-full text-[11px] font-bold"
                                  :class="stayStudentIds.length > 0 ? 'bg-amber-100 text-amber-800' : 'bg-slate-200/70 text-slate-600'"
                                  x-text="stayStudentIds.length + ' dipilih'"></span>
                            <button type="button" x-show="stayStudentIds.length > 0" @click="stayStudentIds = []"
                                    class="text-[11px] font-semibold text-rose-600 hover:underline cursor-pointer">
                                Bersihkan
                            </button>
                        </div>
                    </div>

                    <template x-if="currentPromoteStudents.length === 0">
                        <div class="text-xs text-slate-500 italic py-2">
                            Tidak ada siswa aktif pada periode asal yang dipilih.
                        </div>
                    </template>

                    <template x-if="currentPromoteStudents.length > 0">
                        <div class="space-y-3">
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                                <div class="sm:col-span-2">
                                    <input type="text" x-model="staySearch" placeholder="Cari nama siswa atau NIS..."
                                           class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs focus:outline-none focus:ring-2 focus:ring-emerald-500">
                                </div>
                                <div>
                                    <select x-model="stayKelasFilter" class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs focus:outline-none focus:ring-2 focus:ring-emerald-500">
                                        <option value="">Semua Kelas</option>
                                        @foreach($kelases as $k)
                                            <option value="{{ $k->id }}">{{ $k->nama_kelas }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2 max-h-64 overflow-y-auto pr-1">
                                <template x-for="st in filteredPromoteStudents" :key="'st-' + st.siswa_id">
                                    <label class="flex items-center gap-2 p-2.5 rounded-lg border text-xs transition cursor-pointer"
                                           :class="isStaySelected(st.siswa_id) ? 'bg-amber-50 border-amber-300 text-amber-900' : 'bg-white border-slate-200 hover:border-slate-300'">
                                        <input type="checkbox"
                                               :checked="isStaySelected(st.siswa_id)"
                                               @change="toggleStayStudent(st.siswa_id)"
                                               class="rounded border-slate-300 text-amber-600">
                                        <span class="truncate">
                                            <strong x-text="st.nama_siswa"></strong>
                                            <span class="text-slate-400" x-text="'(' + st.nama_kelas + ')'"></span>
                                            <span class="block text-[10px] text-slate-400" x-text="'NIS: ' + st.nis"></span>
                                        </span>
                                    </label>
                                </template>
                            </div>
                            <div x-show="filteredPromoteStudents.length === 0" class="text-xs text-slate-500 italic py-2">
                                Tidak ditemukan siswa yang cocok dengan pencarian/filter.
                            </div>
                        </div>
                    </template>
                </div>

                <!-- Step 4: Opsi Tambahan Tahun Ajaran Baru -->
                <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                    <label class="flex items-start gap-2.5 p-3.5 rounded-xl border border-slate-200 bg-slate-50/40 hover:bg-slate-50 transition cursor-pointer">
                        <input type="checkbox" name="copy_pengampu" value="1" x-model="promoteCopyPengampu" class="mt-0.5 rounded border-slate-300 text-emerald-600">
                        <span class="text-xs">
                            <span class="font-bold text-slate-800 block">Salin Template Pengampu Mapel</span>
                            <span class="text-slate-500">Menyalin penugasan guru &amp; mapel per kelas ke tahun ajaran baru.</span>
                        </span>
                    </label>

                    <label class="flex items-start gap-2.5 p-3.5 rounded-xl border border-slate-200 bg-slate-50/40 hover:bg-slate-50 transition cursor-pointer">
                        <input type="checkbox" name="copy_wali_kelas" value="1" x-model="promoteCopyWaliKelas" class="mt-0.5 rounded border-slate-300 text-emerald-600">
                        <span class="text-xs">
                            <span class="font-bold text-slate-800 block">Salin Penugasan Wali Kelas</span>
                            <span class="text-slate-500">Menyalin wali kelas ke tahun baru tanpa menimpa histori periode lama (jadwal tetap baru).</span>
                        </span>
                    </label>

                    <label class="flex items-start gap-2.5 p-3.5 rounded-xl border border-amber-200/80 bg-amber-50/40 hover:bg-amber-50/70 transition cursor-pointer">
                        <input type="checkbox" name="reset_gamification" value="1" x-model="promoteResetGamification" class="mt-0.5 rounded border-amber-400 text-amber-600">
                        <span class="text-xs">
                            <span class="font-bold text-slate-800 block">Reset Gamifikasi Periode Baru</span>
                            <span class="text-slate-600">Reset Koin, Pity Gacha &amp; stok Power siswa aktif ke default (Banner tetap aman).</span>
                        </span>
                    </label>
                </div>

                <!-- Live Summary Bar & CTA -->
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 p-4 rounded-xl bg-slate-50 border border-slate-200/80">
                    <div class="flex flex-wrap items-center gap-3 text-xs">
                        <span class="font-semibold text-emerald-700"><strong x-text="promoteSummary.promoted"></strong> naik kelas</span>
                        <span class="text-slate-300">&bull;</span>
                        <span class="font-semibold text-amber-700"><strong x-text="promoteSummary.stayed"></strong> tinggal kelas</span>
                        <span class="text-slate-300">&bull;</span>
                        <span class="font-semibold text-indigo-700"><strong x-text="promoteSummary.graduated"></strong> lulus/alumni</span>
                        <template x-if="promoteSummary.skipped > 0">
                            <span class="inline-flex items-center gap-1 font-bold text-rose-600">
                                <span class="text-slate-300">&bull;</span>
                                <span x-text="promoteSummary.skipped + ' dilewati'"></span>
                            </span>
                        </template>
                    </div>
                    <button type="button" @click="promoteConfirmOpen = true"
                        class="px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-sm transition cursor-pointer shrink-0">
                        Tinjau &amp; Proses Kenaikan Kelas
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Konfirmasi Pergantian Semester -->
    <div x-show="semesterConfirmOpen" style="display: none;" class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4" @click.self="semesterConfirmOpen = false">
        <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-md p-6 space-y-4">
            <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                <h3 class="text-base font-bold text-slate-900">Konfirmasi Pergantian Semester</h3>
                <button type="button" @click="semesterConfirmOpen = false" class="text-slate-400 hover:text-slate-700">&times;</button>
            </div>
            <div class="space-y-3 text-xs text-slate-600">
                <div class="p-3.5 rounded-xl bg-blue-50/70 border border-blue-100 space-y-1">
                    <div class="flex justify-between"><span>Periode Asal:</span><strong class="text-slate-900" x-text="semesterSourceMeta.label"></strong></div>
                    <div class="flex justify-between"><span>Periode Tujuan:</span><strong class="text-blue-700 capitalize" x-text="semesterTargetTa + ' • ' + semesterTargetSem"></strong></div>
                </div>
                <ul class="space-y-1.5 list-disc list-inside">
                    <li><strong class="text-slate-800" x-text="semesterSourceMeta.active_students"></strong> siswa aktif akan disalin ke semester tujuan.</li>
                    <li>Salin Guru Pengampu: <strong x-text="semesterCopyPengampu ? 'Ya (' + semesterSourceMeta.pengampu_count + ' data)' : 'Tidak'"></strong>.</li>
                    <li>Reset Gamifikasi: <strong :class="semesterResetGamification ? 'text-amber-700' : 'text-slate-800'" x-text="semesterResetGamification ? 'Ya (Koin, Pity & Power ke default)' : 'Tidak (lanjut)'"></strong>.</li>
                </ul>
                <p class="text-[11px] text-slate-500">Histori nilai, tugas, ujian, dan anggota kelas pada periode sebelumnya tetap tersimpan aman.</p>
            </div>
            <div class="flex justify-end gap-2 pt-3 border-t border-slate-100">
                <button type="button" @click="semesterConfirmOpen = false" class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold cursor-pointer">Batal</button>
                <button type="button" @click="$refs.semesterForm.submit()" class="px-5 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold cursor-pointer">Ya, Salin &amp; Aktifkan</button>
            </div>
        </div>
    </div>

    <!-- Modal Preview & Konfirmasi Kenaikan Kelas -->
    <div x-show="promoteConfirmOpen" style="display: none;" class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4" @click.self="promoteConfirmOpen = false">
        <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-lg p-6 space-y-4">
            <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                <h3 class="text-base font-bold text-slate-900">Ringkasan Kenaikan Kelas &amp; Kelulusan</h3>
                <button type="button" @click="promoteConfirmOpen = false" class="text-slate-400 hover:text-slate-700">&times;</button>
            </div>
            <div class="space-y-3.5 text-xs text-slate-600">
                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 space-y-1">
                    <div class="flex justify-between"><span>Periode Asal:</span><strong class="text-slate-900" x-text="promoteSourceMeta.label"></strong></div>
                    <div class="flex justify-between"><span>Periode Tujuan:</span><strong class="text-emerald-700 capitalize" x-text="promoteTargetTa + ' • ' + promoteTargetSem"></strong></div>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5 text-center">
                    <div class="p-3 rounded-xl bg-emerald-50 border border-emerald-100">
                        <div class="text-lg font-black text-emerald-700" x-text="promoteSummary.promoted"></div>
                        <div class="text-[11px] font-semibold text-emerald-800">Naik Kelas</div>
                    </div>
                    <div class="p-3 rounded-xl bg-amber-50 border border-amber-100">
                        <div class="text-lg font-black text-amber-700" x-text="promoteSummary.stayed"></div>
                        <div class="text-[11px] font-semibold text-amber-800">Tinggal Kelas</div>
                    </div>
                    <div class="p-3 rounded-xl bg-indigo-50 border border-indigo-100">
                        <div class="text-lg font-black text-indigo-700" x-text="promoteSummary.graduated"></div>
                        <div class="text-[11px] font-semibold text-indigo-800">Lulus / Alumni</div>
                    </div>
                    <div class="p-3 rounded-xl" :class="promoteSummary.skipped > 0 ? 'bg-rose-50 border border-rose-200' : 'bg-slate-50 border border-slate-200'">
                        <div class="text-lg font-black" :class="promoteSummary.skipped > 0 ? 'text-rose-700' : 'text-slate-500'" x-text="promoteSummary.skipped"></div>
                        <div class="text-[11px] font-semibold" :class="promoteSummary.skipped > 0 ? 'text-rose-800' : 'text-slate-500'">Dilewati</div>
                    </div>
                </div>

                <template x-if="promoteSummary.skipped > 0">
                    <div class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-[11px] leading-relaxed">
                        <strong>Peringatan:</strong> Ada <strong x-text="promoteSummary.skipped"></strong> siswa aktif di kelas yang belum dipetakan. Mereka tidak akan memiliki kelas di periode baru sampai ditempatkan manual.
                    </div>
                </template>

                <template x-if="promoteSummary.graduated > 0">
                    <div class="p-3 rounded-xl bg-indigo-50/70 border border-indigo-100 text-indigo-900 text-[11px] leading-relaxed">
                        Siswa yang berstatus <strong>Lulus / Alumni</strong> akan otomatis dinonaktifkan dari akses login pembelajaran aktif, namun histori nilainya tetap tersimpan di arsip.
                    </div>
                </template>

                <ul class="space-y-1 list-disc list-inside text-[11px]">
                    <li>Salin Template Pengampu Mapel: <strong x-text="promoteCopyPengampu ? 'Ya' : 'Tidak'"></strong></li>
                    <li>Salin Penugasan Wali Kelas: <strong x-text="promoteCopyWaliKelas ? 'Ya' : 'Tidak'"></strong></li>
                    <li>Reset Gamifikasi Periode Baru: <strong :class="promoteResetGamification ? 'text-amber-700' : 'text-slate-800'" x-text="promoteResetGamification ? 'Ya (Koin, Pity & Power ke default)' : 'Tidak (lanjut)'"></strong></li>
                </ul>
            </div>
            <div class="flex justify-end gap-2 pt-3 border-t border-slate-100">
                <button type="button" @click="promoteConfirmOpen = false" class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold cursor-pointer">Periksa Kembali</button>
                <button type="button" @click="$refs.promoteForm.submit()" class="px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold cursor-pointer">Ya, Proses Kenaikan Kelas</button>
            </div>
        </div>
    </div>

    <!-- Modal Tambah Periode -->
    <div x-show="createModalOpen" style="display: none;" class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4" @click.self="createModalOpen = false">
        <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-md p-6 space-y-4">
            <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                <h3 class="text-base font-bold text-slate-900">Tambah Periode Akademik</h3>
                <button type="button" @click="createModalOpen = false" class="text-slate-400 hover:text-slate-700">&times;</button>
            </div>
            <form method="POST" action="{{ route('admin.tahun-ajaran.store') }}" class="space-y-3.5">
                @csrf
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Tahun Ajaran</label>
                    <input type="text" name="tahun_ajaran" value="{{ old('tahun_ajaran', $suggestedNext['tahun_ajaran']) }}" placeholder="2026/2027" required
                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50/50 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <p class="text-[11px] text-slate-400 mt-1">Format YYYY/YYYY berurutan (contoh: 2026/2027).</p>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Semester</label>
                    <select name="semester" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50/50 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                        <option value="ganjil" {{ old('semester', $suggestedNext['semester']) === 'ganjil' ? 'selected' : '' }}>Ganjil</option>
                        <option value="genap" {{ old('semester', $suggestedNext['semester']) === 'genap' ? 'selected' : '' }}>Genap</option>
                    </select>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Tanggal Mulai</label>
                        <input type="date" name="tanggal_mulai" value="{{ old('tanggal_mulai') }}" class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50/50 text-xs">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Tanggal Selesai</label>
                        <input type="date" name="tanggal_selesai" value="{{ old('tanggal_selesai') }}" class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50/50 text-xs">
                    </div>
                </div>
                <label class="flex items-center gap-2 text-xs text-slate-600 pt-1 cursor-pointer">
                    <input type="checkbox" name="activate" value="1" class="rounded border-slate-300 text-blue-600">
                    <span>Langsung aktifkan setelah dibuat</span>
                </label>
                <div class="flex justify-end gap-2 pt-3 border-t border-slate-100">
                    <button type="button" @click="createModalOpen = false" class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold cursor-pointer">Batal</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold cursor-pointer">Simpan</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Edit Periode -->
    <div x-show="editModalOpen" style="display: none;" class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4" @click.self="editModalOpen = false">
        <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-md p-6 space-y-4">
            <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                <h3 class="text-base font-bold text-slate-900">Edit Periode Akademik</h3>
                <button type="button" @click="editModalOpen = false" class="text-slate-400 hover:text-slate-700">&times;</button>
            </div>
            <form method="POST" :action="editForm.action" class="space-y-3.5">
                @csrf
                @method('PUT')
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Tahun Ajaran</label>
                    <input type="text" name="tahun_ajaran" x-model="editForm.tahun_ajaran" required
                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50/50 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <p class="text-[11px] text-slate-400 mt-1">Format YYYY/YYYY berurutan (contoh: 2026/2027).</p>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Semester</label>
                    <select name="semester" x-model="editForm.semester" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50/50 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                        <option value="ganjil">Ganjil</option>
                        <option value="genap">Genap</option>
                    </select>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Tanggal Mulai</label>
                        <input type="date" name="tanggal_mulai" x-model="editForm.tanggal_mulai" class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50/50 text-xs">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Tanggal Selesai</label>
                        <input type="date" name="tanggal_selesai" x-model="editForm.tanggal_selesai" class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50/50 text-xs">
                    </div>
                </div>
                <div class="flex justify-end gap-2 pt-3 border-t border-slate-100">
                    <button type="button" @click="editModalOpen = false" class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold cursor-pointer">Batal</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold cursor-pointer">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>

</div>

<script>
    function academicPeriodManager() {
        const periodsMeta = @json($periodsMeta);
        const periodClassCounts = @json($periodClassCounts);
        const periodStudentsMap = @json($periodStudentsMap);
        const defaultMapping = @json($defaultMapping);

        return {
            tab: '{{ $activePeriod->semester === 'ganjil' ? 'semester' : 'kenaikan' }}',
            createModalOpen: false,
            editModalOpen: false,
            semesterConfirmOpen: false,
            promoteConfirmOpen: false,

            // Tab 1: Pergantian Semester
            semesterSourceId: '{{ $activePeriod->id }}',
            semesterTargetTa: @json($activePeriod->tahun_ajaran),
            semesterTargetSem: '{{ $activePeriod->semester === 'ganjil' ? 'genap' : 'ganjil' }}',
            semesterCopyPengampu: true,
            semesterResetGamification: false,

            // Tab 2: Kenaikan Kelas
            promoteSourceId: '{{ $activePeriod->id }}',
            promoteTargetTa: @json($defaultPromoteTa),
            promoteTargetSem: 'ganjil',
            promoteCopyPengampu: false,
            promoteCopyWaliKelas: false,
            promoteResetGamification: false,
            mapping: { ...defaultMapping },
            stayStudentIds: [],
            staySearch: '',
            stayKelasFilter: '',

            editForm: {
                id: '',
                action: '',
                tahun_ajaran: '',
                semester: 'ganjil',
                tanggal_mulai: '',
                tanggal_selesai: ''
            },

            get semesterSourceMeta() {
                return periodsMeta[this.semesterSourceId] || { label: '-', active_students: 0, pengampu_count: 0 };
            },

            get promoteSourceMeta() {
                return periodsMeta[this.promoteSourceId] || { label: '-', active_students: 0, pengampu_count: 0 };
            },

            get currentPromoteStudents() {
                return periodStudentsMap[this.promoteSourceId] || [];
            },

            get filteredPromoteStudents() {
                const q = this.staySearch.trim().toLowerCase();
                const kelasFilter = this.stayKelasFilter ? String(this.stayKelasFilter) : '';
                return this.currentPromoteStudents.filter(st => {
                    if (kelasFilter && String(st.kelas_id) !== kelasFilter) {
                        return false;
                    }
                    if (!q) {
                        return true;
                    }
                    return (st.nama_siswa || '').toLowerCase().includes(q)
                        || (st.nis || '').toLowerCase().includes(q)
                        || (st.nama_kelas || '').toLowerCase().includes(q);
                });
            },

            get promoteSummary() {
                const students = this.currentPromoteStudents;
                const staySet = new Set(this.stayStudentIds.map(id => Number(id)));
                let promoted = 0;
                let stayed = 0;
                let graduated = 0;
                let skipped = 0;

                for (const st of students) {
                    if (staySet.has(Number(st.siswa_id))) {
                        stayed++;
                        continue;
                    }
                    const target = this.mapping[st.kelas_id] || '';
                    if (target === 'lulus') {
                        graduated++;
                    } else if (target !== '') {
                        promoted++;
                    } else {
                        skipped++;
                    }
                }

                return { promoted, stayed, graduated, skipped };
            },

            getClassCount(kelasId) {
                const counts = periodClassCounts[this.promoteSourceId] || {};
                return counts[kelasId] || 0;
            },

            isStaySelected(siswaId) {
                return this.stayStudentIds.includes(Number(siswaId));
            },

            toggleStayStudent(siswaId) {
                const id = Number(siswaId);
                if (this.stayStudentIds.includes(id)) {
                    this.stayStudentIds = this.stayStudentIds.filter(item => item !== id);
                } else {
                    this.stayStudentIds = [...this.stayStudentIds, id];
                }
            },

            onPromoteSourceChange() {
                this.stayStudentIds = [];
                this.staySearch = '';
                this.stayKelasFilter = '';
            },

            openEditModal(item) {
                this.editForm = {
                    id: item.id,
                    action: item.action,
                    tahun_ajaran: item.tahun_ajaran,
                    semester: item.semester,
                    tanggal_mulai: item.tanggal_mulai || '',
                    tanggal_selesai: item.tanggal_selesai || ''
                };
                this.editModalOpen = true;
            }
        };
    }
</script>
@endsection
