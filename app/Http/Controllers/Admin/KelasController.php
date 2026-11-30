<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicPeriod;
use App\Models\Guru;
use App\Models\Kelas;
use App\Models\Mapel;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class KelasController extends Controller
{
    /**
     * Tampilkan daftar seluruh kelas.
     */
    public function index(Request $request)
    {
        $currentPeriodId = AcademicPeriod::currentId();

        $query = Kelas::query()
            ->with([
                'guru',
                'siswas' => function ($q) use ($currentPeriodId) {
                    if ($currentPeriodId) {
                        $q->wherePivot('academic_period_id', $currentPeriodId);
                    }

                    $q->where(fn ($sq) => $sq->where('siswas.status', 'aktif')->orWhereNull('siswas.status'));
                },
                'anggotaKelases' => fn ($q) => $q
                    ->when($currentPeriodId, fn ($aq) => $aq->where('academic_period_id', $currentPeriodId))
                    ->whereHas('siswa', fn ($sq) => $sq->where('status', 'aktif')->orWhereNull('status'))
                    ->with('siswa'),
            ])
            ->withCount([
                'pengampuKelases' => fn ($q) => $q->currentPeriod(),
            ]);

        if ($request->filled('tingkatan')) {
            $query->where('tingkatan', $request->tingkatan);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where('nama_kelas', 'like', "%{$search}%");
        }

        $kelases = $query->latest()->paginate(10)->withQueryString();

        $totalKelas = Kelas::count();
        $countTingkat7 = Kelas::where('tingkatan', 7)->count();
        $countTingkat8 = Kelas::where('tingkatan', 8)->count();
        $countTingkat9 = Kelas::where('tingkatan', 9)->count();

        return view('admin.kelola_kelas.index', compact('kelases', 'totalKelas', 'countTingkat7', 'countTingkat8', 'countTingkat9'));
    }

    /**
     * Form tambah kelas baru.
     */
    public function create()
    {
        // Guru yang belum menjadi wali kelas di kelas lain
        $gurus = Guru::whereDoesntHave('kelas')->get();

        return view('admin.kelola_kelas.create', compact('gurus'));
    }

    /**
     * Simpan kelas baru.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'nama_kelas' => 'required|string|max:20|unique:kelases,nama_kelas',
            'tingkatan'  => 'required|integer|min:7|max:12',
            'guru_id'    => 'nullable|exists:gurus,id|unique:kelases,guru_id',
        ]);

        Kelas::create($validated);

        return redirect()->route('kelas.index')->with('success', 'Kelas baru berhasil ditambahkan!');
    }

    /**
     * Detail kelas beserta anggota kelas dan jadwalnya.
     */
    public function show(Kelas $kela)
    {
        // Parameter binding route 'kelas' returns $kela
        $kelas = $kela;
        $currentPeriodId = AcademicPeriod::currentId();

        $kelas->load([
            'guru',
            'siswas' => function ($q) use ($currentPeriodId) {
                if ($currentPeriodId) {
                    $q->wherePivot('academic_period_id', $currentPeriodId);
                }

                $q->where(fn ($sq) => $sq->where('siswas.status', 'aktif')->orWhereNull('siswas.status'));
            },
            'anggotaKelases' => fn ($q) => $q
                ->when($currentPeriodId, fn ($aq) => $aq->where('academic_period_id', $currentPeriodId))
                ->whereHas('siswa', fn ($sq) => $sq->where('status', 'aktif')->orWhereNull('status'))
                ->with('siswa'),
            'pengampuKelases' => fn ($q) => $q
                ->currentPeriod()
                ->withCount(['materis', 'tugases', 'quizzes', 'ujians'])
                ->with(['guruMapel.guru', 'guruMapel.mapel']),
        ]);

        $allGurus = Guru::orderBy('nama', 'asc')->get();
        $allMapels = Mapel::orderBy('nama_mapel', 'asc')->get();

        // Daftar penugasan kelas lain pada periode aktif untuk mendeteksi fitur Tukar Kelas (Swap) antar guru di mapel yang sama
        $otherPengampus = \App\Models\PengampuKelas::with(['guruMapel.guru', 'guruMapel.mapel', 'kelas'])
            ->currentPeriod()
            ->where('kelas_id', '!=', $kelas->id)
            ->get()
            ->map(fn($pk) => [
                'pengampu_id' => $pk->id,
                'mapel_id'    => $pk->guruMapel?->mapel_id,
                'guru_id'     => $pk->guruMapel?->guru_id,
                'guru_nama'   => $pk->guruMapel?->guru?->nama,
                'kelas_id'    => $pk->kelas_id,
                'nama_kelas'  => $pk->kelas?->nama_kelas,
                'tingkatan'   => $pk->kelas?->tingkatan,
            ])
            ->values();

        return view('admin.kelola_kelas.show', compact('kelas', 'allGurus', 'allMapels', 'otherPengampus'));
    }

    /**
     * Form edit kelas.
     */
    public function edit(Kelas $kela)
    {
        $kelas = $kela;
        $gurus = Guru::whereDoesntHave('kelas')
            ->orWhere('id', $kelas->guru_id)
            ->get();

        return view('admin.kelola_kelas.edit', compact('kelas', 'gurus'));
    }

    /**
     * Update data kelas.
     */
    public function update(Request $request, Kelas $kela)
    {
        $kelas = $kela;
        $validated = $request->validate([
            'nama_kelas' => ['required', 'string', 'max:20', Rule::unique('kelases')->ignore($kelas->id)],
            'tingkatan'  => 'required|integer|min:7|max:12',
            'guru_id'    => ['nullable', 'exists:gurus,id', Rule::unique('kelases')->ignore($kelas->id)],
        ]);

        $kelas->update($validated);

        return redirect()->route('kelas.index')->with('success', 'Data kelas berhasil diperbarui!');
    }

    /**
     * Hapus kelas.
     */
    public function destroy(Kelas $kela)
    {
        $hasActivities = $kela->pengampuKelases()
            ->where(function ($q) {
                $q->has('materis')
                    ->orHas('tugases')
                    ->orHas('quizzes')
                    ->orHas('ujians');
            })
            ->exists();

        if ($hasActivities) {
            return redirect()->route('kelas.index')->with(
                'error',
                "Kelas {$kela->nama_kelas} tidak dapat dihapus karena sudah memiliki materi, tugas, kuis, atau ujian aktif yang terkait dengan nilai siswa."
            );
        }

        if ($kela->anggotaKelases()->exists()) {
            return redirect()->route('kelas.index')->with(
                'error',
                "Kelas {$kela->nama_kelas} tidak dapat dihapus karena masih memiliki data siswa terdaftar."
            );
        }

        if ($kela->jadwal && \Illuminate\Support\Facades\Storage::disk('public')->exists($kela->jadwal)) {
            \Illuminate\Support\Facades\Storage::disk('public')->delete($kela->jadwal);
        }

        $kela->delete();

        return redirect()->route('kelas.index')->with('success', 'Data kelas berhasil dihapus!');
    }
}

