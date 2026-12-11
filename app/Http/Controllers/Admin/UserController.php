<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Mail\AccountActivationMail;
use App\Models\Practitioner;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    /**
     * Tentukan klinik yang sedang dikelola oleh admin saat ini.
     * - Admin Klinik selalu terkunci pada kliniknya sendiri.
     * - Super Admin dapat berpindah klinik melalui switcher / filter (tersimpan di session).
     */
    private function resolveManagedClinic(?Request $request = null): string
    {
        $authUser = auth()->user();
        if (! $authUser->hasRole('super_admin')) {
            return $authUser->clinicCode();
        }

        if ($request && $request->filled('klinik_id')) {
            $requested = (string) $request->input('klinik_id');
            if ($requested === 'all') {
                return 'all';
            }
            $options = User::clinicOptions();
            if (isset($options[$requested])) {
                session(['active_klinik_id' => $requested]);

                return $requested;
            }
        }

        return User::activeClinicCode();
    }

    /**
     * Cegah Admin Klinik melihat atau memodifikasi akun milik klinik lain atau Super Admin.
     */
    private function authorizeClinicAccess(User $target): void
    {
        $authUser = auth()->user();
        if (! $authUser->hasRole('super_admin')) {
            if ($target->clinicCode() !== $authUser->clinicCode() || $target->hasRole('super_admin')) {
                abort(403, 'Anda tidak memiliki akses untuk mengelola akun ini.');
            }
        }
    }

    /**
     * Pastikan setiap klinik maksimal hanya memiliki 1 akun Admin Klinik.
     */
    private function ensureSingleAdminKlinik(string $klinikId, ?int $ignoreUserId = null): void
    {
        $exists = User::role('admin_klinik')
            ->where('klinik_id', $klinikId)
            ->when($ignoreUserId, fn ($q) => $q->where('id', '!=', $ignoreUserId))
            ->exists();

        if ($exists) {
            throw new \RuntimeException("Klinik {$klinikId} sudah memiliki 1 akun Admin Klinik.");
        }
    }

    public function switchClinic(Request $request): RedirectResponse
    {
        abort_unless(auth()->user()?->hasRole('super_admin'), 403);

        $options = User::clinicOptions();
        $validated = $request->validate([
            'klinik_id' => ['required', 'string', Rule::in(array_keys($options))],
        ]);

        session(['active_klinik_id' => $validated['klinik_id']]);

        return back()->with('success', 'Konteks pengelolaan beralih ke '.$options[$validated['klinik_id']]['label'].'.');
    }

    public function index(Request $request): View
    {
        $search = trim((string) $request->input('search'));
        $role = $request->input('role');
        $status = $request->input('status');
        $sort = $request->input('sort', 'latest');
        $klinikId = $this->resolveManagedClinic($request);

        $baseClinicQuery = User::query()
            ->when($klinikId !== 'all', fn ($q) => $q->where('klinik_id', $klinikId));

        $query = (clone $baseClinicQuery)->with('roles');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if ($role) {
            $query->role($role);
        }

        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        match ($sort) {
            'name_asc' => $query->orderBy('name', 'asc'),
            'name_desc' => $query->orderBy('name', 'desc'),
            'oldest' => $query->orderBy('created_at', 'asc'),
            default => $query->latest(),
        };

        $users = $query->paginate(8)->withQueryString();
        $roles = Role::orderBy('name')->get();

        $stats = [
            'total' => (clone $baseClinicQuery)->count(),
            'active' => (clone $baseClinicQuery)->where('is_active', true)->count(),
            'inactive' => (clone $baseClinicQuery)->where('is_active', false)->count(),
            'super_admin' => (clone $baseClinicQuery)->role('super_admin')->count(),
            'roles' => Role::count(),
        ];

        return view('admin.users.index', compact('users', 'roles', 'stats', 'search', 'role', 'status', 'sort', 'klinikId'));
    }

    public function create(): View
    {
        $authUser = auth()->user();
        $isSuperAdmin = $authUser->hasRole('super_admin');
        $roles = Role::orderBy('name')
            ->when($isSuperAdmin, fn ($q) => $q->where('name', 'admin_klinik'))
            ->when(! $isSuperAdmin, fn ($q) => $q->whereNotIn('name', ['super_admin', 'admin_klinik']))
            ->get();
        $selectedKlinikId = User::activeClinicCode();
        $clinicsWithAdmin = $isSuperAdmin
            ? User::role('admin_klinik')->get(['id', 'name', 'email', 'klinik_id'])->keyBy(fn (User $u) => $u->clinicCode())
            : collect();

        return view('admin.users.create', compact('roles', 'selectedKlinikId', 'clinicsWithAdmin'));
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        try {
            $authUser = auth()->user();
            $isSuperAdmin = $authUser->hasRole('super_admin');
            $rolesInput = array_values(array_unique($request->input('roles', [])));

            if ($isSuperAdmin && $rolesInput !== ['admin_klinik']) {
                abort(403, 'Super Admin hanya dapat membuat akun Admin Klinik.');
            }

            if (! $isSuperAdmin && array_intersect($rolesInput, ['super_admin', 'admin_klinik']) !== []) {
                abort(403, 'Admin Klinik hanya dapat membuat akun staf klinik.');
            }

            $targetKlinikId = $isSuperAdmin
                ? ($request->input('klinik_id') ?: User::activeClinicCode())
                : $authUser->clinicCode();

            $initialPassword = Str::password(10, letters: true, numbers: true, symbols: false);
            $expiresAt = now()->addDay();
            $roleLabel = '';

            $user = DB::transaction(function () use ($request, $rolesInput, $initialPassword, $targetKlinikId, $expiresAt, &$roleLabel) {
                if (in_array('admin_klinik', $rolesInput, true)) {
                    $this->ensureSingleAdminKlinik($targetKlinikId);
                }

                $user = User::create([
                    'name' => $request->input('name'),
                    'email' => $request->input('email'),
                    'klinik_id' => $targetKlinikId,
                    'password' => $initialPassword,
                    'is_active' => false,
                    'activated_at' => null,
                    'password_changed_at' => null,
                ]);
                $user->syncRoles($rolesInput);
                $user->load('roles');
                Practitioner::syncFromUser($user);

                $activationUrl = URL::temporarySignedRoute('account.activate', $expiresAt, ['user' => $user->id]);
                $roleLabel = $user->roleLabel();

                Mail::to($user->email)->send(
                    new AccountActivationMail($user, $roleLabel, $initialPassword, $activationUrl)
                );

                return $user;
            });

            if ($authUser->hasRole('super_admin')) {
                session(['active_klinik_id' => $targetKlinikId]);
            }

            $expires = $expiresAt->timezone(config('app.timezone'))->format('d M Y H:i');
            $message = "Akun '{$user->name}' untuk {$user->clinicCode()} berhasil dibuat. Email aktivasi dan kata sandi awal telah dikirim ke {$user->email}.";

            return redirect()
                ->route('admin.users.create')
                ->with('success', $message)
                ->with('created_user', [
                    'name' => $user->name,
                    'email' => $user->email,
                    'klinik_id' => $user->clinicCode(),
                    'role' => $roleLabel,
                    'expires' => $expires,
                ]);
        } catch (\Throwable $e) {
            if ($e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }

            return back()->withInput()->with('error', 'Gagal membuat user: '.$e->getMessage());
        }
    }

    public function show(User $user): View
    {
        $this->authorizeClinicAccess($user);
        $user->load('roles', 'permissions');

        return view('admin.users.show', compact('user'));
    }

    public function edit(User $user): View
    {
        $this->authorizeClinicAccess($user);
        $authUser = auth()->user();
        $isSuperAdmin = $authUser->hasRole('super_admin');
        $user->load('roles');

        if ($isSuperAdmin) {
            if ($user->hasRole('super_admin')) {
                $roles = Role::where('name', 'super_admin')->get();
            } elseif ($user->hasRole('admin_klinik')) {
                $roles = Role::where('name', 'admin_klinik')->get();
            } else {
                $roles = Role::whereNotIn('name', ['super_admin', 'admin_klinik'])->orderBy('name')->get();
            }
        } else {
            $roles = $user->hasRole('admin_klinik') && $user->id === $authUser->id
                ? Role::where('name', 'admin_klinik')->get()
                : Role::whereNotIn('name', ['super_admin', 'admin_klinik'])->orderBy('name')->get();
        }

        return view('admin.users.edit', compact('user', 'roles'));
    }

    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        $this->authorizeClinicAccess($user);

        try {
            $authUser = auth()->user();
            $isSuperAdmin = $authUser->hasRole('super_admin');

            if ($isSuperAdmin && $user->is_active && ! $request->boolean('is_active')) {
                abort(403, 'Super Admin tidak dapat menonaktifkan akun.');
            }

            $requestedRoles = $request->has('roles')
                ? array_values(array_unique($request->input('roles', [])))
                : null;

            if ($requestedRoles !== null) {
                if (! $isSuperAdmin) {
                    $allowedSelf = $user->id === $authUser->id && $user->hasRole('admin_klinik') && $requestedRoles === ['admin_klinik'];
                    if (! $allowedSelf && array_intersect($requestedRoles, ['super_admin', 'admin_klinik']) !== []) {
                        abort(403, 'Admin Klinik hanya dapat menetapkan role staf klinik.');
                    }
                } else {
                    if (! $user->hasRole('super_admin') && in_array('super_admin', $requestedRoles, true)) {
                        abort(403, 'Tidak dapat menetapkan role Super Admin.');
                    }
                    if ($user->hasRole('super_admin') && ! in_array('super_admin', $requestedRoles, true)) {
                        abort(403, 'Role Super Admin tidak dapat dicabut.');
                    }
                }
            }

            DB::transaction(function () use ($request, $user, $authUser, $isSuperAdmin, $requestedRoles) {
                $data = $request->safe()->except(['roles', 'audit_note', 'klinik_id', 'is_active']);
                $data['is_active'] = $isSuperAdmin ? $user->is_active : $request->boolean('is_active');

                $targetKlinikId = ($isSuperAdmin && $request->filled('klinik_id'))
                    ? (string) $request->input('klinik_id')
                    : $user->clinicCode();

                if ($isSuperAdmin && $request->filled('klinik_id')) {
                    $data['klinik_id'] = $targetKlinikId;
                }

                if (! $isSuperAdmin) {
                    if (! $data['is_active'] && $user->id === $authUser->id) {
                        throw new \RuntimeException('Anda tidak dapat menonaktifkan akun Anda sendiri.');
                    }

                    if ($data['is_active'] && is_null($user->activated_at)) {
                        $data['activated_at'] = now();
                    } elseif (! $data['is_active'] && $user->is_active && is_null($user->activated_at)) {
                        $data['activated_at'] = $user->created_at;
                    }
                }

                $finalRoles = $requestedRoles ?? $user->roles->pluck('name')->all();
                if (in_array('admin_klinik', $finalRoles, true)) {
                    $this->ensureSingleAdminKlinik($targetKlinikId, $user->id);
                }

                $user->update($data);
                if ($requestedRoles !== null) {
                    $user->syncRoles($requestedRoles);
                }
                $user->load('roles');
                Practitioner::syncFromUser($user);
            });

            return redirect()
                ->route('admin.users.show', $user)
                ->with('success', "User '{$user->name}' berhasil diperbarui.");
        } catch (\Throwable $e) {
            if ($e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }

            return back()->withInput()->with('error', 'Gagal memperbarui user: '.$e->getMessage());
        }
    }

    public function deactivate(User $user): View
    {
        if (auth()->user()?->hasRole('super_admin')) {
            abort(403, 'Super Admin tidak dapat menonaktifkan akun.');
        }

        $this->authorizeClinicAccess($user);
        $user->load('roles');

        $isLastSuperAdmin = false;
        $isSelf = $user->id === auth()->id();

        return view('admin.users.deactivate', compact('user', 'isLastSuperAdmin', 'isSelf'));
    }

    public function activate(User $user): RedirectResponse
    {
        if (auth()->user()?->hasRole('super_admin')) {
            abort(403, 'Super Admin tidak dapat mengubah status aktivasi akun.');
        }

        $this->authorizeClinicAccess($user);

        $user->update([
            'is_active' => true,
            'activated_at' => $user->activated_at ?? now(),
        ]);
        $user->load('roles');
        Practitioner::syncFromUser($user);

        return redirect()
            ->route('admin.users.index')
            ->with('success', "User '{$user->name}' berhasil diaktifkan kembali.");
    }

    public function destroy(User $user): RedirectResponse
    {
        if (auth()->user()?->hasRole('super_admin')) {
            abort(403, 'Super Admin tidak dapat menghapus atau menonaktifkan akun.');
        }

        $this->authorizeClinicAccess($user);

        try {
            if ($user->id === auth()->id()) {
                return back()->with('error', 'Anda tidak dapat menonaktifkan akun Anda sendiri.');
            }

            $name = $user->name;
            $user->update([
                'is_active' => false,
                'activated_at' => $user->activated_at ?? $user->created_at,
            ]);
            $user->load('roles');
            Practitioner::syncFromUser($user);

            return redirect()
                ->route('admin.users.index')
                ->with('success', "User '{$name}' berhasil dinonaktifkan.");
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal menonaktifkan user: '.$e->getMessage());
        }
    }
}
