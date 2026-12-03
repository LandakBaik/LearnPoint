<?php

namespace App\Http\Controllers\Admin;

use App\Helpers\DateHelper;
use App\Http\Controllers\Controller;
use App\Models\AcademicPeriod;
use App\Models\AnggotaKelas;
use App\Models\Kelas;
use App\Models\Siswa;
use App\Models\User;
use App\Models\WaliMurid;
use App\Services\PasswordOtpService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class SiswaController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $query = Siswa::with(['kelas.guru', 'user', 'waliMurid', 'anggotaKelases']);

        // Filter kelas pada periode aktif
        $activePeriod = AcademicPeriod::current();
        if ($request->filled('kelas_id')) {
            $query->whereHas('anggotaKelases', function ($q) use ($request, $activePeriod) {
                $q->where('kelas_id', $request->kelas_id)
                    ->where('academic_period_id', $activePeriod->id);
            });
        }

        // Filter tingkatan (7, 8, 9)
        if ($request->filled('tingkatan')) {
            $query->whereHas('kelas', function ($q) use ($request) {
                $q->where('tingkatan', $request->tingkatan);
            });
        }

        // Filter angkatan
        if ($request->filled('angkatan')) {
            $query->where('angkatan', (int) $request->angkatan);
        }

        // Filter status
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        // Filter agama
        if ($request->filled('agama')) {
            $query->where('agama', $request->agama);
        }

        // Filter jenis kelamin (dari clickable stat card)
        if ($request->filled('jenis_kelamin')) {
            if ($request->jenis_kelamin === 'L') {
                $query->whereIn('jenis_kelamin', ['L', 'Laki-laki']);
            } elseif ($request->jenis_kelamin === 'P') {
                $query->whereIn('jenis_kelamin', ['P', 'Perempuan']);
            }
        }

        // Filter siswa yang sudah punya kelas pada periode aktif (dari clickable stat card)
        if ($request->filled('has_class') && $request->has_class == '1') {
            $query->has('kelas');
            if (!$request->filled('status')) {
                $query->where(fn ($q) => $q->where('status', 'aktif')->orWhereNull('status'));
            }
        }

        // Search
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('nama_siswa', 'like', "%{$search}%")
                    ->orWhere('nis', 'like', "%{$search}%")
                    ->orWhereHas('waliMurid', fn ($waliQuery) => $waliQuery->where('nama', 'like', "%{$search}%"));
            });
        }

        $activeSiswaScope = fn ($q) => $q->where('status', 'aktif')->orWhereNull('status');
        $totalSiswa = Siswa::where($activeSiswaScope)->count();
        $countLakiLaki = Siswa::where($activeSiswaScope)->whereIn('jenis_kelamin', ['L', 'Laki-laki'])->count();
        $countPerempuan = Siswa::where($activeSiswaScope)->whereIn('jenis_kelamin', ['P', 'Perempuan'])->count();
        $countHasClass = Siswa::where($activeSiswaScope)->has('kelas')->count();

        $siswa = $query->latest()->paginate(10)->withQueryString();
        $kelases = Kelas::all();
        $angkatanList = Siswa::whereNotNull('angkatan')->distinct()->orderByDesc('angkatan')->pluck('angkatan');

        return view('admin.kelola_siswa.index', compact('siswa', 'kelases', 'totalSiswa', 'countLakiLaki', 'countPerempuan', 'countHasClass', 'angkatanList', 'activePeriod'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $kelases = Kelas::all();

        $waliMurids = WaliMurid::withCount('siswas')->orderBy('nama')->get(['id', 'nama', 'nomor_hp']);

        return view('admin.kelola_siswa.create', compact('kelases', 'waliMurids'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        // Kompatibilitas API/form lama saat transisi ke relasi wali_murids.
        if (! $request->filled('wali_murid_id') && ! $request->filled('wali_baru_nama') && $request->filled('wali_murid')) {
            $request->merge(['wali_baru_nama' => $request->input('wali_murid'), 'wali_baru_nomor_hp' => $request->input('nohp_wali')]);
        }
        if (! $request->has('angkatan')) {
            $request->merge(['angkatan' => AcademicPeriod::defaultAngkatan()]);
        }
        $minAngkatan = Siswa::MIN_ANGKATAN;
        $maxAngkatan = max(Siswa::maxAngkatan(), AcademicPeriod::defaultAngkatan());
        $effectiveAngkatan = $request->filled('angkatan') && is_numeric($request->input('angkatan'))
            ? (int) $request->input('angkatan')
            : AcademicPeriod::defaultAngkatan();
        $minBirthYear = $effectiveAngkatan - Siswa::MAX_ENTRY_AGE;
        $maxBirthYear = $effectiveAngkatan - Siswa::MIN_ENTRY_AGE;

        $validated = $request->validate([
            'nama_siswa'    => ['required', 'string', 'max:100', "regex:/^[a-zA-Z\s\.,'\-]+$/u"],
            'nis'           => 'required|numeric|digits_between:4,10|unique:siswas,nis',
            'angkatan'      => ['required', 'date_format:Y', 'integer', "min:{$minAngkatan}", "max:{$maxAngkatan}"],
            'status'        => ['nullable', Rule::in(array_keys(Siswa::STATUS_OPTIONS))],
            'alamat'        => 'nullable|string',
            'tanggal_lahir' => [
                'nullable',
                'date',
                'before_or_equal:today',
                function (string $attribute, mixed $value, \Closure $fail) use ($effectiveAngkatan, $minBirthYear, $maxBirthYear) {
                    if (empty($value)) {
                        return;
                    }
                    $birthYear = \Carbon\Carbon::parse($value)->year;
                    $entryAge = $effectiveAngkatan - $birthYear;
                    if ($entryAge < Siswa::MIN_ENTRY_AGE || $entryAge > Siswa::MAX_ENTRY_AGE) {
                        $fail("Tanggal lahir tidak sesuai dengan angkatan {$effectiveAngkatan}. Usia saat masuk harus antara ".Siswa::MIN_ENTRY_AGE.' hingga '.Siswa::MAX_ENTRY_AGE." tahun (tahun lahir {$minBirthYear}–{$maxBirthYear}).");
                    }
                },
            ],
            'jenis_kelamin' => 'required|in:L,P',
            'agama' => ['nullable', Rule::in(Siswa::AGAMA_OPTIONS)],
            'wali_murid_id' => ['nullable', 'exists:wali_murids,id', 'required_without:wali_baru_nama'],
            'wali_baru_nama' => ['nullable', 'string', 'max:100', "regex:/^[a-zA-Z\s\.,'\-]+$/u", 'required_without:wali_murid_id'],
            'wali_baru_nomor_hp' => ['nullable', 'regex:/^[0-9]{10,13}$/', 'required_without:wali_murid_id'],
            'kelas_id' => 'nullable|exists:kelases,id',
        ], [
            'nama_siswa.required' => 'Nama lengkap siswa wajib diisi.',
            'nama_siswa.max' => 'Nama lengkap siswa maksimal 100 karakter.',
            'nama_siswa.regex' => 'Nama hanya boleh berisi huruf, spasi, titik (.), koma (,), tanda petik (\'), dan tanda hubung (-).',
            'angkatan.required' => 'Angkatan (tahun masuk) wajib diisi.',
            'angkatan.date_format' => 'Angkatan harus berupa format tahun 4 digit (contoh: 2026).',
            'angkatan.min' => "Angkatan tidak boleh kurang dari tahun {$minAngkatan}.",
            'angkatan.max' => "Angkatan tidak boleh lebih dari tahun {$maxAngkatan}.",
            'wali_murid.max' => 'Nama wali murid maksimal 100 karakter.',
            'nis.required' => 'NIS siswa wajib diisi.',
            'nis.numeric' => 'NIS siswa harus berupa angka.',
            'nis.digits_between' => 'NIS siswa harus terdiri dari 4 hingga 10 digit angka.',
            'nis.unique' => 'NIS ini sudah terdaftar untuk siswa lain.',
            'alamat.required' => 'Alamat tempat tinggal wajib diisi.',
            'tanggal_lahir.required' => 'Tanggal lahir siswa wajib diisi.',
            'tanggal_lahir.date' => 'Format tanggal lahir tidak valid.',
            'tanggal_lahir.before_or_equal' => 'Tanggal lahir tidak boleh melebihi hari ini.',
            'jenis_kelamin.required' => 'Jenis kelamin wajib dipilih.',
            'wali_murid_id.required_without' => 'Pilih wali yang tersedia atau tambahkan wali baru.',
            'wali_baru_nama.required_without' => 'Nama wali baru wajib diisi jika belum memilih wali.',
            'wali_baru_nomor_hp.required_without' => 'Nomor HP wali baru wajib diisi jika belum memilih wali.',
            'wali_baru_nomor_hp.regex' => 'Nomor HP wali harus terdiri dari 10 hingga 13 digit angka.',
        ]);

        if (! empty($validated['kelas_id']) && AcademicPeriod::isCurrentLocked()) {
            return back()->withInput()->with(
                'error',
                'Periode akademik saat ini sedang dikunci (Mode Arsip Read-Only). Tidak dapat menempatkan siswa ke kelas pada periode terkunci.'
            );
        }

        $autoEmail = $validated['nis'].'@siswa.learnpoint.sch.id';
        if (User::where('username', $validated['nis'])->orWhere('email', $autoEmail)->exists()) {
            return back()->withInput()->withErrors([
                'nis' => 'NIS ini sudah digunakan sebagai username atau email pada akun pengguna lain.',
            ]);
        }

        $statusSiswa = $validated['status'] ?? 'aktif';
        $activePeriod = AcademicPeriod::current();

        $createdWaliAccount = null;

        DB::transaction(function () use ($validated, $statusSiswa, $activePeriod, $autoEmail, &$createdWaliAccount) {
            $wali = ! empty($validated['wali_murid_id'])
                ? WaliMurid::lockForUpdate()->findOrFail($validated['wali_murid_id'])
                : WaliMurid::firstOrCreate(
                    ['nomor_hp' => $validated['wali_baru_nomor_hp']],
                    ['nama' => $validated['wali_baru_nama']]
                );

            $hadWaliUser = $wali->user()->exists();
            $waliUser = $wali->ensureUserAccount();
            if (! $hadWaliUser) {
                $createdWaliAccount = $waliUser;
            }

            $siswa = Siswa::create([
                'nama_siswa' => $validated['nama_siswa'],
                'nis' => $validated['nis'],
                'angkatan' => (int) $validated['angkatan'],
                'alamat' => $validated['alamat'] ?? null,
                'tanggal_lahir' => $validated['tanggal_lahir'] ?? null,
                'jenis_kelamin' => $validated['jenis_kelamin'],
                'agama' => $validated['agama'] ?? null,
                'wali_murid_id' => $wali->id,
                'status' => $statusSiswa,
            ]);

            // Jika kelas dipilih, daftarkan otomatis ke anggota_kelases pada periode aktif
            if (! empty($validated['kelas_id'])) {
                AnggotaKelas::firstOrCreate([
                    'kelas_id' => $validated['kelas_id'],
                    'siswa_id' => $siswa->id,
                    'academic_period_id' => $activePeriod->id,
                ]);
            }

            // Auto Create Akun User Siswa
            User::create([
                'name' => $validated['nama_siswa'],
                'username' => $validated['nis'],
                'email' => $autoEmail,
                'password' => Hash::make(User::defaultPasswordForRole('siswa')),
                'role' => 'siswa',
                'status' => $statusSiswa === 'aktif' ? 'aktif' : 'nonaktif',
                'siswa_id' => $siswa->id,
            ]);
        });

        $successMessage = 'Data siswa dan akun pengguna berhasil ditambahkan secara otomatis!';
        if ($createdWaliAccount) {
            $successMessage .= ' Akun Mobile Wali Murid dibuat otomatis (Username: ' . $createdWaliAccount->username . ', Password default: ' . User::defaultPasswordForRole('wali_murid') . ').';
        }

        return redirect()->route('siswa.index')->with('success', $successMessage);
    }

    /**
     * Display the specified resource.
     */
    public function show(Siswa $siswa)
    {
        $siswa->load(['kelas.guru', 'user', 'waliMurid.user', 'waliMurid.siswas', 'anggotaKelases.kelas', 'anggotaKelases.academicPeriod']);

        return view('admin.kelola_siswa.show', compact('siswa'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Siswa $siswa)
    {
        $kelases = Kelas::all();

        $waliMurids = WaliMurid::withCount('siswas')->orderBy('nama')->get(['id', 'nama', 'nomor_hp']);

        return view('admin.kelola_siswa.edit', compact('siswa', 'kelases', 'waliMurids'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Siswa $siswa)
    {
        // Kompatibilitas API/form lama saat transisi ke relasi wali_murids.
        if (! $request->filled('wali_murid_id') && ! $request->filled('wali_baru_nama') && $request->filled('wali_murid')) {
            $request->merge(['wali_baru_nama' => $request->input('wali_murid'), 'wali_baru_nomor_hp' => $request->input('nohp_wali')]);
        }
        if (! $request->has('angkatan')) {
            $request->merge(['angkatan' => $siswa->angkatan ?? AcademicPeriod::defaultAngkatan()]);
        }
        $minAngkatan = Siswa::MIN_ANGKATAN;
        $maxAngkatan = max(Siswa::maxAngkatan(), AcademicPeriod::defaultAngkatan(), (int) ($siswa->angkatan ?? 0));
        $effectiveAngkatan = $request->filled('angkatan') && is_numeric($request->input('angkatan'))
            ? (int) $request->input('angkatan')
            : ($siswa->angkatan ?? AcademicPeriod::defaultAngkatan());
        $minBirthYear = $effectiveAngkatan - Siswa::MAX_ENTRY_AGE;
        $maxBirthYear = $effectiveAngkatan - Siswa::MIN_ENTRY_AGE;

        $validated = $request->validate([
            'nama_siswa'    => ['required', 'string', 'max:100', "regex:/^[a-zA-Z\s\.,'\-]+$/u"],
            'nis'           => ['required', 'numeric', 'digits_between:4,10', Rule::unique('siswas')->ignore($siswa->id)],
            'angkatan'      => ['required', 'date_format:Y', 'integer', "min:{$minAngkatan}", "max:{$maxAngkatan}"],
            'status'        => ['nullable', Rule::in(array_keys(Siswa::STATUS_OPTIONS))],
            'alamat'        => 'nullable|string',
            'tanggal_lahir' => [
                'nullable',
                'date',
                'before_or_equal:today',
                function (string $attribute, mixed $value, \Closure $fail) use ($effectiveAngkatan, $minBirthYear, $maxBirthYear) {
                    if (empty($value)) {
                        return;
                    }
                    $birthYear = \Carbon\Carbon::parse($value)->year;
                    $entryAge = $effectiveAngkatan - $birthYear;
                    if ($entryAge < Siswa::MIN_ENTRY_AGE || $entryAge > Siswa::MAX_ENTRY_AGE) {
                        $fail("Tanggal lahir tidak sesuai dengan angkatan {$effectiveAngkatan}. Usia saat masuk harus antara ".Siswa::MIN_ENTRY_AGE.' hingga '.Siswa::MAX_ENTRY_AGE." tahun (tahun lahir {$minBirthYear}–{$maxBirthYear}).");
                    }
                },
            ],
            'jenis_kelamin' => 'required|in:L,P',
            'agama' => ['nullable', Rule::in(Siswa::AGAMA_OPTIONS)],
            'wali_murid_id' => ['nullable', 'exists:wali_murids,id', 'required_without:wali_baru_nama'],
            'wali_baru_nama' => ['nullable', 'string', 'max:100', "regex:/^[a-zA-Z\s\.,'\-]+$/u", 'required_without:wali_murid_id'],
            'wali_baru_nomor_hp' => ['nullable', 'regex:/^[0-9]{10,13}$/', 'required_without:wali_murid_id'],
            'kelas_id' => 'nullable|exists:kelases,id',
        ], [
            'nama_siswa.required' => 'Nama lengkap siswa wajib diisi.',
            'nama_siswa.max' => 'Nama lengkap siswa maksimal 100 karakter.',
            'nama_siswa.regex' => 'Nama hanya boleh berisi huruf, spasi, titik (.), koma (,), tanda petik (\'), dan tanda hubung (-).',
            'angkatan.required' => 'Angkatan (tahun masuk) wajib diisi.',
            'angkatan.date_format' => 'Angkatan harus berupa format tahun 4 digit (contoh: 2026).',
            'angkatan.min' => "Angkatan tidak boleh kurang dari tahun {$minAngkatan}.",
            'angkatan.max' => "Angkatan tidak boleh lebih dari tahun {$maxAngkatan}.",
            'wali_murid.max' => 'Nama wali murid maksimal 100 karakter.',
            'nis.required' => 'NIS siswa wajib diisi.',
            'nis.numeric' => 'NIS siswa harus berupa angka.',
            'nis.digits_between' => 'NIS siswa harus terdiri dari 4 hingga 10 digit angka.',
            'nis.unique' => 'NIS ini sudah terdaftar untuk siswa lain.',
            'alamat.required' => 'Alamat tempat tinggal wajib diisi.',
            'tanggal_lahir.required' => 'Tanggal lahir siswa wajib diisi.',
            'tanggal_lahir.date' => 'Format tanggal lahir tidak valid.',
            'tanggal_lahir.before_or_equal' => 'Tanggal lahir tidak boleh melebihi hari ini.',
            'jenis_kelamin.required' => 'Jenis kelamin wajib dipilih.',
            'wali_murid_id.required_without' => 'Pilih wali yang tersedia atau tambahkan wali baru.',
            'wali_baru_nama.required_without' => 'Nama wali baru wajib diisi jika belum memilih wali.',
            'wali_baru_nomor_hp.required_without' => 'Nomor HP wali baru wajib diisi jika belum memilih wali.',
            'wali_baru_nomor_hp.regex' => 'Nomor HP wali harus terdiri dari 10 hingga 13 digit angka.',
        ]);

        $activePeriod = AcademicPeriod::current();
        $currentKelasId = AnggotaKelas::where('siswa_id', $siswa->id)
            ->where('academic_period_id', $activePeriod->id)
            ->value('kelas_id');
        $requestedKelasId = $validated['kelas_id'] ?? null;
        $kelasChanged = (int) ($currentKelasId ?? 0) !== (int) ($requestedKelasId ?? 0);

        if ($kelasChanged && AcademicPeriod::isCurrentLocked()) {
            return back()->withInput()->with(
                'error',
                'Periode akademik saat ini sedang dikunci (Mode Arsip Read-Only). Penempatan kelas siswa pada periode terkunci tidak dapat diubah.'
            );
        }

        $oldNis = $siswa->nis;

        DB::transaction(function () use ($validated, $siswa, $activePeriod, $oldNis) {
            $updatePayload = array_diff_key($validated, ['kelas_id' => true]);
            $wali = ! empty($validated['wali_murid_id'])
                ? WaliMurid::lockForUpdate()->findOrFail($validated['wali_murid_id'])
                : WaliMurid::firstOrCreate(
                    ['nomor_hp' => $validated['wali_baru_nomor_hp']],
                    ['nama' => $validated['wali_baru_nama']]
                );
            $wali->ensureUserAccount();
            $updatePayload['wali_murid_id'] = $wali->id;
            $updatePayload['angkatan'] = (int) $validated['angkatan'];
            unset($updatePayload['wali_baru_nama'], $updatePayload['wali_baru_nomor_hp']);
            if (empty($updatePayload['status'])) {
                unset($updatePayload['status']);
            }
            $siswa->update($updatePayload);

            // Sinkronisasi ke anggota_kelases pada periode aktif jika periode tidak terkunci
            $effectiveStatus = $validated['status'] ?? $siswa->status ?? 'aktif';
            if (! AcademicPeriod::isCurrentLocked()) {
                if ($effectiveStatus !== 'aktif') {
                    // Jangan tambahkan / pertahankan penempatan kelas baru di periode aktif untuk siswa nonaktif/lulus/pindah
                    if (empty($validated['kelas_id'])) {
                        AnggotaKelas::where('siswa_id', $siswa->id)
                            ->where('academic_period_id', $activePeriod->id)
                            ->delete();
                    }
                } elseif (! empty($validated['kelas_id'])) {
                    AnggotaKelas::updateOrCreate(
                        [
                            'siswa_id' => $siswa->id,
                            'academic_period_id' => $activePeriod->id,
                        ],
                        [
                            'kelas_id' => $validated['kelas_id'],
                        ]
                    );
                } else {
                    AnggotaKelas::where('siswa_id', $siswa->id)
                        ->where('academic_period_id', $activePeriod->id)
                        ->delete();
                }
            }

            if ($siswa->user) {
                $userUpdate = ['name' => $validated['nama_siswa']];
                if (! empty($validated['status'])) {
                    $userUpdate['status'] = $validated['status'] === 'aktif' ? 'aktif' : 'nonaktif';
                }
                if ($oldNis !== $validated['nis'] && $siswa->user->username === $oldNis) {
                    $usernameTaken = User::where('username', $validated['nis'])
                        ->where('id', '!=', $siswa->user->id)
                        ->exists();
                    if (! $usernameTaken) {
                        $userUpdate['username'] = $validated['nis'];
                    }
                }
                $siswa->user->update($userUpdate);

                // Cabut sesi aktif & token jika status siswa diubah menjadi non-aktif (lulus/pindah/nonaktif)
                if (($userUpdate['status'] ?? null) === 'nonaktif') {
                    if (Schema::hasTable('sessions')) {
                        DB::table('sessions')->where('user_id', $siswa->user->id)->delete();
                    }
                    if (Schema::hasTable('personal_access_tokens')) {
                        DB::table('personal_access_tokens')
                            ->where('tokenable_type', User::class)
                            ->where('tokenable_id', $siswa->user->id)
                            ->delete();
                    }
                }
            }
        });

        return redirect()->route('siswa.index')->with('success', 'Data siswa berhasil diperbarui!');
    }

    /**
     * Ubah status siswa menjadi aktif atau nonaktif (dan otomatis sinkronkan status akun user terikat).
     */
    public function toggleStatus(Siswa $siswa)
    {
        if (in_array($siswa->status, ['lulus', 'pindah'], true)) {
            $statusLabel = Siswa::STATUS_OPTIONS[$siswa->status] ?? ucfirst($siswa->status);

            return redirect()->route('siswa.index')->with(
                'warning',
                "Status siswa {$siswa->nama_siswa} saat ini adalah {$statusLabel} dan tidak dapat diubah melalui tombol cepat. Silakan gunakan menu Edit Siswa jika ingin mengubah status alumni atau kepindahan."
            );
        }

        $siswa->status = ($siswa->status === 'aktif') ? 'nonaktif' : 'aktif';
        $siswa->save();

        if ($siswa->user) {
            $siswa->user->update(['status' => $siswa->status]);
        }

        $statusText = $siswa->status === 'aktif' ? 'diaktifkan kembali' : 'dinonaktifkan';

        return redirect()->route('siswa.index')->with('success', "Data siswa {$siswa->nama_siswa} dan akun terikat berhasil {$statusText}!");
    }

    /**
     * Menonaktifkan data siswa (menggantikan fungsi hapus permanen).
     */
    public function destroy(Siswa $siswa)
    {
        return $this->toggleStatus($siswa);
    }

    /**
     * Mereset/memutus tautan Email Google siswa menjadi null (admin tidak dapat mengganti langsung).
     */
    public function unlinkGoogleEmail(Siswa $siswa, PasswordOtpService $otpService)
    {
        if (! $siswa->email_google && ! $siswa->email_google_verified_at) {
            return back()->with('warning', "Siswa {$siswa->nama_siswa} belum memiliki Email Google tertaut.");
        }

        $oldEmail = $siswa->email_google;
        $otpService->adminUnlinkGoogleEmail($siswa);
        RateLimiter::clear('email-link-cooldown:'.$siswa->id);

        return back()->with('success', "Tautan Email Google ({$oldEmail}) untuk siswa {$siswa->nama_siswa} berhasil direset. Siswa kini dapat menautkan ulang email Google secara mandiri.");
    }

    /**
     * Import data siswa dari file CSV dan otomatis buat akun login siswa.
     */
    public function importCsv(Request $request)
    {
        if (AcademicPeriod::isCurrentLocked()) {
            return back()->with('error', 'Periode akademik saat ini sedang dikunci (Mode Arsip Read-Only). Import CSV siswa tidak dapat dilakukan pada periode terkunci.');
        }

        $request->validate([
            'csv_file' => 'required|file|mimes:csv,txt|max:5120',
        ]);

        $file = $request->file('csv_file');
        $handle = fopen($file->getRealPath(), 'r');

        if (! $handle) {
            return back()->with('error', 'Gagal membaca berkas CSV.');
        }

        $header = fgetcsv($handle, 1000, ',');
        if (! $header) {
            fclose($handle);

            return back()->with('error', 'Berkas CSV kosong.');
        }

        $header = array_map(function ($col) {
            return strtolower(trim($col, "\xEF\xBB\xBF \t\n\r\0\x0B"));
        }, $header);

        $nameIdx = array_search('nama_siswa', $header) !== false ? array_search('nama_siswa', $header) : array_search('nama', $header);
        $nisIdx = array_search('nis', $header);
        $alamatIdx = array_search('alamat', $header);
        $tglIdx = array_search('tanggal_lahir', $header);
        $jkIdx = array_search('jenis_kelamin', $header) !== false ? array_search('jenis_kelamin', $header) : array_search('jk', $header);
        $waliIdx = array_search('wali_murid', $header) !== false ? array_search('wali_murid', $header) : array_search('wali', $header);
        $nohpIdx = array_search('nohp_wali', $header) !== false ? array_search('nohp_wali', $header) : array_search('telepon', $header);
        $hasKelasNameCol = array_search('kelas', $header) !== false;
        $kelasIdColIdx = array_search('kelas_id', $header);
        $kelasIdx = $hasKelasNameCol ? array_search('kelas', $header) : $kelasIdColIdx;
        $angkatanIdx = array_search('angkatan', $header);
        $agamaIdx = array_search('agama', $header);
        $statusIdx = array_search('status', $header);
        $minAngkatan = Siswa::MIN_ANGKATAN;
        $maxAngkatan = max(Siswa::maxAngkatan(), AcademicPeriod::defaultAngkatan());

        if ($nameIdx === false || $nisIdx === false || $nohpIdx === false) {
            fclose($handle);

            return back()->with('error', 'Format header CSV harus minimal memiliki kolom: nama_siswa, nis, nohp_wali');
        }

        $allKelases = Kelas::all(['id', 'nama_kelas']);
        $normalizeKelasKey = static function (string $val): string {
            $stripped = preg_replace('/^kelas\s+/iu', '', trim($val));

            return strtolower(preg_replace('/[\s\-_\.]+/', '', $stripped));
        };

        $validationErrors = [];
        $rowsToImport = [];
        $seenNis = [];
        $rowNumber = 1;

        while (($row = fgetcsv($handle, 1000, ',')) !== false) {
            $rowNumber++;

            // Skip baris jika benar-benar kosong
            if (empty(array_filter($row))) {
                continue;
            }

            $nama = trim($row[$nameIdx] ?? '');
            $rawNis = trim($row[$nisIdx] ?? '');
            $nis = null;
            $rowErrors = [];

            if (empty($nama)) {
                $rowErrors[] = 'Nama siswa wajib diisi.';
            } elseif (mb_strlen($nama) > 100) {
                $rowErrors[] = 'Nama siswa maksimal 100 karakter.';
            } elseif (! preg_match("/^[a-zA-Z\s\.,'\-]+$/u", $nama)) {
                $rowErrors[] = "Nama siswa '{$nama}' hanya boleh berisi huruf, spasi, titik, koma, apostrof, atau tanda hubung.";
            }

            if (empty($rawNis)) {
                $rowErrors[] = 'NIS wajib diisi.';
            } else {
                $nis = preg_replace('/[^0-9]/', '', $rawNis);
                $autoEmail = $nis.'@siswa.learnpoint.sch.id';
                if (empty($nis)) {
                    $rowErrors[] = "NIS '{$rawNis}' tidak valid (harus berupa angka).";
                } elseif (strlen($nis) < 4 || strlen($nis) > 10) {
                    $rowErrors[] = "NIS '{$nis}' harus terdiri dari 4 hingga 10 digit angka.";
                } elseif (in_array($nis, $seenNis, true)) {
                    $rowErrors[] = "NIS '{$nis}' duplikat dalam file CSV ini.";
                } elseif (Siswa::where('nis', $nis)->exists()) {
                    $rowErrors[] = "NIS '{$nis}' sudah terdaftar dalam sistem.";
                } elseif (User::where('username', $nis)->orWhere('email', $autoEmail)->exists()) {
                    $rowErrors[] = "Akun pengguna dengan username/email untuk NIS '{$nis}' sudah digunakan.";
                } else {
                    $seenNis[] = $nis;
                }
            }

            // Validasi Angkatan terlebih dahulu agar bisa dipakai untuk validasi usia masuk
            $rawAngkatanInput = $angkatanIdx !== false ? trim($row[$angkatanIdx] ?? '') : '';
            $angkatan = AcademicPeriod::defaultAngkatan();
            if ($rawAngkatanInput !== '') {
                $cleanAngkatan = preg_replace('/[^0-9]/', '', $rawAngkatanInput);
                if (strlen($cleanAngkatan) !== 4 || (int) $cleanAngkatan < $minAngkatan || (int) $cleanAngkatan > $maxAngkatan) {
                    $rowErrors[] = "Angkatan '{$rawAngkatanInput}' tidak valid (harus tahun {$minAngkatan}–{$maxAngkatan}).";
                } else {
                    $angkatan = (int) $cleanAngkatan;
                }
            }

            // Normalisasi & validasi Tanggal Lahir (opsional; jika diisi, validasi relatif terhadap Angkatan: usia masuk 10-18 tahun)
            $rawTgl = $tglIdx !== false ? trim($row[$tglIdx] ?? '') : '';
            $normalizedTgl = null;
            if (!empty($rawTgl)) {
                $parsedTgl = DateHelper::normalize($rawTgl);
                if (! $parsedTgl) {
                    $rowErrors[] = "Format tanggal lahir '{$rawTgl}' tidak valid.";
                } else {
                    $birthDate = Carbon::parse($parsedTgl);
                    $entryAge = $angkatan - $birthDate->year;
                    if ($birthDate->isFuture()) {
                        $rowErrors[] = "Tanggal lahir '{$rawTgl}' tidak boleh melebihi hari ini.";
                    } elseif ($entryAge < Siswa::MIN_ENTRY_AGE || $entryAge > Siswa::MAX_ENTRY_AGE) {
                        $minBirthYear = $angkatan - Siswa::MAX_ENTRY_AGE;
                        $maxBirthYear = $angkatan - Siswa::MIN_ENTRY_AGE;
                        $rowErrors[] = "Tanggal lahir '{$rawTgl}' ({$parsedTgl}) tidak sesuai dengan angkatan {$angkatan}. Usia saat masuk harus ".Siswa::MIN_ENTRY_AGE.'–'.Siswa::MAX_ENTRY_AGE." tahun (tahun lahir {$minBirthYear}–{$maxBirthYear}).";
                    } else {
                        $normalizedTgl = $parsedTgl;
                    }
                }
            }

            // Alamat (opsional)
            $alamat = $alamatIdx !== false && !empty(trim($row[$alamatIdx] ?? '')) ? trim($row[$alamatIdx]) : null;

            // Jenis Kelamin
            $rawJk = $jkIdx !== false ? strtoupper(trim($row[$jkIdx] ?? 'L')) : 'L';
            $jk = in_array($rawJk, ['L', 'LAKI-LAKI', 'PRIA']) ? 'L' : 'P';

            // Wali & Nohp (opsional)
            $hasCustomWali = $waliIdx !== false && trim($row[$waliIdx] ?? '') !== '';
            $wali = $hasCustomWali
                ? trim($row[$waliIdx])
                : ($nama ? mb_substr('Wali Murid '.$nama, 0, 100) : 'Wali Murid');
            if (mb_strlen($wali) > 100) {
                $rowErrors[] = 'Nama wali murid maksimal 100 karakter.';
            } elseif ($hasCustomWali && ! preg_match("/^[a-zA-Z\s\.,'\-]+$/u", $wali)) {
                $rowErrors[] = "Nama wali murid '{$wali}' hanya boleh berisi huruf, spasi, titik, koma, apostrof, atau tanda hubung.";
            }

            $rawNohp = $nohpIdx !== false ? trim($row[$nohpIdx] ?? '') : '';
            $nohp = null;
            if ($rawNohp === '') {
                $rowErrors[] = 'Nomor HP wali wajib diisi.';
            } else {
                $nohp = preg_replace('/[^0-9]/', '', $rawNohp);
                if (strlen($nohp) < 10 || strlen($nohp) > 15) {
                    $rowErrors[] = "Nomor HP wali '{$rawNohp}' harus terdiri dari 10 hingga 15 digit angka.";
                }
            }

            // Cari Kelas jika diisi: exact match LOWER(nama_kelas) = LOWER($kelasVal) lebih dulu, lalu normalized ('7A' <-> '7-A')
            $kelasId = null;
            if ($kelasIdx !== false && trim($row[$kelasIdx] ?? '') !== '') {
                $kelasVal = trim($row[$kelasIdx]);
                $exactMatch = $allKelases->first(
                    fn ($k) => mb_strtolower(trim($k->nama_kelas)) === mb_strtolower($kelasVal)
                );

                if ($exactMatch) {
                    $kelasId = $exactMatch->id;
                } else {
                    $normInput = $normalizeKelasKey($kelasVal);
                    if ($normInput !== '') {
                        $normMatches = $allKelases->filter(
                            fn ($k) => $normalizeKelasKey($k->nama_kelas) === $normInput
                        );
                        if ($normMatches->count() === 1) {
                            $kelasId = $normMatches->first()->id;
                        }
                    }

                    // Hanya cek kolom id jika header CSV secara eksplisit bernama 'kelas_id' (bukan 'kelas')
                    if (! $kelasId && ! $hasKelasNameCol && $kelasIdColIdx !== false && ctype_digit($kelasVal)) {
                        $kelasId = $allKelases->firstWhere('id', (int) $kelasVal)?->id;
                    }
                }

                if (! $kelasId) {
                    $rowErrors[] = "Kelas '{$kelasVal}' tidak ditemukan di database.";
                }
            }

            // Status siswa (opsional, default aktif)
            $statusSiswa = 'aktif';
            if ($statusIdx !== false && ! empty(trim($row[$statusIdx] ?? ''))) {
                $rawStatus = strtolower(trim($row[$statusIdx]));
                if (! array_key_exists($rawStatus, Siswa::STATUS_OPTIONS)) {
                    $rowErrors[] = "Status '{$row[$statusIdx]}' tidak valid (pilihan: ".implode(', ', array_keys(Siswa::STATUS_OPTIONS)).').';
                } else {
                    $statusSiswa = $rawStatus;
                }
            }

            // Agama (opsional, harus sesuai daftar Siswa::AGAMA_OPTIONS jika diisi)
            $agama = null;
            if ($agamaIdx !== false && ! empty(trim($row[$agamaIdx] ?? ''))) {
                $rawAgama = trim($row[$agamaIdx]);
                foreach (Siswa::AGAMA_OPTIONS as $opt) {
                    if (strcasecmp($opt, $rawAgama) === 0) {
                        $agama = $opt;
                        break;
                    }
                }
                if (! $agama) {
                    $rowErrors[] = "Agama '{$rawAgama}' tidak valid (pilihan: ".implode(', ', Siswa::AGAMA_OPTIONS).').';
                }
            }

            if (! empty($rowErrors)) {
                $validationErrors[] = "Baris {$rowNumber}: ".implode(' ', $rowErrors);
            } else {
                $rowsToImport[] = [
                    'nama_siswa' => $nama,
                    'nis' => $nis,
                    'angkatan' => $angkatan,
                    'alamat' => $alamat,
                    'tanggal_lahir' => $normalizedTgl,
                    'jenis_kelamin' => $jk,
                    'agama' => $agama,
                    'wali_murid' => $wali,
                    'nohp_wali' => $nohp,
                    'status' => $statusSiswa,
                    'kelas_id' => $kelasId,
                ];
            }
        }

        fclose($handle);

        if (! empty($validationErrors)) {
            return back()
                ->with('csv_errors', $validationErrors)
                ->with('error', 'Import CSV dibatalkan karena terdapat '.count($validationErrors).' kesalahan data.');
        }

        if (empty($rowsToImport)) {
            return back()->with('error', 'Tidak ada data valid yang dapat di-import.');
        }

        // Eksekusi penyimpan data dalam transaksi
        $activePeriod = AcademicPeriod::current();
        DB::transaction(function () use ($rowsToImport, $activePeriod) {
            foreach ($rowsToImport as $data) {
                $wali = WaliMurid::firstOrCreate(
                    ['nomor_hp' => $data['nohp_wali']],
                    ['nama' => $data['wali_murid']]
                );
                $wali->ensureUserAccount();
                $siswaData = array_diff_key($data, ['kelas_id' => true, 'wali_murid' => true, 'nohp_wali' => true]);
                $siswaData['wali_murid_id'] = $wali->id;
                $siswa = Siswa::create($siswaData);

                if ($data['kelas_id']) {
                    AnggotaKelas::firstOrCreate(
                        [
                            'kelas_id' => $data['kelas_id'],
                            'siswa_id' => $siswa->id,
                            'academic_period_id' => $activePeriod->id,
                        ]
                    );
                }

                User::create([
                    'name' => $data['nama_siswa'],
                    'username' => $data['nis'],
                    'email' => $data['nis'].'@siswa.learnpoint.sch.id',
                    'password' => Hash::make(User::defaultPasswordForRole('siswa')),
                    'role' => 'siswa',
                    'status' => ($data['status'] ?? 'aktif') === 'aktif' ? 'aktif' : 'nonaktif',
                    'siswa_id' => $siswa->id,
                ]);
            }
        });

        $count = count($rowsToImport);

        return redirect()->route('siswa.index')->with('success', "Import berhasil: {$count} data siswa dan akun pengguna berhasil ditambahkan.");
    }

    /**
     * Unduh contoh template CSV untuk import siswa.
     */
    public function downloadTemplateCsv()
    {
        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="template_import_siswa_learnpoint.csv"',
        ];

        $defaultAngkatan = (string) AcademicPeriod::defaultAngkatan();
        $columns = ['nama_siswa', 'nis', 'angkatan', 'alamat', 'tanggal_lahir', 'jenis_kelamin', 'agama', 'wali_murid', 'nohp_wali', 'kelas'];
        $sampleData = [
            ['Muhammad Rizky', '20241001', $defaultAngkatan, 'Jl. Merpati Putih No. 12', '2012-05-14', 'L', 'Islam', 'Hendra Kusuma', '081234567891', ''],
            ['Siti Aisyah', '20241002', $defaultAngkatan, 'Jl. Kenanga Indah No. 5', '2012-08-20', 'P', 'Islam', 'Rahmat Hidayat', '081234567892', ''],
            ['Budi Santoso', '20241003', $defaultAngkatan, 'Jl. Dahlia No. 44', '2012-03-10', 'L', 'Kristen', 'Sutrisno', '081234567893', ''],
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
