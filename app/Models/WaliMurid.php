<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;

class WaliMurid extends Model
{
    use HasFactory;

    protected $table = 'wali_murids';

    protected $fillable = ['nama', 'nomor_hp'];

    public function siswas()
    {
        return $this->hasMany(Siswa::class, 'wali_murid_id');
    }

    public function user()
    {
        return $this->hasOne(User::class, 'wali_murid_id');
    }

    /**
     * Menghasilkan username unik dari nama wali murid (format serupa Guru Honorer).
     *
     * @param  array<int, string>  $reservedUsernames
     */
    public static function generateUsernameFromNama(string $nama, ?int $ignoreUserId = null, array $reservedUsernames = []): string
    {
        // Ambil nama utama sebelum koma (hilangkan gelar belakang seperti ", S.Pd.", ", S.E.")
        $clean = explode(',', $nama)[0] ?? $nama;

        // Hilangkan gelar depan umum (Drs., Dra., Dr., Prof., Ir., H., Hj., KH., Ust.)
        $clean = preg_replace('/^(?:(?:prof|drs|dra|dr|ir|hj|h|kh|ust)\.\s*)+/i', '', trim($clean));

        // Konversi ke huruf kecil dan ganti spasi/karakter non-alfanumerik dengan titik
        $base = strtolower((string) preg_replace('/[^a-zA-Z0-9]+/', '.', trim((string) $clean)));
        $base = trim($base, '.');

        if ($base === '') {
            $base = 'wali.murid';
        }

        // Batasi panjang dasar agar tetap aman dengan suffix angka
        $base = substr($base, 0, 40);
        $base = rtrim($base, '.');

        $candidate = $base;
        $counter = 1;

        while (true) {
            $email = $candidate . '@wali.learnpoint.sch.id';
            $existsInDb = User::query()
                ->when($ignoreUserId !== null, fn ($q) => $q->where('id', '!=', $ignoreUserId))
                ->where(function ($q) use ($candidate, $email) {
                    $q->where('username', $candidate)
                        ->orWhere('email', $email);
                })
                ->exists();

            if (! $existsInDb && ! in_array($candidate, $reservedUsernames, true)) {
                return $candidate;
            }

            $candidate = $base . $counter;
            $counter++;
        }
    }

    /**
     * Pastikan Wali Murid memiliki akun User (role: wali_murid) untuk login di aplikasi mobile.
     * Format username & email mengikuti pola Guru Honorer (berbasis nama).
     */
    public function ensureUserAccount(?string $hashedDefaultPassword = null): User
    {
        $existing = $this->user()->first();
        if ($existing) {
            return $existing;
        }

        $username = self::generateUsernameFromNama((string) $this->nama);
        $email = $username . '@wali.learnpoint.sch.id';

        return User::create([
            'name'          => $this->nama,
            'username'      => $username,
            'email'         => $email,
            'password'      => $hashedDefaultPassword ?? Hash::make(User::defaultPasswordForRole('wali_murid')),
            'role'          => 'wali_murid',
            'status'        => 'aktif',
            'wali_murid_id' => $this->id,
        ]);
    }
}
