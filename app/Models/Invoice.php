<?php

namespace App\Models;

use App\Models\Concerns\BelongsToClinic;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Invoice extends Model
{
    use BelongsToClinic, HasFactory;

    protected $fillable = [
        'klinik_id',
        'visit_id',
        'invoice_number',
        'services_amount',
        'medicines_amount',
        'discount_amount',
        'tax_amount',
        'total_amount',
        'status',
        'items',
        'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'services_amount' => 'integer',
            'medicines_amount' => 'integer',
            'discount_amount' => 'integer',
            'tax_amount' => 'integer',
            'total_amount' => 'integer',
            'items' => 'array',
            'paid_at' => 'datetime',
        ];
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function latestPayment(): HasOne
    {
        return $this->hasOne(Payment::class)->latestOfMany();
    }

    public static function invoiceNumberForVisit(Visit $visit): string
    {
        $base = preg_match('/(\d{8}-\d+)$/', (string) $visit->visit_number, $m)
            ? 'INV-' . $m[1]
            : 'INV-' . str_pad((string) $visit->id, 4, '0', STR_PAD_LEFT);

        $conflict = static::withoutClinicScope()
            ->where('invoice_number', $base)
            ->where('visit_id', '!=', $visit->id)
            ->exists();

        return $conflict ? ($base . '-' . $visit->id) : $base;
    }

    public static function findMatchingMedicine(string $klinikId, array $rx): ?Medicine
    {
        $kfaCode = trim((string) ($rx['kfa_code'] ?? ''));
        if ($kfaCode !== '') {
            $byKfa = Medicine::withoutClinicScope()
                ->where('klinik_id', $klinikId)
                ->where('kfa_code', $kfaCode)
                ->first();
            if ($byKfa) {
                return $byKfa;
            }
        }

        $rawName = strtolower(trim((string) ($rx['medicine_name'] ?? '')));
        if ($rawName === '') {
            return null;
        }

        $medicines = Medicine::withoutClinicScope()
            ->where('klinik_id', $klinikId)
            ->get();

        return $medicines->first(function (Medicine $med) use ($rawName) {
            $medName = strtolower(trim($med->name));
            $medFull = strtolower(trim($med->full_name));

            return $medName !== '' && (
                $rawName === $medName
                || $rawName === $medFull
                || str_starts_with($rawName, $medName)
            );
        });
    }

    public static function syncFromVisit(Visit $visit): ?self
    {
        if ($visit->status === 'cancelled') {
            return null;
        }

        $exam = $visit->doctor_examination;
        $hasFinalExam = ! empty($exam) && empty($exam['is_draft']);
        if ($visit->status !== 'completed' && ! $hasFinalExam) {
            return null;
        }

        $existing = static::withoutClinicScope()->where('visit_id', $visit->id)->first();
        if ($existing && $existing->status === 'paid') {
            return $existing;
        }

        $klinikId = (string) ($visit->klinik_id ?: User::activeClinicCode());
        $catalog = ClinicService::withoutClinicScope()
            ->where('klinik_id', $klinikId)
            ->get();
        $activeCatalog = $catalog->where('is_active', true);

        $findService = function (string $name = '', ?string $icd9Code = null, ?string $category = null) use ($activeCatalog, $catalog): ?ClinicService {
            foreach ([$activeCatalog, $catalog] as $pool) {
                if ($icd9Code !== null && trim($icd9Code) !== '') {
                    $byCode = $pool->first(fn (ClinicService $s) => strcasecmp((string) $s->icd9_code, trim($icd9Code)) === 0);
                    if ($byCode) {
                        return $byCode;
                    }
                }
                if (trim($name) !== '') {
                    $byName = $pool->first(fn (ClinicService $s) => strcasecmp(trim($s->name), trim($name)) === 0);
                    if ($byName) {
                        return $byName;
                    }
                }
            }

            if ($category !== null) {
                return $activeCatalog->firstWhere('category', $category)
                    ?? $catalog->firstWhere('category', $category);
            }

            return null;
        };

        $items = [];

        if (! empty($visit->assessment_data['vital_signs'])) {
            $initialService = $findService('Pemeriksaan awal', null, 'Pemeriksaan Awal');
            $initialPrice = $initialService?->price ?? 20000;
            $items[] = [
                'name' => $initialService?->name ?? 'Pemeriksaan awal',
                'type' => 'service',
                'source' => 'RME Perawat',
                'service_id' => $initialService?->id,
                'quantity' => 1,
                'price' => $initialPrice,
                'subtotal' => $initialPrice,
            ];
        }

        $actions = $visit->actions;
        if (! empty($actions)) {
            foreach ($actions as $act) {
                $actName = trim((string) ($act['name'] ?? 'Tindakan Medis'));
                if ($actName === '') {
                    continue;
                }
                $actCode = isset($act['code']) ? (string) $act['code'] : null;
                $isConsult = stripos($actName, 'konsultasi') !== false;
                $matched = $findService($actName, $actCode, $isConsult ? 'Konsultasi' : null);
                $price = $matched?->price ?? ($isConsult ? 80000 : 35000);
                $items[] = [
                    'name' => $actName,
                    'type' => 'service',
                    'source' => 'RME final',
                    'service_id' => $matched?->id,
                    'quantity' => 1,
                    'price' => $price,
                    'subtotal' => $price,
                ];
            }
        } else {
            $consultService = $findService('Konsultasi dokter', null, 'Konsultasi');
            $consultPrice = $consultService?->price ?? 80000;
            $items[] = [
                'name' => 'Konsultasi dokter',
                'type' => 'service',
                'source' => 'RME final',
                'service_id' => $consultService?->id,
                'quantity' => 1,
                'price' => $consultPrice,
                'subtotal' => $consultPrice,
            ];
        }

        if ($existing && is_array($existing->items)) {
            foreach ($existing->items as $existingItem) {
                if (($existingItem['source'] ?? '') === 'Tambahan Kasir') {
                    $items[] = $existingItem;
                }
            }
        }

        foreach ($visit->prescriptions as $rx) {
            $medName = trim((string) ($rx['medicine_name'] ?? ''));
            if ($medName === '') {
                continue;
            }
            $med = self::findMatchingMedicine($klinikId, $rx);
            $price = $med?->price ?? 5000;
            $qty = max(1, (int) ($rx['quantity'] ?? 1));
            $items[] = [
                'name' => $medName,
                'type' => 'medicine',
                'source' => $visit->medication_dispensed_at
                    ? ($visit->rx_number . ' • diserahkan')
                    : ($visit->rx_number . ' • resep RME'),
                'quantity' => $qty,
                'price' => $price,
                'subtotal' => $price * $qty,
            ];
        }

        $servicesAmount = (int) collect($items)->where('type', 'service')->sum('subtotal');
        $medicinesAmount = (int) collect($items)->where('type', 'medicine')->sum('subtotal');
        $totalAmount = $servicesAmount + $medicinesAmount;

        return static::withoutClinicScope()->updateOrCreate(
            ['visit_id' => $visit->id],
            [
                'klinik_id' => $klinikId,
                'invoice_number' => $existing?->invoice_number ?? self::invoiceNumberForVisit($visit),
                'services_amount' => $servicesAmount,
                'medicines_amount' => $medicinesAmount,
                'discount_amount' => 0,
                'tax_amount' => 0,
                'total_amount' => $totalAmount,
                'status' => 'unpaid',
                'items' => $items,
            ]
        );
    }

    public static function syncCompletedVisitsForClinic(string $klinikId): void
    {
        $paidVisitIds = static::withoutClinicScope()
            ->where('klinik_id', $klinikId)
            ->where('status', 'paid')
            ->pluck('visit_id')
            ->all();

        $visits = Visit::withoutClinicScope()
            ->where('klinik_id', $klinikId)
            ->where('status', '!=', 'cancelled')
            ->when($paidVisitIds !== [], fn ($q) => $q->whereNotIn('id', $paidVisitIds))
            ->get();

        foreach ($visits as $visit) {
            $exam = $visit->doctor_examination;
            if ($visit->status === 'completed' || (! empty($exam) && empty($exam['is_draft']))) {
                self::syncFromVisit($visit);
            }
        }
    }
}
