<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Quiz extends Model
{
    use HasFactory;

    protected $table = 'quizzes';

    protected $fillable = [
        'id_grup_kuis',
        'judul',
        'deskripsi',
        'status',
        'asset',
        'kesulitan_aktif',
        'waktu_mulai',
        'waktu_selesai',
        'acak_jawaban',
        'level',
        'kesulitan',
        'pengampu_kelas_id',
    ];

    protected function casts(): array
    {
        return [
            'asset' => 'integer',
            'kesulitan_aktif' => 'array',
            'waktu_mulai' => 'datetime',
            'waktu_selesai' => 'datetime',
            'acak_jawaban' => 'boolean',
        ];
    }

    public const KESULITAN_LIST = ['Mudah', 'Sedang', 'Sulit'];
    public const LEVEL_LIST = ['Level 1', 'Level 2', 'Level 3', 'Level 4', 'Level 5'];
    public const MAX_LEVEL = 5;
    public const MAX_SOAL = 5;

    protected static function booted(): void
    {
        static::created(function (Quiz $quiz): void {
            if ($quiz->pengampu_kelas_id) {
                $quiz->pengampuKelases()->syncWithoutDetaching([(int) $quiz->pengampu_kelas_id]);
            }
        });

        static::updated(function (Quiz $quiz): void {
            if ($quiz->wasChanged('pengampu_kelas_id')) {
                $oldPengampuId = $quiz->getOriginal('pengampu_kelas_id');
                if ($oldPengampuId) {
                    $quiz->pengampuKelases()->detach([(int) $oldPengampuId]);
                }
                if ($quiz->pengampu_kelas_id) {
                    $quiz->pengampuKelases()->syncWithoutDetaching([(int) $quiz->pengampu_kelas_id]);
                }
            }
        });
    }

    public function pengampuKelas()
    {
        return $this->belongsTo(PengampuKelas::class, 'pengampu_kelas_id');
    }

    /**
     * Kelas sasaran kuis. Relasi ini mendukung satu kuis dibagikan ke banyak
     * kelas tanpa membuat salinan data kuis.
     */
    public function pengampuKelases()
    {
        return $this->belongsToMany(
            PengampuKelas::class,
            'quiz_pengampu_kelas',
            'quiz_id',
            'pengampu_kelas_id'
        )->withTimestamps();
    }

    public function getGuruMapelAttribute()
    {
        return $this->pengampuKelas?->guruMapel;
    }

    /**
     * Daftar opsi scene (`QuizScenePreset`) yang tersedia untuk kuis ini berdasarkan `mapel->asset` (Opsi A).
     */
    public function getAvailableScenesAttribute(): array
    {
        $mapel = $this->pengampuKelas?->guruMapel?->mapel;
        return $mapel?->planet_scenes ?? Mapel::PLANET_ASSET_OPTIONS[0]['scenes'];
    }

    /**
     * Nama label scene (`QuizScenePreset`) yang sedang dipilih pada kuis ini.
     */
    public function getSceneLabelAttribute(): string
    {
        $scenes = $this->available_scenes;
        $idx = (int) ($this->asset ?? 0);
        if (isset($scenes[$idx])) {
            return $scenes[$idx];
        }
        $count = count($scenes);
        $safeIdx = $count > 0 ? ($idx % $count) : 0;
        return $scenes[$safeIdx] ?? 'Scene 1 (Default)';
    }

    public function soals()
    {
        return $this->hasMany(Soal::class, 'quiz_id');
    }

    public function nilais()
    {
        return $this->hasMany(Nilai::class, 'quiz_id');
    }

    /**
     * Mengambil daftar tingkat kesulitan (Arc) yang aktif pada kuis ini.
     * Default: ['Mudah', 'Sedang', 'Sulit'].
     */
    public function getKesulitanAktifArrayAttribute(): array
    {
        $aktif = $this->kesulitan_aktif;
        if (is_array($aktif) && count($aktif) > 0) {
            return array_values(array_intersect(self::KESULITAN_LIST, $aktif));
        }
        return self::KESULITAN_LIST;
    }

    /**
     * Query soal untuk arc (kesulitan) dan level tertentu.
     */
    public function soalsFor(string $kesulitan, string $level)
    {
        return $this->soals()
            ->where(function ($q) use ($kesulitan, $level) {
                $q->where('kesulitan', $kesulitan)
                  ->where('level', $level);
            });
    }

    /**
     * Hitung butir soal pada arc dan level tertentu.
     */
    public function countSoalsFor(string $kesulitan, string $level): int
    {
        return $this->soalsFor($kesulitan, $level)->count();
    }

    /**
     * Apakah masih bisa menambah soal di arc & level ini (Maksimal 5 soal).
     */
    public function canAddSoalFor(string $kesulitan, string $level): bool
    {
        return $this->countSoalsFor($kesulitan, $level) < self::MAX_SOAL;
    }

    /**
     * Hitung sisa slot butir soal yang masih bisa dibuat di level ini.
     */
    public function sisaSlotSoalFor(string $kesulitan, string $level): int
    {
        return max(0, self::MAX_SOAL - $this->countSoalsFor($kesulitan, $level));
    }

    /**
     * Helper status draf / published.
     */
    public function isDraft(): bool
    {
        return ($this->status ?? 'draft') === 'draft';
    }

    public function isPublished(): bool
    {
        return ($this->status ?? 'draft') === 'published';
    }

    /**
     * Cek apakah sudah ada siswa yang mengerjakan atau menyelesaikan kuis ini.
     */
    public function hasStudentActivity(): bool
    {
        if ($this->nilais()->exists()) {
            return true;
        }

        $soalIds = $this->soals()->pluck('id');
        if ($soalIds->isEmpty()) {
            return false;
        }

        return Menjawab::whereIn('soal_id', $soalIds)->exists();
    }

    /**
     * Cek apakah kuis sudah memasuki waktu mulai.
     */
    public function isStarted(): bool
    {
        return !$this->waktu_mulai || now()->greaterThanOrEqualTo($this->waktu_mulai);
    }

    /**
     * Cek apakah kuis telah melewati waktu selesai.
     */
    public function isEnded(): bool
    {
        return $this->waktu_selesai && now()->greaterThan($this->waktu_selesai);
    }

    /**
     * Cek apakah kuis sedang dalam rentang jadwal aktif.
     */
    public function isScheduleActive(): bool
    {
        return $this->isStarted() && !$this->isEnded();
    }

    /**
     * Informasi status jadwal kuis saat ini.
     */
    public function getScheduleInfoAttribute(): array
    {
        if (!$this->waktu_mulai && !$this->waktu_selesai) {
            return [
                'status'      => 'fleksibel',
                'label'       => 'Jadwal Fleksibel',
                'badge'       => 'bg-slate-100 text-slate-700 border-slate-200',
                'badge_class' => 'bg-slate-100 text-slate-700 border-slate-200',
                'dot'         => 'bg-slate-400',
                'description' => 'Kuis dapat dikerjakan kapan saja',
            ];
        }

        if ($this->waktu_mulai && now()->lessThan($this->waktu_mulai)) {
            return [
                'status'      => 'upcoming',
                'label'       => 'Belum Dimulai',
                'badge'       => 'bg-amber-50 text-amber-700 border-amber-200',
                'badge_class' => 'bg-amber-50 text-amber-700 border-amber-200',
                'dot'         => 'bg-amber-500',
                'description' => 'Kuis belum dapat dikerjakan siswa hingga waktu mulai tercapai',
            ];
        }

        if ($this->waktu_selesai && now()->greaterThan($this->waktu_selesai)) {
            return [
                'status'      => 'expired',
                'label'       => 'Sudah Berakhir',
                'badge'       => 'bg-rose-50 text-rose-700 border-rose-200',
                'badge_class' => 'bg-rose-50 text-rose-700 border-rose-200',
                'dot'         => 'bg-rose-500',
                'description' => 'Batas waktu pengerjaan kuis telah berakhir',
            ];
        }

        return [
            'status'      => 'active',
            'label'       => 'Sedang Berlangsung',
            'badge'       => 'bg-emerald-50 text-emerald-700 border-emerald-200',
            'badge_class' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
            'dot'         => 'bg-emerald-500',
            'description' => 'Kuis sedang aktif dan dapat dikerjakan',
        ];
    }

    /**
     * Hitung faktor bobot berdasarkan tingkat kesulitan (Arc).
     * Mudah = 1, Sedang = 2, Sulit = 3.
     */
    public static function getFaktorKesulitan(?string $kesulitan): int
    {
        $k = ucfirst(strtolower(trim((string) $kesulitan)));
        return match ($k) {
            'Sulit'  => 3,
            'Sedang' => 2,
            default  => 1,
        };
    }

    /**
     * Rekalkulasi bobot semua butir soal kuis secara otomatis oleh sistem.
     * Bobot ditentukan sistem (bukan guru) berdasarkan jumlah semua soal dan tingkat kesulitan:
     * - Total bobot seluruh soal dalam kuis = 100.
     * - Tiap soal berbobot proporsional terhadap faktor kesulitannya:
     *   Bobot = (Faktor Kesulitan / Total Faktor Kesulitan) * 100.
     */
    public function sinkronisasiBobotSoal(): void
    {
        $soals = $this->soals()->get();
        $totalSoal = $soals->count();

        if ($totalSoal === 0) {
            return;
        }

        $totalFaktor = 0;
        foreach ($soals as $soal) {
            $totalFaktor += self::getFaktorKesulitan($soal->kesulitan);
        }

        if ($totalFaktor <= 0) {
            $totalFaktor = $totalSoal;
        }

        $akumulasi = 0.0;
        $totalItems = $soals->count();

        foreach ($soals as $index => $soal) {
            $faktor = self::getFaktorKesulitan($soal->kesulitan);
            if ($index === $totalItems - 1) {
                // Pastikan total akhir tepat 100.00 untuk menghindari selisih pembulatan desimal
                $bobot = max(0.01, round(100.00 - $akumulasi, 2));
            } else {
                $bobot = round(($faktor / $totalFaktor) * 100, 2);
                $akumulasi += $bobot;
            }

            if (abs((float) $soal->bobot - (float) $bobot) > 0.001) {
                $soal->bobot = $bobot;
                $soal->saveQuietly();
            }
        }
    }

    /**
     * Hitung jumlah bintang (1..3) penanda nilai pada kuis / peta petualangan.
     * Aturan:
     * - Nilai > 67: 3 Bintang (⭐⭐⭐)
     * - Nilai 34..67: 2 Bintang (⭐⭐)
     * - Nilai 1..33: 1 Bintang (⭐)
     * - Nilai 0: 0 Bintang
     */
    public static function hitungBintang(float $nilai): int
    {
        if ($nilai > 67.0) {
            return 3;
        }
        if ($nilai >= 34.0) {
            return 2;
        }
        if ($nilai > 0.0) {
            return 1;
        }
        return 0;
    }
}
