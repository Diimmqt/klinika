<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\SyncSatuSehat;
use App\Models\Clinic;
use App\Models\Patient;
use App\Models\Poli;
use App\Models\Practitioner;
use App\Models\SatuSehatSyncLog;
use App\Models\User;
use App\Models\Visit;
use App\Services\Satusehat\SatusehatClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ClinicSatusehatController extends Controller
{
    /**
     * Daftar seluruh klinik & form onboarding klinik baru (khusus Super Admin).
     */
    public function clinicsIndex(): View
    {
        abort_unless(auth()->user()?->hasRole('super_admin'), 403);

        $clinics = Clinic::query()
            ->withCount('users')
            ->orderBy('code')
            ->get();

        $stats = [
            'total' => $clinics->count(),
            'active' => $clinics->where('is_active', true)->count(),
            'connected' => $clinics->filter(fn (Clinic $c) => $c->isSatusehatEnabled() && $c->satusehat_connected_at !== null)->count(),
            'local_only' => $clinics->where('satusehat_mode', Clinic::MODE_DISABLED)->count(),
        ];

        $adminKlinikByClinic = User::role('admin_klinik')
            ->get(['id', 'name', 'email', 'klinik_id', 'is_active'])
            ->keyBy(fn (User $u) => $u->clinicCode());

        return view('admin.clinics.index', compact('clinics', 'stats', 'adminKlinikByClinic'));
    }

    /**
     * Simpan klinik baru (onboarding saat ada fasyankes menghubungi KLINIKA).
     */
    public function clinicsStore(Request $request): RedirectResponse
    {
        abort_unless(auth()->user()?->hasRole('super_admin'), 403);

        $request->merge([
            'code' => strtoupper(trim((string) $request->input('code'))),
        ]);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9\-]+$/', 'unique:clinics,code'],
            'name' => ['required', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:120'],
            'fasyankes_code' => ['nullable', 'string', 'max:50'],
            'phone' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:1000'],
        ], [
            'code.regex' => 'Kode klinik hanya boleh berisi huruf kapital, angka, dan tanda hubung (contoh: KPR-04).',
            'code.unique' => 'Kode klinik sudah terdaftar.',
        ]);

        $clinic = Clinic::create([
            ...$validated,
            'is_active' => true,
            'satusehat_mode' => Clinic::MODE_DISABLED,
        ]);

        session(['active_klinik_id' => $clinic->code]);

        if ($request->boolean('redirect_to_user_create')) {
            return redirect()
                ->route('admin.users.create', ['role' => 'admin_klinik'])
                ->with('success', "Klinik '{$clinic->name} ({$clinic->code})' berhasil didaftarkan. Silakan buat akun Admin Klinik untuk penanggung jawabnya.");
        }

        return redirect()
            ->route('admin.clinics.index')
            ->with('success', "Klinik '{$clinic->name} ({$clinic->code})' berhasil ditambahkan dan siap dikelola.");
    }

    /**
     * Pintasan dari daftar klinik untuk beralih ke klinik tertentu lalu membuka pembuatan/pengelolaan akun Admin Klinik.
     */
    public function clinicsManage(Clinic $clinic): RedirectResponse
    {
        abort_unless(auth()->user()?->hasRole('super_admin'), 403);

        session(['active_klinik_id' => $clinic->code]);

        $existingAdmin = User::role('admin_klinik')->where('klinik_id', $clinic->code)->first();
        if ($existingAdmin) {
            return redirect()->route('admin.users.show', $existingAdmin);
        }

        return redirect()->route('admin.users.create', ['role' => 'admin_klinik']);
    }

    /**
     * Halaman Pengaturan Integrasi SATUSEHAT khusus untuk Admin Klinik masing-masing fasyankes.
     */
    public function satusehatIndex(Request $request): View
    {
        $clinic = $this->resolveManagedClinic();
        $endpoints = config('services.satusehat.environments', []);

        $status = $request->input('status');
        $resource = $request->input('resource');

        $logs = SatuSehatSyncLog::forClinic($clinic->code)
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($resource, fn ($q) => $q->where('resource_type', $resource))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        $syncStats = [
            'synced' => SatuSehatSyncLog::forClinic($clinic->code)->where('status', 'synced')->count(),
            'pending' => SatuSehatSyncLog::forClinic($clinic->code)->where('status', 'pending')->count(),
            'failed' => SatuSehatSyncLog::forClinic($clinic->code)->where('status', 'failed')->count(),
            'patients_ihs' => Patient::forClinic($clinic->code)->whereNotNull('satusehat_ihs_number')->count(),
            'patients_total' => Patient::forClinic($clinic->code)->count(),
            'polis_mapped' => Poli::forClinic($clinic->code)->whereNotNull('satusehat_location_id')->count(),
            'polis_total' => Poli::forClinic($clinic->code)->count(),
            'practitioners_ihs' => Practitioner::forClinic($clinic->code)->whereNotNull('satusehat_practitioner_id')->count(),
            'practitioners_total' => Practitioner::forClinic($clinic->code)->count(),
        ];

        $visits = Visit::forClinic($clinic->code)
            ->with([
                'patient' => fn ($q) => $q->withoutGlobalScope('clinic'),
                'poli' => fn ($q) => $q->withoutGlobalScope('clinic'),
            ])
            ->latest('id')
            ->limit(20)
            ->get();

        $counts = SatuSehatSyncLog::forClinic($clinic->code)
            ->where('local_type', Visit::class)
            ->whereIn('local_id', $visits->pluck('id'))
            ->selectRaw('local_id, status, count(*) as total')
            ->groupBy('local_id', 'status')
            ->get()
            ->groupBy('local_id');

        $visitRows = $visits->map(function (Visit $v) use ($clinic, $counts) {
            $group = $counts->get($v->id);

            return [
                'visit' => $v,
                'state' => $clinic->isSatusehatEnabled() ? $v->satusehat_state : null,
                'synced' => (int) ($group?->firstWhere('status', 'synced')?->total ?? 0),
                'pending' => (int) ($group?->firstWhere('status', 'pending')?->total ?? 0),
                'failed' => (int) ($group?->firstWhere('status', 'failed')?->total ?? 0),
            ];
        });

        return view('admin.satusehat.index', compact(
            'clinic',
            'endpoints',
            'logs',
            'syncStats',
            'visitRows',
            'status',
            'resource'
        ));
    }

    /**
     * Simpan pengaturan mode & kredensial SATUSEHAT klinik (serta opsional langsung Tes Koneksi).
     */
    public function satusehatUpdate(Request $request): RedirectResponse
    {
        $clinic = $this->resolveManagedClinic();

        $mode = (string) $request->input('satusehat_mode', Clinic::MODE_DISABLED);
        $requiresCredentials = in_array($mode, [Clinic::MODE_SANDBOX, Clinic::MODE_PRODUCTION], true);
        $hasExistingSecret = filled($clinic->satusehat_client_secret);

        $validated = $request->validate([
            'fasyankes_code' => ['nullable', 'string', 'max:50'],
            'satusehat_mode' => ['required', Rule::in([Clinic::MODE_DISABLED, Clinic::MODE_SANDBOX, Clinic::MODE_PRODUCTION])],
            'satusehat_organization_id' => [$requiresCredentials ? 'required' : 'nullable', 'string', 'max:255'],
            'satusehat_client_id' => [$requiresCredentials ? 'required' : 'nullable', 'string', 'max:500'],
            'satusehat_client_secret' => [
                ($requiresCredentials && ! $hasExistingSecret) ? 'required' : 'nullable',
                'string',
                'max:500',
            ],
        ], [
            'satusehat_organization_id.required' => 'Organization ID wajib diisi saat mode Sandbox atau Production dipilih.',
            'satusehat_client_id.required' => 'Client ID wajib diisi saat mode Sandbox atau Production dipilih.',
            'satusehat_client_secret.required' => 'Client Secret wajib diisi untuk mengaktifkan koneksi SATUSEHAT.',
        ]);

        // Bersihkan cache token lama sebelum kredensial baru disimpan
        SatusehatClient::forClinic($clinic)->forgetToken();

        $updates = [
            'fasyankes_code' => $request->has('fasyankes_code') ? $validated['fasyankes_code'] : $clinic->fasyankes_code,
            'satusehat_mode' => $validated['satusehat_mode'],
            'satusehat_organization_id' => filled($validated['satusehat_organization_id'] ?? null)
                ? trim((string) $validated['satusehat_organization_id'])
                : $clinic->satusehat_organization_id,
            'satusehat_client_id' => filled($validated['satusehat_client_id'] ?? null)
                ? trim((string) $validated['satusehat_client_id'])
                : $clinic->satusehat_client_id,
            'satusehat_connected_at' => null,
        ];

        if ($request->filled('satusehat_client_secret')) {
            $updates['satusehat_client_secret'] = trim((string) $validated['satusehat_client_secret']);
        }

        $clinic->update($updates);
        $clinic->refresh();

        if ($request->input('submit_action') === 'save_and_test' && $mode !== Clinic::MODE_DISABLED) {
            $result = SatusehatClient::forClinic($clinic)->testConnection();

            if ($result['connected']) {
                return redirect()
                    ->route('admin.satusehat.index')
                    ->with('success', "Pengaturan disimpan & koneksi berhasil: {$result['message']}")
                    ->with('satusehat_test_result', $result);
            }

            return redirect()
                ->route('admin.satusehat.index')
                ->with('error', "Pengaturan tersimpan, namun tes koneksi gagal: {$result['message']}")
                ->with('satusehat_test_result', $result);
        }

        return redirect()
            ->route('admin.satusehat.index')
            ->with('success', "Pengaturan SATUSEHAT untuk {$clinic->name} ({$clinic->code}) berhasil disimpan.");
    }

    /**
     * Tombol mandiri "Tes Koneksi" ke server OAuth2 Kemenkes menggunakan kredensial tersimpan milik klinik ini.
     */
    public function satusehatTest(): RedirectResponse
    {
        $clinic = $this->resolveManagedClinic();
        $result = SatusehatClient::forClinic($clinic)->testConnection();

        if ($result['connected']) {
            return redirect()
                ->route('admin.satusehat.index')
                ->with('success', $result['message'])
                ->with('satusehat_test_result', $result);
        }

        return redirect()
            ->route('admin.satusehat.index')
            ->with('error', 'Tes koneksi gagal: '.$result['message'])
            ->with('satusehat_test_result', $result);
    }

    public function satusehatSyncLocations(): RedirectResponse
    {
        $clinic = $this->resolveManagedClinic();
        if (! $clinic->isSatusehatConnected()) {
            return redirect()->route('admin.satusehat.index')
                ->with('error', 'Status koneksi SATUSEHAT klinik belum Terhubung. Lakukan Tes Koneksi terlebih dahulu.');
        }

        $polis = Poli::forClinic($clinic->code)->whereNull('satusehat_location_id')->where('is_active', true)->get();
        foreach ($polis as $poli) {
            SyncSatuSehat::send('poli', $poli->id, null, $clinic->code);
        }

        return redirect()->route('admin.satusehat.index')
            ->with('success', "Sinkronisasi Location {$polis->count()} poli dijadwalkan di latar belakang.");
    }

    public function satusehatSyncPending(): RedirectResponse
    {
        $clinic = $this->resolveManagedClinic();
        if (! $clinic->isSatusehatEnabled()) {
            return redirect()->route('admin.satusehat.index')
                ->with('error', 'Integrasi SATUSEHAT klinik belum diaktifkan.');
        }

        $ids = SatuSehatSyncLog::forClinic($clinic->code)
            ->whereIn('status', ['pending', 'failed'])
            ->where('attempts', '<', 5)
            ->orderBy('id')
            ->limit(50)
            ->pluck('id');

        foreach ($ids as $id) {
            SyncSatuSehat::send('log', $id, null, $clinic->code);
        }

        return redirect()->route('admin.satusehat.index')
            ->with('success', "{$ids->count()} item antrean dijadwalkan untuk dikirim ulang di latar belakang.");
    }

    public function satusehatRetryLog(SatuSehatSyncLog $log): RedirectResponse
    {
        $clinic = $this->resolveManagedClinic();
        abort_unless($log->klinik_id === $clinic->code, 403);

        if (! $clinic->isSatusehatEnabled()) {
            return redirect()->route('admin.satusehat.index')
                ->with('error', 'Integrasi SATUSEHAT klinik belum diaktifkan.');
        }

        SyncSatuSehat::send('log', $log->id, null, $clinic->code);

        return redirect()->route('admin.satusehat.index')
            ->with('success', "{$log->resource_type} #{$log->id} dijadwalkan untuk dikirim ulang.");
    }

    public function satusehatRetryVisit(Visit $visit): RedirectResponse
    {
        $clinic = $this->resolveManagedClinic();
        abort_unless($visit->klinik_id === $clinic->code, 403);

        if (! $clinic->isSatusehatEnabled()) {
            return redirect()->route('admin.satusehat.index')
                ->with('error', 'Integrasi SATUSEHAT klinik belum diaktifkan.');
        }

        SyncSatuSehat::send('visit', $visit->id, 'all', $clinic->code);

        return redirect()->route('admin.satusehat.index')
            ->with('success', "Kunjungan {$visit->visit_number} dijadwalkan untuk dikirim ulang.");
    }

    private function resolveManagedClinic(): Clinic
    {
        $authUser = auth()->user();
        abort_unless($authUser?->hasRole('admin_klinik'), 403);

        $code = $authUser->clinicCode();
        $clinic = Clinic::findByCode($code);
        abort_if(! $clinic, 404, "Data klinik '{$code}' tidak ditemukan.");

        return $clinic;
    }
}
