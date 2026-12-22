<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    public const CLINICS = Clinic::DEFAULTS;

    /**
     * Ambil daftar klinik aktif secara dinamis dari tabel clinics.
     *
     * @return array<string, array{name: string, city: string, label: string}>
     */
    public static function clinicOptions(): array
    {
        return Clinic::options();
    }

    public const ROLE_LABELS = [
        'super_admin' => 'Super Admin',
        'admin_klinik' => 'Admin Klinik',
        'pendaftaran' => 'Pendaftaran',
        'perawat' => 'Perawat',
        'dokter' => 'Dokter',
        'apoteker' => 'Apoteker',
        'kasir' => 'Kasir',
        'manajemen' => 'Manajemen',
    ];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'klinik_id',
        'password',
        'is_active',
        'activated_at',
        'password_changed_at',
        'last_login_at',
    ];

    protected $attributes = [
        'is_active' => true,
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'activated_at' => 'datetime',
            'password_changed_at' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    public function roleLabel(): string
    {
        return $this->roles
            ->map(fn ($role) => self::ROLE_LABELS[$role->name] ?? ucwords(str_replace('_', ' ', $role->name)))
            ->join(', ') ?: '—';
    }
    public function clinicRecord(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Clinic::class, 'klinik_id', 'code');
    }

    public function clinicCode(): string
    {
        return $this->klinik_id ?: 'KSS-01';
    }

    public function clinicLabel(): string
    {
        $code = $this->clinicCode();
        $options = self::clinicOptions();

        return $options[$code]['label'] ?? (self::CLINICS[$code]['label'] ?? $code);
    }

    public static function activeClinicCode(): string
    {
        $user = auth()->user();
        if (! $user) {
            return 'KSS-01';
        }

        if ($user->hasRole('super_admin')) {
            $selected = (string) session('active_klinik_id', $user->clinicCode());
            $options = self::clinicOptions();

            return isset($options[$selected]) ? $selected : $user->clinicCode();
        }

        return $user->clinicCode();
    }
}
