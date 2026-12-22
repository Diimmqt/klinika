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
    private function authorizeQueueAccess(bool $canMutate = false): void
    {
        $user = auth()->user();
        $allowedRoles = $canMutate
            ? ['super_admin', 'admin_klinik', 'pendaftaran', 'perawat', 'dokter']
            : ['super_admin', 'admin_klinik', 'pendaftaran', 'perawat', 'dokter', 'manajemen'];
        $permission = $canMutate ? 'queue.call' : 'queue.view';

        abort_unless($user && ($user->hasAnyRole($allowedRoles) || $user->can($permission)), 403);
    }

    /**
     * Display the clinic queue monitor and management list.
     */
    public function index(Request $request): View
    {
        $this->authorizeQueueAccess();

        $date = $request->input('date', date('Y-m-d'));
        $poliId = $request->input('poli_id');
        $status = $request->input('status');

        $query = Queue::with(['visit.patient', 'poli', 'statusLogs'])
            ->whereHas('visit', fn ($q) => $q->where('status', '!=', 'cancelled'))
            ->whereDate('queue_date', $date);

        if ($poliId) {
            $query->where('poli_id', $poliId);
        }

        if ($status) {
            $query->where('status', $status);
        }

        $queues = $query->orderBy('queue_number', 'asc')->paginate(15)->withQueryString();

        $allQueuesToday = Queue::whereHas('visit', fn ($q) => $q->where('status', '!=', 'cancelled'))
            ->whereDate('queue_date', $date);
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
            $currentCalling = Queue::with(['visit.patient'])
                ->where('poli_id', $poli->id)
                ->whereDate('queue_date', $date)
                ->whereHas('visit', fn ($q) => $q->where('status', '!=', 'cancelled'))
                ->whereIn('status', ['dipanggil', 'sedang_dilayani'])
                ->withMax('statusLogs', 'id')
                ->orderByRaw("CASE WHEN status = 'dipanggil' THEN 1 ELSE 0 END DESC")
                ->orderByDesc('status_logs_max_id')
                ->orderByDesc('updated_at')
                ->orderByDesc('id')
                ->first();

            $nextWaiting = Queue::with(['visit.patient'])
                ->where('poli_id', $poli->id)
                ->whereDate('queue_date', $date)
                ->whereHas('visit', fn ($q) => $q->where('status', '!=', 'cancelled'))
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
        $this->authorizeQueueAccess(true);

        $request->validate([
            'status' => 'required|in:menunggu,dipanggil,sedang_dilayani,selesai',
        ]);

        if ($queue->visit?->status === 'cancelled') {
            return back()->with('error', 'Kunjungan untuk antrean ini sudah dibatalkan.');
        }

        try {
            $queue->updateStatus($request->status, auth()->id());
            $patientName = $queue->visit?->patient?->name ?? 'Pasien';

            return back()->with('success', "Status antrean {$queue->queue_code} ({$patientName}) berhasil diubah menjadi: {$queue->status_label}.");
        } catch (\Throwable) {
            return back()->with('error', 'Gagal mengubah status antrean.');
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
        $poliOptions = Poli::forClinic($clinicCode)->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name', 'queue_prefix']);
        $selectedPoli = $this->resolveDisplayPoli($request, $poliOptions);
        $initialData = $this->buildDisplayPayload($clinicCode, $selectedPoli, $poliOptions);

        return response()
            ->view('queues.display', [
                'clinicCode' => $clinicCode,
                'clinicInfo' => $clinicInfo,
                'clinicOptions' => $clinicOptions,
                'canSwitchClinic' => $canSwitchClinic,
                'poliOptions' => $poliOptions,
                'selectedPoli' => $selectedPoli,
                'isAuthenticated' => auth()->check(),
                'initialData' => $initialData,
            ])
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate')
            ->header('X-Frame-Options', 'SAMEORIGIN')
            ->header('X-Content-Type-Options', 'nosniff');
    }

    /**
     * Endpoint JSON ringan untuk pembaruan Display TV antrean secara real-time.
     */
    public function displayData(Request $request): JsonResponse
    {
        $clinicCode = $this->resolveDisplayClinic($request, Clinic::options());
        $poliOptions = Poli::forClinic($clinicCode)->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name', 'queue_prefix']);
        $selectedPoli = $this->resolveDisplayPoli($request, $poliOptions);

        return response()
            ->json($this->buildDisplayPayload($clinicCode, $selectedPoli, $poliOptions))
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate')
            ->header('Pragma', 'no-cache')
            ->header('X-Content-Type-Options', 'nosniff');
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Poli>  $poliOptions
     */
    private function resolveDisplayPoli(Request $request, \Illuminate\Support\Collection $poliOptions): ?Poli
    {
        $requested = trim((string) $request->input('poli', $request->input('poli_id', '')));
        if ($requested === '') {
            return null;
        }

        if (ctype_digit($requested)) {
            return $poliOptions->firstWhere('id', (int) $requested);
        }

        $upper = strtoupper($requested);

        return $poliOptions->first(fn (Poli $p) => strtoupper((string) $p->code) === $upper);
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
    private function buildDisplayPayload(string $clinicCode, ?Poli $selectedPoli = null, ?\Illuminate\Support\Collection $poliOptions = null): array
    {
        $today = date('Y-m-d');
        $isAuthenticated = auth()->check();

        $allPolis = $poliOptions ?? Poli::forClinic($clinicCode)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'queue_prefix']);

        $polis = $selectedPoli
            ? $allPolis->where('id', $selectedPoli->id)->values()
            : $allPolis;

        $queues = Queue::forClinic($clinicCode)
            ->with([
                'visit' => fn ($q) => $q->withoutGlobalScope('clinic'),
                'visit.patient' => fn ($q) => $q->withoutGlobalScope('clinic'),
                'poli' => fn ($q) => $q->withoutGlobalScope('clinic'),
            ])
            ->withMax('statusLogs', 'id')
            ->when($selectedPoli, fn ($q) => $q->where('poli_id', $selectedPoli->id))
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

        $essentialLogs = $queues->isEmpty()
            ? collect()
            : QueueStatusLog::query()
                ->whereIn('queue_id', $queues->pluck('id'))
                ->where(function ($q) {
                    $q->where('to_status', 'dipanggil')
                        ->orWhere(function ($sub) {
                            $sub->where('from_status', 'menunggu')
                                ->where('to_status', 'sedang_dilayani');
                        });
                })
                ->latest('id')
                ->limit(10)
                ->get()
                ->reverse()
                ->values();

        $latestEventId = (int) ($latestLog?->id ?? 0);
        $latestCallId = (int) ($latestCallLog?->id ?? 0);
        $latestEssentialLogId = (int) ($essentialLogs->last()?->id ?? 0);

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
                'called_at' => $q->called_at?->timezone('Asia/Jakarta')->format('H.i'),
                'updated_ts' => $q->updated_at?->timestamp ?? 0,
            ];
        };

        $formatted = $queues->map($formatQueue)->keyBy('id');

        $spotlightQueue = $queues
            ->where('status', 'dipanggil')
            ->sortByDesc(fn (Queue $q) => [
                (int) ($q->status_logs_max_id ?? 0),
                $q->called_at?->timestamp ?? 0,
                $q->updated_at?->timestamp ?? 0,
                $q->id,
            ])
            ->first()
            ?? $queues
                ->where('status', 'sedang_dilayani')
                ->sortByDesc(fn (Queue $q) => [
                    (int) ($q->status_logs_max_id ?? 0),
                    $q->started_at?->timestamp ?? 0,
                    $q->updated_at?->timestamp ?? 0,
                    $q->id,
                ])
                ->first();

        $spotlight = $spotlightQueue ? $formatted->get($spotlightQueue->id) : null;

        $poliCards = $polis->map(function (Poli $poli) use ($queues, $formatted) {
            $poliQueues = $queues->where('poli_id', $poli->id);

            $currentQueue = $poliQueues
                ->whereIn('status', ['dipanggil', 'sedang_dilayani'])
                ->sortByDesc(fn (Queue $q) => [
                    $q->status === 'dipanggil' ? 1 : 0,
                    (int) ($q->status_logs_max_id ?? 0),
                    $q->called_at?->timestamp ?? 0,
                    $q->updated_at?->timestamp ?? 0,
                    $q->id,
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

        $essentialEvents = $essentialLogs->map(function (QueueStatusLog $log) use ($formatted): ?array {
            $q = $formatted->get($log->queue_id);
            if (! $q) {
                return null;
            }

            $kind = $log->to_status === 'dipanggil' ? 'call' : 'serve';
            $actionPhrase = $kind === 'call' ? 'silakan menuju' : 'silakan masuk ke';

            return [
                'id' => (int) $log->id,
                'key' => "log:{$log->id}",
                'kind' => $kind,
                'queue_code' => $q['queue_code'],
                'poli_name' => $q['poli_name'],
                'action_phrase' => $actionPhrase,
                'banner' => "{$q['queue_code']} • {$q['poli_name']} ({$q['status_label']})",
            ];
        })->filter()->values()->all();

        $pharmacyReadyEvents = $queues
            ->filter(function (Queue $q): bool {
                $visit = $q->visit;

                return $visit
                    && $visit->status === 'completed'
                    && ! empty($visit->prescriptions)
                    && ! $visit->medication_dispensed_at
                    && $visit->pharmacy_status === 'Siap diserahkan';
            })
            ->map(function (Queue $q) use ($formatted): array {
                $item = $formatted->get($q->id);

                return [
                    'key' => "pharmacy:{$q->visit_id}",
                    'kind' => 'pharmacy_ready',
                    'queue_code' => $item['queue_code'],
                    'poli_name' => 'Loket Apotek',
                    'action_phrase' => 'obat sudah siap, silakan menuju',
                    'banner' => "{$item['queue_code']} • Obat Siap Diserahkan (Loket Apotek)",
                ];
            })
            ->values()
            ->all();

        $fingerprint = $queues->map(fn (Queue $q) => implode(':', [
            $q->id,
            $q->status,
            $q->visit?->status ?? '',
            $q->visit?->pharmacy_status ?? '',
            $q->visit?->medication_dispensed_at ? '1' : '0',
            $q->visit?->updated_at?->timestamp ?? 0,
            $q->updated_at?->timestamp ?? 0,
        ]))->implode('|').'|P:'.$polis->pluck('name', 'id')->toJson()."#{$latestEventId}:{$latestCallId}:{$latestEssentialLogId}";

        return [
            'klinik_id' => $clinicCode,
            'selected_poli' => $selectedPoli ? [
                'id' => $selectedPoli->id,
                'code' => $selectedPoli->code,
                'name' => $selectedPoli->name,
                'queue_prefix' => $selectedPoli->queue_prefix,
            ] : null,
            'date_label' => now()->timezone('Asia/Jakarta')->translatedFormat('l, j F Y'),
            'server_time' => now()->timezone('Asia/Jakarta')->format('H:i:s'),
            'version' => sha1($fingerprint),
            'event_id' => $latestEventId,
            'latest_call_id' => $latestCallId,
            'latest_essential_log_id' => $latestEssentialLogId,
            'event_type' => $latestLog?->to_status,
            'event_queue_code' => $eventQueue['queue_code'] ?? null,
            'event_poli_name' => $eventQueue['poli_name'] ?? null,
            'essential_events' => $essentialEvents,
            'pharmacy_ready_events' => $pharmacyReadyEvents,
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
