<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PengampuKelas extends Model
{
    use HasFactory;

    protected $table = 'pengampu_kelas';

    protected $fillable = [
        'guru_mapel_id',
        'kelas_id',
        'academic_period_id',
    ];

    protected static function booted()
    {
        static::saving(function ($pengampuKelas) {
            if (empty($pengampuKelas->academic_period_id)) {
                $pengampuKelas->academic_period_id = AcademicPeriod::currentId();
            }

            $mapelId = $pengampuKelas->guruMapel?->mapel_id 
                ?? GuruMapel::where('id', $pengampuKelas->guru_mapel_id)->value('mapel_id');

            if ($mapelId && $pengampuKelas->kelas_id) {
                $query = static::where('kelas_id', $pengampuKelas->kelas_id)
                    ->where('academic_period_id', $pengampuKelas->academic_period_id)
                    ->whereHas('guruMapel', function ($q) use ($mapelId) {
                        $q->where('mapel_id', $mapelId);
                    });

                if ($pengampuKelas->exists) {
                    $query->where('id', '!=', $pengampuKelas->id);
                }

                if ($query->exists()) {
                    throw new \InvalidArgumentException("Mata pelajaran ini sudah memiliki guru pengampu di kelas tersebut pada periode ini. Hanya diperbolehkan 1 guru untuk setiap mata pelajaran dalam satu kelas.");
                }
            }
        });
    }

    public function academicPeriod()
    {
        return $this->belongsTo(AcademicPeriod::class, 'academic_period_id');
    }

    public function guruMapel()
    {
        return $this->belongsTo(GuruMapel::class, 'guru_mapel_id');
    }

    public function kelas()
    {
        return $this->belongsTo(Kelas::class, 'kelas_id');
    }

    // Accessors to simplify accessing teacher and subject directly from pengampu_kelas
    public function getGuruAttribute()
    {
        return $this->guruMapel?->guru;
    }

    public function getMapelAttribute()
    {
        return $this->guruMapel?->mapel;
    }

    public function tugases()
    {
        return $this->hasMany(Tugas::class, 'pengampu_kelas_id');
    }

    public function quizzes()
    {
        return $this->hasMany(Quiz::class, 'pengampu_kelas_id');
    }

    /**
     * Kuis yang menargetkan kelas ini melalui junction multi-kelas.
     */
    public function targetQuizzes()
    {
        return $this->belongsToMany(
            Quiz::class,
            'quiz_pengampu_kelas',
            'pengampu_kelas_id',
            'quiz_id'
        )->withTimestamps();
    }

    public function ujians()
    {
        return $this->hasMany(Ujian::class, 'pengampu_kelas_id');
    }

    /**
     * Ujian yang menargetkan kelas ini melalui junction multi-kelas.
     */
    public function targetUjians()
    {
        return $this->belongsToMany(
            Ujian::class,
            'ujian_pengampu_kelas',
            'pengampu_kelas_id',
            'ujian_id'
        )->withTimestamps();
    }

    public function materis()
    {
        return $this->belongsToMany(
            Materi::class,
            'materi_pengampu_kelas',
            'pengampu_kelas_id',
            'materi_id'
        )->withTimestamps();
    }

    /**
     * Filter pengampu kelas agar hanya menampilkan mapel umum atau mapel yang sesuai agama siswa.
     */
    public function scopeForSiswa($query, ?Siswa $siswa)
    {
        return $query->whereHas('guruMapel.mapel', fn ($q) => $q->forSiswa($siswa));
    }

    /**
     * Filter pengampu kelas berdasarkan periode akademik aktif (atau periodId tertentu).
     */
    public function scopeCurrentPeriod($query, ?int $periodId = null)
    {
        $targetPeriodId = $periodId ?? AcademicPeriod::currentId();
        return $targetPeriodId ? $query->where('pengampu_kelas.academic_period_id', $targetPeriodId) : $query;
    }
}
