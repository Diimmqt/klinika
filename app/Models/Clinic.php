<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;

class Clinic extends Model
{
    use HasFactory;

    public const MODE_DISABLED = 'disabled';

    public const MODE_SANDBOX = 'sandbox';

    public const MODE_PRODUCTION = 'production';

    public const DEFAULTS = [
        'KSS-01' => [
            'name' => 'Klinik Sehat Sentosa',
            'city' => 'Bandung',
            'label' => 'Klinik Sehat Sentosa • Bandung (KSS-01)',
        ],
        'KBS-02' => [
            'name' => 'Klinik Bina Sehat',
            'city' => 'Cimahi',
            'label' => 'Klinik Bina Sehat • Cimahi (KBS-02)',
        ],
        'KMU-03' => [
            'name' => 'Klinik Medika Utama',
            'city' => 'Garut',
            'label' => 'Klinik Medika Utama • Garut (KMU-03)',
        ],
    ];

    protected $table = 'clinics';

    protected $fillable = [
        'code',
        'name',
        'city',
        'address',
        'phone',
        'fasyankes_code',
        'is_active',
        'satusehat_mode',
        'satusehat_organization_id',
        'satusehat_client_id',
        'satusehat_client_secret',
        'satusehat_connected_at',
    ];

    protected $hidden = [
        'satusehat_client_secret',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'satusehat_client_secret' => 'encrypted',
            'satusehat_connected_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::created(function (self $clinic): void {
            ClinicService::seedDefaultsForClinic($clinic->code);
        });
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'klinik_id', 'code');
    }

    public function polis(): HasMany
    {
        return $this->hasMany(Poli::class, 'klinik_id', 'code');
    }

    public function practitioners(): HasMany
    {
        return $this->hasMany(Practitioner::class, 'klinik_id', 'code');
    }

    public function patients(): HasMany
    {
        return $this->hasMany(Patient::class, 'klinik_id', 'code');
    }

    public function visits(): HasMany
    {
        return $this->hasMany(Visit::class, 'klinik_id', 'code');
    }

    public function getDisplayLabelAttribute(): string
    {
        return $this->city
            ? "{$this->name} • {$this->city} ({$this->code})"
            : "{$this->name} ({$this->code})";
    }

    public function isSatusehatEnabled(): bool
    {
        return in_array($this->satusehat_mode, [self::MODE_SANDBOX, self::MODE_PRODUCTION], true)
            && filled($this->satusehat_organization_id)
            && filled($this->satusehat_client_id)
            && filled($this->satusehat_client_secret);
    }

    public function isSatusehatConnected(): bool
    {
        return $this->isSatusehatEnabled() && $this->satusehat_connected_at !== null;
    }

    public function maskedClientSecret(): ?string
    {
        if (! filled($this->satusehat_client_secret)) {
            return null;
        }

        $plain = (string) $this->satusehat_client_secret;

        return strlen($plain) <= 4
            ? str_repeat('•', strlen($plain))
            : '••••••••'.substr($plain, -4);
    }

    /**
     * Daftar klinik aktif dari database (fallback ke DEFAULTS bila tabel belum dimigrasikan).
     *
     * @return array<string, array{name: string, city: string, label: string}>
     */
    public static function options(): array
    {
        try {
            if (! Schema::hasTable('clinics')) {
                return self::DEFAULTS;
            }

            $rows = self::query()
                ->where('is_active', true)
                ->orderBy('code')
                ->get(['code', 'name', 'city']);

            if ($rows->isEmpty()) {
                return self::DEFAULTS;
            }

            $map = [];
            foreach ($rows as $row) {
                $city = $row->city ?: '—';
                $map[$row->code] = [
                    'name' => $row->name,
                    'city' => $city,
                    'label' => $row->city
                        ? "{$row->name} • {$row->city} ({$row->code})"
                        : "{$row->name} ({$row->code})",
                ];
            }

            return $map;
        } catch (\Throwable) {
            return self::DEFAULTS;
        }
    }

    public static function current(): ?self
    {
        return self::findByCode(User::activeClinicCode());
    }

    public static function findByCode(string $code): ?self
    {
        try {
            if (! Schema::hasTable('clinics')) {
                return null;
            }

            return self::query()->where('code', $code)->first();
        } catch (\Throwable) {
            return null;
        }
    }
}
