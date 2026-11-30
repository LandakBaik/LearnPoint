<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Guru;
use App\Models\Kelas;
use App\Models\Mapel;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class GuruController extends Controller
{
    /**
     * Tampilkan data seluruh guru.
     */
    public function index(Request $request)
    {
        $query = Guru::query()->with([
            'user',
            'kelas',
            'pengampuKelases' => fn ($q) => $q->currentPeriod()->with(['guruMapel.mapel', 'kelas']),
        ]);

        // Search filter
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('nama', 'like', "%{$search}%")
                  ->orWhere('nip', 'like', "%{$search}%")
                  ->orWhereHas('user', fn ($u) => $u->where('username', 'like', "%{$search}%"));
            });
        }

        // Filter status kepegawaian (pegawai_tetap / honorer)
        if ($request->filled('status_kepegawaian') && in_array($request->status_kepegawaian, [Guru::STATUS_PEGAWAI_TETAP, Guru::STATUS_HONORER], true)) {
            $query->where('status_kepegawaian', $request->status_kepegawaian);
        }

        // Filter berdasarkan tingkatan (7, 8, 9) pada periode aktif
        if ($request->filled('tingkatan')) {
            $tingkatan = $request->tingkatan;
            $query->where(function ($q) use ($tingkatan) {
                $q->whereHas('pengampuKelases', function ($pkQ) use ($tingkatan) {
                    $pkQ->currentPeriod()->whereHas('kelas', function ($q2) use ($tingkatan) {
                        $q2->where('tingkatan', $tingkatan);
                    });
                })->orWhereHas('kelas', function ($q2) use ($tingkatan) {
                    $q2->where('tingkatan', $tingkatan);
                });
            });
        }

        // Filter cepat dari stat card
        if ($request->filled('filter')) {
            if ($request->filter === 'wali_kelas') {
                $query->has('kelas');
            } elseif ($request->filter === 'pengampu') {
                $query->whereHas('pengampuKelases', fn ($q) => $q->currentPeriod());
            } elseif ($request->filter === 'aktif') {
                $query->whereHas('user', fn ($q) => $q->where('status', 'aktif'));
            }
        }

        $totalGuru = Guru::count();
        $countWaliKelas = Guru::has('kelas')->count();
        $countPengampu = Guru::whereHas('pengampuKelases', fn ($q) => $q->currentPeriod())->count();
        $countAktif = Guru::whereHas('user', function ($q) {
            $q->where('status', 'aktif');
        })->count();

        $gurus = $query->latest()->paginate(10)->withQueryString();

        return view('admin.kelola_guru.index', compact('gurus', 'totalGuru', 'countWaliKelas', 'countPengampu', 'countAktif'));
    }

    /**
     * Form tambah guru baru.
     */
    public function create()
    {
        $mapels = Mapel::orderBy('nama_mapel', 'asc')->get();
        $kelases = Kelas::orderBy('tingkatan', 'asc')->orderBy('nama_kelas', 'asc')->get();
        $existingPengampus = \App\Models\PengampuKelas::currentPeriod()
            ->with(['guruMapel.guru'])
            ->get()
            ->map(fn ($pk) => [
                'mapel_id'  => $pk->guruMapel?->mapel_id,
                'kelas_id'  => $pk->kelas_id,
                'guru_id'   => $pk->guruMapel?->guru_id,
                'guru_nama' => $pk->guruMapel?->guru?->nama,
            ]);

        return view('admin.kelola_guru.create', compact('mapels', 'kelases', 'existingPengampus'));
    }

    /**
     * Simpan data guru baru beserta akun dan penugasan mapel otomatis.
     */
    public function store(Request $request)
    {
        $statusKepegawaian = $request->input('status_kepegawaian', Guru::STATUS_PEGAWAI_TETAP);
        $isPegawaiTetap = $statusKepegawaian === Guru::STATUS_PEGAWAI_TETAP;

        $nipRules = $isPegawaiTetap
            ? ['required', 'numeric', 'digits:18', 'unique:gurus,nip']
            : ['nullable', 'numeric', 'digits:18', 'unique:gurus,nip'];

        $validated = $request->validate([
            'nama'                      => ['required', 'string', 'max:100', "regex:/^[a-zA-Z\s\.,'\-]+$/u"],
            'status_kepegawaian'        => ['required', Rule::in([Guru::STATUS_PEGAWAI_TETAP, Guru::STATUS_HONORER])],
            'nip'                       => $nipRules,
            'jenis_kelamin'             => 'nullable|in:Laki-laki,Perempuan,L,P',
            'nomor_telepon'             => 'nullable|string|regex:/^[0-9]{10,13}$/',
            'assignments'               => 'nullable|array',
            'assignments.*.mapel_id'    => 'nullable|exists:mapels,id',
            'assignments.*.kelas_id'    => 'nullable|exists:kelases,id',
            'assignments.*.kelas_ids'   => 'nullable|array',
            'assignments.*.kelas_ids.*' => 'exists:kelases,id',
        ], [
            'nama.max'                    => 'Nama lengkap guru maksimal 100 karakter.',
            'nama.regex'                  => 'Nama hanya boleh berisi huruf, spasi, titik (.), koma (,), tanda petik (\'), dan tanda hubung (-).',
            'status_kepegawaian.required' => 'Status kepegawaian wajib dipilih.',
            'status_kepegawaian.in'       => 'Status kepegawaian harus Pegawai Tetap atau Honorer.',
            'nip.required'                => 'NIP wajib diisi untuk guru berstatus Pegawai Tetap.',
            'nip.numeric'                 => 'NIP guru harus berupa angka.',
            'nip.digits'                  => 'NIP guru harus tepat 18 digit angka.',
            'nip.unique'                  => 'NIP ini sudah terdaftar untuk guru lain.',
            'nomor_telepon.regex'         => 'Nomor telepon harus berupa angka dan berisikan 10 hingga 13 digit.',
        ]);

        $nip = filled($validated['nip'] ?? null) ? trim((string) $validated['nip']) : null;

        if ($validated['status_kepegawaian'] === Guru::STATUS_PEGAWAI_TETAP) {
            $autoUsername = $nip;
            $autoEmail = $autoUsername . '@guru.learnpoint.sch.id';
            if (User::where('username', $autoUsername)->orWhere('email', $autoEmail)->exists()) {
                return back()->withInput()->withErrors([
                    'nip' => 'NIP ini sudah digunakan sebagai username atau email pada akun pengguna lain.',
                ]);
            }
        } else {
            $autoUsername = Guru::generateUsernameFromNama($validated['nama']);
            $autoEmail = $autoUsername . '@guru.learnpoint.sch.id';
        }

        // Validasi kelengkapan dan konflik penugasan: 1 kelas hanya boleh diampu oleh 1 guru per mata pelajaran
        $hasAssignments = false;
        if (!empty($validated['assignments'])) {
            $seenPairs = [];
            foreach ($validated['assignments'] as $idx => $assign) {
                $mapelId = $assign['mapel_id'] ?? null;
                $kelasIds = $assign['kelas_ids'] ?? [];
                if (!empty($assign['kelas_id']) && !in_array($assign['kelas_id'], $kelasIds)) {
                    $kelasIds[] = $assign['kelas_id'];
                }

                if (empty($mapelId) && empty($kelasIds)) {
                    continue;
                }

                if (!empty($mapelId) && empty($kelasIds)) {
                    return back()->withInput()->withErrors([
                        'assignments' => 'Pilih minimal satu kelas untuk setiap mata pelajaran yang ditugaskan.',
                    ]);
                }

                if (empty($mapelId) && !empty($kelasIds)) {
                    return back()->withInput()->withErrors([
                        'assignments' => 'Pilih mata pelajaran untuk kelas yang ditugaskan.',
                    ]);
                }

                $hasAssignments = true;

                foreach ($kelasIds as $kId) {
                    $pairKey = "{$mapelId}-{$kId}";
                    if (isset($seenPairs[$pairKey])) {
                        return back()->withInput()->withErrors([
                            'assignments' => 'Mata pelajaran dan kelas yang sama dipilih lebih dari satu kali pada form penugasan.',
                        ]);
                    }
                    $seenPairs[$pairKey] = true;

                    // Cek apakah mata pelajaran ini di kelas ini sudah diampu guru lain pada periode aktif
                    $existing = \App\Models\PengampuKelas::currentPeriod()
                        ->where('kelas_id', $kId)
                        ->whereHas('guruMapel', fn ($q) => $q->where('mapel_id', $mapelId))
                        ->with(['guruMapel.guru', 'guruMapel.mapel', 'kelas'])
                        ->first();

                    if ($existing) {
                        $guruNama = $existing->guruMapel?->guru?->nama ?? 'Guru Lain';
                        $mapelNama = $existing->guruMapel?->mapel?->nama_mapel ?? 'Mata Pelajaran';
                        $kelasNama = $existing->kelas?->nama_kelas ?? 'Kelas';
                        return back()->withInput()->withErrors([
                            'assignments' => "Mata pelajaran {$mapelNama} di kelas {$kelasNama} sudah diampu oleh {$guruNama}. Hanya diperbolehkan 1 guru untuk setiap mata pelajaran dalam 1 kelas.",
                        ]);
                    }
                }
            }
        }

        if ($hasAssignments && \App\Models\AcademicPeriod::isCurrentLocked()) {
            return back()->withInput()->with(
                'error',
                'Periode akademik saat ini sedang dikunci (Mode Arsip Read-Only). Penugasan mengajar kelas tidak dapat ditambahkan pada periode terkunci.'
            );
        }

        DB::transaction(function () use ($validated, $nip, $autoUsername, $autoEmail) {
            $guru = Guru::create([
                'nama'               => $validated['nama'],
                'nip'                => $nip,
                'status_kepegawaian' => $validated['status_kepegawaian'],
                'jenis_kelamin'      => $validated['jenis_kelamin'] ?? null,
                'nomor_telepon'      => $validated['nomor_telepon'] ?? null,
                'status'             => 'aktif',
            ]);

            // Auto Create Akun User Guru
            User::create([
                'name'     => $validated['nama'],
                'username' => $autoUsername,
                'email'    => $autoEmail,
                'password' => Hash::make(User::defaultPasswordForRole('guru')),
                'role'     => 'guru',
                'status'   => 'aktif',
                'guru_id'  => $guru->id,
            ]);

            // Tambah penugasan mapel yang diampu sekaligus jika ada
            if (!empty($validated['assignments'])) {
                foreach ($validated['assignments'] as $assign) {
                    if (!empty($assign['mapel_id'])) {
                        $kelasIds = $assign['kelas_ids'] ?? [];
                        if (!empty($assign['kelas_id']) && !in_array($assign['kelas_id'], $kelasIds)) {
                            $kelasIds[] = $assign['kelas_id'];
                        }

                        if (!empty($kelasIds)) {
                            $gm = \App\Models\GuruMapel::firstOrCreate([
                                'guru_id'  => $guru->id,
                                'mapel_id' => $assign['mapel_id'],
                            ]);
                            foreach ($kelasIds as $kId) {
                                \App\Models\PengampuKelas::firstOrCreate([
                                    'guru_mapel_id'      => $gm->id,
                                    'kelas_id'           => $kId,
                                    'academic_period_id' => \App\Models\AcademicPeriod::currentId(),
                                ]);
                            }
                        }
                    }
                }
            }
        });

        $defaultPassword = User::defaultPasswordForRole('guru');
        return redirect()->route('guru.index')->with('success', "Data guru dan akun pengguna berhasil ditambahkan! (Username: {$autoUsername}, Password default: {$defaultPassword})");
    }

    /**
     * Detail profil guru dan pengampu mapel.
     */
    public function show(Guru $guru)
    {
        $guru->load([
            'user',
            'kelas',
            'guruMapels' => fn ($q) => $q->with([
                'mapel',
                'pengampuKelases' => fn ($pk) => $pk->currentPeriod()->with('kelas'),
            ]),
            'pengampuKelases' => fn ($q) => $q->currentPeriod()->with(['guruMapel.mapel', 'kelas']),
        ]);

        $allMapels = Mapel::orderBy('nama_mapel', 'asc')->get();
        $allKelases = Kelas::orderBy('tingkatan', 'asc')->orderBy('nama_kelas', 'asc')->get();
        $allExistingPengampus = \App\Models\PengampuKelas::currentPeriod()
            ->with(['guruMapel.guru'])
            ->get()
            ->map(fn ($pk) => [
                'mapel_id'  => $pk->guruMapel?->mapel_id,
                'kelas_id'  => $pk->kelas_id,
                'guru_id'   => $pk->guruMapel?->guru_id,
                'guru_nama' => $pk->guruMapel?->guru?->nama,
            ]);

        return view('admin.kelola_guru.show', compact('guru', 'allMapels', 'allKelases', 'allExistingPengampus'));
    }

    /**
     * Form edit guru beserta penugasan mapelnya.
     */
    public function edit(Guru $guru)
    {
        $guru->load([
            'user',
            'pengampuKelases' => fn ($q) => $q->currentPeriod()->with(['guruMapel.mapel', 'kelas']),
        ]);
        $mapels = Mapel::orderBy('nama_mapel', 'asc')->get();
        $kelases = Kelas::orderBy('tingkatan', 'asc')->orderBy('nama_kelas', 'asc')->get();
        $allExistingPengampus = \App\Models\PengampuKelas::currentPeriod()
            ->with(['guruMapel.guru'])
            ->get()
            ->map(fn ($pk) => [
                'mapel_id'  => $pk->guruMapel?->mapel_id,
                'kelas_id'  => $pk->kelas_id,
                'guru_id'   => $pk->guruMapel?->guru_id,
                'guru_nama' => $pk->guruMapel?->guru?->nama,
            ]);

        return view('admin.kelola_guru.edit', compact('guru', 'mapels', 'kelases', 'allExistingPengampus'));
    }

    /**
     * Update data guru dan penugasan mapel.
     */
    public function update(Request $request, Guru $guru)
    {
        $statusKepegawaian = $request->input('status_kepegawaian', $guru->status_kepegawaian ?? Guru::STATUS_PEGAWAI_TETAP);
        $isPegawaiTetap = $statusKepegawaian === Guru::STATUS_PEGAWAI_TETAP;

        $nipRules = $isPegawaiTetap
            ? ['required', 'numeric', 'digits:18', Rule::unique('gurus', 'nip')->ignore($guru->id)]
            : ['nullable', 'numeric', 'digits:18', Rule::unique('gurus', 'nip')->ignore($guru->id)];

        $validated = $request->validate([
            'nama'               => ['required', 'string', 'max:100', "regex:/^[a-zA-Z\s\.,'\-]+$/u"],
            'status_kepegawaian' => ['required', Rule::in([Guru::STATUS_PEGAWAI_TETAP, Guru::STATUS_HONORER])],
            'nip'                => $nipRules,
            'jenis_kelamin'      => 'nullable|in:Laki-laki,Perempuan,L,P',
            'nomor_telepon'      => 'nullable|string|regex:/^[0-9]{10,13}$/',
            'new_mapel_id'       => 'nullable|exists:mapels,id',
            'new_kelas_ids'      => 'nullable|array',
            'new_kelas_ids.*'    => 'exists:kelases,id',
            'new_kelas_id'       => 'nullable|exists:kelases,id',
        ], [
            'nama.max'                    => 'Nama lengkap guru maksimal 100 karakter.',
            'nama.regex'                  => 'Nama hanya boleh berisi huruf, spasi, titik (.), koma (,), tanda petik (\'), dan tanda hubung (-).',
            'status_kepegawaian.required' => 'Status kepegawaian wajib dipilih.',
            'status_kepegawaian.in'       => 'Status kepegawaian harus Pegawai Tetap atau Honorer.',
            'nip.required'                => 'NIP wajib diisi untuk guru berstatus Pegawai Tetap.',
            'nip.numeric'                 => 'NIP guru harus berupa angka.',
            'nip.digits'                  => 'NIP guru harus tepat 18 digit angka.',
            'nip.unique'                  => 'NIP ini sudah terdaftar untuk guru lain.',
            'nomor_telepon.regex'         => 'Nomor telepon harus berupa angka dan berisikan 10 hingga 13 digit.',
        ]);

        $newNip = filled($validated['nip'] ?? null) ? trim((string) $validated['nip']) : null;

        // Tambah penugasan baru jika dipilih
        $newKelasIds = $request->input('new_kelas_ids', []);
        if ($request->filled('new_kelas_id') && !in_array($request->new_kelas_id, $newKelasIds)) {
            $newKelasIds[] = $request->new_kelas_id;
        }

        if (!empty($validated['new_mapel_id']) && empty($newKelasIds)) {
            return back()->withInput()->withErrors([
                'new_kelas_ids' => 'Pilih minimal satu kelas yang akan diampu untuk mata pelajaran tersebut.',
            ]);
        }

        if (empty($validated['new_mapel_id']) && !empty($newKelasIds)) {
            return back()->withInput()->withErrors([
                'new_mapel_id' => 'Pilih mata pelajaran terlebih dahulu sebelum memilih kelas.',
            ]);
        }

        if ((!empty($validated['new_mapel_id']) || !empty($newKelasIds)) && \App\Models\AcademicPeriod::isCurrentLocked()) {
            return back()->withInput()->with(
                'error',
                'Periode akademik saat ini sedang dikunci (Mode Arsip Read-Only). Penugasan mengajar tidak dapat ditambahkan atau diubah.'
            );
        }

        // Cek konflik guru lain pada mapel dan kelas yang dipilih (periode aktif)
        if (!empty($validated['new_mapel_id']) && !empty($newKelasIds)) {
            foreach ($newKelasIds as $kId) {
                $existing = \App\Models\PengampuKelas::currentPeriod()
                    ->where('kelas_id', $kId)
                    ->whereHas('guruMapel', fn ($q) => $q->where('mapel_id', $validated['new_mapel_id']))
                    ->with(['guruMapel.guru', 'guruMapel.mapel', 'kelas'])
                    ->first();

                if ($existing && $existing->guruMapel?->guru_id != $guru->id) {
                    $guruNama = $existing->guruMapel?->guru?->nama ?? 'Guru Lain';
                    $mapelNama = $existing->guruMapel?->mapel?->nama_mapel ?? 'Mata Pelajaran';
                    $kelasNama = $existing->kelas?->nama_kelas ?? 'Kelas';
                    return back()->withInput()->withErrors([
                        'new_kelas_ids' => "Mata pelajaran {$mapelNama} di kelas {$kelasNama} sudah diampu oleh {$guruNama}. Hanya diperbolehkan 1 guru untuk setiap mata pelajaran dalam 1 kelas.",
                    ]);
                }
            }
        }

        $oldNip = $guru->nip;

        DB::transaction(function () use ($validated, $guru, $request, $newKelasIds, $oldNip, $newNip) {
            $updateGuru = [
                'nama'               => $validated['nama'],
                'status_kepegawaian' => $validated['status_kepegawaian'],
                'nip'                => $newNip,
            ];
            if ($request->has('jenis_kelamin')) {
                $updateGuru['jenis_kelamin'] = $validated['jenis_kelamin'] ?? null;
            }
            if ($request->has('nomor_telepon')) {
                $updateGuru['nomor_telepon'] = $validated['nomor_telepon'] ?? null;
            }
            $guru->update($updateGuru);

            // Sinkronkan nama & username akun user jika terhubung
            if ($guru->user) {
                $userUpdate = ['name' => $validated['nama']];
                if (
                    $validated['status_kepegawaian'] === Guru::STATUS_PEGAWAI_TETAP
                    && $newNip !== null
                    && $oldNip !== $newNip
                    && ($oldNip === null || $guru->user->username === $oldNip)
                ) {
                    $usernameTaken = User::where('username', $newNip)
                        ->where('id', '!=', $guru->user->id)
                        ->exists();
                    if (!$usernameTaken) {
                        $userUpdate['username'] = $newNip;
                    }
                }
                $guru->user->update($userUpdate);
            }

            if (!empty($validated['new_mapel_id']) && !empty($newKelasIds)) {
                $gm = \App\Models\GuruMapel::firstOrCreate([
                    'guru_id'  => $guru->id,
                    'mapel_id' => $validated['new_mapel_id'],
                ]);
                foreach ($newKelasIds as $kId) {
                    \App\Models\PengampuKelas::firstOrCreate([
                        'guru_mapel_id'      => $gm->id,
                        'kelas_id'           => $kId,
                        'academic_period_id' => \App\Models\AcademicPeriod::currentId(),
                    ]);
                }
            }
        });

        return redirect()->route('guru.edit', $guru->id)->with('success', 'Data guru dan penugasan mengajar berhasil diperbarui!');
    }

    /**
     * Ubah status guru menjadi aktif atau nonaktif (dan otomatis sinkronkan status akun user terikat).
     */
    public function toggleStatus(Guru $guru)
    {
        $guru->status = ($guru->status === 'aktif') ? 'nonaktif' : 'aktif';
        $guru->save();

        if ($guru->user) {
            $guru->user->update(['status' => $guru->status]);
        }

        $statusText = $guru->status === 'aktif' ? 'diaktifkan kembali' : 'dinonaktifkan';
        return redirect()->route('guru.index')->with('success', "Data guru {$guru->nama} dan akun terikat berhasil {$statusText}!");
    }

    /**
     * Menonaktifkan data guru (menggantikan fungsi hapus permanen).
     */
    public function destroy(Guru $guru)
    {
        return $this->toggleStatus($guru);
    }

    /**
     * Import data guru via file CSV dan otomatis buat akun login.
     */
    public function importCsv(Request $request)
    {
        if (\App\Models\AcademicPeriod::isCurrentLocked()) {
            return back()->with('error', 'Periode akademik saat ini sedang dikunci (Mode Arsip Read-Only). Import CSV tidak dapat dilakukan.');
        }

        $request->validate([
            'csv_file' => 'required|file|mimes:csv,txt|max:5120',
        ]);

        $file = $request->file('csv_file');
        $handle = fopen($file->getRealPath(), 'r');

        if (!$handle) {
            return back()->with('error', 'Gagal membaca file CSV.');
        }

        $header = fgetcsv($handle, 1000, ',');
        if (!$header) {
            fclose($handle);
            return back()->with('error', 'File CSV kosong.');
        }

        $header = array_map(function ($col) {
            return strtolower(trim($col, "\xEF\xBB\xBF \t\n\r\0\x0B"));
        }, $header);

        $nameIdx = array_search('nama', $header) !== false ? array_search('nama', $header) : array_search('name', $header);
        $nipIdx = array_search('nip', $header);

        $statusIdx = false;
        foreach (['status_kepegawaian', 'status_pegawai', 'kepegawaian', 'status'] as $statusCol) {
            $idx = array_search($statusCol, $header);
            if ($idx !== false) {
                $statusIdx = $idx;
                break;
            }
        }

        if ($nameIdx === false || $nipIdx === false) {
            fclose($handle);
            return back()->with('error', 'Format header CSV harus memuat: nama, status_kepegawaian, nip (atau minimal: nama, nip).');
        }

        $validationErrors = [];
        $rowsToImport = [];
        $seenNip = [];
        $reservedUsernames = [];
        $rowNumber = 1;

        while (($row = fgetcsv($handle, 1000, ',')) !== false) {
            $rowNumber++;

            // Skip baris kosong
            if (empty(array_filter($row, fn ($v) => trim((string) $v) !== ''))) {
                continue;
            }

            $nama = trim($row[$nameIdx] ?? '');
            $rawNip = trim($row[$nipIdx] ?? '');
            $rawStatus = $statusIdx !== false ? strtolower(trim($row[$statusIdx] ?? '')) : '';
            $nip = null;
            $rowErrors = [];

            if (empty($nama)) {
                $rowErrors[] = 'Nama guru wajib diisi.';
            } elseif (mb_strlen($nama) > 100) {
                $rowErrors[] = 'Nama guru maksimal 100 karakter.';
            } elseif (!preg_match("/^[a-zA-Z\s\.,'\-]+$/u", $nama)) {
                $rowErrors[] = "Nama guru '{$nama}' hanya boleh berisi huruf, spasi, titik, koma, apostrof, atau tanda hubung.";
            }

            // Tentukan status kepegawaian:
            // Default: gunakan kolom status_kepegawaian jika tersedia & terisi;
            // Fallback jika header status_kepegawaian tidak ada / kosong: NIP terisi => pegawai_tetap, NIP kosong => honorer.
            if ($statusIdx !== false && $rawStatus !== '') {
                $normalizedStatus = str_replace([' ', '-'], '_', $rawStatus);
                if (in_array($normalizedStatus, ['pegawai_tetap', 'pegawai', 'tetap', 'pns', 'pppk'], true)) {
                    $statusKepegawaian = Guru::STATUS_PEGAWAI_TETAP;
                } elseif (in_array($normalizedStatus, ['honorer', 'guru_honorer', 'tidak_tetap', 'gtt'], true)) {
                    $statusKepegawaian = Guru::STATUS_HONORER;
                } else {
                    $statusKepegawaian = null;
                    $rowErrors[] = "Status kepegawaian '{$rawStatus}' tidak valid (gunakan pegawai_tetap atau honorer).";
                }
            } else {
                $statusKepegawaian = $rawNip !== '' ? Guru::STATUS_PEGAWAI_TETAP : Guru::STATUS_HONORER;
            }

            if ($statusKepegawaian === Guru::STATUS_PEGAWAI_TETAP) {
                if ($rawNip === '') {
                    $rowErrors[] = 'NIP wajib diisi untuk guru Pegawai Tetap.';
                } else {
                    $nip = preg_replace('/[^0-9]/', '', $rawNip);
                    $autoEmail = $nip . '@guru.learnpoint.sch.id';
                    if (empty($nip)) {
                        $rowErrors[] = "NIP '{$rawNip}' tidak valid (harus berupa angka).";
                    } elseif (strlen($nip) !== 18) {
                        $rowErrors[] = "NIP '{$nip}' harus tepat 18 digit angka.";
                    } elseif (in_array($nip, $seenNip, true)) {
                        $rowErrors[] = "NIP '{$nip}' duplikat dalam file CSV ini.";
                    } elseif (Guru::where('nip', $nip)->exists()) {
                        $rowErrors[] = "NIP '{$nip}' sudah terdaftar dalam sistem.";
                    } elseif (User::where('username', $nip)->orWhere('email', $autoEmail)->exists()) {
                        $rowErrors[] = "Akun pengguna dengan username/email untuk NIP '{$nip}' sudah digunakan.";
                    } else {
                        $seenNip[] = $nip;
                    }
                }
            } elseif ($statusKepegawaian === Guru::STATUS_HONORER) {
                if ($rawNip !== '') {
                    $nip = preg_replace('/[^0-9]/', '', $rawNip);
                    if (empty($nip)) {
                        $rowErrors[] = "NIP '{$rawNip}' tidak valid (harus berupa angka).";
                    } elseif (strlen($nip) !== 18) {
                        $rowErrors[] = "NIP '{$nip}' harus tepat 18 digit angka.";
                    } elseif (in_array($nip, $seenNip, true)) {
                        $rowErrors[] = "NIP '{$nip}' duplikat dalam file CSV ini.";
                    } elseif (Guru::where('nip', $nip)->exists()) {
                        $rowErrors[] = "NIP '{$nip}' sudah terdaftar dalam sistem.";
                    } else {
                        $seenNip[] = $nip;
                    }
                }
            }

            if (!empty($rowErrors)) {
                $validationErrors[] = "Baris {$rowNumber}: " . implode(' ', $rowErrors);
            } else {
                if ($statusKepegawaian === Guru::STATUS_PEGAWAI_TETAP) {
                    $username = $nip;
                    $reservedUsernames[] = $username;
                } else {
                    $username = Guru::generateUsernameFromNama($nama, null, $reservedUsernames);
                    $reservedUsernames[] = $username;
                }

                $rowsToImport[] = [
                    'nama'               => $nama,
                    'status_kepegawaian' => $statusKepegawaian,
                    'nip'                => $nip,
                    'username'           => $username,
                ];
            }
        }

        fclose($handle);

        if (!empty($validationErrors)) {
            return back()
                ->with('csv_errors', $validationErrors)
                ->with('error', 'Import CSV dibatalkan karena terdapat ' . count($validationErrors) . ' kesalahan data.');
        }

        if (empty($rowsToImport)) {
            return back()->with('error', 'Tidak ada data valid yang dapat di-import.');
        }

        // Eksekusi penyimpan data dalam transaksi
        $defaultPasswordHash = Hash::make(User::defaultPasswordForRole('guru'));
        DB::transaction(function () use ($rowsToImport, $defaultPasswordHash) {
            foreach ($rowsToImport as $data) {
                $guru = Guru::create([
                    'nama'               => $data['nama'],
                    'status_kepegawaian' => $data['status_kepegawaian'],
                    'nip'                => $data['nip'],
                    'status'             => 'aktif',
                ]);

                User::create([
                    'name'     => $data['nama'],
                    'username' => $data['username'],
                    'email'    => $data['username'] . '@guru.learnpoint.sch.id',
                    'password' => $defaultPasswordHash,
                    'role'     => 'guru',
                    'status'   => 'aktif',
                    'guru_id'  => $guru->id,
                ]);
            }
        });

        $count = count($rowsToImport);
        return redirect()->route('guru.index')->with('success', "Import berhasil: {$count} data guru dan akun pengguna berhasil ditambahkan.");
    }

    /**
     * Unduh contoh template CSV untuk import guru.
     */
    public function downloadTemplateCsv()
    {
        $headers = [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="template_import_guru_learnpoint.csv"',
        ];

        $columns = ['nama', 'status_kepegawaian', 'nip'];
        $sampleData = [
            ['Dra. Siti Nurhaliza, M.Pd.', 'pegawai_tetap', '198501012010012001'],
            ['Ahmad Fauzi, S.Pd.', 'pegawai_tetap', '198703152012011002'],
            ['Bambang Pamungkas, M.Kom.', 'honorer', ''],
        ];

        $callback = function () use ($columns, $sampleData) {
            $file = fopen('php://output', 'w');
            fputcsv($file, $columns);
            foreach ($sampleData as $row) {
                fputcsv($file, $row);
            }
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }
}

