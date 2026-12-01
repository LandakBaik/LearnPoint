<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicPeriod;
use App\Models\Guru;
use App\Models\GuruMapel;
use App\Models\GuruMapelPeriod;
use App\Models\Kelas;
use App\Models\KelasPeriod;
use App\Models\Mapel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class JadwalController extends Controller
{
    /**
     * Halaman Pengelolaan Jadwal untuk Admin/Operator.
     */
    public function adminIndex(Request $request)
    {
        // 1. Data Jadwal Kelas
        $kelases = Kelas::with(['guru', 'siswas', 'anggotaKelases'])
            ->latest()
            ->get();

        // 2. Data Jadwal Guru (dari GuruMapel aktif periode berjalan atau yang sudah memiliki jadwal)
        $gurus = Guru::with([
            'guruMapels' => function ($q) {
                $q->where(function ($sub) {
                    $sub->whereHas('pengampuKelases', fn ($pk) => $pk->currentPeriod())
                        ->orWhereNotNull('jadwal');
                })->with([
                    'mapel',
                    'pengampuKelases' => fn ($pk) => $pk->currentPeriod()->with('kelas'),
                ]);
            }
        ])->latest()->get();

        $mapels = Mapel::orderBy('nama_mapel')->get();

        $activeTab = $request->query('tab', 'kelas');

        return view('admin.kelola_jadwal.index', compact('kelases', 'gurus', 'mapels', 'activeTab'));
    }

    /**
     * Upload/Ganti Foto Jadwal Kelas.
     */
    public function uploadJadwalKelas(Request $request)
    {
        $request->validate([
            'kelas_id'    => 'required|exists:kelases,id',
            'foto_jadwal' => 'required|image|mimes:jpeg,png,jpg,webp|max:3072',
        ], [
            'kelas_id.required'    => 'Kelas tujuan harus dipilih.',
            'kelas_id.exists'      => 'Kelas yang dipilih tidak ditemukan dalam sistem.',
            'foto_jadwal.required' => 'File foto jadwal wajib dipilih.',
            'foto_jadwal.image'    => 'File yang diunggah harus berupa file gambar/foto.',
            'foto_jadwal.mimes'    => 'Format foto harus berupa JPG, JPEG, PNG, atau WEBP.',
            'foto_jadwal.max'      => 'Ukuran foto jadwal melebihi kapasitas maksimum 3 MB (3.072 KB). Silakan kompres atau pilih foto yang lebih kecil.',
        ]);

        $kelas = Kelas::findOrFail($request->kelas_id);

        // Upload file baru
        $path = $request->file('foto_jadwal')->store('jadwal/kelas', 'public');

        // Hapus file lama hanya jika tidak lagi dipakai oleh arsip periode akademik lain
        $oldPath = $kelas->jadwal;
        $activePeriodId = AcademicPeriod::currentId();
        $usedByOtherPeriod = $oldPath
            ? KelasPeriod::where('jadwal', $oldPath)
                ->where('academic_period_id', '!=', $activePeriodId)
                ->exists()
            : false;

        if ($oldPath && !$usedByOtherPeriod && Storage::disk('public')->exists($oldPath)) {
            Storage::disk('public')->delete($oldPath);
        }

        // Simpan ke kelases (otomatis tersinkron ke kelas_periods untuk periode aktif)
        $kelas->update(['jadwal' => $path]);

        return redirect()->route('admin.jadwal.index', ['tab' => 'kelas'])
            ->with('success', "Foto jadwal untuk kelas {$kelas->nama_kelas} berhasil diunggah!");
    }

    /**
     * Upload/Ganti Foto Jadwal Guru (Spesifik per Mata Pelajaran).
     */
    public function uploadJadwalGuru(Request $request)
    {
        $request->validate([
            'guru_id'           => 'required|exists:gurus,id',
            'guru_mapel_id'     => 'nullable',
            'mapel_id'          => 'nullable|exists:mapels,id',
            'foto_jadwal'       => 'required|image|mimes:jpeg,png,jpg,webp|max:3072',
        ], [
            'guru_id.required'     => 'Data guru tidak valid.',
            'guru_id.exists'       => 'Data guru tidak ditemukan dalam sistem.',
            'mapel_id.exists'      => 'Mata pelajaran yang dipilih tidak valid.',
            'foto_jadwal.required' => 'File foto jadwal mengajar wajib dipilih.',
            'foto_jadwal.image'    => 'File yang diunggah harus berupa file gambar/foto.',
            'foto_jadwal.mimes'    => 'Format foto harus berupa JPG, JPEG, PNG, atau WEBP.',
            'foto_jadwal.max'      => 'Ukuran foto jadwal melebihi kapasitas maksimum 3 MB (3.072 KB). Silakan kompres atau pilih foto yang lebih kecil.',
        ]);

        $guru = Guru::findOrFail($request->guru_id);
        $path = $request->file('foto_jadwal')->store('jadwal/guru', 'public');

        // 1. Jika dipilih guru_mapel_id spesifik (ID numerik valid)
        if ($request->filled('guru_mapel_id') && is_numeric($request->guru_mapel_id) && (int)$request->guru_mapel_id > 0) {
            $guruMapel = GuruMapel::where('guru_id', $guru->id)->findOrFail($request->guru_mapel_id);
            $this->deleteOldGuruJadwalIfUnused($guruMapel->jadwal);
            $guruMapel->update(['jadwal' => $path]);
            $mapelName = $guruMapel->mapel->nama_mapel ?? 'Mata Pelajaran';
            $message = "Foto jadwal mata pelajaran {$mapelName} untuk Guru {$guru->nama} berhasil diunggah!";
        }
        // 2. Jika dipilih opsi tambah mapel baru (mapel_id dikirim)
        elseif ($request->filled('mapel_id')) {
            $guruMapel = GuruMapel::firstOrCreate(
                ['guru_id' => $guru->id, 'mapel_id' => $request->mapel_id]
            );
            $this->deleteOldGuruJadwalIfUnused($guruMapel->jadwal);
            $guruMapel->update(['jadwal' => $path]);
            $mapelName = $guruMapel->mapel->nama_mapel ?? 'Mata Pelajaran';
            $message = "Foto jadwal mata pelajaran {$mapelName} untuk Guru {$guru->nama} berhasil diunggah!";
        }
        // 3. Fallback jika tidak memilih spesifik (hanya izinkan bila guru punya tepat 1 mapel aktif)
        else {
            $activeGuruMapels = $guru->guruMapels()
                ->whereHas('pengampuKelases', fn ($pk) => $pk->currentPeriod())
                ->get();

            if ($activeGuruMapels->count() !== 1) {
                if (Storage::disk('public')->exists($path)) {
                    Storage::disk('public')->delete($path);
                }

                return back()->withInput()->withErrors([
                    'mapel_id' => 'Silakan pilih mata pelajaran yang akan diunggah jadwalnya.',
                ]);
            }

            $firstGm = $activeGuruMapels->first();
            $this->deleteOldGuruJadwalIfUnused($firstGm->jadwal);
            $firstGm->update(['jadwal' => $path]);
            $mapelName = $firstGm->mapel->nama_mapel ?? 'Mata Pelajaran';
            $message = "Foto jadwal mata pelajaran {$mapelName} untuk Guru {$guru->nama} berhasil diunggah!";
        }

        return redirect()->route('admin.jadwal.index', ['tab' => 'guru'])
            ->with('success', $message);
    }

    /**
     * Hapus Foto Jadwal Kelas.
     */
    public function destroyJadwalKelas(Kelas $kelas)
    {
        $oldPath = $kelas->jadwal;
        $activePeriodId = AcademicPeriod::currentId();
        $usedByOtherPeriod = $oldPath
            ? KelasPeriod::where('jadwal', $oldPath)
                ->where('academic_period_id', '!=', $activePeriodId)
                ->exists()
            : false;

        if ($oldPath && !$usedByOtherPeriod && Storage::disk('public')->exists($oldPath)) {
            Storage::disk('public')->delete($oldPath);
        }

        $kelas->update(['jadwal' => null]);

        return redirect()->route('admin.jadwal.index', ['tab' => 'kelas'])
            ->with('success', "Foto jadwal kelas {$kelas->nama_kelas} berhasil dihapus!");
    }

    /**
     * Hapus Foto Jadwal Guru (Berdasarkan GuruMapel secara eksplisit untuk menghindari tabrakan ID).
     */
    public function destroyJadwalGuru(GuruMapel $guruMapel)
    {
        $this->deleteOldGuruJadwalIfUnused($guruMapel->jadwal);

        $guruMapel->update(['jadwal' => null]);
        $mapelName = $guruMapel->mapel->nama_mapel ?? 'Mata Pelajaran';

        return redirect()->route('admin.jadwal.index', ['tab' => 'guru'])
            ->with('success', "Foto jadwal mapel {$mapelName} berhasil dihapus!");
    }

    /**
     * Hapus file fisik foto jadwal guru hanya bila tidak dirujuk oleh arsip periode akademik lain.
     */
    protected function deleteOldGuruJadwalIfUnused(?string $oldPath): void
    {
        if (!$oldPath) {
            return;
        }

        $activePeriodId = AcademicPeriod::currentId();
        $usedByOtherPeriod = Schema::hasTable('guru_mapel_periods')
            ? GuruMapelPeriod::where('jadwal', $oldPath)
                ->where('academic_period_id', '!=', $activePeriodId)
                ->exists()
            : false;

        if (!$usedByOtherPeriod && Storage::disk('public')->exists($oldPath)) {
            Storage::disk('public')->delete($oldPath);
        }
    }
}

