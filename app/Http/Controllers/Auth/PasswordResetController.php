<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\View\View;

class PasswordResetController extends Controller
{
    /**
     * Send a password reset link via the configured mailer and return status details.
     *
     * @return array{ok: bool, status: string, message: string}
     */
    public static function sendResetLink(User $user): array
    {
        if (! $user->is_active) {
            return [
                'ok' => false,
                'status' => 'inactive',
                'message' => is_null($user->activated_at)
                    ? 'Akun masih menunggu aktivasi. Gunakan tautan aktivasi akun terlebih dahulu.'
                    : 'Akun sedang nonaktif. Aktifkan kembali akun terlebih dahulu.',
            ];
        }

        try {
            $status = Password::broker()->sendResetLink(['email' => $user->email]);
        } catch (\Throwable $e) {
            Password::broker()->deleteToken($user);

            return [
                'ok' => false,
                'status' => 'mail_error',
                'message' => 'Gagal mengirim email reset kata sandi: '.$e->getMessage(),
            ];
        }

        if ($status === Password::RESET_THROTTLED) {
            return [
                'ok' => false,
                'status' => $status,
                'message' => 'Tautan reset baru saja dikirim. Tunggu 60 detik sebelum meminta ulang.',
            ];
        }

        if ($status !== Password::RESET_LINK_SENT) {
            return [
                'ok' => false,
                'status' => $status,
                'message' => 'Gagal memproses permintaan reset kata sandi.',
            ];
        }

        return [
            'ok' => true,
            'status' => $status,
            'message' => "Tautan reset kata sandi telah dikirim ke {$user->email}.",
        ];
    }

    public function settings(): View
    {
        $user = Auth::user()->load('roles');

        return view('account.settings', compact('user'));
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'current_password.current_password' => 'Kata sandi saat ini tidak sesuai.',
            'password.confirmed' => 'Konfirmasi kata sandi baru tidak cocok.',
        ]);

        $request->user()->forceFill([
            'password' => $validated['password'],
            'password_changed_at' => now(),
        ])->save();

        return redirect()
            ->route('account.settings')
            ->with('success', 'Kata sandi Anda berhasil diperbarui.');
    }

    public function sendSelfResetEmail(Request $request): RedirectResponse
    {
        $result = self::sendResetLink($request->user());

        return back()->with($result['ok'] ? 'success' : 'error', $result['message']);
    }

    public function showForgotForm(): View
    {
        return view('auth.forgot-password');
    }

    public function sendForgotEmail(Request $request): RedirectResponse
    {
        $validated = $request->validate(['email' => ['required', 'email']]);

        $user = User::where('email', $validated['email'])->first();
        if ($user && $user->is_active) {
            $result = self::sendResetLink($user);
            if (! $result['ok'] && in_array($result['status'], ['mail_error', Password::RESET_THROTTLED], true)) {
                return back()->withInput()->with('error', $result['message']);
            }
        }

        return back()->with('success', 'Jika email terdaftar dan aktif, tautan reset kata sandi telah dikirim.');
    }

    public function showResetForm(Request $request, string $token): View
    {
        return view('auth.reset-password', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
        ]);
    }

    public function reset(Request $request): RedirectResponse
    {
        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'password.confirmed' => 'Konfirmasi kata sandi baru tidak cocok.',
        ]);

        $targetUser = User::where('email', $request->input('email'))->first();
        if ($targetUser && ! $targetUser->is_active) {
            return back()->withInput($request->only('email'))->withErrors([
                'email' => 'Akun belum aktif atau sedang dinonaktifkan. Hubungi Admin Klinik.',
            ]);
        }

        $status = Password::broker()->reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password): void {
                $user->forceFill([
                    'password' => $password,
                    'password_changed_at' => now(),
                    'remember_token' => Str::random(60),
                ])->save();

                if (Schema::hasTable('sessions')) {
                    DB::table('sessions')->where('user_id', $user->id)->delete();
                }
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            $errorMessage = $status === Password::INVALID_TOKEN
                ? 'Tautan reset tidak valid atau sudah kedaluwarsa.'
                : 'Email tidak ditemukan.';

            return back()->withInput($request->only('email'))->withErrors(['email' => $errorMessage]);
        }

        if (Auth::check()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return redirect()->route('login')->with(
            'success',
            'Kata sandi berhasil direset. Silakan login menggunakan kata sandi baru Anda.'
        );
    }
}
