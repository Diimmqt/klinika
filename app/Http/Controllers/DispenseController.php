<?php

namespace App\Http\Controllers;

use App\Jobs\SyncSatuSehat;
use App\Models\Visit;
use Illuminate\Http\RedirectResponse;

/**
 * Penyerahan obat per kunjungan (apoteker) -> MedicationDispense + Encounter Finished di latar belakang.
 */
class DispenseController extends Controller
{
    public function store(Visit $visit): RedirectResponse
    {
        abort_unless(auth()->user()?->hasAnyRole(['apoteker', 'super_admin', 'admin_klinik']), 403);

        if (empty($visit->doctor_examination) || ($visit->doctor_examination['is_draft'] ?? false)) {
            return back()->with('error', 'Pemeriksaan dokter untuk kunjungan ini belum selesai.');
        }

        if (! $visit->medication_dispensed_at) {
            $visit->update(['medication_dispensed_at' => now()]);
        }

        SyncSatuSehat::send('visit', $visit->id, 'finish', $visit->klinik_id);

        return back()->with('success', "Obat kunjungan {$visit->visit_number} ditandai sudah diserahkan.");
    }
}
