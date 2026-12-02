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

    $activeMeta = $periodsMeta[$activePeriod->id] ?? [];
    $initialGenapTarget = $activeMeta['genap_target'] ?? [
        'tanggal_mulai' => '',
        'tanggal_selesai' => '',
        'existing_count' => 0,
    ];
    $initialPromoteTarget = $activeMeta['promote_target'] ?? [
        'tahun_ajaran' => '',
        'tanggal_mulai_ganjil' => '',
        'tanggal_selesai_ganjil' => '',
        'tanggal_mulai_genap' => '',
        'tanggal_selesai_genap' => '',
        'existing_count' => 0,
    ];
@endphp

<div class="space-y-6 max-w-7xl mx-auto" x-data="academicPeriodManager()">

    <!-- Header & Quick Navigation -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight">Tahun Ajaran &amp; Kenaikan Kelas</h1>
            <p class="text-sm text-slate-500 mt-1">
                Kelola siklus periode akademik terpadu: pergantian semester (Ganjil &rarr; Genap) serta pembuatan paket Tahun Ajaran baru &amp; kenaikan kelas.
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="#panel-transisi"
               @click="tab = '{{ $activePeriod->semester === 'ganjil' ? 'semester' : 'kenaikan' }}'"
               class="inline-flex items-center gap-2 px-5 py-2.5 bg-blue-600 hover:bg-blue-700 text-white text-xs sm:text-sm font-semibold rounded-xl shadow-md shadow-blue-500/20 hover:shadow-lg hover:shadow-blue-500/30 transition-all cursor-pointer">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6"/>
                </svg>
                <span>{{ $activePeriod->semester === 'ganjil' ? 'Pindah ke Semester Genap' : 'Buat Tahun Ajaran Baru & Kenaikan Kelas' }}</span>
            </a>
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

    <!-- Client Validation Notice -->
    <div x-show="clientError" style="display: none;" class="p-4 rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 text-xs sm:text-sm flex items-start justify-between gap-3">
        <div class="flex items-center gap-2 font-semibold">
            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            <span x-text="clientError"></span>
        </div>
        <button type="button" @click="clientError = ''" class="text-rose-500 hover:text-rose-700 font-bold">&times;</button>
    </div>

    <!-- Server Validation Error Banner -->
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
                <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Tahun Ajaran</span>
                <div class="w-9 h-9 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center shrink-0">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                </div>
            </div>
            <div class="text-2xl sm:text-3xl font-black text-slate-900 tracking-tight">{{ $totalAcademicYears ?? 1 }}</div>
            <div class="text-[11px] font-medium text-slate-500 mt-1">{{ $totalPeriods }} semester tercatat</div>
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
                <h2 class="text-base font-bold text-slate-900">Daftar Paket Tahun Ajaran &amp; Semester</h2>
                <p class="text-xs text-slate-500">Setiap Tahun Ajaran terdiri dari paket Semester Ganjil dan Genap. Anda dapat menyesuaikan rentang tanggal atau mengunci arsip.</p>
            </div>
            <span class="text-xs font-medium text-slate-500">Tahap berikutnya: <strong class="text-blue-600">{{ $suggestedNext['label'] }}</strong></span>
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
                            $guruJadwalCount = (int) ($p->guru_mapel_periods_count ?? 0);
                            $waliJadwalTotal = (int) $p->kelas_periods_count + $guruJadwalCount;
                            $canDelete = !$p->is_active && !$p->is_locked && $p->anggota_kelases_count === 0 && $p->pengampu_kelases_count === 0 && $waliJadwalTotal === 0;
                            $pMeta = $periodsMeta[$p->id] ?? [];
                            $restorableCount = (int) ($pMeta['restorable_alumni_count'] ?? 0);
                        @endphp
                        <tr class="transition-colors {{ $p->is_active ? 'bg-blue-50/30' : 'hover:bg-slate-50/60' }}">
                            <td class="py-3.5 px-5 font-bold text-slate-900">{{ $p->tahun_ajaran }}</td>
                            <td class="py-3.5 px-4">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-lg text-xs font-bold capitalize {{ $p->semester === 'ganjil' ? 'bg-indigo-50 text-indigo-700' : 'bg-sky-50 text-sky-700' }}">
                                    {{ $p->semester }}
                                </span>
                            </td>
                            <td class="py-3.5 px-4 text-xs text-slate-600 font-medium">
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
                                                    label: @json($p->label),
                                                    tahun_ajaran: @json($p->tahun_ajaran),
                                                    semester: @json($p->semester),
                                                    tanggal_mulai: @json($p->tanggal_mulai?->format("Y-m-d")),
                                                    tanggal_selesai: @json($p->tanggal_selesai?->format("Y-m-d"))
                                                })'
                                                class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold transition cursor-pointer">
                                            Edit Tanggal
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
                                        @if($isPast)
                                            <button type="button"
                                                    @click='openRestoreModal({
                                                        action: "{{ route("admin.tahun-ajaran.activate", $p) }}",
                                                        label: @json($p->label),
                                                        is_locked: {{ $p->is_locked ? 'true' : 'false' }},
                                                        restorable_count: {{ $restorableCount }}
                                                    })'
                                                    class="px-2.5 py-1.5 rounded-lg text-xs font-semibold transition cursor-pointer bg-amber-50 hover:bg-amber-100 text-amber-700 border border-amber-200">
                                                Pulihkan
                                            </button>
                                        @else
                                            <form method="POST" action="{{ route('admin.tahun-ajaran.activate', $p) }}"
                                                  onsubmit="return confirm('Aktifkan periode {{ $p->label }} sekarang?');"
                                                  class="inline">
                                                @csrf
                                                @method('PATCH')
                                                <button type="submit"
                                                        class="px-2.5 py-1.5 rounded-lg text-xs font-semibold transition cursor-pointer bg-blue-600 hover:bg-blue-700 text-white">
                                                    Aktifkan
                                                </button>
                                            </form>
                                        @endif
                                    @endif

                                    @if($canDelete)
                                        <form method="POST" action="{{ route('admin.tahun-ajaran.destroy', $p) }}"
                                              onsubmit="return confirm('Hapus periode kosong {{ $p->label }}?');"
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

    <!-- Panel Utama Transisi Akademik: Pergantian Semester vs Tahun Ajaran Baru & Kenaikan Kelas -->
    <div id="panel-transisi" class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5 sm:p-6 space-y-5 scroll-mt-6">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 border-b border-slate-100 pb-4">
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" @click="tab = 'semester'; clientError = ''"
                    :class="tab === 'semester' ? 'bg-blue-600 text-white shadow-xs' : 'bg-slate-100 text-slate-700 hover:bg-slate-200'"
                    class="px-4 py-2 rounded-xl text-xs font-bold transition cursor-pointer">
                    1. Pergantian Semester (Ganjil &rarr; Genap)
                </button>
                <button type="button" @click="tab = 'kenaikan'; clientError = ''"
                    :class="tab === 'kenaikan' ? 'bg-emerald-600 text-white shadow-xs' : 'bg-slate-100 text-slate-700 hover:bg-slate-200'"
                    class="px-4 py-2 rounded-xl text-xs font-bold transition cursor-pointer">
                    2. Tahun Ajaran Baru &amp; Kenaikan Kelas (Genap &rarr; TA Baru)
                </button>
            </div>
            <span class="text-[11px] font-medium text-slate-500">
                Alur terpadu pembuatan Tahun Ajaran sepaket &amp; penempatan rombel siswa.
            </span>
        </div>

        <!-- ======================================================= -->
        <!-- TAB 1: PERGANTIAN SEMESTER (WAJIB GANJIL -> GENAP)      -->
        <!-- ======================================================= -->
        <div x-show="tab === 'semester'" class="space-y-4">
            <div class="p-4 rounded-xl bg-blue-50/70 border border-blue-100 text-xs text-blue-900 leading-relaxed flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    Gunakan alur ini di pertengahan tahun saat berpindah dari <strong>Semester Ganjil ke Semester Genap</strong> pada Tahun Ajaran yang sama. Siswa aktif tetap berada di kelasnya masing-masing tanpa menghapus histori semester Ganjil.
                </div>
                <div class="shrink-0 inline-flex items-center gap-2 px-3 py-1.5 rounded-lg bg-white border border-blue-200/80 text-[11px] font-semibold text-blue-800">
                    <span>Sumber:</span>
                    <strong x-text="semesterSourceMeta.active_students + ' siswa aktif'"></strong>
                    <span>&bull;</span>
                    <strong x-text="semesterSourceMeta.pengampu_count + ' pengampu'"></strong>
                </div>
            </div>

            <!-- Proteksi jika periode asal yang dipilih ternyata sudah Semester Genap -->
            <template x-if="semesterSourceMeta.semester !== 'ganjil'">
                <div class="p-4 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-900 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div>
                        <strong class="block font-bold mb-0.5">Periode asal yang dipilih sudah berada di Semester Genap (<span x-text="semesterSourceMeta.label"></span>).</strong>
                        Setelah Semester Genap berakhir, perpindahan berikutnya adalah membuat <strong>Paket Tahun Ajaran Baru &amp; Kenaikan Kelas</strong>.
                    </div>
                    <button type="button"
                            @click="promoteSourceId = semesterSourceId; onPromoteSourceChange(); tab = 'kenaikan'"
                            class="shrink-0 px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold transition cursor-pointer">
                        Buka Tab Kenaikan Kelas &rarr;
                    </button>
                </div>
            </template>

            <form x-ref="semesterForm" method="POST" action="{{ route('admin.tahun-ajaran.copy-semester') }}" class="space-y-4">
                @csrf
                <input type="hidden" name="tahun_ajaran" :value="semesterSourceMeta.tahun_ajaran">
                <input type="hidden" name="semester" value="genap">
                <input type="hidden" name="copy_wali_kelas" :value="semesterCopyWaliKelas ? '1' : '0'">
                <input type="hidden" name="copy_jadwal" :value="semesterCopyJadwal ? '1' : '0'">
                <input type="hidden" name="activate_target" :value="semesterActivateTarget ? '1' : '0'">

                <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Dari Periode Asal (Ganjil)</label>
                        <select name="source_period_id" x-model="semesterSourceId" @change="onSemesterSourceChange()" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50/50 text-sm">
                            @foreach($periods as $p)
                                <option value="{{ $p->id }}">{{ $p->label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Periode Tujuan (Otomatis)</label>
                        <div class="w-full px-3.5 py-2.5 rounded-xl border border-blue-200 bg-blue-50/50 text-sm font-bold text-blue-900 flex items-center justify-between">
                            <span x-text="semesterSourceMeta.tahun_ajaran + ' • Genap'"></span>
                            <span x-show="semesterSourceMeta.genap_target?.exists" class="text-[10px] px-2 py-0.5 rounded-full bg-blue-100 text-blue-700 font-bold">Terdaftar</span>
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Tanggal Mulai Genap <span class="text-rose-500">*</span></label>
                        <input type="date" name="tanggal_mulai" x-model="semesterMulai" required class="w-full px-3 py-2.5 rounded-xl border border-slate-200 bg-white text-xs sm:text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Tanggal Selesai Genap <span class="text-rose-500">*</span></label>
                        <input type="date" name="tanggal_selesai" x-model="semesterSelesai" required class="w-full px-3 py-2.5 rounded-xl border border-slate-200 bg-white text-xs sm:text-sm">
                    </div>
                </div>

                <!-- Notice jika Semester Genap tujuan sudah memiliki data siswa -->
                <template x-if="(semesterSourceMeta.genap_target?.existing_count || 0) > 0">
                    <div class="p-3.5 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-900 space-y-2">
                        <div>
                            <strong>Perhatian:</strong> Periode <strong x-text="semesterSourceMeta.tahun_ajaran + ' • Genap'"></strong> sudah memiliki <strong x-text="semesterSourceMeta.genap_target.existing_count"></strong> data siswa. Secara bawaan hanya siswa yang belum tercatat yang akan ditambahkan.
                        </div>
                        <label class="inline-flex items-center gap-2 font-semibold cursor-pointer">
                            <input type="checkbox" name="overwrite_memberships" value="1" x-model="semesterOverwrite" class="rounded border-amber-400 text-amber-600">
                            <span>Perbarui / sinkronkan ulang kelas siswa yang sudah ada mengikuti Semester Ganjil asal</span>
                        </label>
                    </div>
                </template>

                <!-- Opsi Penyalinan & Eksekusi (Default Dicentang) -->
                <div class="grid grid-cols-1 md:grid-cols-3 gap-3 pt-1">
                    <label class="flex items-start gap-2.5 p-3.5 rounded-xl border border-slate-200 bg-slate-50/40 hover:bg-slate-50 transition cursor-pointer">
                        <input type="checkbox" name="copy_pengampu" value="1" x-model="semesterCopyPengampu" class="mt-0.5 rounded border-slate-300 text-blue-600">
                        <span class="text-xs">
                            <span class="font-bold text-slate-800 block">Salin Guru Pengampu Mapel</span>
                            <span class="text-slate-500">Menyalin penugasan guru mata pelajaran per kelas ke semester Genap.</span>
                        </span>
                    </label>

                    <label class="flex items-start gap-2.5 p-3.5 rounded-xl border border-slate-200 bg-slate-50/40 hover:bg-slate-50 transition cursor-pointer">
                        <input type="checkbox" x-model="semesterCopyWaliKelas" class="mt-0.5 rounded border-slate-300 text-blue-600">
                        <span class="text-xs">
                            <span class="font-bold text-slate-800 block">Salin Penugasan Wali Kelas</span>
                            <span class="text-slate-500">Mempertahankan wali kelas Semester Ganjil pada Semester Genap.</span>
                        </span>
                    </label>

                    <label class="flex items-start gap-2.5 p-3.5 rounded-xl border border-slate-200 bg-slate-50/40 hover:bg-slate-50 transition cursor-pointer">
                        <input type="checkbox" x-model="semesterCopyJadwal" class="mt-0.5 rounded border-slate-300 text-blue-600">
                        <span class="text-xs">
                            <span class="font-bold text-slate-800 block">Salin Foto Jadwal Kelas &amp; Guru</span>
                            <span class="text-slate-500">Menyalin foto jadwal ke Semester Genap (tetap aman diganti belakangan).</span>
                        </span>
                    </label>

                    <label class="flex items-start gap-2.5 p-3.5 rounded-xl border border-blue-200/80 bg-blue-50/30 hover:bg-blue-50/60 transition cursor-pointer">
                        <input type="checkbox" x-model="semesterActivateTarget" class="mt-0.5 rounded border-blue-300 text-blue-600">
                        <span class="text-xs">
                            <span class="font-bold text-slate-800 block">Langsung Aktifkan Semester Genap</span>
                            <span class="text-slate-500">Lepas centang jika hanya ingin menyiapkan data lebih awal tanpa pindah periode aktif.</span>
                        </span>
                    </label>

                    <label class="flex items-start gap-2.5 p-3.5 rounded-xl border border-slate-200 bg-slate-50/40 hover:bg-slate-50 transition cursor-pointer"
                           :class="!semesterActivateTarget ? 'opacity-50 pointer-events-none' : ''">
                        <input type="checkbox" name="lock_source" value="1" x-model="semesterLockSource" :disabled="!semesterActivateTarget" class="mt-0.5 rounded border-slate-300 text-slate-700">
                        <span class="text-xs">
                            <span class="font-bold text-slate-800 block">Kunci Semester Ganjil (Tutup Buku)</span>
                            <span class="text-slate-500">Otomatis mengunci Semester Ganjil sebagai Arsip Read-Only setelah pindah.</span>
                        </span>
                    </label>

                    <label class="flex items-start gap-2.5 p-3.5 rounded-xl border border-amber-200/80 bg-amber-50/40 hover:bg-amber-50/70 transition cursor-pointer">
                        <input type="checkbox" name="reset_gamification" value="1" x-model="semesterResetGamification" class="mt-0.5 rounded border-amber-400 text-amber-600">
                        <span class="text-xs">
                            <span class="font-bold text-slate-800 block">Reset Gamifikasi Periode Baru</span>
                            <span class="text-slate-600">Reset Koin, Pity Gacha &amp; stok Power siswa ke stok awal (Banner tetap aman).</span>
                        </span>
                    </label>
                </div>

                <div class="flex justify-end pt-2">
                    <button type="button"
                        :disabled="semesterSourceMeta.semester !== 'ganjil'"
                        @click="validateAndOpenSemesterConfirm()"
                        :class="semesterSourceMeta.semester !== 'ganjil' ? 'bg-slate-300 text-slate-500 cursor-not-allowed' : 'bg-blue-600 hover:bg-blue-700 text-white cursor-pointer'"
                        class="py-2.5 px-5 rounded-xl text-xs font-bold shadow-sm transition">
                        Tinjau &amp; Salin ke Semester Genap
                    </button>
                </div>
            </form>
        </div>

        <!-- ========================================================================= -->
        <!-- TAB 2: TAHUN AJARAN BARU (SEPAKET GANJIL+GENAP) & KENAIKAN KELAS          -->
        <!-- ========================================================================= -->
        <div x-show="tab === 'kenaikan'" style="display: none;" class="space-y-5">
            <div class="p-4 rounded-xl bg-emerald-50/70 border border-emerald-100 text-xs text-emerald-900 leading-relaxed flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    Gunakan alur ini setelah menyelesaikan <strong>Semester Genap</strong> untuk mendaftarkan <strong>Paket Tahun Ajaran Baru (Ganjil &amp; Genap sekaligus)</strong> serta memproses kenaikan kelas dan kelulusan siswa kelas 9.
                </div>
                <div class="shrink-0 inline-flex items-center gap-2 px-3 py-1.5 rounded-lg bg-white border border-emerald-200/80 text-[11px] font-semibold text-emerald-800">
                    <span>Sumber:</span>
                    <strong x-text="promoteSourceMeta.active_students + ' siswa aktif'"></strong>
                </div>
            </div>

            <!-- Proteksi tegas jika periode asal masih Semester Ganjil -->
            <template x-if="promoteSourceMeta.semester !== 'genap'">
                <div class="p-4 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-900 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div>
                        <strong class="block font-bold mb-0.5">Kenaikan kelas tidak dapat dilakukan dari Semester Ganjil (<span x-text="promoteSourceMeta.label"></span>).</strong>
                        Selesaikan terlebih dahulu perpindahan ke <strong>Semester Genap</strong>, atau pilih periode asal yang sudah berada di Semester Genap.
                    </div>
                    <button type="button"
                            @click="semesterSourceId = promoteSourceId; onSemesterSourceChange(); tab = 'semester'"
                            class="shrink-0 px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold transition cursor-pointer">
                        &larr; Ke Pergantian Semester
                    </button>
                </div>
            </template>

            <form x-ref="promoteForm" method="POST" action="{{ route('admin.tahun-ajaran.promote') }}" class="space-y-5">
                @csrf
                <input type="hidden" name="semester" value="ganjil">
                <input type="hidden" name="activate_target" :value="promoteActivateTarget ? '1' : '0'">

                <!-- Hidden inputs agar seluruh siswa tinggal kelas yang dipilih tetap terkirim meski sedang difilter -->
                <template x-for="sid in stayStudentIds" :key="'stay-hidden-' + sid">
                    <input type="hidden" name="stay_student_ids[]" :value="sid">
                </template>

                <!-- Step 1: Periode Asal & Paket Tahun Ajaran Baru (Sepaket Ganjil + Genap) -->
                <div class="rounded-xl border border-slate-200 p-4 space-y-4 bg-slate-50/40">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">Dari Periode Asal (Wajib Semester Genap)</label>
                            <select name="source_period_id" x-model="promoteSourceId" @change="onPromoteSourceChange()" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white text-sm">
                                @foreach($periods as $p)
                                    <option value="{{ $p->id }}">{{ $p->label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">Tahun Ajaran Baru (Otomatis 1 Tahun Berikutnya)</label>
                            <input type="text" name="tahun_ajaran" x-model="promoteTargetTa" readonly
                                   class="w-full px-3.5 py-2.5 rounded-xl border border-emerald-200 bg-emerald-50/50 text-sm font-bold text-emerald-900">
                        </div>
                    </div>

                    <!-- Wajib Isi Rentang Tanggal Sepaket (Ganjil & Genap) -->
                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 pt-1">
                        <div class="p-3.5 rounded-xl bg-white border border-indigo-200/80 space-y-2.5">
                            <div class="flex items-center justify-between">
                                <span class="text-xs font-bold text-indigo-900">1. Rentang Semester Ganjil <span class="text-rose-500">*</span></span>
                                <span class="text-[10px] px-2 py-0.5 rounded-full bg-indigo-50 text-indigo-700 font-bold">Tujuan Penempatan Siswa</span>
                            </div>
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-600 mb-1">Tanggal Mulai Ganjil</label>
                                    <input type="date" name="tanggal_mulai_ganjil" x-model="promoteMulaiGanjil" required class="w-full px-3 py-2 rounded-lg border border-slate-200 text-xs">
                                </div>
                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-600 mb-1">Tanggal Selesai Ganjil</label>
                                    <input type="date" name="tanggal_selesai_ganjil" x-model="promoteSelesaiGanjil" required class="w-full px-3 py-2 rounded-lg border border-slate-200 text-xs">
                                </div>
                            </div>
                        </div>

                        <div class="p-3.5 rounded-xl bg-white border border-sky-200/80 space-y-2.5">
                            <div class="flex items-center justify-between">
                                <span class="text-xs font-bold text-sky-900">2. Rentang Semester Genap <span class="text-rose-500">*</span></span>
                                <span class="text-[10px] px-2 py-0.5 rounded-full bg-sky-50 text-sky-700 font-bold">Pasangan Paket TA Baru</span>
                            </div>
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-600 mb-1">Tanggal Mulai Genap</label>
                                    <input type="date" name="tanggal_mulai_genap" x-model="promoteMulaiGenap" required class="w-full px-3 py-2 rounded-lg border border-slate-200 text-xs">
                                </div>
                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-600 mb-1">Tanggal Selesai Genap</label>
                                    <input type="date" name="tanggal_selesai_genap" x-model="promoteSelesaiGenap" required class="w-full px-3 py-2 rounded-lg border border-slate-200 text-xs">
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Notice jika Tahun Ajaran tujuan sudah pernah dibuat & punya data siswa -->
                    <template x-if="(promoteSourceMeta.promote_target?.existing_count || 0) > 0">
                        <div class="p-3.5 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-900 space-y-2">
                            <div>
                                <strong>Perhatian:</strong> Periode <strong x-text="promoteTargetTa + ' • Ganjil'"></strong> sudah memiliki <strong x-text="promoteSourceMeta.promote_target.existing_count"></strong> penempatan siswa. Centang opsi di bawah jika Anda ingin mengoreksi pemetaan kelas yang salah sebelumnya.
                            </div>
                            <label class="inline-flex items-center gap-2 font-semibold cursor-pointer">
                                <input type="checkbox" name="overwrite_memberships" value="1" x-model="promoteOverwrite" class="rounded border-amber-400 text-amber-600">
                                <span>Perbarui / Koreksi Penempatan Kelas Siswa yang Sudah Ada di Periode Tujuan</span>
                            </label>
                        </div>
                    </template>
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

                <!-- Step 3: Pengecualian Siswa Tinggal Kelas -->
                <div class="rounded-xl border border-slate-200 bg-slate-50/50 p-4 space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h3 class="text-xs font-bold text-slate-800">
                                Pengecualian Siswa Tinggal Kelas / Tidak Lulus (Opsional)
                            </h3>
                            <p class="text-[11px] text-slate-500">
                                Siswa yang dicentang akan tetap berada di kelas asalnya pada Tahun Ajaran baru, termasuk jika kelasnya dipetakan ke <em>Lulus</em>.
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

                <!-- Step 4: Opsi Penyalinan & Aktivasi Tahun Ajaran Baru (Default Dicentang) -->
                <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                    <label class="flex items-start gap-2.5 p-3.5 rounded-xl border border-slate-200 bg-slate-50/40 hover:bg-slate-50 transition cursor-pointer">
                        <input type="checkbox" name="copy_pengampu" value="1" x-model="promoteCopyPengampu" class="mt-0.5 rounded border-slate-300 text-emerald-600">
                        <span class="text-xs">
                            <span class="font-bold text-slate-800 block">Salin Template Pengampu Mapel</span>
                            <span class="text-slate-500">Menyalin penugasan guru &amp; mapel per kelas ke Semester Ganjil baru.</span>
                        </span>
                    </label>

                    <label class="flex items-start gap-2.5 p-3.5 rounded-xl border border-slate-200 bg-slate-50/40 hover:bg-slate-50 transition cursor-pointer">
                        <input type="checkbox" name="copy_wali_kelas" value="1" x-model="promoteCopyWaliKelas" class="mt-0.5 rounded border-slate-300 text-emerald-600">
                        <span class="text-xs">
                            <span class="font-bold text-slate-800 block">Salin Penugasan Wali Kelas</span>
                            <span class="text-slate-500">Menyalin wali kelas ke tahun baru tanpa menimpa histori periode lama.</span>
                        </span>
                    </label>

                    <label class="flex items-start gap-2.5 p-3.5 rounded-xl border border-slate-200 bg-slate-50/40 hover:bg-slate-50 transition cursor-pointer">
                        <input type="checkbox" name="copy_jadwal" value="1" x-model="promoteCopyJadwal" class="mt-0.5 rounded border-slate-300 text-emerald-600">
                        <span class="text-xs">
                            <span class="font-bold text-slate-800 block">Salin Foto Jadwal Kelas &amp; Guru</span>
                            <span class="text-slate-500">Menyalin foto jadwal sebagai awalan tahun baru (aman diganti kapan saja).</span>
                        </span>
                    </label>

                    <label class="flex items-start gap-2.5 p-3.5 rounded-xl border border-emerald-200/80 bg-emerald-50/30 hover:bg-emerald-50/60 transition cursor-pointer">
                        <input type="checkbox" x-model="promoteActivateTarget" class="mt-0.5 rounded border-emerald-400 text-emerald-600">
                        <span class="text-xs">
                            <span class="font-bold text-slate-800 block">Langsung Aktifkan Tahun Ajaran Baru</span>
                            <span class="text-slate-500">Jika tidak dicentang (Mode Persiapan), akun kelas 9 belum dinonaktifkan sampai periode baru diaktifkan.</span>
                        </span>
                    </label>

                    <label class="flex items-start gap-2.5 p-3.5 rounded-xl border border-slate-200 bg-slate-50/40 hover:bg-slate-50 transition cursor-pointer"
                           :class="!promoteActivateTarget ? 'opacity-50 pointer-events-none' : ''">
                        <input type="checkbox" name="lock_source" value="1" x-model="promoteLockSource" :disabled="!promoteActivateTarget" class="mt-0.5 rounded border-slate-300 text-slate-700">
                        <span class="text-xs">
                            <span class="font-bold text-slate-800 block">Kunci Semester Genap Asal (Tutup Buku)</span>
                            <span class="text-slate-500">Otomatis mengunci periode lama menjadi Arsip Read-Only setelah pindah.</span>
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
                    <button type="button"
                        :disabled="promoteSourceMeta.semester !== 'genap'"
                        @click="validateAndOpenPromoteConfirm()"
                        :class="promoteSourceMeta.semester !== 'genap' ? 'bg-slate-300 text-slate-500 cursor-not-allowed' : 'bg-emerald-600 hover:bg-emerald-700 text-white cursor-pointer'"
                        class="px-5 py-2.5 rounded-xl text-xs font-bold shadow-sm transition shrink-0">
                        Tinjau &amp; Proses Tahun Ajaran Baru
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
                    <div class="flex justify-between"><span>Periode Tujuan:</span><strong class="text-blue-700" x-text="semesterSourceMeta.tahun_ajaran + ' • Genap'"></strong></div>
                    <div class="flex justify-between"><span>Rentang Genap:</span><strong class="text-slate-800" x-text="semesterMulai + ' s/d ' + semesterSelesai"></strong></div>
                </div>
                <ul class="space-y-1.5 list-disc list-inside">
                    <li><strong class="text-slate-800" x-text="semesterSourceMeta.active_students"></strong> siswa aktif disalin ke Semester Genap.</li>
                    <li>Salin Guru Pengampu: <strong x-text="semesterCopyPengampu ? 'Ya (' + semesterSourceMeta.pengampu_count + ' data)' : 'Tidak'"></strong></li>
                    <li>Salin Wali Kelas &amp; Jadwal: <strong x-text="(semesterCopyWaliKelas ? 'Wali Kelas' : 'Tanpa Wali') + ' • ' + (semesterCopyJadwal ? 'Beserta Jadwal' : 'Tanpa Jadwal')"></strong></li>
                    <li>Mode Eksekusi: <strong x-text="semesterActivateTarget ? 'Langsung Aktifkan' : 'Mode Persiapan (Belum Diaktifkan)'"></strong></li>
                    <li>Reset Gamifikasi: <strong :class="semesterResetGamification ? 'text-amber-700' : 'text-slate-800'" x-text="semesterResetGamification ? 'Ya (Koin, Pity & Power ke default)' : 'Tidak (lanjut)'"></strong></li>
                </ul>
                <p class="text-[11px] text-slate-500">Histori nilai, tugas, ujian, dan anggota kelas pada Semester Ganjil tetap tersimpan aman.</p>
            </div>
            <div class="flex justify-end gap-2 pt-3 border-t border-slate-100">
                <button type="button" @click="semesterConfirmOpen = false" class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold cursor-pointer">Batal</button>
                <button type="button" @click="$refs.semesterForm.submit()" class="px-5 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold cursor-pointer">
                    <span x-text="semesterActivateTarget ? 'Ya, Salin & Aktifkan' : 'Ya, Simpan Persiapan'"></span>
                </button>
            </div>
        </div>
    </div>

    <!-- Modal Preview & Konfirmasi Tahun Ajaran Baru & Kenaikan Kelas -->
    <div x-show="promoteConfirmOpen" style="display: none;" class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4" @click.self="promoteConfirmOpen = false">
        <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-lg p-6 space-y-4">
            <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                <h3 class="text-base font-bold text-slate-900">Ringkasan Paket Tahun Ajaran Baru &amp; Kenaikan Kelas</h3>
                <button type="button" @click="promoteConfirmOpen = false" class="text-slate-400 hover:text-slate-700">&times;</button>
            </div>
            <div class="space-y-3.5 text-xs text-slate-600">
                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 space-y-1">
                    <div class="flex justify-between"><span>Periode Asal:</span><strong class="text-slate-900" x-text="promoteSourceMeta.label"></strong></div>
                    <div class="flex justify-between"><span>Paket Tahun Ajaran Baru:</span><strong class="text-emerald-700" x-text="promoteTargetTa + ' (Ganjil & Genap)'"></strong></div>
                    <div class="flex justify-between"><span>Semester Ganjil:</span><strong class="text-slate-800" x-text="promoteMulaiGanjil + ' s/d ' + promoteSelesaiGanjil"></strong></div>
                    <div class="flex justify-between"><span>Semester Genap:</span><strong class="text-slate-800" x-text="promoteMulaiGenap + ' s/d ' + promoteSelesaiGenap"></strong></div>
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
                        <strong>Peringatan:</strong> Ada <strong x-text="promoteSummary.skipped"></strong> siswa aktif di kelas yang belum dipetakan. Mereka tidak akan memiliki kelas di tahun baru sampai ditempatkan manual.
                    </div>
                </template>

                <template x-if="promoteSummary.graduated > 0">
                    <div class="p-3 rounded-xl bg-indigo-50/70 border border-indigo-100 text-indigo-900 text-[11px] leading-relaxed">
                        <span x-show="promoteActivateTarget">Siswa berstatus <strong>Lulus / Alumni</strong> akan otomatis dinonaktifkan dari akses login pembelajaran aktif, namun histori nilainya tetap tersimpan di arsip.</span>
                        <span x-show="!promoteActivateTarget">Karena <strong>Mode Persiapan</strong> dipilih, siswa kelas 9 baru akan dinonaktifkan otomatis saat periode <strong x-text="promoteTargetTa + ' • Ganjil'"></strong> diaktifkan.</span>
                    </div>
                </template>

                <ul class="space-y-1 list-disc list-inside text-[11px]">
                    <li>Salin Pengampu Mapel: <strong x-text="promoteCopyPengampu ? 'Ya' : 'Tidak (kosongkan di tahun baru)'"></strong></li>
                    <li>Salin Wali Kelas &amp; Jadwal: <strong x-text="(promoteCopyWaliKelas ? 'Wali Kelas' : 'Tanpa Wali') + ' • ' + (promoteCopyJadwal ? 'Beserta Jadwal' : 'Tanpa Jadwal')"></strong></li>
                    <li>Mode Eksekusi: <strong x-text="promoteActivateTarget ? 'Langsung Aktifkan Semester Ganjil Baru' : 'Simpan sebagai Persiapan (Mendatang)'"></strong></li>
                    <li>Reset Gamifikasi: <strong :class="promoteResetGamification ? 'text-amber-700' : 'text-slate-800'" x-text="promoteResetGamification ? 'Ya (Koin, Pity & Power ke default)' : 'Tidak (lanjut)'"></strong></li>
                </ul>
            </div>
            <div class="flex justify-end gap-2 pt-3 border-t border-slate-100">
                <button type="button" @click="promoteConfirmOpen = false" class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold cursor-pointer">Periksa Kembali</button>
                <button type="button" @click="$refs.promoteForm.submit()" class="px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold cursor-pointer">
                    <span x-text="promoteActivateTarget ? 'Ya, Buat & Aktifkan Tahun Baru' : 'Ya, Simpan Persiapan Tahun Baru'"></span>
                </button>
            </div>
        </div>
    </div>

    <!-- Modal Edit Rentang Tanggal Periode -->
    <div x-show="editModalOpen" style="display: none;" class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4" @click.self="editModalOpen = false">
        <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-md p-6 space-y-4">
            <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                <h3 class="text-base font-bold text-slate-900">Edit Rentang Tanggal Periode</h3>
                <button type="button" @click="editModalOpen = false" class="text-slate-400 hover:text-slate-700">&times;</button>
            </div>
            <form method="POST" :action="editForm.action" class="space-y-3.5">
                @csrf
                @method('PUT')
                <input type="hidden" name="tahun_ajaran" :value="editForm.tahun_ajaran">
                <input type="hidden" name="semester" :value="editForm.semester">

                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 flex items-center justify-between text-xs">
                    <span class="text-slate-500 font-medium">Periode Akademik</span>
                    <strong class="text-slate-900 text-sm" x-text="editForm.label"></strong>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Tanggal Mulai <span class="text-rose-500">*</span></label>
                        <input type="date" name="tanggal_mulai" x-model="editForm.tanggal_mulai" required class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Tanggal Selesai <span class="text-rose-500">*</span></label>
                        <input type="date" name="tanggal_selesai" x-model="editForm.tanggal_selesai" required class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs">
                    </div>
                </div>
                <p class="text-[11px] text-slate-500">
                    Tanggal Semester Ganjil dan Semester Genap pada Tahun Ajaran yang sama harus berurutan dan tidak boleh saling tumpang tindih.
                </p>
                <div class="flex justify-end gap-2 pt-3 border-t border-slate-100">
                    <button type="button" @click="editModalOpen = false" class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold cursor-pointer">Batal</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold cursor-pointer">Simpan Tanggal</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Pulihkan Periode Arsip -->
    <div x-show="restoreModalOpen" style="display: none;" class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4" @click.self="restoreModalOpen = false">
        <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-md p-6 space-y-4">
            <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                <h3 class="text-base font-bold text-slate-900">Pulihkan Konteks Periode Arsip</h3>
                <button type="button" @click="restoreModalOpen = false" class="text-slate-400 hover:text-slate-700">&times;</button>
            </div>
            <form method="POST" :action="restoreForm.action" class="space-y-4">
                @csrf
                @method('PATCH')

                <div class="p-3.5 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-900 leading-relaxed">
                    Anda akan mengembalikan periode aktif ke <strong x-text="restoreForm.label"></strong>.
                    <span x-show="restoreForm.is_locked" class="block mt-1 font-semibold">Catatan: Periode ini sedang terkunci (Mode Arsip Read-Only).</span>
                </div>

                <template x-if="restoreForm.restorable_count > 0">
                    <label class="flex items-start gap-2.5 p-3.5 rounded-xl border border-indigo-200 bg-indigo-50/50 cursor-pointer text-xs">
                        <input type="checkbox" name="restore_graduated" value="1" x-model="restoreForm.restore_graduated" class="mt-0.5 rounded border-indigo-300 text-indigo-600">
                        <span>
                            <strong class="block text-indigo-950">Pulihkan juga <span x-text="restoreForm.restorable_count"></span> siswa yang diluluskan setelah periode ini</strong>
                            <span class="text-indigo-800/80">Centang jika Anda membatalkan kenaikan kelas dan ingin mengembalikan status aktif beserta akses login siswa tersebut.</span>
                        </span>
                    </label>
                </template>

                <div class="flex justify-end gap-2 pt-3 border-t border-slate-100">
                    <button type="button" @click="restoreModalOpen = false" class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold cursor-pointer">Batal</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 text-white text-xs font-bold cursor-pointer">Ya, Pulihkan Periode</button>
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
            clientError: '',
            editModalOpen: false,
            restoreModalOpen: false,
            semesterConfirmOpen: false,
            promoteConfirmOpen: false,

            // Tab 1: Pergantian Semester (Default semua opsi salin = true)
            semesterSourceId: '{{ $activePeriod->id }}',
            semesterMulai: @json($initialGenapTarget['tanggal_mulai'] ?? ''),
            semesterSelesai: @json($initialGenapTarget['tanggal_selesai'] ?? ''),
            semesterCopyPengampu: true,
            semesterCopyWaliKelas: true,
            semesterCopyJadwal: true,
            semesterActivateTarget: true,
            semesterLockSource: false,
            semesterOverwrite: false,
            semesterResetGamification: false,

            // Tab 2: Tahun Ajaran Baru & Kenaikan Kelas (Default semua opsi salin = true)
            promoteSourceId: '{{ $activePeriod->id }}',
            promoteTargetTa: @json($initialPromoteTarget['tahun_ajaran'] ?? ''),
            promoteMulaiGanjil: @json($initialPromoteTarget['tanggal_mulai_ganjil'] ?? ''),
            promoteSelesaiGanjil: @json($initialPromoteTarget['tanggal_selesai_ganjil'] ?? ''),
            promoteMulaiGenap: @json($initialPromoteTarget['tanggal_mulai_genap'] ?? ''),
            promoteSelesaiGenap: @json($initialPromoteTarget['tanggal_selesai_genap'] ?? ''),
            promoteCopyPengampu: true,
            promoteCopyWaliKelas: true,
            promoteCopyJadwal: true,
            promoteActivateTarget: true,
            promoteLockSource: false,
            promoteOverwrite: false,
            promoteResetGamification: false,
            mapping: { ...defaultMapping },
            stayStudentIds: [],
            staySearch: '',
            stayKelasFilter: '',

            editForm: {
                id: '',
                action: '',
                label: '',
                tahun_ajaran: '',
                semester: 'ganjil',
                tanggal_mulai: '',
                tanggal_selesai: ''
            },

            restoreForm: {
                action: '',
                label: '',
                is_locked: false,
                restorable_count: 0,
                restore_graduated: false
            },

            get semesterSourceMeta() {
                return periodsMeta[this.semesterSourceId] || {
                    label: '-',
                    tahun_ajaran: '-',
                    semester: 'ganjil',
                    active_students: 0,
                    pengampu_count: 0,
                    genap_target: {}
                };
            },

            get promoteSourceMeta() {
                return periodsMeta[this.promoteSourceId] || {
                    label: '-',
                    tahun_ajaran: '-',
                    semester: 'genap',
                    active_students: 0,
                    pengampu_count: 0,
                    promote_target: {}
                };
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

            onSemesterSourceChange() {
                this.clientError = '';
                this.semesterOverwrite = false;
                const genap = this.semesterSourceMeta.genap_target || {};
                this.semesterMulai = genap.tanggal_mulai || '';
                this.semesterSelesai = genap.tanggal_selesai || '';
            },

            onPromoteSourceChange() {
                this.clientError = '';
                this.stayStudentIds = [];
                this.staySearch = '';
                this.stayKelasFilter = '';
                this.promoteOverwrite = false;

                const pt = this.promoteSourceMeta.promote_target || {};
                this.promoteTargetTa = pt.tahun_ajaran || '';
                this.promoteMulaiGanjil = pt.tanggal_mulai_ganjil || '';
                this.promoteSelesaiGanjil = pt.tanggal_selesai_ganjil || '';
                this.promoteMulaiGenap = pt.tanggal_mulai_genap || '';
                this.promoteSelesaiGenap = pt.tanggal_selesai_genap || '';
            },

            validateAndOpenSemesterConfirm() {
                this.clientError = '';
                if (this.semesterSourceMeta.semester !== 'ganjil') {
                    this.clientError = 'Pergantian semester hanya berlaku dari Semester Ganjil ke Semester Genap.';
                    return;
                }
                if (!this.semesterMulai || !this.semesterSelesai) {
                    this.clientError = 'Tanggal mulai dan tanggal selesai Semester Genap wajib diisi.';
                    return;
                }
                if (this.semesterSelesai < this.semesterMulai) {
                    this.clientError = 'Tanggal selesai Semester Genap tidak boleh mendahului tanggal mulainya.';
                    return;
                }
                if (this.semesterSourceMeta.tanggal_selesai && this.semesterMulai <= this.semesterSourceMeta.tanggal_selesai) {
                    this.clientError = 'Tanggal mulai Semester Genap harus setelah tanggal selesai Semester Ganjil (' + this.semesterSourceMeta.tanggal_selesai + ').';
                    return;
                }
                this.semesterConfirmOpen = true;
            },

            validateAndOpenPromoteConfirm() {
                this.clientError = '';
                if (this.promoteSourceMeta.semester !== 'genap') {
                    this.clientError = 'Kenaikan kelas hanya dapat dilakukan setelah menyelesaikan Semester Genap.';
                    return;
                }
                if (!this.promoteMulaiGanjil || !this.promoteSelesaiGanjil || !this.promoteMulaiGenap || !this.promoteSelesaiGenap) {
                    this.clientError = 'Keempat tanggal (Mulai & Selesai Semester Ganjil serta Mulai & Selesai Semester Genap) pada Tahun Ajaran baru wajib diisi.';
                    return;
                }
                if (this.promoteSelesaiGanjil < this.promoteMulaiGanjil) {
                    this.clientError = 'Tanggal selesai Semester Ganjil tidak boleh mendahului tanggal mulainya.';
                    return;
                }
                if (this.promoteMulaiGenap <= this.promoteSelesaiGanjil) {
                    this.clientError = 'Tanggal mulai Semester Genap harus setelah tanggal selesai Semester Ganjil.';
                    return;
                }
                if (this.promoteSelesaiGenap < this.promoteMulaiGenap) {
                    this.clientError = 'Tanggal selesai Semester Genap tidak boleh mendahului tanggal mulainya.';
                    return;
                }
                this.promoteConfirmOpen = true;
            },

            openEditModal(item) {
                this.editForm = {
                    id: item.id,
                    action: item.action,
                    label: item.label,
                    tahun_ajaran: item.tahun_ajaran,
                    semester: item.semester,
                    tanggal_mulai: item.tanggal_mulai || '',
                    tanggal_selesai: item.tanggal_selesai || ''
                };
                this.editModalOpen = true;
            },

            openRestoreModal(item) {
                this.restoreForm = {
                    action: item.action,
                    label: item.label,
                    is_locked: Boolean(item.is_locked),
                    restorable_count: Number(item.restorable_count || 0),
                    restore_graduated: false
                };
                this.restoreModalOpen = true;
            }
        };
    }
</script>
@endsection
