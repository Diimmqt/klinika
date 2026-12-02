<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Clinic;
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

        return view('admin.clinics.index', compact('clinics', 'stats'));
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
     * Pintasan dari daftar klinik untuk beralih ke klinik tertentu lalu membuka pembuatan akun Admin Klinik.
     */
    public function clinicsManage(Clinic $clinic): RedirectResponse
    {
        abort_unless(auth()->user()?->hasRole('super_admin'), 403);

        session(['active_klinik_id' => $clinic->code]);

        return redirect()->route('admin.users.create', ['role' => 'admin_klinik']);
    }

    /**
     * Halaman Pengaturan Integrasi SATUSEHAT khusus untuk Admin Klinik masing-masing fasyankes.
     */
    public function satusehatIndex(): View
    {
        $clinic = $this->resolveManagedClinic();
        $endpoints = config('services.satusehat.environments', []);

        return view('admin.satusehat.index', compact('clinic', 'endpoints'));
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
