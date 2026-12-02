<?php

namespace App\Http\Controllers\Api;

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
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class MateriController extends Controller
{
    /**
     * GURU: Menampilkan daftar materi.
     */
    public function guruIndex(Request $request)
    {
        $user = $request->user();
        $guruId = $user?->guru?->id;

        if (!$guruId) {
            return $this->notFoundResponse('Profil guru tidak ditemukan.');
        }

        // Sinkronisasi materi terjadwal yang sudah masuk waktu rilis
        Materi::sinkronisasiTerjadwal($guruId);

        $query = Materi::query()
            ->where(function ($q) use ($guruId) {
                $q->whereHas('pengampuKelases', function ($pk) use ($guruId) {
                    $pk->currentPeriod()->whereHas('guruMapel', fn ($gm) => $gm->where('guru_id', $guruId));
                })->orWhere(function ($draft) use ($guruId) {
                    $draft->whereDoesntHave('pengampuKelases')
                        ->where(function ($owner) use ($guruId) {
                            $owner->where('guru_id', $guruId)
                                ->orWhereHas('guruMapel', fn ($gm) => $gm->where('guru_id', $guruId));
                        });
                });
            });

        // Search
        if ($request->filled('search')) {
            $query->where('judul', 'like', '%' . $request->search . '%');
        }

        // Filter Status (draft, scheduled, published)
        if ($request->filled('status') && in_array($request->status, ['draft', 'scheduled', 'published'], true)) {
            $query->where('status', $request->status);
        }

        // Filter Mapel
        if ($request->filled('mapel_id')) {
            $query->where(function ($q) use ($request) {
                $q->whereHas('guruMapel', fn ($gm) => $gm->where('mapel_id', $request->mapel_id))
                    ->orWhereHas('pengampuKelases.guruMapel', fn ($gm) => $gm->where('mapel_id', $request->mapel_id));
            });
        }

        // Filter Tingkatan
        if ($request->filled('tingkatan')) {
            $query->where(function ($q) use ($request) {
                $q->where('tingkatan', $request->tingkatan)
                    ->orWhereHas('pengampuKelases.kelas', function ($kq) use ($request) {
                        $kq->where('tingkatan', $request->tingkatan);
                    });
            });
        }

        // Filter Kelas
        if ($request->filled('kelas_id')) {
            $query->whereHas('pengampuKelases', function ($q) use ($request) {
                $q->where('kelas_id', $request->kelas_id);
            });
        }

        $query->with([
            'guruMapel.mapel',
            'pengampuKelases' => fn ($q) => $q->currentPeriod()->with(['guruMapel.mapel', 'kelas']),
        ]);

        $sort = $request->input('sort', 'terbaru');
        match ($sort) {
            'terlama' => $query->oldest(),
            'judul_asc' => $query->orderBy('judul', 'asc'),
            'judul_desc' => $query->orderBy('judul', 'desc'),
            default => $query->latest(),
        };

        $materis = $query->get();

        $formatted = $materis->map(function (Materi $materi) {
            $mapel = $materi->guruMapel?->mapel ?? $materi->pengampuKelases->first()?->guruMapel?->mapel;
            $kelases = $materi->pengampuKelases->map(function ($pk) use ($materi) {
                return [
                    'materi_id' => $materi->id,
                    'pengampu_kelas_id' => $pk->id,
                    'kelas_id' => $pk->kelas?->id,
                    'nama_kelas' => $pk->kelas?->nama_kelas,
                    'tingkatan' => $pk->kelas?->tingkatan,
                ];
            })->values();

            return [
                'id' => $materi->id,
                'id_grub_materi' => (string) $materi->id,
                'judul' => $materi->judul,
                'deskripsi' => $materi->deskripsi,
                'url_youtube' => $materi->url_youtube,
                'file_materi' => $materi->file_materi,
                'file_url' => $materi->file_materi ? url("/api/file/materi/{$materi->id}") : null,
                'status' => $materi->status,
                'status_label' => $materi->status_label,
                'published_at' => $materi->published_at?->toIso8601String(),
                'tingkatan' => $materi->tingkatan ?? $materi->pengampuKelases->first()?->kelas?->tingkatan,
                'mapel' => [
                    'id' => $mapel?->id,
                    'nama_mapel' => $mapel?->nama_mapel,
                ],
                'kelas_terkait' => $kelases,
                'created_at' => $materi->created_at,
            ];
        })->values();

        return $this->successResponse($formatted);
    }

    /**
     * GURU: Opsi dropdown mata pelajaran dan kelas yang diampu untuk formulir tambah/edit materi.
     */
    public function guruOptions(Request $request)
    {
        $guruId = $request->user()?->guru?->id;
        if (!$guruId) {
            return $this->notFoundResponse('Profil guru tidak ditemukan.');
        }

        $pengampuKelases = PengampuKelas::with(['guruMapel.mapel', 'kelas'])
            ->currentPeriod()
            ->whereHas('guruMapel', function ($q) use ($guruId) {
                $q->where('guru_id', $guruId);
            })
            ->get();

        $mapels = $pengampuKelases->pluck('guruMapel.mapel')->filter()->unique('id')->values();

        $kelases = $pengampuKelases->map(function ($pk) {
            return [
                'pengampu_kelas_id' => $pk->id,
                'mapel_id' => $pk->guruMapel?->mapel_id,
                'kelas_id' => $pk->kelas?->id,
                'nama_kelas' => $pk->kelas?->nama_kelas,
                'tingkatan' => $pk->kelas?->tingkatan,
            ];
        })->values();

        // Data bertingkat (Mapel -> Tingkatan -> Kelas) seperti pada Web
        $mapelData = [];
        foreach ($pengampuKelases as $pk) {
            $mapel = $pk->guruMapel?->mapel;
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
        foreach ($mapelData as &$item) {
            ksort($item['tingkatans']);
            foreach ($item['tingkatans'] as &$kelasList) {
                usort($kelasList, fn ($a, $b) => strcmp($a['nama_kelas'], $b['nama_kelas']));
            }
            unset($kelasList);
        }
        unset($item);
        usort($mapelData, fn ($a, $b) => strcmp($a['nama'], $b['nama']));

        return $this->successResponse([
            'mapels' => $mapels,
            'kelases' => $kelases,
            'mapel_data' => array_values($mapelData),
        ]);
    }

    /**
     * GURU: Detail materi.
     */
    public function guruShow(Request $request, string $id_grub_materi)
    {
        $guruId = $request->user()?->guru?->id;
        if (!$guruId) {
            return $this->notFoundResponse('Profil guru tidak ditemukan.');
        }

        $materi = Materi::with(['guruMapel.mapel', 'pengampuKelases.guruMapel.mapel', 'pengampuKelases.kelas'])
            ->find($id_grub_materi);

        if (!$materi) {
            return $this->notFoundResponse('Materi tidak ditemukan.');
        }

        $ownerGuruId = $materi->guru_id
            ?? $materi->guruMapel?->guru_id
            ?? $materi->pengampuKelases->first()?->guruMapel?->guru_id;

        if ((int) $ownerGuruId !== (int) $guruId) {
            return $this->forbiddenResponse('Akses ditolak.');
        }

        $materi->sinkronisasiStatus();

        $mapel = $materi->guruMapel?->mapel ?? $materi->pengampuKelases->first()?->guruMapel?->mapel;
        $kelases = $materi->pengampuKelases->map(function ($pk) use ($materi) {
            return [
                'materi_id' => $materi->id,
                'pengampu_kelas_id' => $pk->id,
                'kelas_id' => $pk->kelas?->id,
                'nama_kelas' => $pk->kelas?->nama_kelas,
                'tingkatan' => $pk->kelas?->tingkatan,
            ];
        })->values();

        return $this->successResponse([
            'id' => $materi->id,
            'id_grub_materi' => (string) $materi->id,
            'judul' => $materi->judul,
            'deskripsi' => $materi->deskripsi,
            'url_youtube' => $materi->url_youtube,
            'file_materi' => $materi->file_materi,
            'file_url' => $materi->file_materi ? url("/api/file/materi/{$materi->id}") : null,
            'status' => $materi->status,
            'status_label' => $materi->status_label,
            'published_at' => $materi->published_at?->toIso8601String(),
            'tingkatan' => $materi->tingkatan ?? $materi->pengampuKelases->first()?->kelas?->tingkatan,
            'mapel' => [
                'id' => $mapel?->id,
                'nama_mapel' => $mapel?->nama_mapel,
            ],
            'kelas_terkait' => $kelases,
            'created_at' => $materi->created_at,
            'updated_at' => $materi->updated_at,
        ]);
    }

    /**
     * GURU: Tambah materi baru (mendukung status: draft, scheduled, published).
     */
    public function guruStore(Request $request)
    {
        $guruId = $request->user()?->guru?->id;
        if (!$guruId) {
            return $this->notFoundResponse('Profil guru tidak ditemukan.');
        }

        $request->merge([
            'status' => $request->input('status', 'published'),
        ]);

        $validator = Validator::make($request->all(), [
            'judul' => ['required', 'string', 'max:200'],
            'status' => ['required', 'in:draft,scheduled,published'],
            'published_at' => ['nullable', 'required_if:status,scheduled', 'date', 'after:now'],
            'mapel_id' => ['nullable', 'required_if:status,scheduled,published', 'integer', 'exists:mapels,id'],
            'tingkatan' => ['nullable', 'required_if:status,scheduled,published', 'in:7,8,9'],
            'pengampu_kelas_ids' => ['nullable', 'required_if:status,scheduled,published', 'array', 'min:1'],
            'pengampu_kelas_ids.*' => ['required', 'integer', 'distinct', 'exists:pengampu_kelas,id'],
            'deskripsi' => ['nullable', 'string', 'max:1000'],
            'file_materi' => ['nullable', 'required_if:status,scheduled,published', 'file', 'mimes:pdf,ppt,pptx', 'max:10240'],
            'url_youtube' => ['nullable', 'url', 'max:2048'],
        ], [
            'mapel_id.required_if' => 'Mata pelajaran wajib dipilih untuk materi yang diterbitkan atau dijadwalkan.',
            'tingkatan.required_if' => 'Tingkatan kelas wajib dipilih untuk materi yang diterbitkan atau dijadwalkan.',
            'file_materi.required_if' => 'File materi wajib diunggah (PDF/PPT/PPTX) untuk materi yang diterbitkan atau dijadwalkan.',
            'file_materi.mimes' => 'Format file harus PDF, PPT, atau PPTX.',
            'file_materi.max' => 'Ukuran file maksimal 10 MB.',
            'pengampu_kelas_ids.required_if' => 'Pilih minimal satu kelas sasaran.',
            'published_at.required_if' => 'Jadwal waktu peluncuran wajib diisi.',
            'published_at.after' => 'Jadwal waktu peluncuran harus berada di masa depan.',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors());
        }

        $validated = $validator->validated();
        $status = $validated['status'];
        $submittedKelasIds = $validated['pengampu_kelas_ids'] ?? [];
        $mapelId = $validated['mapel_id'] ?? null;
        $tingkatan = $validated['tingkatan'] ?? null;

        $validPengampus = collect();
        $validPengampuIds = [];

        if (!empty($submittedKelasIds)) {
            $validPengampus = PengampuKelas::with(['guruMapel.mapel', 'kelas'])
                ->currentPeriod()
                ->whereIn('id', $submittedKelasIds)
                ->whereHas('guruMapel', function ($q) use ($guruId, $mapelId) {
                    $q->where('guru_id', $guruId)
                        ->when($mapelId, fn ($sq) => $sq->where('mapel_id', $mapelId));
                })
                ->whereHas('kelas', function ($q) use ($tingkatan) {
                    $q->when($tingkatan, fn ($sq) => $sq->where('tingkatan', $tingkatan));
                })
                ->get();

            $validPengampuIds = $validPengampus->pluck('id')->toArray();

            if (count($validPengampuIds) !== count($submittedKelasIds)) {
                return $this->errorResponse('Terdapat kelas sasaran yang tidak valid atau bukan wewenang Anda.', 422);
            }
        }

        $judul = trim($validated['judul']);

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

                return $this->validationErrorResponse([
                    'judul' => ["Materi dengan judul \"{$judul}\" sudah ada pada kelas: {$namaKelasBentrok}."],
                ]);
            }
        }

        $guruMapelId = $validPengampus->first()?->guru_mapel_id
            ?? ($mapelId ? GuruMapel::where('guru_id', $guruId)->where('mapel_id', $mapelId)->value('id') : null);

        $path = $request->hasFile('file_materi')
            ? $request->file('file_materi')->store('materi_files', 'local')
            : null;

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
            if ($path && Storage::disk('local')->exists($path)) {
                Storage::disk('local')->delete($path);
            }
            throw $e;
        }

        if ($status === 'published' && $materi) {
            $materi->kirimNotifikasiRilis($validPengampus);
        }

        $msg = match ($status) {
            'draft' => 'Materi berhasil disimpan sebagai Draft.',
            'scheduled' => 'Materi berhasil dijadwalkan untuk rilis pada ' . Carbon::parse($publishedAt)->format('d M Y, H:i') . '.',
            default => 'Materi berhasil ditambahkan ke ' . count($validPengampuIds) . ' kelas.',
        };

        return $this->createdResponse([
            'id' => $materi->id,
            'id_grub_materi' => (string) $materi->id,
            'status' => $materi->status,
            'status_label' => $materi->status_label,
            'published_at' => $materi->published_at?->toIso8601String(),
            'file_url' => ($materi && $materi->file_materi) ? url("/api/file/materi/{$materi->id}") : null,
        ], $msg);
    }

    /**
     * GURU: Perbarui materi.
     */
    public function guruUpdate(Request $request, string $id_grub_materi)
    {
        $guruId = $request->user()?->guru?->id;
        if (!$guruId) {
            return $this->notFoundResponse('Profil guru tidak ditemukan.');
        }

        $materi = Materi::with(['guruMapel', 'pengampuKelases.guruMapel', 'pengampuKelases.kelas'])
            ->find($id_grub_materi);

        if (!$materi) {
            return $this->notFoundResponse('Materi tidak ditemukan.');
        }

        $ownerGuruId = $materi->guru_id
            ?? $materi->guruMapel?->guru_id
            ?? $materi->pengampuKelases->first()?->guruMapel?->guru_id;

        if ((int) $ownerGuruId !== (int) $guruId) {
            return $this->forbiddenResponse('Akses ditolak.');
        }

        $materi->sinkronisasiStatus();
        $wasPublished = $materi->isEffectivelyPublished();

        if ($wasPublished && in_array($request->input('status'), ['draft', 'scheduled'], true)) {
            return $this->errorResponse('Materi yang sudah diterbitkan tidak dapat dikembalikan ke Draft atau dijadwalkan ulang.', 422);
        }

        $targetStatus = $wasPublished ? 'published' : $request->input('status', $materi->status ?? 'published');
        $request->merge(['status' => $targetStatus]);

        $validator = Validator::make($request->all(), [
            'judul' => ['required', 'string', 'max:200'],
            'status' => ['required', 'in:draft,scheduled,published'],
            'published_at' => ['nullable', 'required_if:status,scheduled', 'date', 'after:now'],
            'mapel_id' => ['nullable', 'integer', 'exists:mapels,id'],
            'tingkatan' => ['nullable', 'in:7,8,9'],
            'pengampu_kelas_ids' => ['nullable', 'required_if:status,scheduled,published', 'array', 'min:1'],
            'pengampu_kelas_ids.*' => ['required', 'integer', 'distinct', 'exists:pengampu_kelas,id'],
            'deskripsi' => ['nullable', 'string', 'max:1000'],
            'file_materi' => [
                ($targetStatus !== 'draft' && empty($materi->file_materi)) ? 'required' : 'nullable',
                'file',
                'mimes:pdf,ppt,pptx',
                'max:10240',
            ],
            'url_youtube' => ['nullable', 'url', 'max:2048'],
        ], [
            'pengampu_kelas_ids.required_if' => 'Pilih minimal satu kelas sasaran.',
            'pengampu_kelas_ids.min' => 'Pilih minimal satu kelas sasaran.',
            'file_materi.required' => 'File materi wajib diunggah (PDF/PPT/PPTX) untuk materi yang diterbitkan atau dijadwalkan.',
            'published_at.required_if' => 'Jadwal waktu peluncuran wajib diisi.',
            'published_at.after' => 'Jadwal waktu peluncuran harus berada di masa depan.',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors());
        }

        $validated = $validator->validated();
        $submittedPengampuIds = $validated['pengampu_kelas_ids'] ?? [];

        $firstPk = $materi->pengampuKelases->first();
        $targetMapelId = $validated['mapel_id'] ?? $materi->guruMapel?->mapel_id ?? $firstPk?->guruMapel?->mapel_id;
        $targetTingkatan = $validated['tingkatan'] ?? $materi->tingkatan ?? $firstPk?->kelas?->tingkatan;

        $validPengampus = collect();
        $validPengampuIds = [];

        if (!empty($submittedPengampuIds)) {
            $existingAttachedIds = $materi->pengampuKelases->pluck('id')->all();
            $validPengampus = PengampuKelas::with(['guruMapel.mapel', 'kelas'])
                ->where(function ($periodQuery) use ($existingAttachedIds) {
                    $periodQuery->currentPeriod();
                    if (! empty($existingAttachedIds)) {
                        $periodQuery->orWhereIn('pengampu_kelas.id', $existingAttachedIds);
                    }
                })
                ->whereIn('id', $submittedPengampuIds)
                ->whereHas('guruMapel', function ($q) use ($guruId, $targetMapelId) {
                    $q->where('guru_id', $guruId)
                        ->when($targetMapelId, fn ($sq) => $sq->where('mapel_id', $targetMapelId));
                })
                ->whereHas('kelas', function ($q) use ($targetTingkatan) {
                    $q->when($targetTingkatan, fn ($sq) => $sq->where('tingkatan', $targetTingkatan));
                })
                ->get();

            $validPengampuIds = $validPengampus->pluck('id')->toArray();

            if (count($validPengampuIds) !== count($submittedPengampuIds)) {
                return $this->errorResponse('Terdapat kelas sasaran yang tidak valid atau bukan wewenang Anda.', 422);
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

                return $this->validationErrorResponse([
                    'judul' => ["Materi dengan judul \"{$judul}\" sudah ada pada kelas: {$namaKelasBentrok}."],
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
            ?? ($targetMapelId ? GuruMapel::where('guru_id', $guruId)->where('mapel_id', $targetMapelId)->value('id') : $materi->guru_mapel_id);

        $publishedAt = match ($targetStatus) {
            'published' => $wasPublished ? ($materi->published_at ?? now()) : now(),
            'scheduled' => Carbon::parse($validated['published_at']),
            default     => null,
        };

        try {
            DB::transaction(function () use ($validated, $materi, $judul, $guruId, $guruMapelId, $targetTingkatan, $targetStatus, $publishedAt, $validPengampuIds, $filePath) {
                $materi->update([
                    'guru_id' => $guruId,
                    'guru_mapel_id' => $guruMapelId,
                    'tingkatan' => $targetTingkatan,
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
            if ($newFilePath && Storage::disk('local')->exists($newFilePath)) {
                Storage::disk('local')->delete($newFilePath);
            }
            throw $e;
        }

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

        return $this->successResponse([
            'id' => $materi->id,
            'id_grub_materi' => (string) $materi->id,
            'status' => $materi->status,
            'status_label' => $materi->status_label,
            'published_at' => $materi->published_at?->toIso8601String(),
            'file_url' => $filePath ? url("/api/file/materi/{$materi->id}") : null,
        ], 'Materi berhasil diperbarui.');
    }

    /**
     * GURU: Aksi cepat Terbitkan Sekarang dari Draft / Scheduled.
     */
    public function guruPublish(Request $request, string $id_grub_materi)
    {
        $guruId = $request->user()?->guru?->id;
        if (!$guruId) {
            return $this->notFoundResponse('Profil guru tidak ditemukan.');
        }

        $materi = Materi::with(['guruMapel.mapel', 'pengampuKelases.guruMapel.mapel', 'pengampuKelases.kelas'])
            ->find($id_grub_materi);

        if (!$materi) {
            return $this->notFoundResponse('Materi tidak ditemukan.');
        }

        $ownerGuruId = $materi->guru_id
            ?? $materi->guruMapel?->guru_id
            ?? $materi->pengampuKelases->first()?->guruMapel?->guru_id;

        if ((int) $ownerGuruId !== (int) $guruId) {
            return $this->forbiddenResponse('Akses ditolak.');
        }

        if ($materi->isEffectivelyPublished()) {
            $materi->sinkronisasiStatus();
            return $this->successResponse([
                'id' => $materi->id,
                'status' => $materi->status,
            ], 'Materi sudah berstatus Terbit.');
        }

        if (empty($materi->file_materi) || $materi->pengampuKelases->isEmpty()) {
            return $this->errorResponse('Lengkapi berkas materi (PDF/PPT) dan pilih minimal satu kelas sasaran sebelum menerbitkan materi.', 422);
        }

        $materi->update([
            'status' => 'published',
            'published_at' => now(),
            'notifikasi_terkirim' => true,
        ]);

        $materi->kirimNotifikasiRilis($materi->pengampuKelases);

        return $this->successResponse([
            'id' => $materi->id,
            'id_grub_materi' => (string) $materi->id,
            'status' => $materi->status,
            'status_label' => $materi->status_label,
            'published_at' => $materi->published_at?->toIso8601String(),
        ], 'Materi berhasil diterbitkan.');
    }

    /**
     * GURU: Hapus materi.
     */
    public function guruDestroy(Request $request, string $id_grub_materi)
    {
        $guruId = $request->user()?->guru?->id;
        if (!$guruId) {
            return $this->notFoundResponse('Profil guru tidak ditemukan.');
        }

        $materi = Materi::with(['guruMapel', 'pengampuKelases.guruMapel'])
            ->find($id_grub_materi);

        if (!$materi) {
            return $this->notFoundResponse('Materi tidak ditemukan.');
        }

        $ownerGuruId = $materi->guru_id
            ?? $materi->guruMapel?->guru_id
            ?? $materi->pengampuKelases->first()?->guruMapel?->guru_id;

        if ((int) $ownerGuruId !== (int) $guruId) {
            return $this->forbiddenResponse('Akses ditolak.');
        }

        $filePath = $materi->file_materi;
        $materiId = $materi->id;

        $materi->delete();

        Notifikasi::where('tipe', 'materi_baru')
            ->where('data->id_grub_materi', (string) $materiId)
            ->delete();

        Materi::deletePhysicalFileIfUnused($filePath, $materiId);

        return $this->successResponse(null, 'Materi berhasil dihapus.');
    }

    /**
     * SISWA: Menampilkan daftar mapel materi untuk kelas siswa yang sedang login.
     */
    public function siswaIndex(Request $request)
    {
        $siswa = $request->user()?->siswa;
        $activePeriod = \App\Models\AcademicPeriod::current();
        $anggotaKelas = $siswa?->anggotaKelases()
            ?->where('academic_period_id', $activePeriod?->id)
            ->first();
        $kelas = $siswa?->kelas ?? $anggotaKelas?->kelas;
        $kelasId = $kelas?->id;

        if (!$kelasId) {
            return $this->notFoundResponse('Data kelas siswa tidak ditemukan.');
        }

        Materi::sinkronisasiTerjadwal();

        $daftarMapel = Mapel::forSiswa($siswa)->whereHas('pengampuKelases', function ($q) use ($kelasId) {
            $q->currentPeriod()->where('kelas_id', $kelasId);
        })
        ->with(['pengampuKelases' => function ($q) use ($kelasId) {
            $q->currentPeriod()->where('kelas_id', $kelasId)->with([
                'guruMapel.guru',
                'materis' => function ($mq) {
                    $mq->published();
                },
                'quizzes' => function ($qq) {
                    $qq->where('status', 'published');
                },
            ]);
        }])
        ->get()
        ->map(function ($mapel) {
            $materisCount = $mapel->pengampuKelases->flatMap->materis->unique('id')->count();

            $kuisCount = $mapel->pengampuKelases->sum(function ($pk) {
                return $pk->quizzes->count();
            });

            $guruPengampu = $mapel->pengampuKelases->map(function ($pk) {
                return $pk->guruMapel?->guru?->nama;
            })->filter()->unique()->values();

            return [
                'id' => $mapel->id,
                'nama_mapel' => $mapel->nama_mapel,
                'asset' => (int) ($mapel->asset ?? 0),
                'total_materi' => $materisCount,
                'total_kuis' => $kuisCount,
                'guru' => $guruPengampu,
            ];
        });

        return $this->successResponse($daftarMapel);
    }

    /**
     * SISWA: Menampilkan daftar materi, tugas, dan ujian di dalam suatu mapel untuk siswa.
     */
    public function siswaShow(Request $request, $mapelId)
    {
        $siswa = $request->user()?->siswa;
        $activePeriod = \App\Models\AcademicPeriod::current();
        $anggotaKelas = $siswa?->anggotaKelases()
            ?->with('academicPeriod')
            ->where('academic_period_id', $activePeriod->id)
            ->first();
        $kelas = $siswa?->kelas ?? $anggotaKelas?->kelas;
        $kelasId = $kelas?->id;

        if (!$kelasId) {
            return $this->notFoundResponse('Data kelas siswa tidak ditemukan.');
        }

        Materi::sinkronisasiTerjadwal();

        $tahunAjaran = $anggotaKelas?->academicPeriod?->tahun_ajaran ?? $activePeriod->tahun_ajaran;
        $semester = ucfirst($anggotaKelas?->academicPeriod?->semester ?? $activePeriod->semester);

        $mapel = Mapel::with(['guruMapels.guru', 'pengampuKelases.guruMapel.guru'])->find($mapelId);

        if (!$mapel) {
            return $this->notFoundResponse('Mata pelajaran tidak ditemukan.');
        }

        if (!$mapel->isAccessibleBySiswa($siswa)) {
            return $this->forbiddenResponse('Mata pelajaran ini tidak sesuai dengan agama Anda.');
        }

        $hasMapelInKelas = $mapel->pengampuKelases()->currentPeriod()->where('kelas_id', $kelasId)->exists();
        if (!$hasMapelInKelas) {
            return $this->forbiddenResponse('Mata pelajaran ini tidak tersedia untuk kelas Anda.');
        }

        $materis = Materi::published()
            ->with(['guru', 'guruMapel.guru', 'pengampuKelases.guruMapel.guru'])
            ->whereHas('pengampuKelases', function ($q) use ($kelasId, $mapelId) {
                $q->currentPeriod()
                    ->where('kelas_id', $kelasId)
                    ->whereHas('guruMapel', function ($gq) use ($mapelId) {
                        $gq->where('mapel_id', $mapelId);
                    });
            })
            ->latest()
            ->get()
            ->map(function (Materi $item) {
                $guruNama = $item->guru?->nama
                    ?? $item->guruMapel?->guru?->nama
                    ?? $item->pengampuKelases->first()?->guruMapel?->guru?->nama;

                return [
                    'id' => $item->id,
                    'id_grub_materi' => (string) $item->id,
                    'judul' => $item->judul,
                    'deskripsi' => $item->deskripsi,
                    'url_youtube' => $item->url_youtube,
                    'file_materi' => $item->file_materi,
                    'file_url' => $item->file_materi ? url("/api/file/materi/{$item->id}") : null,
                    'guru' => $guruNama,
                    'created_at' => $item->created_at,
                ];
            });

        // Tugas pada mapel ini
        $tugases = \App\Models\Tugas::with([
            'pengampuKelas.guruMapel.guru',
            'nilais' => function ($q) use ($siswa) {
                if ($siswa) {
                    $q->where('siswa_id', $siswa->id);
                }
            },
        ])
            ->whereHas('pengampuKelas', function ($q) use ($kelasId, $mapelId) {
                $q->currentPeriod()
                    ->where('kelas_id', $kelasId)
                    ->whereHas('guruMapel', fn ($gq) => $gq->where('mapel_id', $mapelId));
            })
            ->latest('deadline')
            ->get()
            ->map(function ($t) {
                $nilai = $t->nilais->first();
                return [
                    'id' => $t->id,
                    'judul' => $t->judul,
                    'deskripsi' => $t->deskripsi,
                    'tipe' => $t->tipe,
                    'deadline' => $t->deadline,
                    'file_url' => $t->file_lampiran ? url("/api/file/tugas/{$t->id}") : null,
                    'guru' => $t->pengampuKelas?->guruMapel?->guru?->nama,
                    'is_submitted' => $nilai !== null,
                    'nilai' => $nilai?->nilai,
                    'status' => $nilai?->status,
                ];
            });

        // Selaraskan statistik banner mobile dengan halaman detail mapel web:
        // hanya nilai tugas yang telah diberikan guru yang dihitung.
        $totalTugas = $tugases->count();
        $tugasSelesai = $tugases->where('is_submitted', true)->count();
        $nilaiTugasDinilai = $tugases
            ->pluck('nilai')
            ->filter(fn ($nilai) => $nilai !== null)
            ->map(fn ($nilai) => (float) $nilai);
        $jumlahTugasDinilai = $nilaiTugasDinilai->count();

        // Ujian pada mapel ini (selaras dengan UjianController@siswaIndex)
        $siswaId = $siswa?->id;
        $ujians = \App\Models\Ujian::with([
            'pengampuKelas.guruMapel.guru',
            'pengampuKelas.guruMapel.mapel',
            'pengampuKelas.kelas',
            'seleksiUjians' => function ($q) use ($siswaId) {
                if ($siswaId) {
                    $q->where('siswa_id', $siswaId);
                }
            },
            'seleksiUjians.nilais',
        ])
            ->withCount('soals')
            ->whereIn('status', ['scheduled', 'published', 'completed'])
            ->whereHas('pengampuKelas', function ($q) use ($kelasId, $mapelId) {
                $q->currentPeriod()
                    ->where('kelas_id', $kelasId)
                    ->whereHas('guruMapel', fn ($gq) => $gq->where('mapel_id', $mapelId));
            })
            ->latest('waktu_mulai')
            ->get()
            ->filter(function ($u) use ($siswaId) {
                $pesertaKhusus = is_array($u->peserta_khusus)
                    ? array_map('intval', $u->peserta_khusus)
                    : [];

                if (in_array($u->jenis_ujian, ['remidi', 'susulan'], true) || !empty($pesertaKhusus)) {
                    return $siswaId && in_array((int) $siswaId, $pesertaKhusus, true);
                }

                return true;
            })
            ->values()
            ->map(function ($u) use ($mapel, $kelas) {
                $u->sinkronisasiStatus();
                $sesi = $u->seleksiUjians->first();
                $nilai = $sesi?->nilais?->first();
                $sudahDikerjakan = $nilai !== null || ($sesi && $sesi->status === 'selesai');
                $skorTampil = $nilai?->nilai ?? ($sesi && $sesi->status === 'selesai' ? $sesi->nilai_akhir : null);

                return [
                    'id' => $u->id,
                    'judul' => $u->judul,
                    'kisi_kisi' => $u->kisi_kisi,
                    'jenis_ujian' => $u->jenis_ujian ?? 'reguler',
                    'durasi_menit' => (int) ($u->durasi_menit ?? 60),
                    'total_soal' => (int) ($u->soals_count ?? 0),
                    'kkm' => (float) ($u->kkm ?? 75),
                    'tampilkan_nilai' => (bool) $u->tampilkan_nilai,
                    'sesi' => (int) ($u->sesi ?? 1),
                    'status' => $u->status,
                    'status_label' => $u->status_label,
                    'waktu_mulai' => $u->waktu_mulai?->toIso8601String(),
                    'waktu_mulai_sesi' => $u->waktu_mulai_sesi?->toIso8601String(),
                    'deadline' => $u->deadline?->toIso8601String(),
                    'mapel' => $u->pengampuKelas?->guruMapel?->mapel?->nama_mapel ?? $mapel->nama_mapel,
                    'kelas' => $u->pengampuKelas?->kelas?->nama_kelas ?? $kelas?->nama_kelas,
                    'guru' => $u->pengampuKelas?->guruMapel?->guru?->nama,
                    'sudah_mulai' => $sesi !== null,
                    'sudah_dikerjakan' => $sudahDikerjakan,
                    'status_sesi' => $sesi?->status,
                    'waktu_selesai' => $sesi?->waktu_selesai,
                    'nilai' => $u->tampilkan_nilai ? $skorTampil : null,
                    'nilai_siswa' => $u->tampilkan_nilai ? $skorTampil : null,
                ];
            });

        return $this->successResponse([
            'mapel' => [
                'id' => $mapel->id,
                'nama_mapel' => $mapel->nama_mapel,
                'tipe_mapel' => $mapel->tipe_mapel,
                'asset' => (int) ($mapel->asset ?? 0),
                'nama_kelas' => $kelas?->nama_kelas,
                'tingkatan' => $kelas?->tingkatan,
                'semester' => $semester,
                'tahun_ajaran' => $tahunAjaran,
            ],
            'materis' => $materis,
            'tugases' => $tugases,
            'ujians' => $ujians,
            'statistik_tugas' => [
                'total_tugas' => $totalTugas,
                'tugas_selesai' => $tugasSelesai,
                'persen_tugas' => $totalTugas > 0
                    ? (int) round(($tugasSelesai / $totalTugas) * 100)
                    : 0,
                'jumlah_tugas_dinilai' => $jumlahTugasDinilai,
                'rata_rata_nilai_tugas' => $jumlahTugasDinilai > 0
                    ? round($nilaiTugasDinilai->avg(), 1)
                    : null,
            ],
        ]);
    }
}
