<?php

namespace App\Http\Controllers\Guru;

use App\Http\Controllers\Controller;
use App\Models\GuruMapel;
use App\Models\Kelas;
use App\Models\Mapel;
use App\Models\Materi;
use App\Models\Notifikasi;
use App\Models\PengampuKelas;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class MateriController extends Controller
{
    /**
     * Halaman Utama / Kelola Materi untuk Guru.
     */
    public function index(Request $request)
    {
        $user = $request->user();
        $guruId = $user?->guru?->id;
        abort_unless($user?->role === 'guru' && $guruId, 403);

        // Sinkronisasi materi terjadwal yang waktunya sudah tiba
        Materi::sinkronisasiTerjadwal($guruId);

        $filters = $request->validate([
            'mapel_id' => ['nullable', 'integer', 'exists:mapels,id'],
            'tingkatan' => ['nullable', 'in:7,8,9'],
            'kelas_id' => ['nullable', 'integer', 'exists:kelases,id'],
            'status' => ['nullable', 'in:draft,scheduled,published'],
            'search' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', 'in:terbaru,terlama,judul_asc,judul_desc'],
        ]);

        $mapelId = $filters['mapel_id'] ?? null;
        $tingkatan = $filters['tingkatan'] ?? null;
        $kelasId = $filters['kelas_id'] ?? null;
        $statusFilter = $filters['status'] ?? null;
        $search = trim($filters['search'] ?? '');
        $sort = $filters['sort'] ?? 'terbaru';

        $mapels = Mapel::query()
            ->whereHas('pengampuKelases', function ($pk) use ($guruId) {
                $pk->currentPeriod()->whereHas('guruMapel', function ($query) use ($guruId) {
                    $query->where('guru_id', $guruId);
                });
            })
            ->orderBy('nama_mapel')
            ->get(['id', 'nama_mapel']);

        // Reset mapel_id jika tidak termasuk dalam mapel yang diampu guru
        if ($mapelId && !$mapels->contains('id', (int) $mapelId)) {
            $mapelId = null;
            $filters['mapel_id'] = null;
        }

        $tingkatanOptions = Kelas::query()
            ->whereHas('pengampuKelases', function ($pk) use ($guruId, $mapelId) {
                $pk->currentPeriod()->whereHas('guruMapel', function ($query) use ($guruId, $mapelId) {
                    $query->where('guru_id', $guruId)
                        ->when($mapelId, function ($query) use ($mapelId) {
                            $query->where('mapel_id', $mapelId);
                        });
                });
            })
            ->distinct()
            ->orderBy('tingkatan')
            ->pluck('tingkatan');

        // Reset tingkatan jika tidak tersedia pada pilihan mapel saat ini
        if ($tingkatan && !$tingkatanOptions->contains($tingkatan)) {
            $tingkatan = null;
            $filters['tingkatan'] = null;
        }

        $kelasOptions = Kelas::query()
            ->whereHas('pengampuKelases', function ($pk) use ($guruId, $mapelId) {
                $pk->currentPeriod()->whereHas('guruMapel', function ($query) use ($guruId, $mapelId) {
                    $query->where('guru_id', $guruId)
                        ->when($mapelId, function ($query) use ($mapelId) {
                            $query->where('mapel_id', $mapelId);
                        });
                });
            })
            ->when($tingkatan, function ($query) use ($tingkatan) {
                $query->where('tingkatan', $tingkatan);
            })
            ->orderBy('tingkatan')
            ->orderBy('nama_kelas')
            ->get(['id', 'nama_kelas', 'tingkatan']);

        // Reset kelas_id jika tidak tersedia pada pilihan mapel & tingkatan saat ini
        if ($kelasId && !$kelasOptions->contains('id', (int) $kelasId)) {
            $kelasId = null;
            $filters['kelas_id'] = null;
        }

        $materiOwnedScope = function ($q) use ($guruId) {
            $q->whereHas('pengampuKelases', function ($pk) use ($guruId) {
                $pk->currentPeriod()->whereHas('guruMapel', fn ($gm) => $gm->where('guru_id', $guruId));
            })->orWhere(function ($draft) use ($guruId) {
                $draft->whereDoesntHave('pengampuKelases')
                    ->where(function ($owner) use ($guruId) {
                        $owner->where('guru_id', $guruId)
                            ->orWhereHas('guruMapel', fn ($gm) => $gm->where('guru_id', $guruId));
                    });
            });
        };

        $materisQuery = Materi::query()
            ->where($materiOwnedScope)
            ->when($mapelId, function ($query) use ($mapelId) {
                $query->where(function ($q) use ($mapelId) {
                    $q->whereHas('guruMapel', fn ($gm) => $gm->where('mapel_id', $mapelId))
                        ->orWhereHas('pengampuKelases', fn ($pk) => $pk->currentPeriod()->whereHas('guruMapel', fn ($gm) => $gm->where('mapel_id', $mapelId)));
                });
            })
            ->when($tingkatan, function ($query) use ($tingkatan) {
                $query->where(function ($q) use ($tingkatan) {
                    $q->where('tingkatan', $tingkatan)
                        ->orWhereHas('pengampuKelases', function ($pk) use ($tingkatan) {
                            $pk->currentPeriod()->whereHas('kelas', fn ($kelas) => $kelas->where('tingkatan', $tingkatan));
                        });
                });
            })
            ->when($kelasId, function ($query) use ($kelasId) {
                $query->whereHas('pengampuKelases', function ($pk) use ($kelasId) {
                    $pk->currentPeriod()->where('kelas_id', $kelasId);
                });
            })
            ->when($statusFilter, function ($query) use ($statusFilter) {
                $query->where('status', $statusFilter);
            })
            ->when($search !== '', function ($query) use ($search) {
                $query->where('judul', 'like', '%' . $search . '%');
            })
            ->with([
                'guruMapel.guru',
                'guruMapel.mapel',
                'pengampuKelases' => fn ($pk) => $pk->currentPeriod()->with(['guruMapel.mapel', 'kelas']),
            ]);

        match ($sort) {
            'terlama' => $materisQuery->oldest(),
            'judul_asc' => $materisQuery->orderBy('judul', 'asc'),
            'judul_desc' => $materisQuery->orderBy('judul', 'desc'),
            default => $materisQuery->latest(),
        };

        $materis = $materisQuery->get();

        // Hitung statistik keseluruhan & jumlah materi per mapel milik guru pada periode aktif
        $allOwnedMateris = Materi::query()
            ->where($materiOwnedScope)
            ->with([
                'guruMapel:id,mapel_id',
                'pengampuKelases' => fn ($pk) => $pk->currentPeriod()->with('guruMapel:id,mapel_id'),
            ])
            ->get(['id', 'guru_mapel_id', 'status']);

        $totalSemuaMateri = $allOwnedMateris->count();

        $mapelMateriCounts = collect();
        foreach ($allOwnedMateris as $item) {
            $itemMapelIds = collect([$item->guruMapel?->mapel_id])
                ->merge($item->pengampuKelases->map(fn ($pk) => $pk->guruMapel?->mapel_id))
                ->filter()
                ->unique();

            foreach ($itemMapelIds as $itemMapelId) {
                $key = (string) $itemMapelId;
                $mapelMateriCounts[$key] = ($mapelMateriCounts[$key] ?? 0) + 1;
            }
        }

        $stats = [
            'total'     => $totalSemuaMateri,
            'published' => $allOwnedMateris->where('status', 'published')->count(),
            'scheduled' => $allOwnedMateris->where('status', 'scheduled')->count(),
            'draft'     => $allOwnedMateris->where('status', 'draft')->count(),
        ];

        // Bentuk koleksi grup untuk kompatibilitas struktur view
        $materiGroups = $materis->keyBy('id');

        return view('guru.kelola_materi.index', compact(
            'materis',
            'materiGroups',
            'mapels',
            'totalSemuaMateri',
            'mapelMateriCounts',
            'tingkatanOptions',
            'kelasOptions',
            'filters',
            'stats'
        ));
    }

    /**
     * Halaman Tambah Materi untuk Guru.
     */
    public function create(Request $request)
    {
        $user = $request->user();
        $guruId = $user?->guru?->id;
        abort_unless($user?->role === 'guru' && $guruId, 403);

        $pengampuKelases = PengampuKelas::with(['guruMapel.mapel', 'kelas'])
            ->currentPeriod()
            ->whereHas('guruMapel', function ($query) use ($guruId) {
                $query->where('guru_id', $guruId);
            })
            ->get();

        $mapelData = [];
        foreach ($pengampuKelases as $pk) {
            $mapel = $pk->guruMapel->mapel;
            $kelas = $pk->kelas;
            if (!$mapel || !$kelas) {
                continue;
            }

            if (!isset($mapelData[$mapel->id])) {
                $mapelData[$mapel->id] = [
                    'id' => $mapel->id,
                    'nama' => $mapel->nama_mapel,
                    'tingkatans' => [],
                ];
            }
            if (!isset($mapelData[$mapel->id]['tingkatans'][$kelas->tingkatan])) {
                $mapelData[$mapel->id]['tingkatans'][$kelas->tingkatan] = [];
            }
            $mapelData[$mapel->id]['tingkatans'][$kelas->tingkatan][] = [
                'kelas_id' => $kelas->id,
                'nama_kelas' => $kelas->nama_kelas,
                'pengampu_kelas_id' => $pk->id,
            ];
        }

        usort($mapelData, fn ($a, $b) => strcmp($a['nama'], $b['nama']));
        foreach ($mapelData as &$m) {
            ksort($m['tingkatans']);
            foreach ($m['tingkatans'] as &$kelasArr) {
                usort($kelasArr, fn ($a, $b) => strcmp($a['nama_kelas'], $b['nama_kelas']));
            }
        }

        return view('guru.kelola_materi.create', compact('mapelData'));
    }

    /**
     * Proses simpan Materi.
     */
    public function store(Request $request)
    {
        $user = $request->user();
        $guruId = $user?->guru?->id;
        abort_unless($user?->role === 'guru' && $guruId, 403);

        $request->merge([
            'status' => $request->input('status', 'published'),
        ]);

        $validated = $request->validate([
            'judul' => 'required|string|max:200',
            'status' => 'required|in:draft,scheduled,published',
            'published_at' => 'nullable|required_if:status,scheduled|date|after:now',
            'mapel_id' => 'nullable|required_if:status,scheduled,published|integer|exists:mapels,id',
            'tingkatan' => 'nullable|required_if:status,scheduled,published|in:7,8,9',
            'pengampu_kelas_ids' => 'nullable|required_if:status,scheduled,published|array|min:1',
            'pengampu_kelas_ids.*' => 'required|integer|distinct|exists:pengampu_kelas,id',
            'deskripsi' => 'nullable|string|max:1000',
            'file_materi' => 'nullable|required_if:status,scheduled,published|file|mimes:pdf,ppt,pptx|max:10240',
            'url_youtube' => 'nullable|url|max:2048',
        ], [
            'mapel_id.required_if' => 'Mata pelajaran wajib dipilih untuk materi yang diterbitkan atau dijadwalkan.',
            'tingkatan.required_if' => 'Tingkatan kelas wajib dipilih untuk materi yang diterbitkan atau dijadwalkan.',
            'file_materi.required_if' => 'File materi wajib diunggah (PDF/PPT/PPTX) untuk materi yang diterbitkan atau dijadwalkan.',
            'pengampu_kelas_ids.required_if' => 'Pilih minimal satu kelas sasaran.',
            'published_at.required_if' => 'Jadwal waktu peluncuran wajib diisi.',
            'published_at.after' => 'Jadwal waktu peluncuran harus berada di masa depan.',
            'file_materi.mimes' => 'Format file harus PDF, PPT, atau PPTX.',
            'file_materi.max' => 'Ukuran file maksimal 10 MB.',
        ]);

        $status = $validated['status'];
        $submittedKelasIds = $validated['pengampu_kelas_ids'] ?? [];
        $mapelId = $validated['mapel_id'] ?? null;
        $tingkatan = $validated['tingkatan'] ?? null;

        // 1. Validasi kelas hanya jika guru mencentang kelas
        $validPengampus = collect();
        $validPengampuIds = [];

        if (!empty($submittedKelasIds)) {
            $validPengampus = PengampuKelas::with(['guruMapel.mapel', 'kelas'])
                ->currentPeriod()
                ->whereIn('id', $submittedKelasIds)
                ->whereHas('guruMapel', function ($query) use ($guruId, $mapelId) {
                    $query->where('guru_id', $guruId)
                        ->when($mapelId, fn ($q) => $q->where('mapel_id', $mapelId));
                })
                ->whereHas('kelas', function ($query) use ($tingkatan) {
                    $query->when($tingkatan, fn ($q) => $q->where('tingkatan', $tingkatan));
                })
                ->get();

            $validPengampuIds = $validPengampus->pluck('id')->toArray();

            if (count($validPengampuIds) !== count($submittedKelasIds)) {
                return back()->withInput()->withErrors(['pengampu_kelas_ids' => 'Terdapat kelas sasaran yang tidak valid atau bukan wewenang Anda.']);
            }
        }

        $judul = trim($validated['judul']);

        // 2. Cek judul kembar hanya jika sudah ada kelas yang dipilih
        if (!empty($validPengampuIds)) {
            $duplicateMateris = Materi::with(['pengampuKelases.kelas'])
                ->whereHas('pengampuKelases', fn ($q) => $q->whereIn('pengampu_kelas.id', $validPengampuIds))
                ->whereRaw('LOWER(judul) = ?', [Str::lower($judul)])
                ->get();

            if ($duplicateMateris->isNotEmpty()) {
                $namaKelasBentrok = $duplicateMateris
                    ->flatMap(fn ($m) => $m->pengampuKelases->whereIn('id', $validPengampuIds))
                    ->map(fn ($pk) => $pk->kelas?->nama_kelas)
                    ->filter()
                    ->unique()
                    ->implode(', ');

                return back()
                    ->withInput()
                    ->withErrors([
                        'judul' => "Materi dengan judul \"{$judul}\" sudah ada pada kelas: {$namaKelasBentrok}.",
                    ]);
            }
        }

        // 3. Cari guru_mapel_id jika mapel sudah dipilih
        $guruMapelId = $validPengampus->first()?->guru_mapel_id
            ?? ($mapelId ? GuruMapel::where('guru_id', $guruId)->where('mapel_id', $mapelId)->value('id') : null);

        // 4. Upload file hanya jika ada file yang diunggah
        $path = $request->hasFile('file_materi')
            ? $request->file('file_materi')->store('materi_files', 'local')
            : null;

        // 5. Tentukan published_at berdasarkan status
        $publishedAt = match ($status) {
            'published' => now(),
            'scheduled' => Carbon::parse($validated['published_at']),
            default     => null,
        };

        $materi = null;
        try {
            DB::transaction(function () use ($validated, $judul, $guruId, $guruMapelId, $tingkatan, $status, $publishedAt, $validPengampuIds, $path, &$materi) {
                $materi = Materi::create([
                    'guru_id' => $guruId,
                    'guru_mapel_id' => $guruMapelId,
                    'tingkatan' => $tingkatan,
                    'judul' => $judul,
                    'deskripsi' => $validated['deskripsi'] ?? null,
                    'file_materi' => $path,
                    'url_youtube' => $validated['url_youtube'] ?? null,
                    'status' => $status,
                    'published_at' => $publishedAt,
                    'notifikasi_terkirim' => $status === 'published',
                ]);

                $materi->pengampuKelases()->sync($validPengampuIds);
            });
        } catch (\Throwable $e) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $e;
        }

        // 6. Kirim notifikasi HANYA jika statusnya langsung 'published'
        if ($status === 'published' && $materi) {
            $materi->kirimNotifikasiRilis($validPengampus);
        }

        $msg = match ($status) {
            'draft' => 'Materi berhasil disimpan sebagai Draft.',
            'scheduled' => 'Materi berhasil dijadwalkan untuk rilis pada ' . Carbon::parse($publishedAt)->format('d M Y, H:i') . '.',
            default => 'Materi berhasil diterbitkan ke ' . count($validPengampuIds) . ' kelas.',
        };

        return redirect()->route('guru.materi')->with('success', $msg);
    }

    public function edit(string $id_grub_materi, Request $request)
    {
        $user = $request->user();
        $guru_id = $user?->guru?->id;
        abort_unless($user?->role === 'guru' && $guru_id, 403);

        $materi = Materi::with(['guruMapel.mapel', 'pengampuKelases.kelas', 'pengampuKelases.guruMapel'])
            ->find($id_grub_materi);

        if (!$materi) {
            abort(404, 'Materi tidak ditemukan');
        }

        $ownerGuruId = $materi->guru_id
            ?? $materi->guruMapel?->guru_id
            ?? $materi->pengampuKelases->first()?->guruMapel?->guru_id;

        if ((int) $ownerGuruId !== (int) $guru_id) {
            abort(403, 'Akses ditolak');
        }

        $materi->sinkronisasiStatus();

        $firstPk = $materi->pengampuKelases->first();
        $selectedMapelId = $materi->guruMapel?->mapel_id ?? $firstPk?->guruMapel?->mapel_id;
        $selectedTingkatan = $materi->tingkatan ?? $firstPk?->kelas?->tingkatan;
        $selectedKelasIds = $materi->pengampuKelases->pluck('id')->toArray();

        $guruMapels = GuruMapel::with([
                'mapel',
                'pengampuKelases' => fn ($pk) => $pk
                    ->where(function ($q) use ($selectedKelasIds) {
                        $q->currentPeriod();
                        if (!empty($selectedKelasIds)) {
                            $q->orWhereIn('pengampu_kelas.id', $selectedKelasIds);
                        }
                    })
                    ->with('kelas'),
            ])
            ->where('guru_id', $guru_id)
            ->get();

        $mapels = $guruMapels->pluck('mapel')->filter()->unique('id');

        $kelasPerMapel = [];
        foreach ($guruMapels as $gm) {
            $mapelId = $gm->mapel_id;
            if (!isset($kelasPerMapel[$mapelId])) {
                $kelasPerMapel[$mapelId] = [];
            }

            foreach ($gm->pengampuKelases as $pk) {
                if (!$pk->kelas) {
                    continue;
                }
                $tingkat = $pk->kelas->tingkatan;
                if (!isset($kelasPerMapel[$mapelId][$tingkat])) {
                    $kelasPerMapel[$mapelId][$tingkat] = [];
                }
                $kelasPerMapel[$mapelId][$tingkat][] = [
                    'pengampu_kelas_id' => $pk->id,
                    'nama_kelas' => $pk->kelas->nama_kelas,
                ];
            }
        }

        $firstMateri = $materi;
        $materis = collect([$materi]);
        $id_grub_materi = (string) $materi->id;

        return view('guru.kelola_materi.edit', compact(
            'materis',
            'firstMateri',
            'mapels',
            'kelasPerMapel',
            'selectedMapelId',
            'selectedTingkatan',
            'selectedKelasIds',
            'id_grub_materi'
        ));
    }

    public function update(Request $request, string $id_grub_materi)
    {
        $user = $request->user();
        $guru_id = $user?->guru?->id;
        abort_unless($user?->role === 'guru' && $guru_id, 403);

        $materi = Materi::with(['guruMapel', 'pengampuKelases.guruMapel', 'pengampuKelases.kelas'])
            ->find($id_grub_materi);

        if (!$materi) {
            abort(404, 'Materi tidak ditemukan');
        }

        $ownerGuruId = $materi->guru_id
            ?? $materi->guruMapel?->guru_id
            ?? $materi->pengampuKelases->first()?->guruMapel?->guru_id;

        if ((int) $ownerGuruId !== (int) $guru_id) {
            abort(403, 'Akses ditolak');
        }

        $materi->sinkronisasiStatus();
        $wasPublished = $materi->isEffectivelyPublished();

        // Jika sudah terbit, tidak boleh ditarik lagi ke draft atau dijadwalkan ulang
        if ($wasPublished && in_array($request->input('status'), ['draft', 'scheduled'], true)) {
            return back()->withInput()->withErrors([
                'status' => 'Materi yang sudah diterbitkan tidak dapat dikembalikan ke Draft atau dijadwalkan ulang.',
            ]);
        }

        $targetStatus = $wasPublished ? 'published' : $request->input('status', $materi->status ?? 'published');
        $request->merge(['status' => $targetStatus]);

        $validated = $request->validate([
            'judul' => 'required|string|max:200',
            'status' => 'required|in:draft,scheduled,published',
            'published_at' => 'nullable|required_if:status,scheduled|date|after:now',
            'mapel_id' => 'nullable|required_if:status,scheduled,published|integer|exists:mapels,id',
            'tingkatan' => 'nullable|required_if:status,scheduled,published|in:7,8,9',
            'pengampu_kelas_ids' => 'nullable|required_if:status,scheduled,published|array|min:1',
            'pengampu_kelas_ids.*' => 'required|integer|distinct|exists:pengampu_kelas,id',
            'deskripsi' => 'nullable|string|max:1000',
            'file_materi' => [
                ($targetStatus !== 'draft' && empty($materi->file_materi)) ? 'required' : 'nullable',
                'file',
                'mimes:pdf,ppt,pptx',
                'max:10240',
            ],
            'url_youtube' => 'nullable|url|max:2048',
        ], [
            'mapel_id.required_if' => 'Mata pelajaran wajib dipilih untuk materi yang diterbitkan atau dijadwalkan.',
            'tingkatan.required_if' => 'Tingkatan kelas wajib dipilih untuk materi yang diterbitkan atau dijadwalkan.',
            'pengampu_kelas_ids.required_if' => 'Pilih minimal satu kelas sasaran. Untuk menghapus materi, gunakan tombol Hapus.',
            'pengampu_kelas_ids.min' => 'Pilih minimal satu kelas sasaran.',
            'file_materi.required' => 'File materi wajib diunggah (PDF/PPT/PPTX) untuk materi yang diterbitkan atau dijadwalkan.',
            'published_at.required_if' => 'Jadwal waktu peluncuran wajib diisi.',
            'published_at.after' => 'Jadwal waktu peluncuran harus berada di masa depan.',
        ]);

        $submittedPengampuIds = $validated['pengampu_kelas_ids'] ?? [];
        $mapelId = $validated['mapel_id'] ?? null;
        $tingkatan = $validated['tingkatan'] ?? null;

        $validPengampus = collect();
        $validPengampuIds = [];

        if (!empty($submittedPengampuIds)) {
            $existingAttachedIds = $materi->pengampuKelases()->pluck('pengampu_kelas.id')->all();
            $validPengampus = PengampuKelas::with(['guruMapel.mapel', 'kelas'])
                ->where(function ($q) use ($existingAttachedIds) {
                    $q->currentPeriod();
                    if (!empty($existingAttachedIds)) {
                        $q->orWhereIn('pengampu_kelas.id', $existingAttachedIds);
                    }
                })
                ->whereIn('id', $submittedPengampuIds)
                ->whereHas('guruMapel', function ($query) use ($guru_id, $mapelId) {
                    $query->where('guru_id', $guru_id)
                        ->when($mapelId, fn ($q) => $q->where('mapel_id', $mapelId));
                })
                ->whereHas('kelas', function ($query) use ($tingkatan) {
                    $query->when($tingkatan, fn ($q) => $q->where('tingkatan', $tingkatan));
                })
                ->get();

            $validPengampuIds = $validPengampus->pluck('id')->toArray();

            if (count($validPengampuIds) !== count($submittedPengampuIds)) {
                return back()->withInput()->withErrors(['pengampu_kelas_ids' => 'Terdapat kelas yang tidak valid atau bukan wewenang Anda.']);
            }
        }

        $judul = trim($validated['judul']);

        if (!empty($validPengampuIds)) {
            $duplicateMateris = Materi::with(['pengampuKelases.kelas'])
                ->where('id', '!=', $materi->id)
                ->whereHas('pengampuKelases', fn ($q) => $q->whereIn('pengampu_kelas.id', $validPengampuIds))
                ->whereRaw('LOWER(judul) = ?', [Str::lower($judul)])
                ->get();

            if ($duplicateMateris->isNotEmpty()) {
                $namaKelasBentrok = $duplicateMateris
                    ->flatMap(fn ($m) => $m->pengampuKelases->whereIn('id', $validPengampuIds))
                    ->map(fn ($pk) => $pk->kelas?->nama_kelas)
                    ->filter()
                    ->unique()
                    ->implode(', ');

                return back()
                    ->withInput()
                    ->withErrors([
                        'judul' => "Materi dengan judul \"{$judul}\" sudah ada pada kelas: {$namaKelasBentrok}.",
                    ]);
            }
        }

        $oldFilePath = $materi->file_materi;
        $newFilePath = null;
        $filePath = $oldFilePath;

        if ($request->hasFile('file_materi')) {
            $newFilePath = $request->file('file_materi')->store('materi_files', 'local');
            $filePath = $newFilePath;
        }

        $existingKelasIds = $materi->pengampuKelases->pluck('id')->toArray();
        $addedIds = array_diff($validPengampuIds, $existingKelasIds);

        $guruMapelId = $validPengampus->first()?->guru_mapel_id
            ?? ($mapelId ? GuruMapel::where('guru_id', $guru_id)->where('mapel_id', $mapelId)->value('id') : null);

        $publishedAt = match ($targetStatus) {
            'published' => $wasPublished ? ($materi->published_at ?? now()) : now(),
            'scheduled' => Carbon::parse($validated['published_at']),
            default     => null,
        };

        try {
            DB::transaction(function () use ($validated, $materi, $judul, $guru_id, $guruMapelId, $tingkatan, $targetStatus, $publishedAt, $validPengampuIds, $filePath) {
                $materi->update([
                    'guru_id' => $guru_id,
                    'guru_mapel_id' => $guruMapelId,
                    'tingkatan' => $tingkatan,
                    'judul' => $judul,
                    'deskripsi' => $validated['deskripsi'] ?? null,
                    'file_materi' => $filePath,
                    'url_youtube' => $validated['url_youtube'] ?? null,
                    'status' => $targetStatus,
                    'published_at' => $publishedAt,
                ]);

                $materi->pengampuKelases()->sync($validPengampuIds);
            });
        } catch (\Throwable $e) {
            if ($newFilePath) {
                Storage::disk('local')->delete($newFilePath);
            }
            throw $e;
        }

        // Hapus file lama dengan aman (hanya jika tidak dipakai baris materi lain)
        if ($newFilePath && $oldFilePath && $oldFilePath !== $newFilePath) {
            Materi::deletePhysicalFileIfUnused($oldFilePath, $materi->id);
        }

        if ($targetStatus === 'published') {
            if (!$wasPublished || !$materi->notifikasi_terkirim) {
                $materi->kirimNotifikasiRilis($validPengampus);
                $materi->forceFill(['notifikasi_terkirim' => true])->saveQuietly();
            } elseif (!empty($addedIds)) {
                $addedPengampus = $validPengampus->whereIn('id', $addedIds);
                $materi->kirimNotifikasiRilis($addedPengampus);
            }
        }

        $msg = match ($targetStatus) {
            'draft' => 'Draft materi berhasil diperbarui.',
            'scheduled' => 'Jadwal peluncuran materi berhasil diperbarui ke ' . Carbon::parse($publishedAt)->format('d M Y, H:i') . '.',
            default => 'Materi berhasil diperbarui.',
        };

        return redirect()->route('guru.materi')->with('success', $msg);
    }

    /**
     * Aksi cepat: Terbitkan Sekarang untuk materi berstatus Draft atau Scheduled.
     */
    public function publish(Request $request, string $id_grub_materi)
    {
        $user = $request->user();
        $guru_id = $user?->guru?->id;
        abort_unless($user?->role === 'guru' && $guru_id, 403);

        $materi = Materi::with(['guruMapel.mapel', 'pengampuKelases.guruMapel.mapel', 'pengampuKelases.kelas'])
            ->find($id_grub_materi);

        if (!$materi) {
            abort(404, 'Materi tidak ditemukan');
        }

        $ownerGuruId = $materi->guru_id
            ?? $materi->guruMapel?->guru_id
            ?? $materi->pengampuKelases->first()?->guruMapel?->guru_id;

        abort_unless((int) $ownerGuruId === (int) $guru_id, 403);

        if ($materi->isEffectivelyPublished()) {
            $materi->sinkronisasiStatus();
            return redirect()->route('guru.materi')->with('success', 'Materi sudah berstatus Terbit.');
        }

        if (empty($materi->file_materi) || $materi->pengampuKelases->isEmpty()) {
            return redirect()->route('guru.materi.edit', $materi->id)
                ->withErrors([
                    'status' => 'Silakan lengkapi berkas materi (PDF/PPT) dan pilih minimal satu kelas sasaran sebelum menerbitkan materi.',
                ]);
        }

        $materi->update([
            'status' => 'published',
            'published_at' => now(),
            'notifikasi_terkirim' => true,
        ]);

        $materi->kirimNotifikasiRilis($materi->pengampuKelases);

        return redirect()->route('guru.materi')->with('success', "Materi \"{$materi->judul}\" berhasil diterbitkan ke {$materi->pengampuKelases->count()} kelas.");
    }

    public function destroy(Request $request, string $id_grub_materi)
    {
        $user = $request->user();
        $guru_id = $user?->guru?->id;
        abort_unless($user?->role === 'guru' && $guru_id, 403);

        $materi = Materi::with(['guruMapel', 'pengampuKelases.guruMapel'])
            ->find($id_grub_materi);

        if (!$materi) {
            abort(404, 'Materi tidak ditemukan');
        }

        $ownerGuruId = $materi->guru_id
            ?? $materi->guruMapel?->guru_id
            ?? $materi->pengampuKelases->first()?->guruMapel?->guru_id;

        abort_unless((int) $ownerGuruId === (int) $guru_id, 403);

        $filePath = $materi->file_materi;
        $materiId = $materi->id;

        $materi->delete();

        // Bersihkan notifikasi terkait materi yang dihapus
        Notifikasi::where('tipe', 'materi_baru')
            ->where('data->id_grub_materi', (string) $materiId)
            ->delete();

        // Hapus file dari storage hanya jika tidak ada record Materi lain yang memakainya
        Materi::deletePhysicalFileIfUnused($filePath, $materiId);
        return redirect()->route('guru.materi')->with('success', 'Materi berhasil dihapus.');
    }
}
