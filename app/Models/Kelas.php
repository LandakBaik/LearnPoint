<?php

namespace App\Models;

use Database\Factories\KelasFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Schema;

class Kelas extends Model
{
    /** @use HasFactory<KelasFactory> */
    use HasFactory;

    protected $table = 'kelases';

    /**
     * Flag internal untuk mencegah loop sinkronisasi saat pergantian periode aktif.
     */
    public static bool $skipPeriodSync = false;

    protected $fillable = [
        'nama_kelas',
        'tingkatan',
        'guru_id',
        'jadwal',
    ];

    protected static function booted(): void
    {
        static::saved(function (Kelas $kelas) {
            if (static::$skipPeriodSync) {
                return;
            }

            if (!Schema::hasTable('kelas_periods') || !Schema::hasTable('academic_periods')) {
                return;
            }

            $periodId = AcademicPeriod::currentId();
            if (!$periodId) {
                return;
            }

            if ($kelas->guru_id === null && empty($kelas->jadwal)) {
                KelasPeriod::where('kelas_id', $kelas->id)
                    ->where('academic_period_id', $periodId)
                    ->update([
                        'guru_id' => null,
                        'jadwal'  => null,
                    ]);
                return;
            }

            KelasPeriod::updateOrCreate(
                [
                    'kelas_id'           => $kelas->id,
                    'academic_period_id' => $periodId,
                ],
                [
                    'guru_id' => $kelas->guru_id,
                    'jadwal'  => $kelas->jadwal,
                ]
            );
        });
    }

    public function guru(): BelongsTo
    {
        return $this->belongsTo(Guru::class, 'guru_id');
    }

    public function kelasPeriods(): HasMany
    {
        return $this->hasMany(KelasPeriod::class, 'kelas_id');
    }

    public function currentKelasPeriod(): HasOne
    {
        return $this->hasOne(KelasPeriod::class, 'kelas_id')
            ->where('academic_period_id', AcademicPeriod::currentId());
    }

    public function periodSetting(?int $periodId = null): ?KelasPeriod
    {
        $targetPeriodId = $periodId ?? AcademicPeriod::currentId();
        if (!$targetPeriodId) {
            return null;
        }

        return $this->kelasPeriods()->where('academic_period_id', $targetPeriodId)->first();
    }

    /**
     * Ambil Wali Kelas untuk periode akademik tertentu berdasarkan riwayat kelas_periods.
     * Fallback ke relasi kelases.guru hanya jika periode target adalah periode aktif dan belum ada baris kelas_periods.
     */
    public function waliKelasForPeriod(?int $periodId = null): ?Guru
    {
        $activePeriodId = Schema::hasTable('academic_periods') ? AcademicPeriod::currentId() : null;
        $targetPeriodId = $periodId ?? $activePeriodId;

        if (!$targetPeriodId) {
            return $this->guru;
        }

        $isTargetActive = $activePeriodId !== null && (int) $targetPeriodId === (int) $activePeriodId;

        if (Schema::hasTable('kelas_periods')) {
            $kp = $this->relationLoaded('kelasPeriods')
                ? $this->kelasPeriods->firstWhere('academic_period_id', (int) $targetPeriodId)
                : $this->kelasPeriods()->where('academic_period_id', $targetPeriodId)->first();

            if ($kp !== null) {
                return $kp->guru_id ? Guru::find($kp->guru_id) : null;
            }
        }

        return $isTargetActive ? $this->guru : null;
    }

    public function siswas(): BelongsToMany
    {
        return $this->belongsToMany(Siswa::class, 'anggota_kelases', 'kelas_id', 'siswa_id')
            ->withPivot(['academic_period_id']);
    }

    public function anggotaKelases(): HasMany
    {
        return $this->hasMany(AnggotaKelas::class, 'kelas_id');
    }

    public function pengampuKelases(): HasMany
    {
        return $this->hasMany(PengampuKelas::class, 'kelas_id');
    }

    /**
     * Get the current active schedule image URL for this class
     */
    public function getJadwalUrlAttribute(): ?string
    {
        return $this->jadwal ? asset('storage/' . $this->jadwal) : null;
    }
}
