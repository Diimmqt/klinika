<?php

namespace App\Models;

use App\Models\Concerns\BelongsToClinic;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CashierShift extends Model
{
    use BelongsToClinic, HasFactory;

    protected $fillable = [
        'klinik_id',
        'shift_date',
        'shift_name',
        'cashier_name',
        'opening_cash',
        'expected_cash',
        'physical_cash',
        'difference',
        'notes',
        'closed_at',
    ];

    protected function casts(): array
    {
        return [
            'shift_date' => 'date',
            'opening_cash' => 'integer',
            'expected_cash' => 'integer',
            'physical_cash' => 'integer',
            'difference' => 'integer',
            'closed_at' => 'datetime',
        ];
    }
}
