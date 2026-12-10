<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Poli;
use App\Models\Practitioner;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;

class SuperAdminController extends Controller
{
    public function index(): View|RedirectResponse
    {
        if (auth()->user()?->hasRole('admin_klinik') && ! auth()->user()?->hasRole('super_admin')) {
            return redirect()->route('admin.operasional');
        }

        $activeKlinik = User::activeClinicCode();
        $clinicOptions = User::clinicOptions();
        $activeClinicInfo = $clinicOptions[$activeKlinik] ?? reset($clinicOptions) ?: User::CLINICS['KSS-01'];

        $clinicUsersQuery = User::where('klinik_id', $activeKlinik);
        $totalAkun = (clone $clinicUsersQuery)->count();
        $akunAktif = (clone $clinicUsersQuery)->where('is_active', true)->count();
        $menungguAktivasi = (clone $clinicUsersQuery)->where('is_active', false)->whereNull('activated_at')->count();

        $latestUsers = (clone $clinicUsersQuery)
            ->with('roles')
            ->latest()
            ->take(3)
            ->get()
            ->map(fn (User $u) => [
                'name' => $u->name,
                'role' => $u->roleLabel(),
            ])
            ->all();

        $todayVisitsCount = Visit::whereDate('visit_date', date('Y-m-d'))->count();
        $roleCount = Role::count();

        $stats = [
            'total_akun'         => $totalAkun,
            'role_aktif'         => $roleCount,
            'aktivitas_hari_ini' => $todayVisitsCount,
            'permintaan_akses'   => $menungguAktivasi,
        ];

        $daftarAkun = [
            'total_akun'       => $totalAkun,
            'akun_aktif'       => $akunAktif,
            'permintaan_akses' => $menungguAktivasi,
            'pengguna_terbaru' => $latestUsers !== [] ? $latestUsers : [
                ['name' => 'Belum ada akun di klinik ini', 'role' => '—'],
            ],
        ];

        $clinicUsersWithRoles = (clone $clinicUsersQuery)->with('roles')->get();
        $roleCounts = [];
        foreach ($clinicUsersWithRoles as $cu) {
            foreach ($cu->roles as $r) {
                $roleCounts[$r->name] = ($roleCounts[$r->name] ?? 0) + 1;
            }
        }
        arsort($roleCounts);

        $topRoleKey = array_key_first($roleCounts);
        $topRoleLabel = $topRoleKey ? (User::ROLE_LABELS[$topRoleKey] ?? ucfirst($topRoleKey)) . ' (' . $roleCounts[$topRoleKey] . ')' : '—';
        $superAdminCount = $roleCounts['super_admin'] ?? User::role('super_admin')->count();

        $rolePriority = collect($roleCounts)
            ->take(2)
            ->map(fn (int $cnt, string $name) => [
                'name'  => User::ROLE_LABELS[$name] ?? ucfirst($name),
                'count' => "{$cnt} akun",
            ])
            ->values()
            ->all();

        $hakAkses = [
            'role_aktif'     => $roleCount,
            'akun_terbanyak' => $topRoleLabel,
            'role_tunggal'   => "Super Admin ({$superAdminCount})",
            'role_prioritas' => $rolePriority !== [] ? $rolePriority : [
                ['name' => 'Super Admin', 'count' => "{$superAdminCount} akun"],
            ],
        ];

        $polisCount = Poli::where('is_active', true)->count();
        $practitionersCount = Practitioner::where('is_active', true)->count();
        $practitionerIds = Practitioner::pluck('id');
        $schedulesCount = $practitionerIds->isNotEmpty()
            ? DB::table('schedules')->whereIn('practitioner_id', $practitionerIds)->count()
            : 0;

        $firstPoli = Poli::where('is_active', true)->orderBy('name')->first();
        $firstDoctor = Practitioner::where('is_active', true)->where('practitioner_type', 'dokter')->orderBy('name')->first();
        $masterPrioritas = array_values(array_filter([
            $firstPoli ? ['name' => $firstPoli->name, 'count' => $firstPoli->code] : null,
            $firstDoctor ? ['name' => $firstDoctor->name, 'count' => 'Dokter aktif'] : null,
        ]));

        $masterData = [
            'poli'             => $polisCount,
            'tenaga_kesehatan' => $practitionersCount,
            'jadwal_hari_ini'  => $schedulesCount,
            'master_prioritas' => $masterPrioritas !== [] ? $masterPrioritas : [
                ['name' => 'Belum ada master poli/dokter', 'count' => '0'],
            ],
        ];

        $recentVisits = Visit::with('patient')->latest('id')->take(2)->get();
        $recentActivities = $recentVisits->map(fn (Visit $v) => [
            'time' => ($v->created_at?->format('H.i') ?? '—') . ' • ' . ($v->patient?->name ?? 'Pasien'),
            'desc' => $v->visit_number . ' (' . $v->status_label . ')',
        ])->all();

        $auditAktivitas = [
            'aktivitas_hari_ini'  => $todayVisitsCount,
            'upaya_login_ditolak' => 0,
            'terakhir_diperbarui' => now()->format('H.i'),
            'aktivitas_terbaru'   => $recentActivities !== [] ? $recentActivities : [
                ['time' => now()->format('H.i') . ' • Sistem', 'desc' => 'Belum ada kunjungan tercatat'],
            ],
        ];

        return view('admin.super.index', compact('stats', 'daftarAkun', 'hakAkses', 'masterData', 'auditAktivitas', 'activeKlinik', 'activeClinicInfo'));
    }
}
