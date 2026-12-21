<?php

namespace App\Http\Controllers;

use App\Models\Clinic;
use App\Models\Poli;
use App\Models\Queue;
use App\Models\QueueStatusLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class QueueController extends Controller
{
    /**
     * Display the clinic queue monitor and management list.
     */
    public function index(Request $request): View
    {
        $date = $request->input('date', date('Y-m-d'));
        $poliId = $request->input('poli_id');
        $status = $request->input('status');

        $query = Queue::with(['visit.patient', 'poli', 'statusLogs'])
            ->whereDate('queue_date', $date);

        if ($poliId) {
            $query->where('poli_id', $poliId);
        }

        if ($status) {
            $query->where('status', $status);
        }

        $queues = $query->orderBy('queue_number', 'asc')->paginate(15)->withQueryString();

        $allQueuesToday = Queue::whereDate('queue_date', $date);
        if ($poliId) {
            $allQueuesToday->where('poli_id', $poliId);
        }

        $stats = [
            'total' => (clone $allQueuesToday)->count(),
            'menunggu' => (clone $allQueuesToday)->where('status', 'menunggu')->count(),
            'dipanggil' => (clone $allQueuesToday)->where('status', 'dipanggil')->count(),
            'sedang_dilayani' => (clone $allQueuesToday)->where('status', 'sedang_dilayani')->count(),
            'selesai' => (clone $allQueuesToday)->where('status', 'selesai')->count(),
        ];

        // Active queues per poli for the live call board
        $polis = Poli::where('is_active', true)->orderBy('name')->get();

        $activePerPoli = [];
        foreach ($polis as $poli) {
            $currentCalling = Queue::where('poli_id', $poli->id)
                ->whereDate('queue_date', $date)
                ->whereIn('status', ['dipanggil', 'sedang_dilayani'])
                ->orderBy('updated_at', 'desc')
                ->first();

            $nextWaiting = Queue::where('poli_id', $poli->id)
                ->whereDate('queue_date', $date)
                ->where('status', 'menunggu')
                ->orderBy('queue_number', 'asc')
                ->first();

            $activePerPoli[$poli->id] = [
                'current' => $currentCalling,
                'next' => $nextWaiting,
            ];
        }

        return view('queues.index', compact('queues', 'stats', 'polis', 'date', 'poliId', 'status', 'activePerPoli'));
    }

    /**
     * Update the queue status (menunggu -> dipanggil -> sedang_dilayani -> selesai).
     */
    public function updateStatus(Request $request, Queue $queue): RedirectResponse
    {
        $request->validate([
            'status' => 'required|in:menunggu,dipanggil,sedang_dilayani,selesai',
        ]);

        try {
            $queue->updateStatus($request->status, auth()->id());

            return back()->with('success', "Status antrean {$queue->queue_code} ({$queue->visit->patient->name}) berhasil diubah menjadi: {$queue->status_label}.");
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal mengubah status antrean: ' . $e->getMessage());
        }
    }

    /**
     * Halaman Display TV Ruang Tunggu Antrean (fullscreen & real-time).
     */
    public function display(Request $request): \Illuminate\Http\Response
    {
        $clinicOptions = Clinic::options();
        $clinicCode = $this->resolveDisplayClinic($request, $clinicOptions);
        $clinicInfo = $clinicOptions[$clinicCode] ?? reset($clinicOptions) ?: Clinic::DEFAULTS['KSS-01'];
        $canSwitchClinic = ! auth()->check() || auth()->user()?->hasRole('super_admin');
        $initialData = $this->buildDisplayPayload($clinicCode);

        return response()
            ->view('queues.display', [
                'clinicCode' => $clinicCode,
                'clinicInfo' => $clinicInfo,
                'clinicOptions' => $clinicOptions,
                'canSwitchClinic' => $canSwitchClinic,
                'isAuthenticated' => auth()->check(),
                'initialData' => $initialData,
            ])
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate')
            ->header('X-Frame-Options', 'SAMEORIGIN');
    }

    /**
     * Endpoint JSON ringan untuk pembaruan Display TV antrean secara real-time.
     */
    public function displayData(Request $request): JsonResponse
    {
        $clinicCode = $this->resolveDisplayClinic($request, Clinic::options());

        return response()
            ->json($this->buildDisplayPayload($clinicCode))
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate')
            ->header('Pragma', 'no-cache');
    }

    /**
     * @param  array<string, array{name: string, city: string, label: string}>  $clinicOptions
     */
    private function resolveDisplayClinic(Request $request, array $clinicOptions): string
    {
        $authUser = auth()->user();
        if ($authUser && ! $authUser->hasRole('super_admin')) {
            return $authUser->clinicCode();
        }

        $requested = strtoupper(trim((string) $request->input('klinik', $request->input('klinik_id', ''))));
        if ($requested !== '' && isset($clinicOptions[$requested])) {
            return $requested;
        }

        $fallback = User::activeClinicCode();

        return isset($clinicOptions[$fallback]) ? $fallback : (string) array_key_first($clinicOptions);
    }

    /**
     * Susun payload state antrean hari ini per poli beserta event panggilan terbaru.
     *
     * @return array<string, mixed>
     */
    private function buildDisplayPayload(string $clinicCode): array
    {
        $today = date('Y-m-d');
        $isAuthenticated = auth()->check();

        $polis = Poli::forClinic($clinicCode)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'queue_prefix']);

        $queues = Queue::forClinic($clinicCode)
            ->with([
                'visit' => fn ($q) => $q->withoutGlobalScope('clinic'),
                'visit.patient' => fn ($q) => $q->withoutGlobalScope('clinic'),
                'poli' => fn ($q) => $q->withoutGlobalScope('clinic'),
            ])
            ->whereDate('queue_date', $today)
            ->whereHas('visit', fn ($q) => $q->withoutGlobalScope('clinic')->where('status', '!=', 'cancelled'))
            ->orderBy('queue_number', 'asc')
            ->get();

        $latestLog = $queues->isEmpty()
            ? null
            : QueueStatusLog::query()
                ->whereIn('queue_id', $queues->pluck('id'))
                ->latest('id')
                ->first();

        $latestCallLog = $queues->isEmpty()
            ? null
            : QueueStatusLog::query()
                ->whereIn('queue_id', $queues->pluck('id'))
                ->where('to_status', 'dipanggil')
                ->latest('id')
                ->first();

        $latestEventId = (int) ($latestLog?->id ?? 0);
        $latestCallId = (int) ($latestCallLog?->id ?? 0);

        $formatQueue = function (Queue $q) use ($isAuthenticated): array {
            $visit = $q->visit;
            $rawName = trim((string) ($visit?->patient?->name ?? 'Pasien'));
            $maskedName = $this->maskPatientName($rawName);

            [$stageLabel, $tone] = $this->resolveDisplayStage($q);

            return [
                'id' => $q->id,
                'queue_code' => $q->queue_code,
                'queue_number' => $q->queue_number,
                'poli_id' => $q->poli_id,
                'poli_name' => $q->poli?->name ?? 'Poli',
                'status' => $q->status,
                'status_label' => $q->status_label,
                'stage_label' => $stageLabel,
                'tone' => $tone,
                'patient_masked' => $maskedName,
                'patient_name' => $isAuthenticated ? $rawName : $maskedName,
                'called_at' => $q->called_at?->timezone(config('app.timezone'))->format('H.i'),
                'updated_ts' => $q->updated_at?->timestamp ?? 0,
            ];
        };

        $formatted = $queues->map($formatQueue)->keyBy('id');

        $spotlightQueue = $queues
            ->where('status', 'dipanggil')
            ->sortByDesc(fn (Queue $q) => [
                $latestLog && $latestLog->queue_id === $q->id ? $latestLog->id : 0,
                $q->called_at?->timestamp ?? 0,
                $q->updated_at?->timestamp ?? 0,
                $q->id,
            ])
            ->first()
            ?? $queues
                ->where('status', 'sedang_dilayani')
                ->sortByDesc(fn (Queue $q) => [
                    $latestLog && $latestLog->queue_id === $q->id ? $latestLog->id : 0,
                    $q->started_at?->timestamp ?? 0,
                    $q->updated_at?->timestamp ?? 0,
                    $q->id,
                ])
                ->first();

        $spotlight = $spotlightQueue ? $formatted->get($spotlightQueue->id) : null;

        $poliCards = $polis->map(function (Poli $poli) use ($queues, $formatted, $latestLog) {
            $poliQueues = $queues->where('poli_id', $poli->id);

            $currentQueue = $poliQueues
                ->whereIn('status', ['dipanggil', 'sedang_dilayani'])
                ->sortByDesc(fn (Queue $q) => [
                    $q->status === 'dipanggil' ? 1 : 0,
                    $latestLog && $latestLog->queue_id === $q->id ? $latestLog->id : 0,
                    $q->updated_at?->timestamp ?? 0,
                ])
                ->first();

            $nextQueue = $poliQueues
                ->where('status', 'menunggu')
                ->sortBy('queue_number')
                ->first();

            return [
                'id' => $poli->id,
                'code' => $poli->code,
                'name' => $poli->name,
                'queue_prefix' => $poli->queue_prefix,
                'current' => $currentQueue ? $formatted->get($currentQueue->id) : null,
                'next' => $nextQueue ? $formatted->get($nextQueue->id) : null,
                'waiting_count' => $poliQueues->where('status', 'menunggu')->count(),
                'processing_count' => $poliQueues->whereIn('status', ['dipanggil', 'sedang_dilayani'])->count(),
            ];
        })->values()->all();

        $waitingList = $queues
            ->filter(function (Queue $q) use ($formatted) {
                $item = $formatted->get($q->id);

                return in_array($item['tone'], ['waiting', 'calling', 'serving', 'doctor-wait', 'pharmacy'], true);
            })
            ->sortBy(function (Queue $q) use ($formatted) {
                $toneOrder = match ($formatted->get($q->id)['tone']) {
                    'calling' => 0,
                    'serving' => 1,
                    'waiting' => 2,
                    'doctor-wait' => 3,
                    'pharmacy' => 4,
                    default => 5,
                };

                return [$toneOrder, $q->queue_number];
            })
            ->take(10)
            ->map(fn (Queue $q) => $formatted->get($q->id))
            ->values()
            ->all();

        $stats = [
            'menunggu' => $queues->where('status', 'menunggu')->count(),
            'dipanggil' => $queues->where('status', 'dipanggil')->count(),
            'sedang_dilayani' => $queues->where('status', 'sedang_dilayani')->count(),
            'selesai' => $queues->where('status', 'selesai')->count(),
            'total' => $queues->count(),
        ];

        $eventQueue = $latestCallLog ? $formatted->get($latestCallLog->queue_id) : null;
        $fingerprint = $queues->map(fn (Queue $q) => implode(':', [
            $q->id,
            $q->status,
            $q->visit?->status ?? '',
            $q->visit?->pharmacy_status ?? '',
            $q->visit?->medication_dispensed_at ? '1' : '0',
            $q->visit?->updated_at?->timestamp ?? 0,
            $q->updated_at?->timestamp ?? 0,
        ]))->implode('|').'|P:'.$polis->pluck('name', 'id')->toJson()."#{$latestEventId}:{$latestCallId}";

        return [
            'klinik_id' => $clinicCode,
            'date_label' => now()->timezone(config('app.timezone'))->translatedFormat('l, j F Y'),
            'server_time' => now()->timezone(config('app.timezone'))->format('H:i:s'),
            'version' => sha1($fingerprint),
            'event_id' => $latestEventId,
            'latest_call_id' => $latestCallId,
            'event_type' => $latestLog?->to_status,
            'event_queue_code' => $eventQueue['queue_code'] ?? null,
            'event_poli_name' => $eventQueue['poli_name'] ?? null,
            'spotlight' => $spotlight,
            'polis' => $poliCards,
            'waiting' => $waitingList,
            'stats' => $stats,
        ];
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function resolveDisplayStage(Queue $queue): array
    {
        if ($queue->status === 'dipanggil') {
            return ['Dipanggil — Silakan Masuk', 'calling'];
        }

        if ($queue->status === 'sedang_dilayani') {
            return ['Sedang Diproses / Dilayani', 'serving'];
        }

        if ($queue->status === 'menunggu') {
            return ['Menunggu Panggilan', 'waiting'];
        }

        $visit = $queue->visit;
        if ($visit && $visit->status === 'in_progress') {
            return ['Menunggu Dokter', 'doctor-wait'];
        }

        if ($visit && $visit->status === 'completed' && ! empty($visit->prescriptions) && ! $visit->medication_dispensed_at) {
            $pharmacyLabel = match ($visit->pharmacy_status) {
                'Diracik' => 'Obat Sedang Diracik (Apotek)',
                'Siap diserahkan' => 'Obat Siap Diserahkan (Apotek)',
                default => 'Menunggu Obat (Apotek)',
            };

            return [$pharmacyLabel, 'pharmacy'];
        }

        return ['Selesai', 'done'];
    }

    private function maskPatientName(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($parts === []) {
            return 'Pasien';
        }

        return collect($parts)
            ->map(function (string $part): string {
                $len = mb_strlen($part);
                if ($len <= 1) {
                    return $part.'*';
                }

                return mb_substr($part, 0, 1).str_repeat('*', min($len - 1, 5));
            })
            ->implode(' ');
    }
}
