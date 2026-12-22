<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreVisitRequest;
use App\Jobs\SyncSatuSehat;
use App\Models\Patient;
use App\Models\Poli;
use App\Models\Practitioner;
use App\Models\Queue;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class VisitController extends Controller
{
    private function authorizeVisitView(): void
    {
        $user = auth()->user();
        abort_unless(
            $user && ($user->hasAnyRole(['super_admin', 'admin_klinik', 'pendaftaran', 'perawat', 'dokter', 'apoteker', 'kasir', 'manajemen']) || $user->can('visit.view')),
            403
        );
    }

    private function authorizeVisitManage(): void
    {
        $user = auth()->user();
        abort_unless(
            $user && ($user->hasAnyRole(['super_admin', 'admin_klinik', 'pendaftaran']) || $user->can('visit.create')),
            403
        );
    }

    /**
     * Display a listing of clinic visits with filter and search.
     */
    public function index(Request $request): View
    {
        $this->authorizeVisitView();

        $search = trim((string) $request->input('search'));
        $status = (string) $request->input('status', '');
        $date = (string) $request->input('date', '');

        $normalizedStatus = match ($status) {
            'terdaftar', 'registered' => 'registered',
            'pelayanan', 'in_progress' => 'in_progress',
            'selesai', 'completed' => 'completed',
            'batal', 'cancelled' => 'cancelled',
            default => '',
        };

        $statsBase = Visit::query()
            ->when($date !== '', fn ($q) => $q->whereDate('visit_date', $date));

        $registeredCount = (clone $statsBase)->where('status', 'registered')->count();
        $inProgressCount = (clone $statsBase)->where('status', 'in_progress')->count();
        $completedCount = (clone $statsBase)->where('status', 'completed')->count();
        $cancelledCount = (clone $statsBase)->where('status', 'cancelled')->count();
        $aktifCount = $registeredCount + $inProgressCount;

        $stats = [
            'aktif'             => $aktifCount,
            'aktif_sub'         => "{$registeredCount} terdaftar • {$inProgressCount} dalam pelayanan",
            'selesai'           => $completedCount,
            'selesai_sub'       => 'Semua layanan selesai',
            'batal'             => $cancelledCount,
            'batal_sub'         => 'Terpisah dari kunjungan selesai',
            'total_today'       => $aktifCount,
            'registered_today'  => $registeredCount,
            'in_progress_today' => $inProgressCount,
            'completed_today'   => $completedCount,
        ];

        $visits = Visit::query()
            ->with(['patient', 'poli', 'practitioner', 'queue'])
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('visit_number', 'like', "%{$search}%")
                        ->orWhereHas('patient', function ($pq) use ($search) {
                            $pq->where('name', 'like', "%{$search}%")
                                ->orWhere('medical_record_number', 'like', "%{$search}%");
                        });
                });
            })
            ->when($normalizedStatus !== '', fn ($q) => $q->where('status', $normalizedStatus))
            ->when($date !== '', fn ($q) => $q->whereDate('visit_date', $date))
            ->orderByDesc('visit_date')
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        return view('visits.index', compact('stats', 'visits', 'search', 'status', 'date'));
    }

    /**
     * Show the form for creating a new visit (Step 1 of 2).
     */
    public function create(Request $request): View|RedirectResponse
    {
        $this->authorizeVisitManage();

        $selectedPatient = null;
        if ($request->filled('patient_id')) {
            $selectedPatient = Patient::find($request->patient_id);
        }

        if (! $selectedPatient) {
            $selectedPatient = Patient::first();
        }

        if (! $selectedPatient) {
            return redirect()
                ->route('patients.index')
                ->with('error', 'Belum ada pasien terdaftar di klinik ini. Silakan daftarkan pasien terlebih dahulu.');
        }

        return view('visits.create', $this->buildCreateViewData($selectedPatient));
    }

    /**
     * Show the form for creating a visit for a specific patient (Step 1 of 2).
     */
    public function createForPatient(Patient $patient): View
    {
        $this->authorizeVisitManage();

        return view('visits.create', $this->buildCreateViewData($patient));
    }

    /**
     * @return array<string, mixed>
     */
    private function buildCreateViewData(Patient $selectedPatient): array
    {
        Practitioner::syncMissingUsersForClinic(User::activeClinicCode());

        $polis = Poli::where('is_active', true)->orderBy('name')->get();
        $doctors = Practitioner::where('is_active', true)
            ->where('practitioner_type', 'dokter')
            ->with(['polis' => fn ($q) => $q->orderBy('name')])
            ->orderBy('name')
            ->get();

        $activeVisit = $selectedPatient->visits()
            ->with('poli')
            ->whereIn('status', ['registered', 'in_progress'])
            ->latest('visit_date')
            ->latest('id')
            ->first();

        $lastVisit = $selectedPatient->visits()
            ->with('poli')
            ->latest('visit_date')
            ->latest('id')
            ->first();

        return compact('selectedPatient', 'polis', 'doctors', 'activeVisit', 'lastVisit');
    }

    /**
     * Review & Confirm a visit registration (Step 2 of 2) via POST.
     */
    public function confirm(Request $request): View
    {
        $this->authorizeVisitManage();

        $klinikId = auth()->check() ? User::activeClinicCode() : null;

        $request->validate([
            'patient_id'      => [
                'required',
                $klinikId
                    ? Rule::exists('patients', 'id')->where('klinik_id', $klinikId)
                    : 'exists:patients,id',
            ],
            'visit_date'      => 'required|date',
            'visit_type'      => 'nullable|string',
            'poli_id'         => [
                'required',
                $klinikId
                    ? Rule::exists('polis', 'id')->where('klinik_id', $klinikId)
                    : 'exists:polis,id',
            ],
            'practitioner_id' => [
                'nullable',
                $klinikId
                    ? Rule::exists('practitioners', 'id')->where('klinik_id', $klinikId)
                    : 'exists:practitioners,id',
            ],
            'doctor_name'     => 'nullable|string',
            'insurance'       => 'nullable|string',
            'complaint'       => 'nullable|string|max:1000',
        ]);

        $patient = Patient::findOrFail($request->patient_id);

        $draft = [
            'patient_id'      => $patient->id,
            'visit_date'      => (string) $request->visit_date,
            'visit_type'      => (string) ($request->visit_type ?: 'Rawat jalan / kunjungan ulang'),
            'poli_id'         => $request->poli_id,
            'practitioner_id' => $request->filled('practitioner_id') ? (int) $request->input('practitioner_id') : null,
            'doctor_name'     => (string) ($request->doctor_name ?: ''),
            'insurance'       => (string) ($request->insurance ?: 'Umum / pribadi'),
            'complaint'       => (string) ($request->complaint ?? ''),
        ];

        $request->session()->put('visit_confirm_draft', $draft);

        $data = $this->buildConfirmViewData($patient, $draft);

        return view('visits.confirm', compact('data'));
    }

    /**
     * Render the Visit Confirmation page on GET (page refresh, validation redirect back(), or direct access).
     */
    public function showConfirm(Request $request): View|RedirectResponse
    {
        $this->authorizeVisitManage();

        $draft = $request->session()->get('visit_confirm_draft');

        $patient = null;
        if ($request->filled('patient_id')) {
            $patient = Patient::find($request->input('patient_id'));
        } elseif (is_array($draft) && ! empty($draft['patient_id'])) {
            $patient = Patient::find($draft['patient_id']);
        }

        if (! $patient) {
            $patient = Patient::first();
        }

        if (! $patient) {
            return redirect()
                ->route('patients.index')
                ->with('error', 'Pilih atau daftarkan pasien terlebih dahulu sebelum membuka halaman konfirmasi kunjungan.');
        }

        if (! is_array($draft) || (int) ($draft['patient_id'] ?? 0) !== (int) $patient->id) {
            $defaultPoli = ($request->filled('poli_id') ? Poli::find($request->input('poli_id')) : null)
                ?? Poli::where('is_active', true)->orderBy('name')->first();

            $draft = [
                'patient_id'      => $patient->id,
                'visit_date'      => (string) $request->old('visit_date', date('Y-m-d')),
                'visit_type'      => (string) $request->old('visit_type', 'Rawat jalan / kunjungan ulang'),
                'poli_id'         => $request->old('poli_id', $defaultPoli?->id ?? 1),
                'practitioner_id' => $request->old('practitioner_id'),
                'doctor_name'     => (string) $request->old('doctor_name', ''),
                'insurance'       => (string) $request->old('insurance', 'Umum / pribadi'),
                'complaint'       => (string) $request->old('complaint', ''),
            ];
        }

        $data = $this->buildConfirmViewData($patient, $draft);

        return view('visits.confirm', compact('data'));
    }

    /**
     * @param  array<string, mixed>  $draft
     * @return array<string, mixed>
     */
    private function buildConfirmViewData(Patient $patient, array $draft): array
    {
        Practitioner::syncMissingUsersForClinic(User::activeClinicCode());

        $poli = ! empty($draft['poli_id'])
            ? Poli::find($draft['poli_id'])
            : Poli::where('is_active', true)->orderBy('name')->first();
        $poliName = $poli ? $poli->name : 'Poli Umum';

        $practitioner = null;
        if (! empty($draft['practitioner_id'])) {
            $practitioner = Practitioner::where('is_active', true)
                ->where('practitioner_type', 'dokter')
                ->with('polis')
                ->find((int) $draft['practitioner_id']);
        }

        $draftDoctorName = trim((string) ($draft['doctor_name'] ?? ''));
        if (! $practitioner && $draftDoctorName !== '') {
            $practitioner = Practitioner::where('is_active', true)
                ->where('practitioner_type', 'dokter')
                ->where('name', $draftDoctorName)
                ->with('polis')
                ->first();
        }

        if (! $practitioner) {
            $practitioner = Practitioner::where('is_active', true)
                ->where('practitioner_type', 'dokter')
                ->when($poli, fn ($q) => $q->whereHas('polis', fn ($pq) => $pq->where('polis.id', $poli->id)))
                ->with('polis')
                ->orderBy('name')
                ->first()
                ?? Practitioner::where('is_active', true)
                    ->where('practitioner_type', 'dokter')
                    ->doesntHave('polis')
                    ->with('polis')
                    ->orderBy('name')
                    ->first()
                ?? Practitioner::where('is_active', true)
                    ->where('practitioner_type', 'dokter')
                    ->with('polis')
                    ->orderBy('name')
                    ->first();
        }

        $doctorName = $practitioner?->name ?? ($draftDoctorName !== '' ? $draftDoctorName : 'Belum ditentukan');

        $doctorSchedule = 'Sesuai jam operasional klinik';
        if ($practitioner && $poli) {
            $matchedPoli = $practitioner->polis->firstWhere('id', $poli->id);
            if ($matchedPoli && $matchedPoli->pivot) {
                $start = str_replace(':', '.', substr((string) $matchedPoli->pivot->start_time, 0, 5));
                $end = str_replace(':', '.', substr((string) $matchedPoli->pivot->end_time, 0, 5));
                $doctorSchedule = "{$start}–{$end}";
                if (! empty($matchedPoli->pivot->quota)) {
                    $doctorSchedule .= " • Kuota {$matchedPoli->pivot->quota}";
                }
            }
        }

        $lastVisit = $patient->visits()->latest('visit_date')->latest('id')->first();
        $historyNote = $lastVisit
            ? "Pasien lama • Riwayat terakhir {$lastVisit->visit_number} (".($lastVisit->visit_date?->translatedFormat('j F Y') ?? '—').').'
            : 'Pasien baru • Belum ada riwayat kunjungan sebelumnya.';

        return [
            'patient'         => $patient,
            'visit_date'      => (string) ($draft['visit_date'] ?? date('Y-m-d')),
            'visit_type'      => (string) (($draft['visit_type'] ?? '') ?: 'Rawat jalan / kunjungan ulang'),
            'poli_id'         => $poli?->id ?? ($draft['poli_id'] ?? 1),
            'poli_name'       => $poliName,
            'poli_code'       => $poli?->code,
            'practitioner_id' => $practitioner?->id,
            'doctor_name'     => $doctorName,
            'doctor_schedule' => $doctorSchedule,
            'insurance'       => (string) (($draft['insurance'] ?? '') ?: 'Umum / pribadi'),
            'complaint'       => (string) ($draft['complaint'] ?? ''),
            'history_note'    => $historyNote,
        ];
    }

    /**
     * Store a newly created visit and atomically generate queue number in storage.
     */
    public function store(StoreVisitRequest $request): RedirectResponse
    {
        $this->authorizeVisitManage();

        try {
            $visit = DB::transaction(function () use ($request) {
                $visitNumber = Visit::generateVisitNumber();

                $createdBy = auth()->id();
                if (! $createdBy) {
                    $defaultUser = User::firstOrCreate(
                        ['email' => 'admin@klinika.id'],
                        [
                            'name' => 'Petugas Pendaftaran',
                            'password' => bcrypt('password'),
                        ]
                    );
                    $createdBy = $defaultUser->id;
                }

                $visit = Visit::create([
                    'visit_number' => $visitNumber,
                    'patient_id' => $request->patient_id,
                    'poli_id' => $request->poli_id,
                    'practitioner_id' => $request->filled('practitioner_id') ? (int) $request->input('practitioner_id') : null,
                    'visit_date' => $request->visit_date,
                    'complaint' => $request->complaint,
                    'status' => 'registered',
                    'created_by' => $createdBy,
                ]);

                // Generate atomic Queue counter and record for this visit
                Queue::createForVisit($visit);

                return $visit;
            });

            $visit->load(['patient', 'poli', 'queue']);
            $request->session()->forget('visit_confirm_draft');

            // Kunjungan & antrean sudah tersimpan lokal; kirim Encounter "tiba" di latar belakang.
            SyncSatuSehat::send('visit', $visit->id, 'arrived', $visit->klinik_id);

            if ($request->input('redirect_to') === 'index') {
                return redirect()
                    ->route('visits.index')
                    ->with('success', "Kunjungan berhasil didaftarkan untuk pasien '{$visit->patient->name}' dengan No. Antrean {$visit->queue->queue_code}.");
            }

            return redirect()
                ->route('visits.show', $visit)
                ->with('success', "Kunjungan berhasil dibuat untuk pasien '{$visit->patient->name}' dengan No. Antrean {$visit->queue->queue_code}.");
        } catch (\Throwable) {
            return back()
                ->withInput()
                ->with('error', 'Gagal membuat kunjungan.');
        }
    }

    /**
     * Display the specified visit and its queue ticket.
     */
    public function show(Visit $visit): View
    {
        $this->authorizeVisitView();

        $visit->load(['patient', 'poli', 'practitioner', 'queue.statusLogs.user', 'creator']);

        return view('visits.show', compact('visit'));
    }

    /**
     * Cancel the specified visit.
     */
    public function destroy(Visit $visit): RedirectResponse
    {
        $this->authorizeVisitManage();

        try {
            DB::transaction(function () use ($visit) {
                $visit->update(['status' => 'cancelled']);

                if ($visit->queue && $visit->queue->status !== 'selesai') {
                    $visit->queue->update(['status' => 'selesai']);
                }
            });

            if ($visit->satusehat_encounter_id) {
                SyncSatuSehat::send('visit', $visit->id, 'cancelled', $visit->klinik_id);
            }

            return redirect()
                ->route('visits.index')
                ->with('success', "Kunjungan {$visit->visit_number} berhasil dibatalkan.");
        } catch (\Throwable) {
            return back()->with('error', 'Gagal membatalkan kunjungan.');
        }
    }
}
