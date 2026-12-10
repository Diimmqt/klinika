<?php

namespace App\Models;

use App\Models\Concerns\BelongsToClinic;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Medicine extends Model
{
    use BelongsToClinic, HasFactory;

    protected $fillable = [
        'klinik_id',
        'code',
        'name',
        'strength',
        'unit',
        'category',
        'kfa_code',
        'price',
        'stock',
        'min_stock',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'integer',
            'stock' => 'integer',
            'min_stock' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function batches(): HasMany
    {
        return $this->hasMany(MedicineBatch::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(MedicineMovement::class);
    }

    public function getFullNameAttribute(): string
    {
        return trim($this->name . ($this->strength ? ' ' . $this->strength : ''));
    }
}
