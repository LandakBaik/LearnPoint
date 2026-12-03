<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Materi extends Model
{
    use HasFactory;

    protected $table = 'materis';

    protected $fillable = [
        'guru_id',
        'guru_mapel_id',
        'tingkatan',
        'judul',
        'deskripsi',
        'file_materi',
        'url_youtube',
        'status',
        'published_at',
        'notifikasi_terkirim',
    ];

    protected $casts = [
        'published_at' => 'datetime',
        'notifikasi_terkirim' => 'boolean',
    ];

    public function guru()
    {
        return $this->belongsTo(Guru::class, 'guru_id');
    }

    public function guruMapel()
    {
        return $this->belongsTo(GuruMapel::class, 'guru_mapel_id');
    }

    public function pengampuKelases()
    {
        return $this->belongsToMany(
            PengampuKelas::class,
            'materi_pengampu_kelas',
            'materi_id',
            'pengampu_kelas_id'
        )->withTimestamps();
    }

    /**
     * Scope: Hanya materi yang sudah terbit (published, atau scheduled yang waktunya sudah tiba).
     */
    public function scopePublished($query)
    {
        return $query->where(function ($q) {
            $q->where('materis.status', 'published')
                ->orWhere(function ($sq) {
                    $sq->where('materis.status', 'scheduled')
                        ->whereNotNull('materis.published_at')
                        ->where('materis.published_at', '<=', now());
                });
        });
    }

    /**
     * Apakah materi sudah efektif terbit (baik status published maupun scheduled yang sudah melewati published_at).
     */
    public function isEffectivelyPublished(): bool
    {
        if ($this->status === 'published') {
            return true;
        }

        if ($this->status === 'scheduled' && $this->published_at && $this->published_at->lte(now())) {
            return true;
        }

        return false;
    }

    /**
     * Label status bahasa Indonesia untuk tampilan UI & API.
     */
    public function getStatusLabelAttribute(): string
    {
        if ($this->isEffectivelyPublished()) {
            return 'Terbit';
        }

        return match ($this->status) {
            'draft' => 'Draft',
            'scheduled' => 'Terjadwal',
            default => 'Terbit',
        };
    }

    /**
     * Sinkronisasi semua materi berstatus 'scheduled' yang waktunya sudah tiba menjadi 'published'
     * sekaligus mengirim notifikasi ke kelas sasaran.
     */
    public static function sinkronisasiTerjadwal(?int $guruId = null): int
    {
        $dueMateris = static::with(['guruMapel.mapel', 'pengampuKelases.guruMapel.mapel'])
            ->where('status', 'scheduled')
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now())
            ->when($guruId, function ($q) use ($guruId) {
                $q->where(function ($sq) use ($guruId) {
                    $sq->where('guru_id', $guruId)
                        ->orWhereHas('guruMapel', fn ($gm) => $gm->where('guru_id', $guruId))
                        ->orWhereHas('pengampuKelases.guruMapel', fn ($gm) => $gm->where('guru_id', $guruId));
                });
            })
            ->get();

        $count = 0;
        foreach ($dueMateris as $materi) {
            $materi->sinkronisasiStatus();
            $count++;
        }

        return $count;
    }

    /**
     * Sinkronisasi status materi individual jika scheduled sudah melewati waktu rilis.
     */
    public function sinkronisasiStatus(): bool
    {
        if ($this->status === 'scheduled' && $this->published_at && $this->published_at->lte(now())) {
            $this->status = 'published';
            $this->save();

            if (!$this->notifikasi_terkirim) {
                $this->kirimNotifikasiRilis();
            }

            return true;
        }

        return false;
    }

    /**
     * Kirim notifikasi "Materi Baru" ke daftar PengampuKelas tertentu (atau seluruh kelas sasaran materi ini).
     */
    public function kirimNotifikasiRilis($targetPengampus = null): void
    {
        $pengampus = $targetPengampus ?? $this->pengampuKelases()->with('guruMapel.mapel')->get();

        foreach ($pengampus as $pk) {
            $mapel = $pk->guruMapel?->mapel ?? $this->guruMapel?->mapel;
            $mapelId = $pk->guruMapel?->mapel_id ?? $this->guruMapel?->mapel_id;
            $mapelNama = $mapel?->nama_mapel ?? 'Mata Pelajaran';
            $targetUrl = $mapelId ? route('siswa.mapel.show', $mapelId) : route('siswa.mapel');

            Notifikasi::kirimKeKelas(
                $pk->kelas_id,
                "Materi Baru: {$this->judul}",
                "Guru telah membagikan materi pembelajaran baru untuk mata pelajaran {$mapelNama}.",
                'materi_baru',
                $targetUrl,
                $mapelId,
                [
                    'resource_type'  => 'materi',
                    'resource_id'    => $mapelId,
                    'mapel_id'       => $mapelId,
                    'materi_id'      => $this->id,
                    'id_grub_materi' => (string) $this->id,
                ],
                $mapel?->target_agama
            );
        }

        if ($targetPengampus === null && !$this->notifikasi_terkirim) {
            $this->forceFill(['notifikasi_terkirim' => true])->saveQuietly();
        }
    }

    /**
     * Fallback accessor untuk kode yang mengakses $materi->pengampuKelas (mengambil kelas pertama).
     */
    public function getPengampuKelasAttribute()
    {
        if ($this->relationLoaded('pengampuKelases')) {
            return $this->getRelation('pengampuKelases')->first();
        }

        return $this->pengampuKelases()->first();
    }

    /**
     * Fallback accessor untuk kompatibilitas backward id_grub_materi -> id materi.
     */
    public function getIdGrubMateriAttribute(): string
    {
        return (string) $this->id;
    }

    /**
     * Hapus file fisik dari storage hanya jika tidak ada record Materi lain yang masih memakainya.
     */
    public static function deletePhysicalFileIfUnused(?string $filePath, ?int $excludeMateriId = null): void
    {
        if (empty($filePath)) {
            return;
        }

        $stillUsed = static::query()
            ->where('file_materi', $filePath)
            ->when($excludeMateriId, fn ($q) => $q->where('id', '!=', $excludeMateriId))
            ->exists();

        if (!$stillUsed) {
            Storage::disk('local')->delete($filePath);
            Storage::disk('public')->delete($filePath);
        }
    }
}
