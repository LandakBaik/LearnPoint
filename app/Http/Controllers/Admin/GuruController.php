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
                  ->orWhere('nuptk', 'like', "%{$search}%");
            });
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
        $validated = $request->validate([
            'nama'                      => ['required', 'string', 'max:100', "regex:/^[a-zA-Z\s\.,'\-]+$/u"],
            'nuptk'                     => 'required|numeric|digits:16|unique:gurus,nuptk',
            'jenis_kelamin'             => 'nullable|in:Laki-laki,Perempuan,L,P',
            'nomor_telepon'             => 'nullable|string|regex:/^[0-9]{10,13}$/',
            'assignments'               => 'nullable|array',
            'assignments.*.mapel_id'    => 'nullable|exists:mapels,id',
            'assignments.*.kelas_id'    => 'nullable|exists:kelases,id',
            'assignments.*.kelas_ids'   => 'nullable|array',
            'assignments.*.kelas_ids.*' => 'exists:kelases,id',
        ], [
            'nama.max'            => 'Nama lengkap guru maksimal 100 karakter.',
            'nama.regex'          => 'Nama hanya boleh berisi huruf, spasi, titik (.), koma (,), tanda petik (\'), dan tanda hubung (-).',
            'nuptk.numeric'       => 'NUPTK guru harus berupa angka.',
            'nuptk.digits'        => 'NUPTK guru harus tepat 16 digit angka.',
            'nuptk.unique'        => 'NUPTK ini sudah terdaftar untuk guru lain.',
            'nomor_telepon.regex' => 'Nomor telepon harus berupa angka dan berisikan 10 hingga 13 digit.',
        ]);

        $autoEmail = $validated['nuptk'] . '@guru.learnpoint.sch.id';
        if (User::where('username', $validated['nuptk'])->orWhere('email', $autoEmail)->exists()) {
            return back()->withInput()->withErrors([
                'nuptk' => 'NUPTK ini sudah digunakan sebagai username atau email pada akun pengguna lain.',
            ]);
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

        DB::transaction(function () use ($validated, $autoEmail) {
            $guru = Guru::create([
                'nama'          => $validated['nama'],
                'nuptk'         => $validated['nuptk'],
                'jenis_kelamin' => $validated['jenis_kelamin'] ?? null,
                'nomor_telepon' => $validated['nomor_telepon'] ?? null,
                'status'        => 'aktif',
            ]);

            // Auto Create Akun User Guru
            User::create([
                'name'     => $validated['nama'],
                'username' => $validated['nuptk'],
                'email'    => $autoEmail,
                'password' => Hash::make($validated['nuptk']),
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

        return redirect()->route('guru.index')->with('success', 'Data guru dan akun pengguna berhasil ditambahkan secara otomatis!');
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
        $validated = $request->validate([
            'nama'            => ['required', 'string', 'max:100', "regex:/^[a-zA-Z\s\.,'\-]+$/u"],
            'nuptk'           => ['required', 'numeric', 'digits:16', Rule::unique('gurus')->ignore($guru->id)],
            'jenis_kelamin'   => 'nullable|in:Laki-laki,Perempuan,L,P',
            'nomor_telepon'   => 'nullable|string|regex:/^[0-9]{10,13}$/',
            'new_mapel_id'    => 'nullable|exists:mapels,id',
            'new_kelas_ids'   => 'nullable|array',
            'new_kelas_ids.*' => 'exists:kelases,id',
            'new_kelas_id'    => 'nullable|exists:kelases,id',
        ], [
            'nama.max'            => 'Nama lengkap guru maksimal 100 karakter.',
            'nama.regex'          => 'Nama hanya boleh berisi huruf, spasi, titik (.), koma (,), tanda petik (\'), dan tanda hubung (-).',
            'nuptk.numeric'       => 'NUPTK guru harus berupa angka.',
            'nuptk.digits'        => 'NUPTK guru harus tepat 16 digit angka.',
            'nuptk.unique'        => 'NUPTK ini sudah terdaftar untuk guru lain.',
            'nomor_telepon.regex' => 'Nomor telepon harus berupa angka dan berisikan 10 hingga 13 digit.',
        ]);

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

        $oldNuptk = $guru->nuptk;

        DB::transaction(function () use ($validated, $guru, $request, $newKelasIds, $oldNuptk) {
            $updateGuru = [
                'nama'  => $validated['nama'],
                'nuptk' => $validated['nuptk'],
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
                if ($oldNuptk !== $validated['nuptk'] && $guru->user->username === $oldNuptk) {
                    $usernameTaken = User::where('username', $validated['nuptk'])
                        ->where('id', '!=', $guru->user->id)
                        ->exists();
                    if (!$usernameTaken) {
                        $userUpdate['username'] = $validated['nuptk'];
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
        $nuptkIdx = array_search('nuptk', $header) !== false ? array_search('nuptk', $header) : array_search('nip', $header);

        if ($nameIdx === false || $nuptkIdx === false) {
            fclose($handle);
            return back()->with('error', 'Format header CSV harus memuat: nama, nuptk');
        }

        $validationErrors = [];
        $rowsToImport = [];
        $seenNuptk = [];
        $rowNumber = 1;

        while (($row = fgetcsv($handle, 1000, ',')) !== false) {
            $rowNumber++;

            // Skip baris kosong
            if (empty(array_filter($row))) {
                continue;
            }

            $nama = trim($row[$nameIdx] ?? '');
            $rawNuptk = trim($row[$nuptkIdx] ?? '');
            $nuptk = null;
            $rowErrors = [];

            if (empty($nama)) {
                $rowErrors[] = 'Nama guru wajib diisi.';
            } elseif (mb_strlen($nama) > 100) {
                $rowErrors[] = 'Nama guru maksimal 100 karakter.';
            } elseif (!preg_match("/^[a-zA-Z\s\.,'\-]+$/u", $nama)) {
                $rowErrors[] = "Nama guru '{$nama}' hanya boleh berisi huruf, spasi, titik, koma, apostrof, atau tanda hubung.";
            }

            if (empty($rawNuptk)) {
                $rowErrors[] = 'NUPTK wajib diisi.';
            } else {
                $nuptk = preg_replace('/[^0-9]/', '', $rawNuptk);
                $autoEmail = $nuptk . '@guru.learnpoint.sch.id';
                if (empty($nuptk)) {
                    $rowErrors[] = "NUPTK '{$rawNuptk}' tidak valid (harus berupa angka).";
                } elseif (strlen($nuptk) !== 16) {
                    $rowErrors[] = "NUPTK '{$nuptk}' harus tepat 16 digit angka.";
                } elseif (in_array($nuptk, $seenNuptk, true)) {
                    $rowErrors[] = "NUPTK '{$nuptk}' duplikat dalam file CSV ini.";
                } elseif (Guru::where('nuptk', $nuptk)->exists()) {
                    $rowErrors[] = "NUPTK '{$nuptk}' sudah terdaftar dalam sistem.";
                } elseif (User::where('username', $nuptk)->orWhere('email', $autoEmail)->exists()) {
                    $rowErrors[] = "Akun pengguna dengan username/email untuk NUPTK '{$nuptk}' sudah digunakan.";
                } else {
                    $seenNuptk[] = $nuptk;
                }
            }

            if (!empty($rowErrors)) {
                $validationErrors[] = "Baris {$rowNumber}: " . implode(' ', $rowErrors);
            } else {
                $rowsToImport[] = [
                    'nama'  => $nama,
                    'nuptk' => $nuptk,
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
        DB::transaction(function () use ($rowsToImport) {
            foreach ($rowsToImport as $data) {
                $guru = Guru::create([
                    'nama'   => $data['nama'],
                    'nuptk'  => $data['nuptk'],
                    'status' => 'aktif',
                ]);

                User::create([
                    'name'     => $data['nama'],
                    'username' => $data['nuptk'],
                    'email'    => $data['nuptk'] . '@guru.learnpoint.sch.id',
                    'password' => Hash::make($data['nuptk']),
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

        $columns = ['nama', 'nuptk'];
        $sampleData = [
            ['Dra. Siti Nurhaliza, M.Pd.', '1234567890123456'],
            ['Ahmad Fauzi, S.Pd.', '2345678901234567'],
            ['Bambang Pamungkas, M.Kom.', '3456789012345678'],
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

