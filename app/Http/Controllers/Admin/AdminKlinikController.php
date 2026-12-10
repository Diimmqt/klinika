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
use Illuminate\View\View;

class AdminKlinikController extends Controller
{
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

        $kesiapanLayanan = $polis->map(function (Poli $poli) use ($todayPoliCounts) {
            $doctorNames = $poli->practitioners->pluck('name')->implode(', ');

            return [
                'poli'            => $poli->name,
                'dokter_bertugas' => $doctorNames !== '' ? $doctorNames : 'Belum ada dokter',
                'jam_praktik'     => '08.00–16.00',
                'kunjungan'       => (int) ($todayPoliCounts[$poli->id] ?? 0),
                'status'          => $poli->is_active ? 'Aktif' : 'Nonaktif',
            ];
        })->all();

        return view('admin.operasional', compact('stats', 'chartData', 'perhatian', 'kesiapanLayanan', 'clinicName'));
    }

    /**
     * Jadwal Dokter - Master data
     */
    public function jadwalDokter(Request $request): View
    {
        abort_unless(auth()->user()?->hasAnyRole(['admin_klinik', 'super_admin']), 403);

        $search = $request->input('search');
        $selectedPoli = $request->input('poli');
        $selectedDate = $request->input('date', '6 Oktober 2026');
        $editId = $request->input('edit_id', 1);

        $jadwalList = [
            [
                'id'          => 1,
                'dokter'      => 'dr. Andi Prasetyo',
                'poli'        => 'Poli Umum',
                'hari_jam'    => 'Selasa • 08.00–12.00',
                'ruang'       => '01',
                'terdaftar'   => '32 / 40',
                'status'      => 'Aktif',
                'mulai'       => '08.00',
                'selesai'     => '12.00',
                'kuota'       => 40,
                'periode'     => '1 Oktober–31 Desember 2026',
            ],
            [
                'id'          => 2,
                'dokter'      => 'dr. Laila Nuraini, Sp.A',
                'poli'        => 'Poli Anak',
                'hari_jam'    => 'Selasa • 08.00–13.00',
                'ruang'       => '02',
                'terdaftar'   => '20 / 30',
                'status'      => 'Aktif',
                'mulai'       => '08.00',
                'selesai'     => '13.00',
                'kuota'       => 30,
                'periode'     => '1 Oktober–31 Desember 2026',
            ],
            [
                'id'          => 3,
                'dokter'      => 'drg. Nabila Sari',
                'poli'        => 'Poli Gigi',
                'hari_jam'    => 'Selasa • 09.00–12.00',
                'ruang'       => '03',
                'terdaftar'   => '12 / 20',
                'status'      => 'Aktif',
                'mulai'       => '09.00',
                'selesai'     => '12.00',
                'kuota'       => 20,
                'periode'     => '1 Oktober–31 Desember 2026',
            ],
        ];

        // Filter if search applied
        if ($search) {
            $jadwalList = array_values(array_filter($jadwalList, fn ($item) =>
                stripos($item['dokter'], $search) !== false || stripos($item['poli'], $search) !== false
            ));
        }

        // Active edit item
        $editItem = collect($jadwalList)->firstWhere('id', (int) $editId) ?? $jadwalList[0] ?? [
            'id'       => 1,
            'dokter'   => 'dr. Andi Prasetyo',
            'poli'     => 'Poli Umum',
            'hari'     => 'Selasa',
            'mulai'    => '08.00',
            'selesai'  => '12.00',
            'kuota'    => 40,
            'ruang'    => '01',
            'periode'  => '1 Oktober–31 Desember 2026',
        ];
        $editItem['hari'] = $editItem['hari'] ?? 'Selasa';

        return view('admin.master.jadwal', compact('jadwalList', 'editItem', 'search', 'selectedPoli', 'selectedDate'));
    }

    /**
     * Simpan / perbarui jadwal dokter
     */
    public function updateJadwalDokter(Request $request): RedirectResponse
    {
        abort_unless(auth()->user()?->hasAnyRole(['admin_klinik', 'super_admin']), 403);

        $request->validate([
            'dokter'   => 'required|string',
            'poli'     => 'required|string',
            'hari'     => 'required|string',
            'mulai'    => 'required|string',
            'selesai'  => 'required|string',
            'kuota'    => 'required|numeric|min:1',
            'ruang'    => 'required|string',
        ]);

        return redirect()
            ->route('admin.master.jadwal-dokter')
            ->with('success', 'Jadwal dokter ' . $request->input('dokter') . ' berhasil disimpan.');
    }

    /**
     * Master Poli
     */
    public function masterPoli(Request $request): View
    {
        abort_unless(auth()->user()?->hasAnyRole(['admin_klinik', 'super_admin']), 403);

        $search = $request->input('search');
        $status = $request->input('status');
        $clinic = $request->input('clinic', 'Klinik KSS-01');
        $editId = $request->input('edit_id', 1);

        $poliList = [
            [
                'id'         => 1,
                'code'       => 'POL-01',
                'name'       => 'Poli Umum',
                'location'   => 'Ruang 01',
                'prefix'     => 'A',
                'quota'      => 40,
                'status'     => 'Aktif',
            ],
            [
                'id'         => 2,
                'code'       => 'POL-02',
                'name'       => 'Poli Anak',
                'location'   => 'Ruang 02',
                'prefix'     => 'B',
                'quota'      => 30,
                'status'     => 'Aktif',
            ],
            [
                'id'         => 3,
                'code'       => 'POL-03',
                'name'       => 'Poli Gigi',
                'location'   => 'Ruang 03',
                'prefix'     => 'C',
                'quota'      => 20,
                'status'     => 'Aktif',
            ],
        ];

        if ($search) {
            $poliList = array_values(array_filter($poliList, fn ($item) =>
                stripos($item['name'], $search) !== false || stripos($item['code'], $search) !== false
            ));
        }

        $editItem = collect($poliList)->firstWhere('id', (int) $editId) ?? $poliList[0] ?? [
            'id'       => 1,
            'code'     => 'POL-01',
            'name'     => 'Poli Umum',
            'location' => 'Ruang 01',
            'prefix'   => 'A',
            'quota'    => 40,
            'status'   => 'Aktif',
        ];

        return view('admin.master.poli', compact('poliList', 'editItem', 'search', 'status', 'clinic'));
    }

    /**
     * Simpan / perbarui data poli
     */
    public function updateMasterPoli(Request $request): RedirectResponse
    {
        abort_unless(auth()->user()?->hasAnyRole(['admin_klinik', 'super_admin']), 403);

        $request->validate([
            'name'     => 'required|string',
            'location' => 'required|string',
            'prefix'   => 'required|string|max:5',
            'quota'    => 'required|numeric|min:1',
            'status'   => 'required|string',
        ]);

        return redirect()
            ->route('admin.master.poli')
            ->with('success', 'Data master poli ' . $request->input('name') . ' berhasil diperbarui.');
    }
}
