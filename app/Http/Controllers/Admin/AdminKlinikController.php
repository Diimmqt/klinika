<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Clinic;
use App\Models\Poli;
use App\Models\Practitioner;
use App\Models\Queue;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AdminKlinikController extends Controller
{
    public const DAYS = [
        1 => 'Senin',
        2 => 'Selasa',
        3 => 'Rabu',
        4 => 'Kamis',
        5 => 'Jumat',
        6 => 'Sabtu',
        7 => 'Minggu',
    ];
    /**
     * Dashboard Operasional Klinik Sehat Sentosa
     */
    public function operasional(Request $request): View
    {
        abort_unless(auth()->user()?->hasAnyRole(['admin_klinik', 'super_admin']), 403);

        $today = Carbon::today();
        $todayVisits = Visit::query()->whereDate('visit_date', $today);

        $kunjunganHariIni = (clone $todayVisits)->where('status', '!=', 'cancelled')->count();
        $selesaiKunjungan = (clone $todayVisits)->whereIn('status', ['completed', 'selesai'])->count();
        $aktifKunjungan = (clone $todayVisits)->whereIn('status', ['registered', 'in_progress'])->count();
        $clinicName = Clinic::findByCode(User::activeClinicCode())?->name ?? 'Klinik Sehat Sentosa';

        $dokterBertugas = Practitioner::query()
            ->where('is_active', true)
            ->where('practitioner_type', 'dokter')
            ->count();

        $poliMelayani = Poli::query()->where('is_active', true)->count();
        $penggunaKlinik = User::query()->where('klinik_id', User::activeClinicCode())->count();
        $akunAktif = User::query()->where('klinik_id', User::activeClinicCode())->where('is_active', true)->count();

        $stats = [
            'kunjungan_hari_ini' => $kunjunganHariIni,
            'aktif_kunjungan'    => $aktifKunjungan,
            'selesai_kunjungan'  => $selesaiKunjungan,
            'dokter_bertugas'    => $dokterBertugas,
            'poli_melayani'      => $poliMelayani,
            'rata_tunggu'        => '—',
            'pengguna_klinik'    => $penggunaKlinik,
            'akun_aktif'         => $akunAktif,
        ];

        // 7 days real visit data for pure CSS/SVG chart
        $startDate = Carbon::today()->subDays(6);
        $rawCounts = Visit::query()
            ->whereDate('visit_date', '>=', $startDate)
            ->whereDate('visit_date', '<=', $today)
            ->selectRaw('DATE(visit_date) as day, COUNT(*) as total')
            ->groupBy('day')
            ->pluck('total', 'day');

        $days = collect(range(0, 6))->map(function (int $offset) use ($startDate, $rawCounts, $today) {
            $date = $startDate->copy()->addDays($offset);
            $key = $date->format('Y-m-d');

            return [
                'label' => $date->translatedFormat('j M'),
                'count' => (int) ($rawCounts[$key] ?? 0),
                'active' => $date->isSameDay($today),
            ];
        });

        $maxCount = max(1, (int) $days->max('count'));
        $chartData = $days->map(function (array $d) use ($maxCount) {
            $pct = $d['count'] > 0 ? max(8, (int) round(($d['count'] / $maxCount) * 100)) : 4;

            return [
                'label' => $d['label'],
                'count' => $d['count'],
                'height' => "{$pct}%",
                'active' => $d['active'],
            ];
        })->all();

        $perhatian = [];
        if (Schema::hasTable('medicines')) {
            $lowStockCount = DB::table('medicines')
                ->where('klinik_id', User::activeClinicCode())
                ->whereColumn('stock', '<=', 'min_stock')
                ->count();
            if ($lowStockCount > 0) {
                $perhatian[] = "{$lowStockCount} item obat berada di bawah atau sama dengan stok minimum.";
            }
        }
        $unmappedPoli = Poli::query()->where('is_active', true)->whereNull('satusehat_location_id')->count();
        if ($unmappedPoli > 0) {
            $perhatian[] = "{$unmappedPoli} poli aktif belum memiliki Location ID SATUSEHAT.";
        }

        $polis = Poli::query()
            ->where('is_active', true)
            ->with(['practitioners' => fn ($q) => $q->where('practitioners.is_active', true)->where('practitioner_type', 'dokter')])
            ->orderBy('name')
            ->get();

        $todayPoliCounts = Visit::query()
            ->whereDate('visit_date', $today)
            ->selectRaw('poli_id, COUNT(*) as total')
            ->groupBy('poli_id')
            ->pluck('total', 'poli_id');

        $schedulesByPoli = $polis->isNotEmpty()
            ? DB::table('schedules')
                ->whereIn('poli_id', $polis->pluck('id'))
                ->where('is_active', true)
                ->orderBy('start_time')
                ->get()
                ->groupBy('poli_id')
            : collect();

        $kesiapanLayanan = $polis->map(function (Poli $poli) use ($todayPoliCounts, $schedulesByPoli) {
            $doctorNames = $poli->practitioners->pluck('name')->implode(', ');
            $poliSchedules = $schedulesByPoli->get($poli->id, collect());
            $jamPraktik = $poliSchedules->isNotEmpty()
                ? str_replace(':', '.', substr((string) $poliSchedules->min('start_time'), 0, 5))
                    . '–'
                    . str_replace(':', '.', substr((string) $poliSchedules->max('end_time'), 0, 5))
                : 'Belum dijadwalkan';

            return [
                'poli'            => $poli->name,
                'dokter_bertugas' => $doctorNames !== '' ? $doctorNames : 'Belum ada dokter',
                'jam_praktik'     => $jamPraktik,
                'kunjungan'       => (int) ($todayPoliCounts[$poli->id] ?? 0),
                'status'          => $poli->is_active ? 'Aktif' : 'Nonaktif',
            ];
        })->all();

        return view('admin.operasional', compact('stats', 'chartData', 'perhatian', 'kesiapanLayanan', 'clinicName'));
    }

    /**
     * Jadwal Praktik - CRUD terhubung ke tabel schedules per klinik.
     */
    public function jadwalDokter(Request $request): View
    {
        abort_unless(auth()->user()?->hasAnyRole(['admin_klinik', 'super_admin']), 403);

        $clinicCode = User::activeClinicCode();
        Practitioner::syncMissingUsersForClinic($clinicCode);

        $search = trim((string) $request->input('search', ''));
        $selectedPoliId = $request->filled('poli_id') ? (int) $request->input('poli_id') : null;
        $selectedDay = $request->filled('day_of_week') ? (int) $request->input('day_of_week') : null;
        $selectedStatus = (string) $request->input('status', '');

        $baseQuery = DB::table('schedules')
            ->join('practitioners', 'schedules.practitioner_id', '=', 'practitioners.id')
            ->join('polis', 'schedules.poli_id', '=', 'polis.id')
            ->where('practitioners.klinik_id', $clinicCode)
            ->where('polis.klinik_id', $clinicCode);

        $todayDayNumber = (int) now()->dayOfWeekIso;

        $stats = [
            'total' => (clone $baseQuery)->count(),
            'aktif' => (clone $baseQuery)->where('schedules.is_active', true)->count(),
            'hari_ini' => (clone $baseQuery)
                ->where('schedules.is_active', true)
                ->where('schedules.day_of_week', $todayDayNumber)
                ->count(),
        ];

        $schedules = (clone $baseQuery)
            ->select([
                'schedules.id',
                'schedules.practitioner_id',
                'schedules.poli_id',
                'schedules.day_of_week',
                'schedules.start_time',
                'schedules.end_time',
                'schedules.quota',
                'schedules.is_active',
                'practitioners.name as practitioner_name',
                'practitioners.practitioner_type',
                'polis.name as poli_name',
                'polis.code as poli_code',
            ])
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('practitioners.name', 'like', "%{$search}%")
                        ->orWhere('polis.name', 'like', "%{$search}%");
                });
            })
            ->when($selectedPoliId, fn ($q) => $q->where('schedules.poli_id', $selectedPoliId))
            ->when($selectedDay, fn ($q) => $q->where('schedules.day_of_week', $selectedDay))
            ->when($selectedStatus === 'aktif', fn ($q) => $q->where('schedules.is_active', true))
            ->when($selectedStatus === 'nonaktif', fn ($q) => $q->where('schedules.is_active', false))
            ->orderBy('schedules.day_of_week')
            ->orderBy('schedules.start_time')
            ->orderBy('practitioners.name')
            ->get();

        $polis = Poli::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $hasPractitioners = Practitioner::query()
            ->where('is_active', true)
            ->exists();

        $days = self::DAYS;

        return view('admin.master.jadwal', compact(
            'schedules',
            'stats',
            'polis',
            'hasPractitioners',
            'days',
            'search',
            'selectedPoliId',
            'selectedDay',
            'selectedStatus',
            'todayDayNumber'
        ));
    }

    /**
     * Halaman form tambah jadwal praktik.
     */
    public function createJadwalDokter(): View
    {
        abort_unless(auth()->user()?->hasAnyRole(['admin_klinik', 'super_admin']), 403);

        Practitioner::syncMissingUsersForClinic(User::activeClinicCode());

        $polis = Poli::query()->where('is_active', true)->orderBy('name')->get();
        $practitioners = Practitioner::query()
            ->where('is_active', true)
            ->orderByRaw("CASE WHEN practitioner_type = 'dokter' THEN 0 ELSE 1 END")
            ->orderBy('name')
            ->get();
        $days = self::DAYS;
        $editItem = null;

        return view('admin.master.jadwal-form', compact('polis', 'practitioners', 'days', 'editItem'));
    }

    /**
     * Halaman form edit jadwal praktik.
     */
    public function editJadwalDokter(int $schedule): View
    {
        abort_unless(auth()->user()?->hasAnyRole(['admin_klinik', 'super_admin']), 403);

        $clinicCode = User::activeClinicCode();
        $editItem = $this->findClinicSchedule($schedule, $clinicCode);
        $editItem->practitioner_name = Practitioner::find($editItem->practitioner_id)?->name ?? '';

        $polis = Poli::query()->where('is_active', true)->orderBy('name')->get();
        $practitioners = Practitioner::query()
            ->where('is_active', true)
            ->orderByRaw("CASE WHEN practitioner_type = 'dokter' THEN 0 ELSE 1 END")
            ->orderBy('name')
            ->get();
        $days = self::DAYS;

        return view('admin.master.jadwal-form', compact('polis', 'practitioners', 'days', 'editItem'));
    }

    /**
     * Tambah jadwal praktik baru.
     */
    public function storeJadwalDokter(Request $request): RedirectResponse
    {
        abort_unless(auth()->user()?->hasAnyRole(['admin_klinik', 'super_admin']), 403);

        $clinicCode = User::activeClinicCode();
        $validated = $this->validateSchedulePayload($request, $clinicCode);
        $now = now();

        DB::table('schedules')->insert([
            'practitioner_id' => (int) $validated['practitioner_id'],
            'poli_id' => (int) $validated['poli_id'],
            'day_of_week' => (int) $validated['day_of_week'],
            'start_time' => $validated['start_time'] . ':00',
            'end_time' => $validated['end_time'] . ':00',
            'quota' => $validated['quota'] !== null ? (int) $validated['quota'] : null,
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return redirect()
            ->route('admin.master.jadwal-dokter')
            ->with('success', 'Jadwal praktik berhasil ditambahkan.');
    }

    /**
     * Perbarui jadwal praktik yang ada.
     */
    public function updateJadwalDokter(Request $request, int $schedule): RedirectResponse
    {
        abort_unless(auth()->user()?->hasAnyRole(['admin_klinik', 'super_admin']), 403);

        $clinicCode = User::activeClinicCode();
        $this->findClinicSchedule($schedule, $clinicCode);
        $validated = $this->validateSchedulePayload($request, $clinicCode, $schedule);

        DB::table('schedules')
            ->where('id', $schedule)
            ->update([
                'practitioner_id' => (int) $validated['practitioner_id'],
                'poli_id' => (int) $validated['poli_id'],
                'day_of_week' => (int) $validated['day_of_week'],
                'start_time' => $validated['start_time'] . ':00',
                'end_time' => $validated['end_time'] . ':00',
                'quota' => $validated['quota'] !== null ? (int) $validated['quota'] : null,
                'is_active' => $request->boolean('is_active'),
                'updated_at' => now(),
            ]);

        return redirect()
            ->route('admin.master.jadwal-dokter')
            ->with('success', 'Jadwal praktik berhasil diperbarui.');
    }

    /**
     * Ubah status aktif/nonaktif jadwal praktik.
     */
    public function toggleJadwalDokter(int $schedule): RedirectResponse
    {
        abort_unless(auth()->user()?->hasAnyRole(['admin_klinik', 'super_admin']), 403);

        $clinicCode = User::activeClinicCode();
        $row = $this->findClinicSchedule($schedule, $clinicCode);
        $nextActive = ! (bool) $row->is_active;

        DB::table('schedules')
            ->where('id', $schedule)
            ->update([
                'is_active' => $nextActive,
                'updated_at' => now(),
            ]);

        return redirect()
            ->route('admin.master.jadwal-dokter')
            ->with('success', 'Status jadwal praktik berhasil diubah menjadi ' . ($nextActive ? 'Aktif' : 'Nonaktif') . '.');
    }

    /**
     * Hapus jadwal praktik.
     */
    public function destroyJadwalDokter(int $schedule): RedirectResponse
    {
        abort_unless(auth()->user()?->hasAnyRole(['admin_klinik', 'super_admin']), 403);

        $clinicCode = User::activeClinicCode();
        $this->findClinicSchedule($schedule, $clinicCode);

        DB::table('schedules')->where('id', $schedule)->delete();

        return redirect()
            ->route('admin.master.jadwal-dokter')
            ->with('success', 'Jadwal praktik berhasil dihapus.');
    }

    private function findClinicSchedule(int $scheduleId, string $clinicCode): object
    {
        $schedule = DB::table('schedules')
            ->join('practitioners', 'schedules.practitioner_id', '=', 'practitioners.id')
            ->join('polis', 'schedules.poli_id', '=', 'polis.id')
            ->where('schedules.id', $scheduleId)
            ->where('practitioners.klinik_id', $clinicCode)
            ->where('polis.klinik_id', $clinicCode)
            ->select('schedules.*')
            ->first();

        abort_if(! $schedule, 404);

        return $schedule;
    }

    /**
     * @return array<string, mixed>
     */
    private function validateSchedulePayload(Request $request, string $clinicCode, ?int $ignoreId = null): array
    {
        $validated = $request->validate([
            'practitioner_id' => [
                'required',
                'integer',
                Rule::exists('practitioners', 'id')->where('klinik_id', $clinicCode),
            ],
            'poli_id' => [
                'required',
                'integer',
                Rule::exists('polis', 'id')->where('klinik_id', $clinicCode),
            ],
            'day_of_week' => ['required', 'integer', 'between:1,7'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'quota' => ['nullable', 'integer', 'min:1', 'max:500'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'practitioner_id.exists' => 'Tenaga kesehatan tidak ditemukan pada klinik ini.',
            'poli_id.exists' => 'Poli tidak ditemukan pada klinik ini.',
            'end_time.after' => 'Jam selesai harus lebih akhir dari jam mulai.',
        ]);

        $duplicate = DB::table('schedules')
            ->where('practitioner_id', (int) $validated['practitioner_id'])
            ->where('poli_id', (int) $validated['poli_id'])
            ->where('day_of_week', (int) $validated['day_of_week'])
            ->where('start_time', $validated['start_time'] . ':00')
            ->where('end_time', $validated['end_time'] . ':00')
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([
                'start_time' => 'Jadwal praktik yang sama sudah terdaftar.',
            ]);
        }

        return $validated;
    }
}
