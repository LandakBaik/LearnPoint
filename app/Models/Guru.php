<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Guru extends Model
{
    use HasFactory;

    public const STATUS_PEGAWAI_TETAP = 'pegawai_tetap';
    public const STATUS_HONORER = 'honorer';

    protected $table = 'gurus';

    protected $fillable = [
        'nama',
        'nip',
        'status_kepegawaian',
        'nomor_telepon',
        'jenis_kelamin',
        'status',
    ];

    public function isPegawaiTetap(): bool
    {
        return ($this->status_kepegawaian ?? self::STATUS_PEGAWAI_TETAP) === self::STATUS_PEGAWAI_TETAP;
    }

    public function isHonorer(): bool
    {
        return $this->status_kepegawaian === self::STATUS_HONORER;
    }

    public function getStatusKepegawaianLabelAttribute(): string
    {
        return $this->isHonorer() ? 'Honorer' : 'Pegawai Tetap';
    }

    /**
     * Generate username unik dari nama guru (contoh: "Ahmad Fauzi, S.Pd." -> "ahmad.fauzi", jika duplikat -> "ahmad.fauzi1").
     *
     * @param  array<int, string>  $reservedUsernames
     */
    public static function generateUsernameFromNama(string $nama, ?int $ignoreUserId = null, array $reservedUsernames = []): string
    {
        // Ambil nama utama sebelum koma (hilangkan gelar belakang seperti ", S.Pd.", ", M.Pd.")
        $clean = explode(',', $nama)[0] ?? $nama;

        // Hilangkan gelar depan umum (Drs., Dra., Dr., Prof., Ir., H., Hj.)
        $clean = preg_replace('/^(?:(?:prof|drs|dra|dr|ir|hj|h|kh|ust)\.\s*)+/i', '', trim($clean));

        // Konversi ke huruf kecil dan ganti spasi/karakter non-alfanumerik dengan titik
        $base = strtolower((string) preg_replace('/[^a-zA-Z0-9]+/', '.', trim((string) $clean)));
        $base = trim($base, '.');

        if ($base === '') {
            $base = 'guru';
        }

        // Batasi panjang dasar agar tetap aman dengan suffix angka
        $base = substr($base, 0, 40);
        $base = rtrim($base, '.');

        $candidate = $base;
        $counter = 1;

        while (true) {
            $email = $candidate . '@guru.learnpoint.sch.id';
            $existsInDb = User::query()
                ->when($ignoreUserId !== null, fn ($q) => $q->where('id', '!=', $ignoreUserId))
                ->where(function ($q) use ($candidate, $email) {
                    $q->where('username', $candidate)
                      ->orWhere('email', $email);
                })
                ->exists();

            if (!$existsInDb && !in_array($candidate, $reservedUsernames, true)) {
                return $candidate;
            }

            $candidate = $base . $counter;
            $counter++;
        }
    }

    public function user()
    {
        return $this->hasOne(User::class, 'guru_id');
    }

    public function kelas()
    {
        return $this->hasOne(Kelas::class, 'guru_id');
    }

    public function guruMapels()
    {
        return $this->hasMany(GuruMapel::class, 'guru_id');
    }

    public function pengampuKelases()
    {
        return $this->hasManyThrough(PengampuKelas::class, GuruMapel::class, 'guru_id', 'guru_mapel_id');
    }

    public function getJadwalAttribute(): ?string
    {
        return $this->guruMapels()
            ->whereNotNull('jadwal')
            ->latest('updated_at')
            ->value('jadwal');
    }

    public function getJadwalUrlAttribute(): ?string
    {
        $jadwal = $this->jadwal;
        return $jadwal ? asset('storage/' . $jadwal) : null;
    }

    /**
     * Alias backward compatibility untuk no_telp.
     */
    public function getNoTelpAttribute(): ?string
    {
        return $this->nomor_telepon;
    }

    /**
     * Alias backward compatibility untuk nama_guru -> nama.
     */
    public function getNamaGuruAttribute(): ?string
    {
        return $this->nama;
    }
}
