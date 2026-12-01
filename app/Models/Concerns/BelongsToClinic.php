<?php

namespace App\Models\Concerns;

use App\Models\Clinic;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait BelongsToClinic
{
    public static function bootBelongsToClinic(): void
    {
        static::addGlobalScope('clinic', function (Builder $builder) {
            if (auth()->check()) {
                $builder->where(
                    $builder->getModel()->qualifyColumn('klinik_id'),
                    User::activeClinicCode()
                );
            }
        });

        static::creating(function ($model) {
            if (empty($model->klinik_id)) {
                $model->klinik_id = User::activeClinicCode();
            }
        });
    }

    public function clinic(): BelongsTo
    {
        return $this->belongsTo(Clinic::class, 'klinik_id', 'code');
    }

    public function scopeForClinic(Builder $query, string $klinikCode): Builder
    {
        return $query
            ->withoutGlobalScope('clinic')
            ->where($this->qualifyColumn('klinik_id'), $klinikCode);
    }

    public static function withoutClinicScope(): Builder
    {
        return static::query()->withoutGlobalScope('clinic');
    }
}
