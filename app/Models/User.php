<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'username',
        'email',
        'password',
        'role',
        'status',
        'guru_id',
        'siswa_id',
        'wali_murid_id',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'current_session_id',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function guru()
    {
        return $this->belongsTo(Guru::class, 'guru_id');
    }

    public function siswa()
    {
        return $this->belongsTo(Siswa::class, 'siswa_id');
    }

    public function waliMurid()
    {
        return $this->belongsTo(WaliMurid::class, 'wali_murid_id');
    }

    /**
     * Mengembalikan pesan alasan blokir jika akun user/guru/siswa tidak berstatus aktif.
     */
    public function getAccessBlockMessage(): ?string
    {
        $this->loadMissing(['guru', 'siswa']);

        if (
            $this->status === 'nonaktif'
            || $this->guru?->status === 'nonaktif'
            || $this->siswa?->status === 'nonaktif'
        ) {
            return 'Akun Anda saat ini berstatus NONAKTIF. Silakan hubungi pihak administrator/sekolah.';
        }

        if ($this->siswa?->status === 'lulus') {
            return 'Akun Anda berstatus LULUS (Alumni) sehingga tidak lagi memiliki akses pembelajaran aktif.';
        }

        if ($this->siswa?->status === 'pindah') {
            return 'Akun Anda berstatus PINDAH sehingga tidak lagi memiliki akses pembelajaran aktif.';
        }

        if ($this->isWaliMurid()) {
            $this->loadMissing('waliMurid');
            if (! $this->waliMurid || ! $this->waliMurid->activeSiswas()->exists()) {
                return 'Akun Wali Murid Anda saat ini tidak aktif karena seluruh siswa yang terhubung sudah berstatus lulus, pindah, atau nonaktif.';
            }
        }

        return null;
    }

    protected ?int $cachedUnreadNotifikasiCount = null;

    protected ?\Illuminate\Database\Eloquent\Collection $cachedHeaderNotifikasis = null;

    public function notifikasi()
    {
        return $this->hasMany(Notifikasi::class, 'user_id');
    }

    public function deviceTokens()
    {
        return $this->hasMany(UserDeviceToken::class, 'user_id');
    }

    public function unreadNotifikasiCount(): int
    {
        if ($this->cachedUnreadNotifikasiCount === null) {
            $this->cachedUnreadNotifikasiCount = $this->notifikasi()->where('is_read', false)->count();
        }

        return $this->cachedUnreadNotifikasiCount;
    }

    public function headerNotifikasis(int $limit = 5): \Illuminate\Database\Eloquent\Collection
    {
        if ($this->cachedHeaderNotifikasis === null) {
            $this->cachedHeaderNotifikasis = $this->notifikasi()
                ->latest()
                ->take($limit)
                ->get();
        }

        return $this->cachedHeaderNotifikasis;
    }

    public function clearNotifikasiCache(): void
    {
        $this->cachedUnreadNotifikasiCount = null;
        $this->cachedHeaderNotifikasis = null;
    }

    public function isSiswa(): bool
    {
        return $this->role === 'siswa';
    }

    public function isGuru(): bool
    {
        return $this->role === 'guru';
    }

    public function isOperator(): bool
    {
        return $this->role === 'operator';
    }

    public function isKepalaSekolah(): bool
    {
        return $this->role === 'kepala_sekolah';
    }

    public function isWaliMurid(): bool
    {
        return $this->role === 'wali_murid';
    }

    public function isAktif(): bool
    {
        return ($this->status ?? 'aktif') === 'aktif';
    }

    /**
     * Menghasilkan password default otomatis sesuai role pengguna (contoh: guru1234, siswa1234, operator1234, kepala_sekolah1234).
     */
    public static function defaultPasswordForRole(string $role): string
    {
        return strtolower(trim($role)) . '1234';
    }

    public function getNipAttribute(): ?string
    {
        if ($this->isGuru()) {
            return $this->guru?->nip;
        }
        return null;
    }

    public function getTanggalLahirAttribute(): ?string
    {
        if ($this->isSiswa() && $this->siswa && $this->siswa->tanggal_lahir) {
            try {
                return \Carbon\Carbon::parse($this->siswa->tanggal_lahir)->locale('id')->translatedFormat('d F Y');
            } catch (\Throwable $e) {
                return $this->siswa->tanggal_lahir;
            }
        }

        return null;
    }

    public function getBirthdateAttribute(): ?string
    {
        return $this->tanggal_lahir;
    }

    public function getJenisKelaminAttribute(): ?string
    {
        if ($this->isGuru()) {
            return $this->guru?->jenis_kelamin;
        }

        if ($this->isSiswa() && $this->siswa) {
            return $this->siswa->jenis_kelamin;
        }

        return null;
    }

    public function getGenderAttribute(): ?string
    {
        return $this->jenis_kelamin;
    }

    public function getNomorTeleponAttribute(): ?string
    {
        if ($this->isGuru()) {
            return $this->guru?->nomor_telepon;
        }

        if ($this->isWaliMurid()) {
            return $this->waliMurid?->nomor_hp;
        }

        return null;
    }
}
