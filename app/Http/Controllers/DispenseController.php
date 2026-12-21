<?php

namespace App\Http\Controllers;

use App\Jobs\SyncSatuSehat;
use App\Models\Invoice;
use App\Models\MedicineBatch;
use App\Models\MedicineMovement;
use App\Models\Visit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Penyerahan obat per kunjungan (apoteker) -> pengurangan stok + sinkronisasi invoice + SATUSEHAT.
 */
class DispenseController extends Controller
{
    public function store(Request $request, Visit $visit): RedirectResponse
    {
        $user = auth()->user();
        abort_unless($user && ($user->hasAnyRole(['apoteker', 'super_admin']) || $user->can('medicine.dispense')), 403);

        if (empty($visit->doctor_examination) || ($visit->doctor_examination['is_draft'] ?? false)) {
            return back()->with('error', 'Pemeriksaan dokter untuk kunjungan ini belum selesai.');
        }

        $notes = trim((string) $request->input('pharmacist_notes', ''));

        DB::transaction(function () use ($visit, $notes) {
            $payload = $visit->clinical_payload;
            $existingPharmacy = is_array($payload['pharmacy'] ?? null) ? $payload['pharmacy'] : [];
            $now = now()->format('Y-m-d H:i:s');

            $payload['pharmacy'] = array_merge($existingPharmacy, [
                'status' => 'diserahkan',
                'notes' => $notes !== '' ? $notes : ($existingPharmacy['notes'] ?? 'Resep diverifikasi dan obat diserahkan ke pasien.'),
                'verified_at' => $existingPharmacy['verified_at'] ?? $now,
                'dispensed_by' => auth()->user()?->name ?? 'Apoteker',
                'dispensed_at' => $now,
            ]);

            $alreadyDispensed = ! is_null($visit->medication_dispensed_at);

            $visit->update([
                'complaint' => json_encode($payload, JSON_UNESCAPED_UNICODE),
                'medication_dispensed_at' => $visit->medication_dispensed_at ?? now(),
            ]);

            if (! $alreadyDispensed) {
                $klinikId = (string) $visit->klinik_id;
                foreach ($visit->prescriptions as $rx) {
                    $qty = max(1, (int) ($rx['quantity'] ?? 1));
                    $medicine = Invoice::findMatchingMedicine($klinikId, $rx);
                    if (! $medicine) {
                        continue;
                    }

                    $remaining = $qty;
                    $usedBatch = null;
                    $batches = MedicineBatch::withoutClinicScope()
                        ->where('medicine_id', $medicine->id)
                        ->where('quantity', '>', 0)
                        ->orderByRaw('expiry_date IS NULL, expiry_date ASC')
                        ->get();

                    foreach ($batches as $batch) {
                        if ($remaining <= 0) {
                            break;
                        }
                        $take = min($remaining, $batch->quantity);
                        $batch->decrement('quantity', $take);
                        $usedBatch = $usedBatch ?? $batch->batch_number;
                        $remaining -= $take;
                    }

                    $newStock = max(0, $medicine->stock - $qty);
                    $medicine->update(['stock' => $newStock]);

                    MedicineMovement::withoutClinicScope()->create([
                        'klinik_id' => $klinikId,
                        'medicine_id' => $medicine->id,
                        'batch_number' => $usedBatch,
                        'reference' => $visit->rx_number,
                        'qty_in' => 0,
                        'qty_out' => $qty,
                        'balance_after' => $newStock,
                        'created_by' => auth()->id(),
                    ]);
                }
            }

            Invoice::syncFromVisit($visit->fresh(['patient', 'poli', 'practitioner', 'queue']));
        });

        SyncSatuSehat::send('visit', $visit->id, 'finish', $visit->klinik_id);

        return back()->with('success', "Obat kunjungan {$visit->visit_number} ({$visit->rx_number}) berhasil diserahkan.");
    }
}
