<?php

namespace App\Models;

use App\Models\Concerns\BelongsToClinic;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MedicineMovement extends Model
{
    use BelongsToClinic, HasFactory;

    protected $fillable = [
        'klinik_id',
        'medicine_id',
        'batch_number',
        'reference',
        'qty_in',
        'qty_out',
        'balance_after',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'qty_in' => 'integer',
            'qty_out' => 'integer',
            'balance_after' => 'integer',
        ];
    }

    public function medicine(): BelongsTo
    {
        return $this->belongsTo(Medicine::class);
    }
}
