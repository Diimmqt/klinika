<?php

namespace App\Http\Controllers;

use App\Models\CashierShift;
use App\Models\ClinicService;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class CashierController extends Controller
{
    private function authorizeKasir(): void
    {
        $user = auth()->user();
        abort_unless($user && ($user->hasAnyRole(['kasir', 'super_admin']) || $user->hasAnyPermission(['invoice.create', 'payment.create'])), 403);
    }

    private function rupiah(int|float $amount): string
    {
        return 'Rp' . number_format((float) $amount, 0, ',', '.');
    }

    private function rupiahAbbr(int|float $amount): string
    {
        if ($amount >= 1000000) {
            return 'Rp' . number_format($amount / 1000000, 2, ',', '.') . ' jt';
        }

        return $this->rupiah($amount);
    }

    /**
     * Dashboard Kasir - Kas dan tagihan hari ini.
     */
    public function index(Request $request): View
    {
        $this->authorizeKasir();

        Invoice::syncCompletedVisitsForClinic(User::activeClinicCode());

        $today = date('Y-m-d');
        $unpaidQuery = Invoice::with(['visit.patient', 'visit.poli'])->where('status', 'unpaid');
        $unpaidCount = (clone $unpaidQuery)->count();
        $unpaidTotal = (int) (clone $unpaidQuery)->sum('total_amount');

        $todayPayments = Payment::whereDate('created_at', $today)->get();
        $paidCount = $todayPayments->count();
        $paidTotal = (int) $todayPayments->sum('amount');

        $latestShift = CashierShift::latest('id')->first();
        $diffAmount = $latestShift?->difference ?? 0;

        $stats = [
            'unpaid_count'    => $unpaidCount,
            'unpaid_total'    => $this->rupiah($unpaidTotal),
            'paid_count'      => $paidCount,
            'paid_total_abbr' => $this->rupiahAbbr($paidTotal),
            'paid_total'      => $this->rupiah($paidTotal),
            'diff'            => $diffAmount >= 0 ? $this->rupiah($diffAmount) : ('-' . $this->rupiah(abs($diffAmount))),
        ];

        $unpaidInvoices = (clone $unpaidQuery)
            ->latest('id')
            ->take(10)
            ->get()
            ->map(fn (Invoice $inv) => [
                'invoice_number' => $inv->invoice_number,
                'patient_name'   => $inv->visit?->patient?->name ?? '—',
                'mrn'            => $inv->visit?->patient?->medical_record_number ?? '—',
                'visit_number'   => $inv->visit?->visit_number ?? '—',
                'total'          => $this->rupiah($inv->total_amount),
                'status'         => 'Belum dibayar',
            ])
            ->all();

        $methodSummary = collect(['Tunai', 'QRIS', 'Transfer'])->map(function (string $method) use ($todayPayments) {
            $rows = $todayPayments->where('payment_method', $method);

            return [
                'method' => $method,
                'count' => $rows->count(),
                'total' => $this->rupiah((int) $rows->sum('amount')),
            ];
        })->all();

        $tunaiToday = (int) $todayPayments->where('payment_method', 'Tunai')->sum('amount');
        $cashSummary = [
            'tunai_today' => $this->rupiah($tunaiToday),
            'nontunai_today' => $this->rupiah(max(0, $paidTotal - $tunaiToday)),
        ];

        return view('kasir.index', compact('stats', 'unpaidInvoices', 'methodSummary', 'cashSummary'));
    }

    /**
     * Daftar Tagihan / Invoices Kasir.
     */
    public function invoices(Request $request): View
    {
        $this->authorizeKasir();

        Invoice::syncCompletedVisitsForClinic(User::activeClinicCode());

        $search = trim((string) $request->input('search', ''));
        $status = (string) $request->input('status', 'all');
        $date = trim((string) $request->input('date', ''));

        $unpaidQuery = Invoice::where('status', 'unpaid');
        $paidTodayQuery = Invoice::where('status', 'paid')->whereDate('paid_at', date('Y-m-d'));

        $stats = [
            'unpaid_count'       => (clone $unpaidQuery)->count(),
            'unpaid_total'       => $this->rupiah((int) (clone $unpaidQuery)->sum('total_amount')),
            'paid_count'         => (clone $paidTodayQuery)->count(),
            'paid_total'         => $this->rupiah((int) (clone $paidTodayQuery)->sum('total_amount')),
            'pending_validation' => 0,
        ];

        $normalizedStatus = match (strtolower($status)) {
            'belum dibayar', 'unpaid' => 'unpaid',
            'lunas', 'paid' => 'paid',
            default => '',
        };

        $invoices = Invoice::query()
            ->with(['visit.patient', 'visit.poli'])
            ->when($normalizedStatus !== '', fn ($q) => $q->where('status', $normalizedStatus))
            ->when($date !== '', fn ($q) => $q->whereDate('created_at', $date))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('invoice_number', 'like', "%{$search}%")
                        ->orWhereHas('visit', fn ($vq) => $vq->where('visit_number', 'like', "%{$search}%"))
                        ->orWhereHas('visit.patient', function ($pq) use ($search) {
                            $pq->where('name', 'like', "%{$search}%")
                                ->orWhere('medical_record_number', 'like', "%{$search}%");
                        });
                });
            })
            ->latest('id')
            ->get()
            ->map(function (Invoice $inv) {
                $isPaid = $inv->status === 'paid';

                return [
                    'invoice_number' => $inv->invoice_number,
                    'date_time'      => $inv->created_at?->translatedFormat('j M • H.i') ?? '—',
                    'patient_name'   => $inv->visit?->patient?->name ?? '—',
                    'mrn'            => $inv->visit?->patient?->medical_record_number ?? '—',
                    'visit_number'   => $inv->visit?->visit_number ?? '—',
                    'total'          => $this->rupiah($inv->total_amount),
                    'status'         => $isPaid ? 'Lunas' : 'Belum dibayar',
                    'is_paid'        => $isPaid,
                    'action_label'   => $isPaid ? 'Kuitansi →' : 'Detail →',
                ];
            })
            ->all();

        return view('kasir.invoices', compact('stats', 'invoices', 'search', 'status', 'date'));
    }

    /**
     * Detail Invoice.
     */
    public function show(string $invoice): View
    {
        $this->authorizeKasir();

        $inv = Invoice::with(['visit.patient', 'visit.poli', 'visit.practitioner', 'visit.queue', 'latestPayment'])
            ->where('invoice_number', $invoice)
            ->firstOrFail();

        $visit = $inv->visit;
        $patient = $visit?->patient;
        $exam = $visit?->doctor_examination ?? [];
        $pharmacy = $visit?->pharmacy_data ?? [];

        $formattedItems = collect($inv->items ?? [])->values()->map(fn (array $item, int $idx) => [
            'index'            => $idx,
            'name'             => $item['name'] ?? 'Item',
            'source'           => $item['source'] ?? 'RME',
            'quantity'         => $item['quantity'] ?? 1,
            'price'            => $this->rupiah($item['price'] ?? 0),
            'subtotal'         => $this->rupiah($item['subtotal'] ?? 0),
            'is_cashier_added' => ($item['source'] ?? '') === 'Tambahan Kasir',
        ])->all();

        $logs = [];
        if (! empty($exam['examined_at'])) {
            $logs[] = Carbon::parse($exam['examined_at'])->format('H.i') . ' • RME final oleh ' . ($exam['doctor_name'] ?? $visit?->practitioner?->name ?? 'Dokter');
        }
        if ($visit?->medication_dispensed_at) {
            $logs[] = $visit->medication_dispensed_at->format('H.i') . ' • Obat diserahkan oleh ' . ($pharmacy['dispensed_by'] ?? 'Apoteker');
        }
        if ($inv->latestPayment) {
            $logs[] = $inv->latestPayment->created_at?->format('H.i') . " • Pembayaran {$inv->latestPayment->payment_method} {$this->rupiah($inv->latestPayment->amount)} oleh {$inv->latestPayment->cashier_name}";
        } else {
            $logs[] = 'Pembayaran: belum ada transaksi.';
        }

        $invoiceData = [
            'invoice_number' => $inv->invoice_number,
            'visit_id'       => $visit?->id,
            'issue_date'     => $inv->created_at?->translatedFormat('j F Y • H.i') ?? '—',
            'insurance'      => 'Umum / pribadi',
            'is_paid'        => $inv->status === 'paid',
            'patient' => [
                'name'         => $patient?->name ?? '—',
                'mrn'          => $patient?->medical_record_number ?? '—',
                'gender'       => $patient?->gender_label ?? '—',
                'birth_date'   => $patient?->birth_date?->translatedFormat('j F Y') ?? '—',
                'age'          => $patient?->age ?? '-',
                'nik'          => $patient?->nik ?: '—',
            ],
            'visit' => [
                'visit_number' => $visit?->visit_number ?? '—',
                'date_time'    => $visit?->visit_date?->translatedFormat('j M Y') ?? '—',
                'poli'         => $visit?->poli?->name ?? '—',
                'doctor'       => $exam['doctor_name'] ?? $visit?->practitioner?->name ?? 'Dokter Pemeriksa',
                'insurance'    => 'Umum / pribadi',
                'queue_code'   => $visit?->queue?->queue_code ?? '—',
                'status'       => $inv->status === 'paid' ? 'Lunas' : 'Menunggu kasir',
            ],
            'items' => $formattedItems,
            'summary' => [
                'subtotal_services' => $this->rupiah($inv->services_amount),
                'subtotal_medicine' => $this->rupiah($inv->medicines_amount),
                'discount'          => $this->rupiah($inv->discount_amount),
                'tax'               => $this->rupiah($inv->tax_amount),
                'total'             => $this->rupiah($inv->total_amount),
                'status'            => $inv->status === 'paid' ? 'Lunas' : 'Belum dibayar',
            ],
            'logs' => $logs,
        ];

        $availableServices = ClinicService::where('is_active', true)
            ->orderBy('category')
            ->orderBy('name')
            ->get();

        return view('kasir.show', compact('invoiceData', 'availableServices'));
    }

    /**
     * Form Pembayaran Invoice.
     */
    public function payment(string $invoice): View
    {
        $this->authorizeKasir();

        $inv = Invoice::with(['visit.patient', 'visit.poli', 'visit.practitioner', 'visit.queue'])
            ->where('invoice_number', $invoice)
            ->firstOrFail();

        $visit = $inv->visit;
        $patient = $visit?->patient;
        $exam = $visit?->doctor_examination ?? [];

        $paymentData = [
            'invoice_number'  => $inv->invoice_number,
            'visit_id'        => $visit?->id,
            'total'           => $inv->total_amount,
            'total_formatted' => $this->rupiah($inv->total_amount),
            'patient' => [
                'name'         => $patient?->name ?? '—',
                'mrn'          => $patient?->medical_record_number ?? '—',
                'gender'       => $patient?->gender_label ?? '—',
                'birth_date'   => $patient?->birth_date?->translatedFormat('j F Y') ?? '—',
                'age'          => $patient?->age ?? '-',
                'nik'          => $patient?->nik ?: '—',
            ],
            'visit' => [
                'visit_number' => $visit?->visit_number ?? '—',
                'date_time'    => $visit?->visit_date?->translatedFormat('j M Y') ?? '—',
                'poli'         => $visit?->poli?->name ?? '—',
                'doctor'       => $exam['doctor_name'] ?? $visit?->practitioner?->name ?? 'Dokter Pemeriksa',
                'insurance'    => 'Umum / pribadi',
                'queue_code'   => $visit?->queue?->queue_code ?? '—',
                'status_badge' => $inv->status === 'paid' ? 'Invoice Lunas' : 'Kunjungan: Menunggu kasir',
            ],
            'summary' => [
                'services' => $this->rupiah($inv->services_amount),
                'medicine' => $this->rupiah($inv->medicines_amount),
                'total'    => $this->rupiah($inv->total_amount),
                'paid'     => $inv->status === 'paid' ? $this->rupiah($inv->total_amount) : 'Rp0',
                'status'   => $inv->status === 'paid' ? 'Lunas' : 'Belum dibayar',
            ],
        ];

        return view('kasir.payment', compact('paymentData'));
    }

    /**
     * Halaman Konfirmasi Pembayaran.
     */
    public function confirm(Request $request, string $invoice): View
    {
        $this->authorizeKasir();

        $inv = Invoice::with(['visit.patient', 'visit.poli'])
            ->where('invoice_number', $invoice)
            ->firstOrFail();

        $visit = $inv->visit;
        $patient = $visit?->patient;

        $paymentMethod = (string) $request->input('payment_method', 'Tunai');
        $rawReceived = (string) $request->input('amount_received', (string) $inv->total_amount);
        $receivedInt = (int) preg_replace('/[^0-9]/', '', $rawReceived);
        $changeInt = max(0, $receivedInt - $inv->total_amount);

        $confirmData = [
            'invoice_number'  => $inv->invoice_number,
            'total_amount'    => $this->rupiah($inv->total_amount),
            'patient' => [
                'name'         => $patient?->name ?? '—',
                'mrn'          => $patient?->medical_record_number ?? '—',
                'nik'          => $patient?->nik ?: '—',
                'visit_number' => $visit?->visit_number ?? '—',
                'visit_date'   => $visit?->visit_date?->translatedFormat('j F Y') ?? '—',
                'poli'         => $visit?->poli?->name ?? '—',
                'cashier'      => auth()->user()?->name ?? 'Kasir',
                'shift'        => 'Shift aktif',
            ],
            'payment_method'  => $paymentMethod,
            'amount_received' => $this->rupiah($receivedInt),
            'amount_received_raw' => $receivedInt,
            'change'          => $this->rupiah($changeInt),
            'balance_after'   => 'Rp0',
        ];

        return view('kasir.confirm', compact('confirmData'));
    }

    /**
     * Proses Simpan Pembayaran.
     */
    public function processPayment(Request $request, string $invoice): RedirectResponse
    {
        $this->authorizeKasir();

        $inv = Invoice::where('invoice_number', $invoice)->firstOrFail();

        $request->validate([
            'payment_method'  => 'required|in:Tunai,QRIS,Transfer',
            'amount_received' => 'required',
        ]);

        $receivedInt = (int) preg_replace('/[^0-9]/', '', (string) $request->input('amount_received'));
        if ($receivedInt < $inv->total_amount) {
            return back()->withInput()->withErrors([
                'amount_received' => 'Nominal diterima tidak boleh kurang dari total tagihan (' . $this->rupiah($inv->total_amount) . ').',
            ]);
        }

        if ($inv->status !== 'paid') {
            DB::transaction(function () use ($inv, $request, $receivedInt) {
                $change = max(0, $receivedInt - $inv->total_amount);
                $suffix = str_replace('INV-', '', $inv->invoice_number);

                Payment::create([
                    'klinik_id'       => $inv->klinik_id,
                    'invoice_id'      => $inv->id,
                    'receipt_number'  => 'KWT-' . $suffix,
                    'trx_number'      => 'TRX-' . date('Ymd') . '-' . str_pad((string) (Payment::count() + 1), 3, '0', STR_PAD_LEFT),
                    'payment_method'  => $request->input('payment_method'),
                    'amount'          => $inv->total_amount,
                    'amount_received' => $receivedInt,
                    'change_amount'   => $change,
                    'notes'           => $request->input('notes'),
                    'cashier_id'      => auth()->id(),
                    'cashier_name'    => auth()->user()?->name ?? 'Kasir',
                ]);

                $inv->update([
                    'status'  => 'paid',
                    'paid_at' => now(),
                ]);
            });
        }

        return redirect()
            ->route('kasir.receipt', $inv->invoice_number)
            ->with('success', "Pembayaran sebesar {$this->rupiah($inv->total_amount)} berhasil dicatat. Kunjungan selesai.");
    }

    /**
     * Kuitansi Pembayaran Berhasil.
     */
    public function receipt(string $invoice): View
    {
        $this->authorizeKasir();

        $inv = Invoice::with(['visit.patient', 'visit.poli', 'visit.practitioner', 'visit.queue', 'latestPayment'])
            ->where('invoice_number', $invoice)
            ->firstOrFail();

        $visit = $inv->visit;
        $patient = $visit?->patient;
        $payment = $inv->latestPayment;
        $exam = $visit?->doctor_examination ?? [];

        $items = collect($inv->items ?? [])->map(fn (array $item) => [
            'name'   => ($item['name'] ?? 'Item') . (($item['quantity'] ?? 1) > 1 ? ' (' . $item['quantity'] . 'x)' : ''),
            'amount' => $this->rupiah($item['subtotal'] ?? 0),
        ])->all();

        $receiptData = [
            'invoice_number' => $inv->invoice_number,
            'visit_id'       => $visit?->id,
            'receipt_number' => $payment?->receipt_number ?? ('KWT-' . str_replace('INV-', '', $inv->invoice_number)),
            'receipt_date'   => ($payment?->created_at ?? $inv->paid_at ?? now())->translatedFormat('j F Y, H.i'),
            'trx_number'     => $payment?->trx_number ?? '—',
            'amount'         => $this->rupiah($inv->total_amount),
            'cashier'        => $payment?->cashier_name ?? auth()->user()?->name ?? 'Kasir',
            'patient' => [
                'name'       => $patient?->name ?? '—',
                'mrn'        => $patient?->medical_record_number ?? '—',
                'gender'     => $patient?->gender_label ?? '—',
                'birth_date' => $patient?->birth_date?->translatedFormat('j F Y') ?? '—',
                'age'        => $patient?->age ?? '-',
                'nik'        => $patient?->nik ?: '—',
            ],
            'visit' => [
                'visit_number' => $visit?->visit_number ?? '—',
                'date_time'    => $visit?->visit_date?->translatedFormat('j M Y') ?? '—',
                'poli'         => $visit?->poli?->name ?? '—',
                'doctor'       => $exam['doctor_name'] ?? $visit?->practitioner?->name ?? 'Dokter Pemeriksa',
                'insurance'    => 'Umum / pribadi',
                'queue_code'   => $visit?->queue?->queue_code ?? '—',
            ],
            'items'        => $items,
            'total'        => $this->rupiah($inv->total_amount),
            'payment_info' => $payment
                ? "{$payment->payment_method} {$this->rupiah($payment->amount_received)} • Kembalian {$this->rupiah($payment->change_amount)} • Saldo Rp0"
                : "Total {$this->rupiah($inv->total_amount)}",
            'timeline' => [
                'steps' => 'Daftar → Perawat → Dokter RME final'
                    . ($visit?->medication_dispensed_at ? ' → Obat diserahkan' : '')
                    . ' → Lunas & selesai.',
                'note'  => 'Nomor antrean ' . ($visit?->queue?->queue_code ?? '—') . ' ditutup. Encounter: ' . ($visit?->visit_number ?? '—') . '.',
            ],
        ];

        return view('kasir.receipt', compact('receiptData'));
    }

    /**
     * Form Penyusunan Tagihan.
     */
    public function createBilling(Request $request): View
    {
        $this->authorizeKasir();

        Invoice::syncCompletedVisitsForClinic(User::activeClinicCode());

        $eligibleVisits = Visit::with(['patient', 'poli', 'queue', 'invoice'])
            ->where('status', '!=', 'cancelled')
            ->orderByDesc('visit_date')
            ->orderByDesc('id')
            ->get()
            ->filter(function (Visit $v) {
                $exam = $v->doctor_examination;
                $isFinal = $v->status === 'completed' || (! empty($exam) && empty($exam['is_draft']));

                return $isFinal && ($v->invoice === null || $v->invoice->status !== 'paid');
            })
            ->values();

        $selectedVisit = $request->filled('visit_id')
            ? $eligibleVisits->firstWhere('id', (int) $request->query('visit_id'))
            : $eligibleVisits->first();

        $billingData = null;
        if ($selectedVisit) {
            $preview = Invoice::syncFromVisit($selectedVisit);
            $items = collect($preview?->items ?? [])->values();
            $services = $items->filter(fn ($i) => ($i['type'] ?? '') === 'service')
                ->map(fn ($i, $idx) => [
                    'index'            => $idx,
                    'name'             => $i['name'],
                    'source'           => $i['source'] ?? 'RME',
                    'qty'              => $i['quantity'],
                    'price'            => $this->rupiah($i['price']),
                    'subtotal'         => $this->rupiah($i['subtotal']),
                    'is_cashier_added' => ($i['source'] ?? '') === 'Tambahan Kasir',
                ])->values()->all();

            $medicines = $items->where('type', 'medicine')->map(fn ($i) => [
                'name' => $i['name'],
                'qty' => $i['quantity'],
                'price' => $this->rupiah($i['price']),
                'subtotal' => $this->rupiah($i['subtotal']),
            ])->values()->all();

            $billingData = [
                'visit_id'           => $selectedVisit->id,
                'invoice_number'     => $preview?->invoice_number,
                'visit_number'       => $selectedVisit->visit_number,
                'patient_name'       => $selectedVisit->patient?->name ?? '—',
                'mrn'                => $selectedVisit->patient?->medical_record_number ?? '—',
                'poli'               => $selectedVisit->poli?->name ?? '—',
                'insurance'          => 'Umum / pribadi',
                'queue_code'         => $selectedVisit->queue?->queue_code ?? '—',
                'date'               => $selectedVisit->visit_date?->translatedFormat('j F Y') ?? '—',
                'clinic'             => $selectedVisit->klinik_id,
                'cashier'            => auth()->user()?->name ?? 'Kasir',
                'services'           => $services,
                'services_subtotal'  => $this->rupiah($preview?->services_amount ?? 0),
                'medicines'          => $medicines,
                'medicines_subtotal' => $this->rupiah($preview?->medicines_amount ?? 0),
                'discount'           => 'Rp0',
                'tax'                => 'Rp0',
                'total'              => $this->rupiah($preview?->total_amount ?? 0),
                'rx_number'          => $selectedVisit->rx_number,
                'dispensed'          => ! is_null($selectedVisit->medication_dispensed_at),
            ];
        }

        $availableServices = ClinicService::where('is_active', true)
            ->orderBy('category')
            ->orderBy('name')
            ->get();

        return view('kasir.billing', compact('billingData', 'eligibleVisits', 'availableServices'));
    }

    /**
     * Simpan Penyusunan Tagihan.
     */
    public function storeBilling(Request $request): RedirectResponse
    {
        $this->authorizeKasir();

        $visitId = $request->input('visit_id');
        if ($visitId) {
            $visit = Visit::findOrFail($visitId);
            $inv = Invoice::syncFromVisit($visit);

            if ($inv) {
                return redirect()
                    ->route('kasir.show', $inv->invoice_number)
                    ->with('success', "Tagihan {$inv->invoice_number} untuk {$visit->patient?->name} ({$visit->visit_number}) berhasil disusun.");
            }
        }

        return redirect()
            ->route('kasir.invoices')
            ->with('info', 'Belum ada kunjungan layak tagih yang dipilih.');
    }

    /**
     * Tambahkan item layanan tambahan dari Master Tarif Klinik (harga terkunci mengikuti Admin Klinik).
     */
    public function addServiceItem(Request $request, string $invoice): RedirectResponse
    {
        $this->authorizeKasir();

        $inv = Invoice::where('invoice_number', $invoice)->firstOrFail();
        if ($inv->status === 'paid') {
            return back()->with('error', 'Invoice yang sudah lunas tidak dapat diubah.');
        }

        $validated = $request->validate([
            'clinic_service_id' => ['required', 'integer'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:99'],
        ]);

        $service = ClinicService::where('is_active', true)->findOrFail((int) $validated['clinic_service_id']);
        $qty = max(1, (int) ($validated['quantity'] ?? 1));

        $items = is_array($inv->items) ? $inv->items : [];
        $items[] = [
            'name' => $service->name,
            'type' => 'service',
            'source' => 'Tambahan Kasir',
            'service_id' => $service->id,
            'quantity' => $qty,
            'price' => $service->price,
            'subtotal' => $service->price * $qty,
        ];

        $this->recalculateInvoiceTotals($inv, $items);

        return back()->with('success', "Layanan '{$service->name}' ({$service->formatted_price} × {$qty}) ditambahkan ke tagihan.");
    }

    /**
     * Hapus item layanan tambahan yang ditambahkan kasir (item asal RME tidak dapat dihapus kasir).
     */
    public function removeServiceItem(string $invoice, int $index): RedirectResponse
    {
        $this->authorizeKasir();

        $inv = Invoice::where('invoice_number', $invoice)->firstOrFail();
        if ($inv->status === 'paid') {
            return back()->with('error', 'Invoice yang sudah lunas tidak dapat diubah.');
        }

        $items = array_values(is_array($inv->items) ? $inv->items : []);
        if (! isset($items[$index])) {
            return back()->with('error', 'Item layanan tidak ditemukan.');
        }

        if (($items[$index]['source'] ?? '') !== 'Tambahan Kasir') {
            return back()->with('error', 'Item layanan dari pemeriksaan RME tidak dapat dihapus oleh kasir.');
        }

        $removedName = $items[$index]['name'] ?? 'Item';
        unset($items[$index]);
        $this->recalculateInvoiceTotals($inv, array_values($items));

        return back()->with('success', "Item tambahan '{$removedName}' dihapus dari tagihan.");
    }

    private function recalculateInvoiceTotals(Invoice $inv, array $items): void
    {
        $servicesAmount = (int) collect($items)->where('type', 'service')->sum('subtotal');
        $medicinesAmount = (int) collect($items)->where('type', 'medicine')->sum('subtotal');
        $totalAmount = max(0, $servicesAmount + $medicinesAmount - (int) $inv->discount_amount + (int) $inv->tax_amount);

        $inv->update([
            'items' => $items,
            'services_amount' => $servicesAmount,
            'medicines_amount' => $medicinesAmount,
            'total_amount' => $totalAmount,
        ]);
    }

    /**
     * Rekap Kas - pantau penerimaan & rekonsiliasi shift.
     */
    public function rekapKas(Request $request): View
    {
        $this->authorizeKasir();

        $tanggal = (string) $request->input('tanggal', date('Y-m-d'));
        $shift   = (string) $request->input('shift', 'Pagi • 08.00–14.00');
        $kasir   = (string) $request->input('kasir', auth()->user()?->name ?? 'Kasir');

        $payments = Payment::with('invoice.visit.patient')
            ->when($tanggal !== '', fn ($q) => $q->whereDate('created_at', $tanggal))
            ->latest('id')
            ->get();

        $totalPenerimaan = (int) $payments->sum('amount');
        $totalTransaksi = $payments->count();

        $tunaiRows = $payments->where('payment_method', 'Tunai');
        $qrisRows = $payments->where('payment_method', 'QRIS');
        $transferRows = $payments->where('payment_method', 'Transfer');

        $penerimaanTunai = (int) $tunaiRows->sum('amount');
        $penerimaanQris = (int) $qrisRows->sum('amount');
        $penerimaanTransfer = (int) $transferRows->sum('amount');
        $penerimaanNontunai = $penerimaanQris + $penerimaanTransfer;

        $pct = fn (int $val) => $totalPenerimaan > 0 ? number_format(($val / $totalPenerimaan) * 100, 1, ',', '.') . '%' : '0%';
        $expectedCashNumeric = $penerimaanTunai;

        $summary = [
            'total_penerimaan'    => $this->rupiah($totalPenerimaan),
            'total_transaksi'     => $totalTransaksi,
            'penerimaan_tunai'    => $this->rupiah($penerimaanTunai),
            'tunai_transaksi'     => $tunaiRows->count(),
            'tunai_pct'           => $pct($penerimaanTunai),
            'penerimaan_nontunai' => $this->rupiah($penerimaanNontunai),
            'nontunai_desc'       => 'QRIS dan transfer • ' . ($qrisRows->count() + $transferRows->count()) . ' transaksi',
            'saldo_diharapkan'    => $this->rupiah($expectedCashNumeric),
            'saldo_desc'          => 'Penerimaan tunai pada tanggal terpilih',
        ];

        $metodePembayaran = [
            ['metode' => 'Tunai',         'transaksi' => $tunaiRows->count(),    'penerimaan' => $this->rupiah($penerimaanTunai),    'kontribusi' => $pct($penerimaanTunai)],
            ['metode' => 'QRIS',          'transaksi' => $qrisRows->count(),     'penerimaan' => $this->rupiah($penerimaanQris),     'kontribusi' => $pct($penerimaanQris)],
            ['metode' => 'Transfer bank', 'transaksi' => $transferRows->count(), 'penerimaan' => $this->rupiah($penerimaanTransfer), 'kontribusi' => $pct($penerimaanTransfer)],
            ['metode' => 'Total',         'transaksi' => $totalTransaksi,        'penerimaan' => $this->rupiah($totalPenerimaan),    'kontribusi' => $totalTransaksi > 0 ? '100%' : '0%'],
        ];

        $pergerakanKas = [
            'modal_awal'  => 'Rp0',
            'penerimaan'  => '+' . $this->rupiah($penerimaanTunai),
            'pengeluaran' => 'Rp0',
            'saldo_akhir' => $this->rupiah($expectedCashNumeric),
            'catatan'     => 'Penerimaan QRIS dan transfer tidak menambah saldo kas fisik.',
        ];

        $rincianTransaksi = $payments->take(15)->map(fn (Payment $p) => [
            'waktu'      => $p->created_at?->format('H.i') ?? '—',
            'invoice'    => $p->invoice?->invoice_number ?? '—',
            'pasien'     => $p->invoice?->visit?->patient?->name ?? '—',
            'metode'     => $p->payment_method,
            'penerimaan' => $this->rupiah($p->amount),
            'status'     => 'Berhasil',
        ])->all();

        $riwayatShift = CashierShift::latest('id')->take(10)->get()->map(fn (CashierShift $sh) => [
            'tanggal'          => $sh->shift_date?->translatedFormat('j M Y') ?? '—',
            'shift'            => $sh->shift_name,
            'kasir'            => $sh->cashier_name,
            'saldo_diharapkan' => $this->rupiah($sh->expected_cash),
            'kas_fisik'        => $this->rupiah($sh->physical_cash),
            'selisih'          => $sh->difference >= 0 ? $this->rupiah($sh->difference) : ('-' . $this->rupiah(abs($sh->difference))),
            'ditutup'          => $sh->closed_at ? ($sh->closed_at->format('H.i') . ' WIB') : '—',
        ])->all();

        return view('kasir.rekap', compact(
            'tanggal', 'shift', 'kasir', 'expectedCashNumeric',
            'summary', 'metodePembayaran', 'pergerakanKas',
            'rincianTransaksi', 'riwayatShift'
        ));
    }

    /**
     * Tutup Shift - simpan rekonsiliasi kas.
     */
    public function tutupShift(Request $request): RedirectResponse
    {
        $this->authorizeKasir();

        $validated = $request->validate([
            'kas_fisik' => 'required|numeric|min:0',
            'tanggal' => 'nullable|date',
            'shift' => 'nullable|string|max:60',
            'catatan' => 'nullable|string|max:500',
        ]);

        $shiftDate = $validated['tanggal'] ?? date('Y-m-d');
        $expectedCash = (int) Payment::whereDate('created_at', $shiftDate)
            ->where('payment_method', 'Tunai')
            ->sum('amount');
        $physicalCash = (int) $validated['kas_fisik'];

        CashierShift::create([
            'shift_date'    => $shiftDate,
            'shift_name'    => $validated['shift'] ?? 'Shift Kasir',
            'cashier_name'  => auth()->user()?->name ?? 'Kasir',
            'opening_cash'  => 0,
            'expected_cash' => $expectedCash,
            'physical_cash' => $physicalCash,
            'difference'    => $physicalCash - $expectedCash,
            'notes'         => $validated['catatan'] ?? null,
            'closed_at'     => now(),
        ]);

        return redirect()
            ->route('kasir.rekap')
            ->with('success', 'Shift berhasil ditutup. Rekonsiliasi kas tersimpan.');
    }
}
