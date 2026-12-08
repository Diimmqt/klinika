<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PasswordResetAndSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
    }

    public function test_every_role_page_shows_account_settings_button_and_can_open_settings(): void
    {
        $roleRoutes = [
            'super_admin' => route('admin.dashboard'),
            'admin_klinik' => route('admin.operasional'),
            'pendaftaran' => route('pendaftaran.dashboard'),
            'perawat' => route('perawat.index'),
            'dokter' => route('dokter.index'),
            'apoteker' => route('apoteker.index'),
            'kasir' => route('kasir.index'),
            'manajemen' => route('patients.index'),
        ];

        foreach ($roleRoutes as $role => $url) {
            $user = User::factory()->create([
                'is_active' => true,
                'activated_at' => now(),
            ]);
            $user->assignRole($role);

            $this->actingAs($user)
                ->get($url)
                ->assertOk()
                ->assertSee(route('account.settings'))
                ->assertSee('Pengaturan akun');

            $this->actingAs($user)
                ->get(route('account.settings'))
                ->assertOk()
                ->assertSee('Ubah kata sandi')
                ->assertSee('Reset kata sandi melalui email');
        }
    }

    public function test_user_can_change_password_from_account_settings(): void
    {
        $user = User::factory()->create([
            'password' => 'InitialPass123',
            'is_active' => true,
            'activated_at' => now(),
            'password_changed_at' => null,
        ]);
        $user->assignRole('dokter');

        $this->actingAs($user)
            ->post(route('account.password.update'), [
                'current_password' => 'WrongPass123',
                'password' => 'NewSecret123!',
                'password_confirmation' => 'NewSecret123!',
            ])
            ->assertSessionHasErrors('current_password');

        $this->actingAs($user)
            ->post(route('account.password.update'), [
                'current_password' => 'InitialPass123',
                'password' => 'NewSecret123!',
                'password_confirmation' => 'NewSecret123!',
            ])
            ->assertRedirect(route('account.settings'))
            ->assertSessionHas('success');

        $user->refresh();
        $this->assertTrue(Hash::check('NewSecret123!', $user->password));
        $this->assertNotNull($user->password_changed_at);
    }

    public function test_user_can_request_and_complete_email_password_reset_from_settings(): void
    {
        Notification::fake();

        $user = User::factory()->create([
            'email' => 'perawat.reset@klinika.id',
            'password' => 'OldPassword123',
            'is_active' => true,
            'activated_at' => now(),
            'password_changed_at' => null,
        ]);
        $user->assignRole('perawat');

        DB::table('sessions')->insert([
            'id' => 'active-session-id',
            'user_id' => $user->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'TestAgent',
            'payload' => base64_encode('a:0:{}'),
            'last_activity' => time(),
        ]);

        $this->actingAs($user)
            ->post(route('account.password.email'))
            ->assertSessionHas('success');

        $capturedToken = null;
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user, &$capturedToken) {
            $capturedToken = $notification->token;
            $mail = $notification->toMail($user);

            return str_contains($mail->actionUrl, $notification->token);
        });
        $this->assertNotNull($capturedToken);

        $this->get(route('password.reset', ['token' => $capturedToken, 'email' => $user->email]))
            ->assertOk()
            ->assertSee('Buat kata sandi baru');

        $this->post(route('password.update'), [
            'token' => $capturedToken,
            'email' => $user->email,
            'password' => 'ResetViaEmail123!',
            'password_confirmation' => 'ResetViaEmail123!',
        ])
            ->assertRedirect(route('login'))
            ->assertSessionHas('success');

        $this->assertGuest();
        $user->refresh();
        $this->assertTrue(Hash::check('ResetViaEmail123!', $user->password));
        $this->assertNotNull($user->password_changed_at);
        $this->assertDatabaseMissing('sessions', ['id' => 'active-session-id']);

        // Token is one-time use
        $this->post(route('password.update'), [
            'token' => $capturedToken,
            'email' => $user->email,
            'password' => 'AnotherPass123!',
            'password_confirmation' => 'AnotherPass123!',
        ])->assertSessionHasErrors('email');
    }

    public function test_forgot_password_page_and_admin_reset_send_emails_only_for_active_users(): void
    {
        Notification::fake();

        $activeUser = User::factory()->create([
            'email' => 'kasir.aktif@klinika.id',
            'is_active' => true,
            'activated_at' => now(),
        ]);
        $activeUser->assignRole('kasir');

        $pendingUser = User::factory()->create([
            'email' => 'belum.aktif@klinika.id',
            'is_active' => false,
            'activated_at' => null,
        ]);
        $pendingUser->assignRole('dokter');

        $this->get(route('login'))->assertOk()->assertSee(route('password.request'));
        $this->get(route('password.request'))->assertOk();

        $this->post(route('password.email'), ['email' => $pendingUser->email])
            ->assertSessionHas('success');
        Notification::assertNothingSentTo($pendingUser);

        $this->post(route('password.email'), ['email' => $activeUser->email])
            ->assertSessionHas('success');
        Notification::assertSentToTimes($activeUser, ResetPassword::class, 1);

        // Admin reset endpoint
        $superAdmin = User::where('email', 'superadmin@klinika.id')->firstOrFail();

        $this->actingAs($superAdmin)
            ->post(route('admin.users.send-reset-password', $pendingUser), ['verified_identity' => '1'])
            ->assertSessionHas('error');
        Notification::assertNothingSentTo($pendingUser);

        $this->actingAs($superAdmin)
            ->post(route('admin.users.send-reset-password', $activeUser), ['verified_identity' => '1'])
            ->assertSessionHas('error');

        $anotherActive = User::factory()->create([
            'email' => 'apoteker.aktif@klinika.id',
            'is_active' => true,
            'activated_at' => now(),
        ]);
        $anotherActive->assignRole('apoteker');

        $this->actingAs($superAdmin)
            ->post(route('admin.users.send-reset-password', $anotherActive), ['verified_identity' => '1'])
            ->assertSessionHas('reset_sent', true)
            ->assertSessionHas('success');
        Notification::assertSentToTimes($anotherActive, ResetPassword::class, 1);
    }
}
