<?php

namespace App\Http\Controllers;

use App\Models\Poli;
use App\Models\Practitioner;
use App\Models\Queue;
use App\Models\User;
use App\Models\Visit;
use Illuminate\View\View;

class PendaftaranController extends Controller
{
    public function dashboard(): View
    {
        abort_unless(auth()->user()?->hasAnyRole(['pendaftaran', 'super_admin', 'admin_klinik']), 403);

        Practitioner::syncMissingUsersForClinic(User::activeClinicCode());

        $today = date('Y-m-d');
        $todayVisits = Visit::query()
            ->with('patient')
            ->whereDate('visit_date', $today)
            ->where('status', '!=', 'cancelled')
            ->get();

        $patientIdsToday = $todayVisits->pluck('patient_id')->unique()->filter()->values();
        $returningPatientIds = [];
        if ($patientIdsToday->isNotEmpty()) {
            $returningPatientIds = Visit::query()
                ->whereIn('patient_id', $patientIdsToday)
                ->whereDate('visit_date', '<', $today)
                ->distinct()
                ->pluck('patient_id')
                ->all();
        }

        $pasienLama = $todayVisits->filter(fn (Visit $v) => in_array($v->patient_id, $returningPatientIds, true))->count();
        $pasienBaru = max(0, $todayVisits->count() - $pasienLama);

        $todayQueues = Queue::query()->whereDate('queue_date', $today);

        $stats = [
            'terdaftar_hari_ini' => $todayVisits->count(),
            'pasien_lama'        => $pasienLama,
            'pasien_baru'        => $pasienBaru,
            'menunggu'           => (clone $todayQueues)->where('status', 'menunggu')->count(),
            'dalam_pelayanan'    => $todayVisits->whereIn('status', ['registered', 'in_progress'])->count(),
            'selesai'            => $todayVisits->where('status', 'completed')->count(),
        ];

        $recentVisits = Visit::query()
            ->with(['patient', 'poli', 'practitioner', 'queue', 'invoice'])
            ->orderByDesc('visit_date')
            ->orderByDesc('id')
            ->take(8)
            ->get()
            ->map(function (Visit $v) {
                $status = match ($v->status) {
                    'completed' => 'done',
                    'cancelled' => 'cancel',
                    'in_progress' => ($v->invoice && $v->invoice->status === 'unpaid') ? 'pay' : 'active',
                    default => $v->queue?->status === 'menunggu' ? 'wait' : 'active',
                };

                $tahap = match ($v->status) {
                    'completed' => 'Selesai',
                    'cancelled' => 'Dibatalkan',
                    'in_progress' => $v->queue?->status === 'selesai' ? 'Menunggu dokter' : ($v->queue?->status_label ?? 'Dalam pelayanan'),
                    default => $v->queue?->status_label ?? 'Terdaftar',
                };

                return [
                    'url'      => route('visits.show', $v),
                    'patient'  => $v->patient?->name ?? '—',
                    'rm'       => $v->patient?->medical_record_number ?? '—',
                    'visit_id' => $v->visit_number,
                    'poli'     => $v->poli?->name ?? '—',
                    'antrian'  => $v->queue?->queue_code ?? '—',
                    'tahap'    => $tahap,
                    'status'   => $status,
                ];
            })
            ->all();

        $jadwal = Poli::query()
            ->where('is_active', true)
            ->with(['practitioners' => fn ($q) => $q->where('practitioners.is_active', true)->where('practitioner_type', 'dokter')->orderBy('practitioners.name')])
            ->orderBy('name')
            ->get()
            ->map(function (Poli $poli) {
                $doctor = $poli->practitioners->first();
                $jam = 'Sesuai jam operasional';
                if ($doctor && $doctor->pivot) {
                    $start = str_replace(':', '.', substr((string) $doctor->pivot->start_time, 0, 5));
                    $end = str_replace(':', '.', substr((string) $doctor->pivot->end_time, 0, 5));
                    $jam = "{$start} – {$end}";
                }

                $doctorNames = $poli->practitioners->pluck('name')->implode(', ');

                return [
                    'poli'   => $poli->name,
                    'dokter' => $doctorNames !== '' ? $doctorNames : 'Dokter klinik aktif',
                    'jam'    => $jam,
                    'status' => $poli->is_active ? 'Buka' : 'Tutup',
                ];
            })
            ->all();

        $clinicLabel = auth()->user()?->clinicLabel() ?? 'Klinika';

        return view('pendaftaran.dashboard', compact('stats', 'recentVisits', 'jadwal', 'clinicLabel'));
    }
}
