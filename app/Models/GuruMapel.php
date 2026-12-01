<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Schema;

class GuruMapel extends Model
{
    use HasFactory;

    protected $table = 'guru_mapels';

    /**
     * Flag internal untuk mencegah loop sinkronisasi saat pergantian periode aktif.
     */
    public static bool $skipPeriodSync = false;

    protected $fillable = [
        'guru_id',
        'mapel_id',
        'jadwal',
    ];

    protected static function booted(): void
    {
        static::saved(function (GuruMapel $gm) {
            if (static::$skipPeriodSync) {
                return;
            }

            if (!Schema::hasTable('guru_mapel_periods') || !Schema::hasTable('academic_periods')) {
                return;
            }

            $periodId = AcademicPeriod::currentId();
            if (!$periodId) {
                return;
            }

            if (empty($gm->jadwal)) {
                GuruMapelPeriod::where('guru_mapel_id', $gm->id)
                    ->where('academic_period_id', $periodId)
                    ->update(['jadwal' => null]);
                return;
            }

            GuruMapelPeriod::updateOrCreate(
                [
                    'guru_mapel_id'      => $gm->id,
                    'academic_period_id' => $periodId,
                ],
                [
                    'jadwal' => $gm->jadwal,
                ]
            );
        });
    }

    public function guruMapelPeriods(): HasMany
    {
        return $this->hasMany(GuruMapelPeriod::class, 'guru_mapel_id');
    }

    public function currentGuruMapelPeriod(): HasOne
    {
        return $this->hasOne(GuruMapelPeriod::class, 'guru_mapel_id')
            ->where('academic_period_id', AcademicPeriod::currentId());
    }

    public function getJadwalUrlAttribute(): ?string
    {
        return $this->jadwal ? asset('storage/' . $this->jadwal) : null;
    }

    public function guru()
    {
        return $this->belongsTo(Guru::class, 'guru_id');
    }

    public function mapel()
    {
        return $this->belongsTo(Mapel::class, 'mapel_id');
    }

    public function pengampuKelases()
    {
        return $this->hasMany(PengampuKelas::class, 'guru_mapel_id');
    }

    public function kelases()
    {
        return $this->belongsToMany(Kelas::class, 'pengampu_kelas', 'guru_mapel_id', 'kelas_id');
    }
}
