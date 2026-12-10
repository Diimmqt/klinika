<?php

namespace App\Providers;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::before(function ($user, $ability) {
            return $user->hasRole('super_admin') ? true : null;
        });

        ResetPassword::toMailUsing(function (object $notifiable, string $token): MailMessage {
            $url = url(route('password.reset', [
                'token' => $token,
                'email' => $notifiable->getEmailForPasswordReset(),
            ], false));

            return (new MailMessage)
                ->subject('[KLINIKA] Reset Kata Sandi Akun Anda')
                ->greeting('Halo, '.$notifiable->name)
                ->line('Kami menerima permintaan untuk mereset kata sandi akun KLINIKA Anda.')
                ->action('Reset Kata Sandi', $url)
                ->line('Tautan reset ini berlaku selama '.config('auth.passwords.users.expire', 60).' menit dan hanya dapat digunakan satu kali.')
                ->line('Jika Anda tidak meminta reset kata sandi, abaikan email ini.')
                ->salutation('Salam, Tim Klinika');
        });
    }
}
