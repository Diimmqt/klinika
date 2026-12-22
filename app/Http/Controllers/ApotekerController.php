<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\Medicine;
use App\Models\MedicineBatch;
use App\Models\MedicineMovement;
use App\Models\Visit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ApotekerController extends Controller
{
    private function authorize(): void
    {
        abort_unless(auth()->user()?->hasAnyRole(['apoteker', 'super_admin', 'admin_klinik']), 403);
    }

    /**
     * Ambil seluruh kunjungan dengan pemeriksaan dokter final yang memiliki item resep.
     *
     * @return Collection<int, Visit>
     */
    private function prescriptionVisits(): Collection
    {
        return Visit::query()
            ->with(['patient', 'poli', 'practitioner', 'queue'])
            ->where('status', '!=', 'cancelled')
            ->orderByDesc('visit_date')
            ->orderByDesc('id')
            ->get()
            ->filter(function (Visit $v) {
                $exam = $v->doctor_examination;

                return ! empty($exam)
                    && empty($exam['is_draft'])
                    && ! empty($v->prescriptions);
            })
            ->values();
    }

    /**
     * @return array<string, mixed>
     */
    private function mapVisitToResepRow(Visit $v): array
    {
        $exam = $v->doctor_examination;
        $examinedAt = ! empty($exam['examined_at']) ? Carbon::parse($exam['examined_at']) : $v->updated_at;

        return [
            'visit_id'  => $v->id,
            'id'        => $v->rx_number,
            'masuk'     => $examinedAt ? $examinedAt->format('H.i') : '—',
            'tanggal'   => $v->visit_date ? $v->visit_date->translatedFormat('j M Y') : '—',
            'pasien'    => $v->patient?->name ?? '—',
            'rm'        => $v->patient?->medical_record_number ?? '—',
            'kunjungan' => $v->visit_number,
            'dokter'    => $exam['doctor_name'] ?? $v->practitioner?->name ?? 'Dokter Pemeriksa',
            'status'    => $v->pharmacy_status,
            'items_cnt' => count($v->prescriptions),
        ];
    }

    public function index(): View
    {
        $this->authorize();

        $allRxVisits = $this->prescriptionVisits();
        $today = date('Y-m-d');

        $stats = [
            'menunggu' => $allRxVisits->filter(fn (Visit $v) => $v->pharmacy_status === 'Menunggu verifikasi')->count(),
            'diracik' => $allRxVisits->filter(fn (Visit $v) => in_array($v->pharmacy_status, ['Diracik', 'Siap diserahkan'], true))->count(),
            'diserahkan_hari_ini' => $allRxVisits->filter(fn (Visit $v) => $v->medication_dispensed_at && $v->medication_dispensed_at->format('Y-m-d') === $today)->count(),
            'stok_rendah' => Medicine::where('is_active', true)->whereColumn('stock', '<=', 'min_stock')->count(),
        ];

        $lowStockMedicines = Medicine::where('is_active', true)
            ->whereColumn('stock', '<=', 'min_stock')
            ->orderBy('stock')
            ->take(5)
            ->get();

        $resep = $allRxVisits->take(10)->map(fn (Visit $v) => $this->mapVisitToResepRow($v))->all();

        $inventoryStats = [
            'active_medicines' => Medicine::where('is_active', true)->count(),
            'total_batches' => MedicineBatch::where('quantity', '>', 0)->count(),
            'expiring_batches' => MedicineBatch::where('quantity', '>', 0)
                ->whereNotNull('expiry_date')
                ->whereDate('expiry_date', '<=', now()->addDays(90))
                ->count(),
        ];

        return view('apoteker.index', compact('resep', 'stats', 'lowStockMedicines', 'inventoryStats'));
    }

    public function resepIndex(Request $request): View
    {
        $this->authorize();

        $search = trim((string) $request->query('search', ''));
        $statusFilter = trim((string) $request->query('status', ''));
        $dateFilter = trim((string) $request->query('date', ''));

        $allRxVisits = $this->prescriptionVisits();

        $stats = [
            'menunggu' => $allRxVisits->filter(fn (Visit $v) => $v->pharmacy_status === 'Menunggu verifikasi')->count(),
            'diracik' => $allRxVisits->filter(fn (Visit $v) => $v->pharmacy_status === 'Diracik')->count(),
            'siap' => $allRxVisits->filter(fn (Visit $v) => $v->pharmacy_status === 'Siap diserahkan')->count(),
            'diserahkan' => $allRxVisits->filter(fn (Visit $v) => $v->pharmacy_status === 'Diserahkan')->count(),
        ];

        $filtered = $allRxVisits->filter(function (Visit $v) use ($search, $statusFilter, $dateFilter) {
            if ($dateFilter !== '' && $v->visit_date?->format('Y-m-d') !== $dateFilter) {
                return false;
            }
            if ($statusFilter !== '' && $statusFilter !== 'Semua status' && $v->pharmacy_status !== $statusFilter) {
                return false;
            }
            if ($search !== '') {
                $haystack = strtolower(implode(' ', [
                    $v->rx_number,
                    $v->visit_number,
                    $v->patient?->name ?? '',
                    $v->patient?->medical_record_number ?? '',
                ]));

                return str_contains($haystack, strtolower($search));
            }

            return true;
        });

        $resep = $filtered->map(fn (Visit $v) => $this->mapVisitToResepRow($v))->values()->all();

        return view('apoteker.resep.index', compact('resep', 'stats', 'search', 'statusFilter', 'dateFilter'));
    }

    public function resepShow(string $rx): View
    {
        $this->authorize();

        $visit = $this->prescriptionVisits()
            ->first(fn (Visit $v) => $v->rx_number === $rx || $v->visit_number === $rx);

        abort_unless($visit !== null, 404, 'Resep tidak ditemukan di klinik aktif.');

        $exam = $visit->doctor_examination;
        $pharmacyData = $visit->pharmacy_data;
        $klinikId = (string) $visit->klinik_id;

        $items = [];
        $batches = [];
        $totalMedicinePrice = 0;

        foreach ($visit->prescriptions as $item) {
            $medName = trim((string) ($item['medicine_name'] ?? 'Obat'));
            $qty = max(1, (int) ($item['quantity'] ?? 1));
            $matchedMed = Invoice::findMatchingMedicine($klinikId, $item);
            $price = $matchedMed?->price ?? 5000;
            $subtotal = $price * $qty;
            $totalMedicinePrice += $subtotal;

            $items[] = [
                'medicine_name' => $medName,
                'kfa_code' => $item['kfa_code'] ?? '',
                'dose' => $item['dose'] ?? '—',
                'frequency' => $item['frequency'] ?? '—',
                'instruction' => $item['instruction'] ?? '—',
                'quantity' => $qty,
                'notes' => $item['notes'] ?? '',
                'price' => $price,
                'subtotal' => $subtotal,
            ];

            $batch = $matchedMed
                ? MedicineBatch::withoutClinicScope()
                    ->where('medicine_id', $matchedMed->id)
                    ->where('quantity', '>', 0)
                    ->orderByRaw('expiry_date IS NULL, expiry_date ASC')
                    ->first()
                : null;

            $availableStock = $matchedMed?->stock ?? null;
            $batches[] = [
                'medicine_name' => $medName,
                'batch_number' => $batch?->batch_number ?? ($matchedMed ? 'Belum ada batch' : 'Belum di katalog'),
                'expiry_date' => $batch?->expiry_date ? $batch->expiry_date->translatedFormat('j M Y') : '—',
                'available' => $availableStock !== null ? "{$availableStock} {$matchedMed->unit}" : 'Manual',
                'needed' => $qty,
                'ready' => $visit->medication_dispensed_at
                    ? 'Sudah diserahkan'
                    : ($availableStock === null ? 'Sesuai resep' : ($availableStock >= $qty ? 'Siap' : 'Stok kurang')),
                'is_ready' => $visit->medication_dispensed_at !== null || $availableStock === null || $availableStock >= $qty,
            ];
        }

        $timeline = [];
        if (! empty($exam['examined_at'])) {
            $timeline[] = [
                'time' => Carbon::parse($exam['examined_at'])->format('H.i'),
                'label' => 'Resep diterima dari RME final dokter',
            ];
        }
        if (! empty($pharmacyData['verified_at'])) {
            $timeline[] = [
                'time' => Carbon::parse($pharmacyData['verified_at'])->format('H.i'),
                'label' => 'Verifikasi farmasi (' . ($pharmacyData['updated_by'] ?? 'Apoteker') . ')',
            ];
        }
        if ($visit->medication_dispensed_at) {
            $timeline[] = [
                'time' => $visit->medication_dispensed_at->format('H.i'),
                'label' => 'Obat diserahkan oleh ' . ($pharmacyData['dispensed_by'] ?? 'Apoteker'),
            ];
        }

        return view('apoteker.resep.show', compact(
            'visit',
            'rx',
            'exam',
            'pharmacyData',
            'items',
            'batches',
            'totalMedicinePrice',
            'timeline'
        ));
    }

    public function updateResepStatus(Request $request, Visit $visit): RedirectResponse
    {
        $this->authorize();

        if ($visit->medication_dispensed_at) {
            return back()->with('error', 'Obat sudah diserahkan kepada pasien sehingga status resep tidak dapat diubah lagi.');
        }

        $validated = $request->validate([
            'status' => 'required|in:diracik,siap_diserahkan',
            'pharmacist_notes' => 'nullable|string|max:1000',
        ]);

        $payload = $visit->clinical_payload;
        $existingPharmacy = is_array($payload['pharmacy'] ?? null) ? $payload['pharmacy'] : [];
        $now = now()->format('Y-m-d H:i:s');

        $payload['pharmacy'] = array_merge($existingPharmacy, [
            'status' => $validated['status'],
            'notes' => trim((string) ($validated['pharmacist_notes'] ?? ($existingPharmacy['notes'] ?? ''))),
            'verified_at' => $existingPharmacy['verified_at'] ?? $now,
            'updated_by' => auth()->user()?->name ?? 'Apoteker',
        ]);

        $visit->update(['complaint' => json_encode($payload, JSON_UNESCAPED_UNICODE)]);

        $label = $validated['status'] === 'diracik' ? 'Diracik' : 'Siap diserahkan';

        return back()->with('success', "Status resep {$visit->rx_number} diperbarui menjadi {$label}.");
    }

    public function obatIndex(Request $request): View
    {
        $this->authorize();

        $search = trim((string) $request->query('search', ''));
        $statusFilter = (string) $request->query('status', 'active');
        $unitFilter = trim((string) $request->query('unit', ''));

        $obat = Medicine::query()
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('code', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%")
                        ->orWhere('kfa_code', 'like', "%{$search}%");
                });
            })
            ->when($statusFilter === 'active', fn ($q) => $q->where('is_active', true))
            ->when($statusFilter === 'inactive', fn ($q) => $q->where('is_active', false))
            ->when($unitFilter !== '', fn ($q) => $q->where('unit', $unitFilter))
            ->orderBy('code')
            ->get();

        $editId = $request->query('edit');
        $editMedicine = null;
        if ($editId !== null && $editId !== '') {
            $editMedicine = Medicine::where('id', $editId)->orWhere('code', $editId)->first();
        }

        $units = Medicine::distinct()->pluck('unit')->filter()->values();

        return view('apoteker.obat.index', compact('obat', 'editMedicine', 'editId', 'search', 'statusFilter', 'unitFilter', 'units'));
    }

    public function obatStore(Request $request): RedirectResponse
    {
        $this->authorize();

        $validated = $request->validate([
            'medicine_id' => 'nullable|integer',
            'code' => 'nullable|string|max:30',
            'nama' => 'required|string|max:150',
            'kekuatan' => 'nullable|string|max:100',
            'bentuk' => 'required|string|max:50',
            'kfa_code' => 'nullable|string|max:40',
            'harga' => 'required',
            'min' => 'required|integer|min:0',
            'status' => 'required|in:Aktif,Nonaktif',
        ]);

        $cleanPrice = (int) preg_replace('/[^0-9]/', '', (string) $validated['harga']);

        $medicine = ! empty($validated['medicine_id'])
            ? Medicine::find($validated['medicine_id'])
            : null;

        if ($medicine) {
            $medicine->update([
                'code' => trim((string) (($validated['code'] ?? null) ?: $medicine->code)),
                'name' => trim($validated['nama']),
                'strength' => ! empty($validated['kekuatan']) ? trim((string) $validated['kekuatan']) : null,
                'unit' => trim($validated['bentuk']),
                'kfa_code' => ! empty($validated['kfa_code']) ? trim((string) $validated['kfa_code']) : null,
                'price' => $cleanPrice,
                'min_stock' => (int) $validated['min'],
                'is_active' => $validated['status'] === 'Aktif',
            ]);

            return redirect()
                ->route('apoteker.obat.index')
                ->with('success', "Data obat '{$medicine->full_name}' berhasil diperbarui.");
        }

        $nextNumber = Medicine::count() + 1;
        $code = trim((string) (($validated['code'] ?? null) ?: sprintf('OBT-%03d', $nextNumber)));
        while (Medicine::where('code', $code)->exists()) {
            $nextNumber++;
            $code = sprintf('OBT-%03d', $nextNumber);
        }

        $created = Medicine::create([
            'code' => $code,
            'name' => trim($validated['nama']),
            'strength' => ! empty($validated['kekuatan']) ? trim((string) $validated['kekuatan']) : null,
            'unit' => trim($validated['bentuk']),
            'kfa_code' => ! empty($validated['kfa_code']) ? trim((string) $validated['kfa_code']) : null,
            'price' => $cleanPrice,
            'stock' => 0,
            'min_stock' => (int) $validated['min'],
            'is_active' => $validated['status'] === 'Aktif',
        ]);

        return redirect()
            ->route('apoteker.obat.index')
            ->with('success', "Obat baru '{$created->full_name}' ({$created->code}) berhasil ditambahkan.");
    }

    public function stokIndex(Request $request): View
    {
        $this->authorize();

        $search = trim((string) $request->query('search', ''));
        $stockFilter = trim((string) $request->query('stock_status', ''));
        $mutasiParam = trim((string) $request->query('mutasi', ''));

        $batches = MedicineBatch::with('medicine')
            ->whereHas('medicine')
            ->when($search !== '', function ($q) use ($search) {
                $q->where('batch_number', 'like', "%{$search}%")
                    ->orWhereHas('medicine', fn ($mq) => $mq->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%"));
            })
            ->orderByRaw('expiry_date IS NULL, expiry_date ASC')
            ->get()
            ->filter(function (MedicineBatch $b) use ($stockFilter) {
                if ($stockFilter === 'low') {
                    return $b->medicine->stock <= $b->medicine->min_stock;
                }
                if ($stockFilter === 'ok') {
                    return $b->medicine->stock > $b->medicine->min_stock;
                }

                return true;
            })
            ->values();

        $lowStockMedicines = Medicine::where('is_active', true)
            ->whereColumn('stock', '<=', 'min_stock')
            ->orderBy('stock')
            ->get();

        $medicines = Medicine::where('is_active', true)->orderBy('name')->get();

        $selectedMedicine = null;
        if ($mutasiParam !== '') {
            $batchMatch = MedicineBatch::with('medicine')->where('batch_number', $mutasiParam)->first();
            $selectedMedicine = $batchMatch?->medicine ?? Medicine::where('id', $mutasiParam)->orWhere('code', $mutasiParam)->first();
        }
        if (! $selectedMedicine) {
            $selectedMedicine = $medicines->first();
        }

        $movements = $selectedMedicine
            ? MedicineMovement::where('medicine_id', $selectedMedicine->id)->latest('id')->take(15)->get()
            : collect();

        return view('apoteker.stok.index', compact(
            'batches',
            'lowStockMedicines',
            'medicines',
            'selectedMedicine',
            'movements',
            'search',
            'stockFilter',
            'mutasiParam'
        ));
    }

    public function stokStore(Request $request): RedirectResponse
    {
        $this->authorize();

        $validated = $request->validate([
            'medicine_id' => 'nullable|integer',
            'obat' => 'nullable|string|max:150',
            'dokumen' => 'required|string|max:80',
            'jumlah' => 'required|integer|min:1',
            'batch' => 'required|string|max:80',
            'kadaluwarsa' => 'nullable|date',
        ]);

        $medicine = ! empty($validated['medicine_id'])
            ? Medicine::find($validated['medicine_id'])
            : Medicine::get()->first(fn (Medicine $m) => strtolower($m->full_name) === strtolower(trim((string) ($validated['obat'] ?? ''))) || strtolower($m->name) === strtolower(trim((string) ($validated['obat'] ?? ''))));

        if (! $medicine) {
            return back()->withInput()->withErrors(['medicine_id' => 'Pilih obat dari katalog terlebih dahulu (tambahkan di menu Data Obat jika belum ada).']);
        }

        $qty = (int) $validated['jumlah'];

        DB::transaction(function () use ($medicine, $validated, $qty) {
            MedicineBatch::create([
                'medicine_id' => $medicine->id,
                'batch_number' => trim($validated['batch']),
                'source_document' => trim($validated['dokumen']),
                'expiry_date' => $validated['kadaluwarsa'] ?: null,
                'quantity' => $qty,
            ]);

            $newStock = $medicine->stock + $qty;
            $medicine->update(['stock' => $newStock]);

            MedicineMovement::create([
                'medicine_id' => $medicine->id,
                'batch_number' => trim($validated['batch']),
                'reference' => trim($validated['dokumen']),
                'qty_in' => $qty,
                'qty_out' => 0,
                'balance_after' => $newStock,
                'created_by' => auth()->id(),
            ]);
        });

        return redirect()
            ->route('apoteker.stok.index', ['mutasi' => trim($validated['batch'])])
            ->with('success', "Penerimaan {$qty} {$medicine->unit} {$medicine->full_name} (batch {$validated['batch']}) berhasil disimpan.");
    }
}
