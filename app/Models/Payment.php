<?php

namespace App\Models;

use App\Models\Concerns\BelongsToClinic;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    use BelongsToClinic, HasFactory;

    protected $fillable = [
        'klinik_id',
        'invoice_id',
        'receipt_number',
        'trx_number',
        'payment_method',
        'amount',
        'amount_received',
        'change_amount',
        'notes',
        'cashier_id',
        'cashier_name',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'amount_received' => 'integer',
            'change_amount' => 'integer',
        ];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
