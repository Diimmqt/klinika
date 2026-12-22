<?php

namespace App\Http\Controllers;

use App\Jobs\SyncSatuSehat;
use App\Models\Poli;
use App\Models\Queue;
use App\Models\Visit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class NurseController extends Controller
{
    private function authorizeNurse(): void
    {
        abort_unless(auth()->user()?->hasAnyRole(['perawat', 'super_admin', 'admin_klinik']), 403);
    }

    /**
     * Dashboard Perawat - Pemeriksaan awal hari ini.
     * Mengikuti desain Figma Frame: "Dashboard • Perawat".
     */
    public function index(Request $request): View
    {
        $this->authorizeNurse();

        $date = $request->input('date', date('Y-m-d'));
        $poliId = $request->input('poli_id');

        $baseQuery = Queue::with(['visit.patient', 'poli'])
            ->whereDate('queue_date', $date)
            ->whereHas('visit', fn ($q) => $q->where('status', '!=', 'cancelled'));

        if ($poliId) {
            $baseQuery->where('poli_id', $poliId);
        }

        // 4 KPI Counters
        $menungguCount = (clone $baseQuery)->where('status', 'menunggu')->count();
        $sedangDiperiksaCount = (clone $baseQuery)->whereIn('status', ['dipanggil', 'sedang_dilayani'])->count();
        $selesaiCount = (clone $baseQuery)->where('status', 'selesai')->count();

        // Cari antrean yang sedang aktif diperiksa
        $activePatient = (clone $baseQuery)
            ->whereIn('status', ['dipanggil', 'sedang_dilayani'])
            ->orderBy('updated_at', 'desc')
            ->first();

        // Cari data draf yang belum dikirim ke dokter
        $draftQueues = (clone $baseQuery)
            ->where('status', 'sedang_dilayani')
            ->orderBy('updated_at', 'desc')
            ->get();
        $drafCount = $draftQueues->count();

        // Daftar antrean tunggu untuk tabel "Berikutnya di antrean awal"
        $waitingQueues = (clone $baseQuery)
            ->where('status', 'menunggu')
            ->orderBy('queue_number', 'asc')
            ->paginate(10)
            ->withQueryString();

        $completedQueues = (clone $baseQuery)
            ->where('status', 'selesai')
            ->orderBy('updated_at', 'desc')
            ->get()
            ->filter(fn (Queue $q) => ! empty($q->visit?->assessment_data['vital_signs']) && empty($q->visit?->assessment_data['is_draft']))
            ->take(8)
            ->values();

        $polis = Poli::where('is_active', true)->orderBy('name')->get();

        return view('nurse.index', compact(
            'waitingQueues',
            'completedQueues',
            'menungguCount',
            'sedangDiperiksaCount',
            'selesaiCount',
            'drafCount',
            'activePatient',
            'draftQueues',
            'polis',
            'date',
            'poliId'
        ));
    }

    /**
     * Antrean Pasien Perawat dengan monitoring live dan empty state.
     * Mengikuti desain Figma Frame: "Antrean • Pemeriksaan awal dan dokter" & "Antrean • Keadaan kosong".
     */
    public function queue(Request $request): View
    {
        $this->authorizeNurse();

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

        // Panggilan aktif saat ini
        $activeCall = Queue::with(['visit.patient', 'poli'])
            ->whereHas('visit', fn ($q) => $q->where('status', '!=', 'cancelled'))
            ->whereDate('queue_date', $date)
            ->whereIn('status', ['dipanggil', 'sedang_dilayani'])
            ->when($poliId, fn ($q) => $q->where('poli_id', $poliId))
            ->orderByRaw("CASE WHEN status = 'dipanggil' THEN 1 ELSE 0 END DESC")
            ->orderBy('updated_at', 'desc')
            ->first();

        $stats = [
            'menunggu' => Queue::whereHas('visit', fn ($q) => $q->where('status', '!=', 'cancelled'))->whereDate('queue_date', $date)->where('status', 'menunggu')->when($poliId, fn ($q) => $q->where('poli_id', $poliId))->count(),
            'dipanggil' => Queue::whereHas('visit', fn ($q) => $q->where('status', '!=', 'cancelled'))->whereDate('queue_date', $date)->where('status', 'dipanggil')->when($poliId, fn ($q) => $q->where('poli_id', $poliId))->count(),
        ];

        $polis = Poli::where('is_active', true)->orderBy('name')->get();

        return view('nurse.queue', compact('queues', 'activeCall', 'stats', 'polis', 'date', 'poliId', 'status', 'search'));
    }

    /**
     * Tampilan Formulir Pemeriksaan Awal & Tanda Vital.
     * Mengikuti desain Figma Frame: "Perawat • Pemeriksaan awal".
     */
    public function examination(Queue $queue): View
    {
        $this->authorizeNurse();

        $queue->load(['visit.patient', 'visit.poli', 'visit.creator']);

        $assessment = $queue->visit->assessment_data ?? [];
        $vitals = $assessment['vital_signs'] ?? [];

        return view('nurse.examination', compact('queue', 'assessment', 'vitals'));
    }

    /**
     * Simpan hasil pemeriksaan awal & tanda vital (Draf atau Kirim ke Dokter).
     */
    public function storeExamination(Request $request, Queue $queue): RedirectResponse
    {
        $this->authorizeNurse();

        $action = $request->input('action', 'submit'); // 'draft' | 'submit'

        if ($action === 'submit') {
            $request->validate([
                'keluhan_utama' => 'required|string|max:2000',
                'sistolik' => 'required|numeric|min:40|max:300',
                'diastolik' => 'required|numeric|min:20|max:200',
                'nadi' => 'required|numeric|min:30|max:250',
                'suhu' => 'required|numeric|min:30|max:45',
                'spo2' => 'nullable|numeric|min:50|max:100',
                'respirasi' => 'nullable|numeric|min:5|max:80',
                'berat_badan' => 'required|numeric|min:1|max:300',
                'tinggi_badan' => 'nullable|numeric|min:30|max:250',
                'kesadaran' => 'required|string|in:Compos mentis,Apatis,Somnolen,Sopor,Coma',
                'skala_nyeri' => 'nullable|integer|min:0|max:10',
                'riwayat_alergi' => 'nullable|string|max:500',
                'observasi' => 'nullable|string|max:2000',
            ], [
                'keluhan_utama.required' => 'Keluhan utama wajib diisi.',
                'sistolik.required' => 'Nilai tekanan darah sistolik wajib diisi.',
                'diastolik.required' => 'Nilai tekanan darah diastolik wajib diisi.',
                'nadi.required' => 'Frekuensi denyut nadi wajib diisi.',
                'suhu.required' => 'Suhu tubuh wajib diisi.',
                'berat_badan.required' => 'Berat badan pasien wajib diisi.',
                'kesadaran.required' => 'Tingkat kesadaran pasien wajib dipilih.',
            ]);
        } else {
            // Untuk Simpan Draf, validasi lebih longgar
            $request->validate([
                'keluhan_utama' => 'nullable|string|max:2000',
                'sistolik' => 'nullable|numeric',
                'diastolik' => 'nullable|numeric',
                'nadi' => 'nullable|numeric',
                'suhu' => 'nullable|numeric',
                'spo2' => 'nullable|numeric',
                'respirasi' => 'nullable|numeric',
                'berat_badan' => 'nullable|numeric',
                'tinggi_badan' => 'nullable|numeric',
                'kesadaran' => 'nullable|string',
                'skala_nyeri' => 'nullable|integer',
                'riwayat_alergi' => 'nullable|string|max:500',
                'observasi' => 'nullable|string',
            ]);
        }

        try {
            DB::transaction(function () use ($request, $queue, $action) {
                $existingPayload = $queue->visit->clinical_payload;
                $assessmentPayload = [
                    'keluhan_utama' => $request->input('keluhan_utama'),
                    'vital_signs' => [
                        'sistolik' => $request->input('sistolik'),
                        'diastolik' => $request->input('diastolik'),
                        'nadi' => $request->input('nadi'),
                        'respirasi' => $request->input('respirasi'),
                        'suhu' => $request->input('suhu'),
                        'spo2' => $request->input('spo2'),
                        'berat_badan' => $request->input('berat_badan'),
                        'tinggi_badan' => $request->input('tinggi_badan'),
                        'kesadaran' => $request->input('kesadaran', 'Compos mentis'),
                        'skala_nyeri' => $request->input('skala_nyeri'),
                    ],
                    'riwayat_alergi' => trim((string) $request->input('riwayat_alergi', '')),
                    'catatan_perawat' => $request->input('observasi'),
                    'recorded_by' => auth()->user()?->name ?? 'Perawat Pemeriksa',
                    'recorded_at' => now()->format('Y-m-d H:i:s'),
                    'is_draft' => ($action === 'draft'),
                ];

                $mergedPayload = $assessmentPayload;
                if (! empty($existingPayload['doctor_examination']) || ! empty($existingPayload['pharmacy'])) {
                    $mergedPayload = array_merge($existingPayload, [
                        'nurse_assessment' => $assessmentPayload,
                    ]);
                }

                // Simpan payload assessment terstruktur ke complaint visit tanpa migrasi tambahan
                $queue->visit->update([
                    'complaint' => json_encode($mergedPayload, JSON_UNESCAPED_UNICODE),
                ]);

                if ($action === 'submit') {
                    // Update antrean ke selesai perawat / dikirim ke dokter
                    if ($queue->status === 'menunggu' || $queue->status === 'dipanggil') {
                        $queue->updateStatus('sedang_dilayani', auth()->id());
                    }
                    $queue->updateStatus('selesai', auth()->id());

                    // Kunjungan tetap berstatus in_progress hingga dokter menyelesaikan pemeriksaan
                    if (empty($existingPayload['doctor_examination'])) {
                        $queue->visit->update(['status' => 'in_progress']);
                    }
                } else {
                    // Simpan Draf: tandai sedang dilayani tanpa memicu panggilan suara 'dipanggil' ke TV
                    if (in_array($queue->status, ['menunggu', 'dipanggil'], true)) {
                        $queue->updateStatus('sedang_dilayani', auth()->id());
                    }
                }
            });

            $patientName = $queue->visit?->patient?->name ?? 'Pasien';
            if ($action === 'submit') {
                SyncSatuSehat::send('visit', $queue->visit_id, 'inprogress', $queue->visit->klinik_id);

                return redirect()
                    ->route('perawat.index')
                    ->with('success', "Pemeriksaan awal pasien {$patientName} ({$queue->queue_code}) berhasil disimpan dan dikirim ke antrean dokter.");
            }

            return redirect()
                ->route('perawat.examination', $queue)
                ->with('success', "Draf pemeriksaan awal pasien {$patientName} ({$queue->queue_code}) berhasil disimpan sementara.");
        } catch (\Throwable) {
            return back()
                ->withInput()
                ->with('error', 'Simpan gagal • gagal menyimpan data pemeriksaan awal.');
        }
    }
}
