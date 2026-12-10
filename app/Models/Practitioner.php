<?php

namespace App\Models;

use App\Models\Concerns\BelongsToClinic;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Practitioner extends Model
{
    use BelongsToClinic, HasFactory;

    public const PROFESSIONS = [
        'dokter' => 'Dokter',
        'perawat' => 'Perawat',
        'apoteker' => 'Apoteker',
    ];

    protected $table = 'practitioners';

    protected $fillable = [
        'klinik_id',
        'user_id',
        'name',
        'nik',
        'practitioner_type',
        'str_number',
        'sip_number',
        'satusehat_practitioner_id',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function polis(): BelongsToMany
    {
        return $this->belongsToMany(Poli::class, 'schedules')
            ->withPivot(['id', 'day_of_week', 'start_time', 'end_time', 'quota', 'is_active'])
            ->withTimestamps();
    }

    public function visits(): HasMany
    {
        return $this->hasMany(Visit::class);
    }

    public function getProfessionLabelAttribute(): string
    {
        return self::PROFESSIONS[$this->practitioner_type] ?? ucfirst((string) $this->practitioner_type);
    }

    /**
     * Hubungkan tenaga kesehatan dengan poli melalui tabel schedules yang sudah ada
     * tanpa menambah tabel/kolom baru dan tanpa menimpa jadwal yang sudah ada.
     *
     * @param  array<int, int|string>  $poliIds
     */
    public function syncPoliAssignments(array $poliIds): void
    {
        $targetIds = collect($poliIds)
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values();

        if ($targetIds->isEmpty()) {
            DB::table('schedules')->where('practitioner_id', $this->id)->delete();

            return;
        }

        DB::table('schedules')
            ->where('practitioner_id', $this->id)
            ->whereNotIn('poli_id', $targetIds->all())
            ->delete();

        $existingPoliIds = DB::table('schedules')
            ->where('practitioner_id', $this->id)
            ->pluck('poli_id')
            ->map(fn ($id) => (int) $id)
            ->unique();

        $now = now();
        foreach ($targetIds->diff($existingPoliIds) as $poliId) {
            DB::table('schedules')->insert([
                'practitioner_id' => $this->id,
                'poli_id' => $poliId,
                'day_of_week' => 1,
                'start_time' => '08:00:00',
                'end_time' => '14:00:00',
                'quota' => null,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    /**
     * Sinkronkan akun User dengan role tenaga medis (dokter/perawat/apoteker) ke tabel practitioners.
     */
    public static function syncFromUser(User $user): ?self
    {
        $user->loadMissing('roles');
        $roleNames = $user->roles->pluck('name');
        $profession = collect(array_keys(self::PROFESSIONS))
            ->first(fn (string $role) => $roleNames->contains($role));

        $existing = static::withoutClinicScope()
            ->where('user_id', $user->id)
            ->first();

        if ($profession === null) {
            if ($existing) {
                $existing->update(['is_active' => false]);
            }

            return null;
        }

        $klinikId = $user->clinicCode();

        if (! $existing) {
            $existing = static::withoutClinicScope()
                ->where('klinik_id', $klinikId)
                ->whereNull('user_id')
                ->where('practitioner_type', $profession)
                ->where('name', $user->name)
                ->first();
        }

        $payload = [
            'klinik_id' => $klinikId,
            'user_id' => $user->id,
            'name' => $user->name,
            'practitioner_type' => $profession,
            'is_active' => (bool) $user->is_active,
        ];

        if ($existing) {
            $existing->update($payload);

            return $existing;
        }

        return static::withoutClinicScope()->create($payload);
    }

    /**
     * Pastikan akun tenaga medis yang sudah ada di klinik memiliki baris practitioner terhubung.
     */
    public static function syncMissingUsersForClinic(string $klinikId): void
    {
        $users = User::query()
            ->where('klinik_id', $klinikId)
            ->whereHas('roles', fn ($q) => $q->whereIn('name', array_keys(self::PROFESSIONS)))
            ->with('roles')
            ->get();

        if ($users->isEmpty()) {
            return;
        }

        $linkedUserIds = static::withoutClinicScope()
            ->whereNotNull('user_id')
            ->pluck('user_id')
            ->all();

        foreach ($users as $user) {
            if (! in_array($user->id, $linkedUserIds, true)) {
                self::syncFromUser($user);
            }
        }
    }
}

