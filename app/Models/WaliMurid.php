<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class WaliMurid extends Model
{
    use HasFactory;

    protected $table = 'wali_murids';

    protected $fillable = ['nama', 'nomor_hp'];

    public function siswas()
    {
        return $this->hasMany(Siswa::class, 'wali_murid_id');
    }

    public function activeSiswas()
    {
        return $this->hasMany(Siswa::class, 'wali_murid_id')->where('status', 'aktif');
    }

    public function user()
    {
        return $this->hasOne(User::class, 'wali_murid_id');
    }

    /**
     * Sinkronkan status akun User (aktif/nonaktif) untuk daftar wali_murid_id.
     * Akun wali murid aktif jika minimal satu anak terhubung berstatus 'aktif',
     * dan otomatis dinonaktifkan (beserta pencabutan sesi/token) jika tidak ada anak aktif.
     *
     * @param  array<int, int|string|null>  $waliMuridIds
     */
    public static function syncUserAccountStatusByIds(array $waliMuridIds): void
    {
        $ids = array_values(array_unique(array_filter(
            array_map(static fn ($id) => is_numeric($id) ? (int) $id : 0, $waliMuridIds),
            static fn (int $id) => $id > 0
        )));

        if (empty($ids)) {
            return;
        }

        $activeWaliIds = Siswa::query()
            ->whereIn('wali_murid_id', $ids)
            ->where('status', 'aktif')
            ->distinct()
            ->pluck('wali_murid_id')
            ->map(static fn ($id) => (int) $id)
            ->all();

        $activeWaliLookup = array_flip($activeWaliIds);

        $users = User::query()
            ->where('role', 'wali_murid')
            ->whereIn('wali_murid_id', $ids)
            ->get();

        $deactivatedUserIds = [];

        foreach ($users as $user) {
            $hasActiveChild = isset($activeWaliLookup[(int) $user->wali_murid_id]);
            $targetStatus = $hasActiveChild ? 'aktif' : 'nonaktif';

            if ($user->status !== $targetStatus) {
                $user->update(['status' => $targetStatus]);
            }

            if ($targetStatus === 'nonaktif') {
                $deactivatedUserIds[] = (int) $user->id;
            }
        }

        if (! empty($deactivatedUserIds)) {
            if (Schema::hasTable('sessions')) {
                DB::table('sessions')->whereIn('user_id', $deactivatedUserIds)->delete();
            }

            if (Schema::hasTable('user_device_tokens')) {
                UserDeviceToken::whereIn('user_id', $deactivatedUserIds)->delete();
            }

            if (Schema::hasTable('personal_access_tokens')) {
                DB::table('personal_access_tokens')
                    ->where('tokenable_type', User::class)
                    ->whereIn('tokenable_id', $deactivatedUserIds)
                    ->delete();
            }
        }
    }

    public function syncUserAccountStatus(): void
    {
        self::syncUserAccountStatusByIds([$this->id]);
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
