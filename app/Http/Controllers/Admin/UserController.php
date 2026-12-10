<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Auth\PasswordResetController;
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
     * Cegah Admin Klinik melihat atau memodifikasi akun milik klinik lain.
     */
    private function authorizeClinicAccess(User $target): void
    {
        $authUser = auth()->user();
        if (! $authUser->hasRole('super_admin') && $target->clinicCode() !== $authUser->clinicCode()) {
            abort(403, 'Anda tidak memiliki akses untuk mengelola akun dari klinik lain.');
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
        $roles = Role::orderBy('name')
            ->when(! $authUser->hasRole('super_admin'), fn ($q) => $q->where('name', '!=', 'super_admin'))
            ->get();
        $selectedKlinikId = User::activeClinicCode();

        return view('admin.users.create', compact('roles', 'selectedKlinikId'));
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        try {
            $authUser = auth()->user();
            $targetKlinikId = $authUser->hasRole('super_admin')
                ? ($request->input('klinik_id') ?: User::activeClinicCode())
                : $authUser->clinicCode();

            if (! $authUser->hasRole('super_admin') && in_array('super_admin', $request->input('roles', []), true)) {
                abort(403, 'Admin Klinik tidak dapat menetapkan role Super Admin.');
            }

            $initialPassword = $request->filled('password')
                ? $request->input('password')
                : Str::password(10, letters: true, numbers: true, symbols: false);

            $expiresAt = now()->addDay();
            $roleLabel = '';

            $user = DB::transaction(function () use ($request, $initialPassword, $targetKlinikId, $expiresAt, &$roleLabel) {
                $user = User::create([
                    'name' => $request->input('name'),
                    'email' => $request->input('email'),
                    'klinik_id' => $targetKlinikId,
                    'password' => $initialPassword,
                    'is_active' => false,
                    'activated_at' => null,
                    'password_changed_at' => null,
                ]);
                $user->syncRoles($request->input('roles', []));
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
        $roles = Role::orderBy('name')
            ->when(! $authUser->hasRole('super_admin'), fn ($q) => $q->where('name', '!=', 'super_admin'))
            ->get();
        $user->load('roles');

        return view('admin.users.edit', compact('user', 'roles'));
    }

    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        $this->authorizeClinicAccess($user);

        try {
            $authUser = auth()->user();
            if (! $authUser->hasRole('super_admin') && in_array('super_admin', $request->input('roles', []), true)) {
                abort(403, 'Admin Klinik tidak dapat menetapkan role Super Admin.');
            }

            DB::transaction(function () use ($request, $user, $authUser) {
                $data = $request->safe()->except(['roles', 'password', 'password_confirmation', 'audit_note', 'klinik_id']);
                $data['is_active'] = $request->boolean('is_active');

                if ($authUser->hasRole('super_admin') && $request->filled('klinik_id')) {
                    $data['klinik_id'] = $request->input('klinik_id');
                }

                if ($data['is_active'] && is_null($user->activated_at)) {
                    $data['activated_at'] = now();
                } elseif (! $data['is_active'] && $user->is_active && is_null($user->activated_at)) {
                    $data['activated_at'] = $user->created_at;
                }

                if ($request->filled('password')) {
                    $data['password'] = $request->input('password');
                    $data['password_changed_at'] = null;
                }

                if (! $data['is_active'] && $user->hasRole('super_admin')) {
                    $activeSuperAdmins = User::role('super_admin')->where('is_active', true)->where('id', '!=', $user->id)->count();
                    if ($activeSuperAdmins === 0) {
                        throw new \RuntimeException('Tidak dapat menonaktifkan satu-satunya Super Admin aktif.');
                    }
                }

                $user->update($data);
                if ($request->has('roles')) {
                    $user->syncRoles($request->input('roles', []));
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
        $this->authorizeClinicAccess($user);
        $user->load('roles');

        $activeSuperAdminCount = User::role('super_admin')->where('is_active', true)->count();
        $isLastSuperAdmin = $user->hasRole('super_admin') && $activeSuperAdminCount <= 1;
        $isSelf = $user->id === auth()->id();

        return view('admin.users.deactivate', compact('user', 'isLastSuperAdmin', 'isSelf'));
    }

    public function activate(User $user): RedirectResponse
    {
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

    public function showResetPassword(User $user): View
    {
        $this->authorizeClinicAccess($user);
        $user->load('roles');

        return view('admin.users.reset-password', compact('user'));
    }

    public function sendResetPassword(Request $request, User $user): RedirectResponse
    {
        $this->authorizeClinicAccess($user);

        $request->validate([
            'verified_identity' => ['accepted'],
        ]);

        $result = PasswordResetController::sendResetLink($user);
        if (! $result['ok']) {
            return back()->with('error', $result['message']);
        }

        return back()
            ->with('reset_sent', true)
            ->with('sent_at', now())
            ->with('success', $result['message']);
    }

    public function destroy(User $user): RedirectResponse
    {
        $this->authorizeClinicAccess($user);

        try {
            if ($user->id === auth()->id()) {
                return back()->with('error', 'Anda tidak dapat menonaktifkan akun Anda sendiri.');
            }

            if ($user->hasRole('super_admin')) {
                $activeSuperAdmins = User::role('super_admin')->where('is_active', true)->where('id', '!=', $user->id)->count();
                if ($activeSuperAdmins === 0) {
                    return back()->with('error', 'Tidak dapat menonaktifkan satu-satunya Super Admin aktif.');
                }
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
