<?php

namespace App\Http\Controllers;

use App\Jobs\SyncSatuSehat;
use App\Models\Invoice;
use App\Models\Medicine;
use App\Models\Patient;
use App\Models\Poli;
use App\Models\Practitioner;
use App\Models\Queue;
use App\Models\Visit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DoctorController extends Controller
{
    private function authorizeDoctor(): void
    {
        abort_unless(auth()->user()?->hasAnyRole(['dokter', 'super_admin', 'admin_klinik']), 403);
    }

    /**
     * Dashboard Dokter - Ringkasan antrean dan aktivitas pemeriksaan medis hari ini.
     */
    public function index(Request $request): View
    {
        $this->authorizeDoctor();

        $date = $request->input('date', date('Y-m-d'));
        $poliId = $request->input('poli_id');

        $allQueues = Queue::with(['visit.patient', 'visit.practitioner', 'poli'])
            ->whereDate('queue_date', $date)
            ->whereHas('visit', fn ($q) => $q->where('status', '!=', 'cancelled'))
            ->when($poliId, fn ($q) => $q->where('poli_id', $poliId))
            ->orderBy('queue_number', 'asc')
            ->get();

        $completedDoctorQueues = $allQueues->filter(function (Queue $q) {
            $exam = $q->visit?->doctor_examination ?? [];

            return ! empty($exam) && empty($exam['is_draft']);
        })->values();

        $inExamQueues = $allQueues->filter(function (Queue $q) {
            $exam = $q->visit?->doctor_examination ?? [];
            $nurseDraft = ! empty($q->visit?->assessment_data['is_draft']);

            if (! empty($exam)) {
                return ! empty($exam['is_draft']);
            }

            return ! $nurseDraft && in_array($q->status, ['dipanggil', 'sedang_dilayani'], true);
        })->values();

        $waitingCollection = $allQueues->filter(function (Queue $q) use ($completedDoctorQueues, $inExamQueues) {
            if ($completedDoctorQueues->contains('id', $q->id) || $inExamQueues->contains('id', $q->id)) {
                return false;
            }

            return empty($q->visit?->assessment_data['is_draft']);
        })->values();

        $menungguCount = $waitingCollection->count();
        $sedangDiperiksaCount = $inExamQueues->count();
        $selesaiCount = $completedDoctorQueues->count();
        $totalCount = $allQueues->count();

        $activePatient = $inExamQueues->sortByDesc('updated_at')->first();

        $perPage = 10;
        $currentPage = LengthAwarePaginator::resolveCurrentPage();
        $waitingQueues = new LengthAwarePaginator(
            $waitingCollection->forPage($currentPage, $perPage)->values(),
            $waitingCollection->count(),
            $perPage,
            $currentPage,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        $polis = Poli::where('is_active', true)->orderBy('name')->get();

        return view('doctor.index', compact(
            'waitingQueues',
            'completedDoctorQueues',
            'menungguCount',
            'sedangDiperiksaCount',
            'selesaiCount',
            'totalCount',
            'activePatient',
            'polis',
            'date',
            'poliId'
        ));
    }

    /**
     * Antrean Pasien Dokter dengan pencarian, filter, dan monitoring panggilan.
     */
    public function queue(Request $request): View
    {
        $this->authorizeDoctor();

        $date = $request->input('date', date('Y-m-d'));
        $poliId = $request->input('poli_id');
        $status = $request->input('status');
        $search = trim((string) $request->input('search'));

        $query = Queue::with(['visit.patient', 'poli'])
            ->whereHas('visit', fn ($q) => $q->where('status', '!=', 'cancelled'))
            ->whereDate('queue_date', $date);

        if ($poliId) {
            $query->where('poli_id', $poliId);
        }

        if ($status) {
            $query->where('status', $status);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('queue_code', 'like', "%{$search}%")
                    ->orWhereHas('visit.patient', function ($p) use ($search) {
                        $p->where('name', 'like', "%{$search}%")
                            ->orWhere('medical_record_number', 'like', "%{$search}%")
                            ->orWhere('nik', 'like', "%{$search}%");
                    })
                    ->orWhereHas('visit', function ($v) use ($search) {
                        $v->where('visit_number', 'like', "%{$search}%");
                    });
            });
        }

        $queues = $query->orderBy('queue_number', 'asc')->paginate(12)->withQueryString();

        $activeCall = Queue::with(['visit.patient', 'poli'])
            ->whereHas('visit', fn ($q) => $q->where('status', '!=', 'cancelled'))
            ->whereDate('queue_date', $date)
            ->whereIn('status', ['dipanggil', 'sedang_dilayani'])
            ->when($poliId, fn ($q) => $q->where('poli_id', $poliId))
            ->orderByRaw("CASE WHEN status = 'dipanggil' THEN 1 ELSE 0 END DESC")
            ->orderBy('updated_at', 'desc')
            ->first();

        $stats = [
            'total' => Queue::whereHas('visit', fn ($q) => $q->where('status', '!=', 'cancelled'))->whereDate('queue_date', $date)->when($poliId, fn ($q) => $q->where('poli_id', $poliId))->count(),
            'menunggu' => Queue::whereHas('visit', fn ($q) => $q->where('status', '!=', 'cancelled'))->whereDate('queue_date', $date)->where('status', 'menunggu')->when($poliId, fn ($q) => $q->where('poli_id', $poliId))->count(),
            'sedang_dilayani' => Queue::whereHas('visit', fn ($q) => $q->where('status', '!=', 'cancelled'))->whereDate('queue_date', $date)->whereIn('status', ['dipanggil', 'sedang_dilayani'])->when($poliId, fn ($q) => $q->where('poli_id', $poliId))->count(),
            'selesai' => Queue::whereHas('visit', fn ($q) => $q->where('status', '!=', 'cancelled'))->whereDate('queue_date', $date)->where('status', 'selesai')->when($poliId, fn ($q) => $q->where('poli_id', $poliId))->count(),
        ];

        $polis = Poli::where('is_active', true)->orderBy('name')->get();

        return view('doctor.queue', compact('queues', 'activeCall', 'stats', 'polis', 'date', 'poliId', 'status', 'search'));
    }

    /**
     * Tampilan Formulir Pemeriksaan Medis Dokter & Akses RME Pasien.
     */
    public function examination(Queue $queue): View
    {
        $this->authorizeDoctor();

        $queue->load([
            'visit.patient.visits' => function ($q) use ($queue) {
                $q->where('id', '!=', $queue->visit_id)->with(['poli', 'queue'])->latest();
            },
            'visit.poli',
            'visit.creator',
            'visit.practitioner',
        ]);

        $patient = $queue->visit->patient;
        $pastVisits = $patient->visits;

        // Data pemeriksaan awal perawat
        $assessment = $queue->visit->assessment_data ?? [];
        $vitals = $assessment['vital_signs'] ?? [];

        // Data pemeriksaan dokter tersimpan / draf
        $doctorExam = $queue->visit->doctor_examination ?? [];
        $soap = $doctorExam['soap'] ?? [
            'subjective' => $assessment['keluhan_utama'] ?? ($queue->visit->complaint && !is_array(json_decode($queue->visit->complaint, true)) ? $queue->visit->complaint : ''),
            'objective' => '',
            'assessment' => '',
            'plan' => '',
        ];
        $diagnoses = $doctorExam['diagnosis'] ?? [];
        $actions = $doctorExam['actions'] ?? [];
        $prescriptions = $doctorExam['prescriptions'] ?? [];

        // Rekomendasi master diagnosis ICD-10 umum untuk autocomplete / pilihan cepat
        $commonIcd10 = [
            ['code' => 'I10', 'name' => 'Essential (primary) hypertension'],
            ['code' => 'J00', 'name' => 'Acute nasopharyngitis (common cold)'],
            ['code' => 'J02.9', 'name' => 'Acute pharyngitis, unspecified'],
            ['code' => 'J06.9', 'name' => 'Acute upper respiratory infection, unspecified'],
            ['code' => 'E11.9', 'name' => 'Type 2 diabetes mellitus without complications'],
            ['code' => 'K29.7', 'name' => 'Gastritis, unspecified'],
            ['code' => 'K30', 'name' => 'Functional dyspepsia'],
            ['code' => 'R50.9', 'name' => 'Fever, unspecified'],
            ['code' => 'R51', 'name' => 'Headache'],
            ['code' => 'M79.1', 'name' => 'Myalgia'],
            ['code' => 'A09', 'name' => 'Infectious gastroenteritis and colitis, unspecified'],
            ['code' => 'L23.9', 'name' => 'Allergic contact dermatitis, unspecified cause'],
            ['code' => 'K02.9', 'name' => 'Dental caries, unspecified'],
            ['code' => 'H10.9', 'name' => 'Conjunctivitis, unspecified'],
        ];

        $commonIcd9 = [
            ['code' => '89.03', 'name' => 'Konsultasi Medis & KIE'],
            ['code' => '89.7', 'name' => 'Pemeriksaan Fisik Lanjutan'],
            ['code' => '93.94', 'name' => 'Nebulisasi'],
            ['code' => '93.57', 'name' => 'Perawatan Luka Sederhana'],
            ['code' => '99.29', 'name' => 'Injeksi Intramuskular'],
            ['code' => '90.59', 'name' => 'Pemeriksaan GDS Point of Care'],
            ['code' => '96.52', 'name' => 'Ekstraksi Cerumen'],
        ];
        $medicines = Medicine::where('is_active', true)->orderBy('name')->get(['id', 'name', 'strength', 'kfa_code']);

        return view('doctor.examination', compact(
            'queue',
            'patient',
            'pastVisits',
            'assessment',
            'vitals',
            'doctorExam',
            'soap',
            'diagnoses',
            'actions',
            'prescriptions',
            'commonIcd10',
            'commonIcd9',
            'medicines'
        ));
    }

    /**
     * Simpan Hasil Pemeriksaan Medis Dokter (Draf / Selesai).
     */
    public function storeExamination(Request $request, Queue $queue): RedirectResponse
    {
        $this->authorizeDoctor();

        $action = $request->input('action', 'submit'); // 'draft' | 'submit'

        if ($action === 'submit') {
            $request->validate([
                'subjective' => 'required|string|max:3000',
                'objective' => 'required|string|max:3000',
                'assessment' => 'required|string|max:3000',
                'plan' => 'required|string|max:3000',
                'diagnosis_code' => 'required|array|min:1',
                'diagnosis_code.*' => 'required|string|max:20',
                'diagnosis_name' => 'required|array|min:1',
                'diagnosis_name.*' => 'required|string|max:255',
                'diagnosis_type' => 'nullable|array',
                'diagnosis_notes' => 'nullable|array',
                'actions' => 'nullable|array',
                'actions.*.code' => 'nullable|string|max:20',
                'actions.*.name' => 'nullable|string|max:255',
                'actions.*.notes' => 'nullable|string|max:500',
                'prescriptions' => 'nullable|array',
                'prescriptions.*.medicine_name' => 'nullable|string|max:255',
                'prescriptions.*.kfa_code' => 'nullable|string|max:30',
                'prescriptions.*.dose' => 'nullable|string|max:100',
                'prescriptions.*.frequency' => 'nullable|string|max:100',
                'prescriptions.*.instruction' => 'nullable|string|max:255',
                'prescriptions.*.quantity' => 'nullable|numeric|min:1',
            ], [
                'subjective.required' => 'Subjective (S) keluhan pasien wajib diisi.',
                'objective.required' => 'Objective (O) hasil pemeriksaan fisik wajib diisi.',
                'assessment.required' => 'Assessment (A) penilaian klinis wajib diisi.',
                'plan.required' => 'Plan (P) rencana terapi / penanganan wajib diisi.',
                'diagnosis_code.required' => 'Setidaknya satu diagnosis ICD-10 harus dicantumkan.',
                'diagnosis_code.*.required' => 'Kode diagnosis ICD-10 tidak boleh kosong.',
                'diagnosis_name.*.required' => 'Nama diagnosis tidak boleh kosong.',
            ]);
        } else {
            // Validasi draf lebih fleksibel
            $request->validate([
                'subjective' => 'nullable|string|max:3000',
                'objective' => 'nullable|string|max:3000',
                'assessment' => 'nullable|string|max:3000',
                'plan' => 'nullable|string|max:3000',
                'diagnosis_code' => 'nullable|array',
                'diagnosis_name' => 'nullable|array',
                'actions' => 'nullable|array',
                'prescriptions' => 'nullable|array',
            ]);
        }

        try {
            DB::transaction(function () use ($request, $queue, $action) {
                // Pertahankan riwayat data assessment perawat yang sudah ada
                $existingPayload = $queue->visit->clinical_payload;
                $nurseAssessment = $existingPayload['nurse_assessment'] ?? (! empty($existingPayload['vital_signs']) ? $existingPayload : []);

                // Susun format diagnosis terstruktur
                $diagnosesList = [];
                $codes = $request->input('diagnosis_code', []);
                $names = $request->input('diagnosis_name', []);
                $types = $request->input('diagnosis_type', []);
                $notes = $request->input('diagnosis_notes', []);

                foreach ($codes as $idx => $code) {
                    if (trim((string) $code) !== '') {
                        $diagnosesList[] = [
                            'code' => trim((string) $code),
                            'name' => trim((string) ($names[$idx] ?? '')),
                            'type' => $types[$idx] ?? ($idx === 0 ? 'primary' : 'secondary'),
                            'notes' => trim((string) ($notes[$idx] ?? '')),
                        ];
                    }
                }

                // Susun tindakan medis
                $actionsList = [];
                $rawActions = $request->input('actions', []);
                if (is_array($rawActions)) {
                    foreach ($rawActions as $act) {
                        $name = trim((string) ($act['name'] ?? ''));
                        if ($name !== '') {
                            $actionsList[] = [
                                'code' => trim((string) ($act['code'] ?? '')),
                                'name' => $name,
                                'notes' => trim((string) ($act['notes'] ?? '')),
                            ];
                        }
                    }
                }

                // Susun resep obat (otomatis tarik kfa_code dari katalog obat klinik bila dikosongkan)
                $prescriptionsList = [];
                $rawPrescriptions = $request->input('prescriptions', []);
                $klinikId = (string) $queue->visit->klinik_id;
                if (is_array($rawPrescriptions)) {
                    foreach ($rawPrescriptions as $rx) {
                        $medName = trim((string) ($rx['medicine_name'] ?? ''));
                        if ($medName !== '') {
                            $kfaCode = trim((string) ($rx['kfa_code'] ?? ''));
                            if ($kfaCode === '') {
                                $kfaCode = (string) (Invoice::findMatchingMedicine($klinikId, ['medicine_name' => $medName])?->kfa_code ?? '');
                            }

                            $prescriptionsList[] = [
                                'medicine_name' => $medName,
                                'kfa_code' => $kfaCode,
                                'dose' => trim((string) ($rx['dose'] ?? '')),
                                'frequency' => trim((string) ($rx['frequency'] ?? '')),
                                'instruction' => trim((string) ($rx['instruction'] ?? '')),
                                'quantity' => (int) ($rx['quantity'] ?? 1),
                                'notes' => trim((string) ($rx['notes'] ?? '')),
                            ];
                        }
                    }
                }

                $doctorExamPayload = [
                    'soap' => [
                        'subjective' => $request->input('subjective'),
                        'objective' => $request->input('objective'),
                        'assessment' => $request->input('assessment'),
                        'plan' => $request->input('plan'),
                    ],
                    'diagnosis' => $diagnosesList,
                    'actions' => $actionsList,
                    'prescriptions' => $prescriptionsList,
                    'doctor_name' => auth()->user()?->name ?? 'Dokter Pemeriksa',
                    'doctor_id' => auth()->id(),
                    'examined_at' => now()->format('Y-m-d H:i:s'),
                    'is_draft' => ($action === 'draft'),
                ];

                $mergedPayload = [
                    'nurse_assessment' => $nurseAssessment,
                    'doctor_examination' => $doctorExamPayload,
                ];
                if (! empty($existingPayload['pharmacy'])) {
                    $mergedPayload['pharmacy'] = $existingPayload['pharmacy'];
                }

                // Simpan ke kolom complaint tabel visits secara terstruktur
                $queue->visit->update([
                    'complaint' => json_encode($mergedPayload, JSON_UNESCAPED_UNICODE),
                    'status' => ($action === 'submit') ? 'completed' : 'in_progress',
                ]);

                if ($action === 'submit') {
                    if (! $queue->visit->practitioner_id) {
                        $queue->visit->update([
                            'practitioner_id' => Practitioner::withoutClinicScope()
                                ->where('klinik_id', $queue->visit->klinik_id)
                                ->where('user_id', auth()->id())
                                ->value('id'),
                        ]);
                    }

                    // Update antrean menjadi selesai
                    $queue->updateStatus('selesai', auth()->id());
                } else {
                    // Tandai sedang dilayani saat dokter menyimpan draf (termasuk setelah skrining perawat)
                    if ($queue->status !== 'sedang_dilayani') {
                        $queue->updateStatus('sedang_dilayani', auth()->id());
                    }
                }
            });

            $patientName = $queue->visit?->patient?->name ?? 'Pasien';
            if ($action === 'submit') {
                Invoice::syncFromVisit($queue->visit->fresh(['patient', 'poli', 'practitioner', 'queue']));
                SyncSatuSehat::send('visit', $queue->visit_id, 'doctor', $queue->visit->klinik_id);
                SyncSatuSehat::send('visit', $queue->visit_id, 'finish', $queue->visit->klinik_id);

                return redirect()
                    ->route('dokter.index')
                    ->with('success', "Pemeriksaan medis pasien {$patientName} ({$queue->queue_code}) berhasil diselesaikan.");
            }

            return redirect()
                ->route('dokter.examination', $queue)
                ->with('success', "Draf pemeriksaan medis pasien {$patientName} ({$queue->queue_code}) berhasil disimpan.");
        } catch (\Throwable) {
            return back()
                ->withInput()
                ->with('error', 'Gagal menyimpan pemeriksaan medis.');
        }
    }

    /**
     * Halaman RME (Rekam Medis Elektronik) Lengkap Pasien.
     * Menampilkan seluruh riwayat kunjungan masa lalu dan catatan medis historis.
     */
    public function rme(Patient $patient): View
    {
        $this->authorizeDoctor();

        $patient->load(['visits.poli', 'visits.queue', 'visits.creator', 'creator']);
        $visits = $patient->visits;

        return view('doctor.rme', compact('patient', 'visits'));
    }
}

