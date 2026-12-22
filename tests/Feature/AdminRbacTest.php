<?php

namespace Tests\Feature;

use App\Mail\AccountActivationMail;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminRbacTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->superAdmin = User::where('email', 'superadmin@klinika.id')->firstOrFail();
        $this->actingAs($this->superAdmin);
    }

    public function test_admin_indexes_return_ok(): void
    {
        $this->get(route('admin.users.index'))->assertOk()->assertSee('Akun pengguna');
        $this->get(route('admin.roles.index'))->assertOk()->assertSee('Role dan hak akses');
        $this->get(route('admin.permissions.index'))->assertOk()->assertSee('Kelola Permission');
    }

    public function test_can_create_admin_klinik_once_per_clinic_and_admin_creates_staff_via_invitation(): void
    {
        Mail::fake();

        // Super Admin tidak boleh membuat role staf secara langsung
        $this->post(route('admin.users.store'), [
            'name' => 'Dokter Langsung',
            'email' => 'dokter.langsung@klinika.id',
            'klinik_id' => 'KSS-01',
            'roles' => ['dokter'],
            'send_invitation' => '1',
        ])->assertForbidden();

        // Super Admin membuat 1 Admin Klinik untuk KSS-01
        $this->post(route('admin.users.store'), [
            'name' => 'Admin KSS',
            'email' => 'admin.kss@klinika.id',
            'klinik_id' => 'KSS-01',
            'roles' => ['admin_klinik'],
            'send_invitation' => '1',
        ])->assertRedirect(route('admin.users.create'));

        $adminKlinik = User::where('email', 'admin.kss@klinika.id')->firstOrFail();
        $this->assertTrue($adminKlinik->hasRole('admin_klinik'));
        $this->assertEquals('KSS-01', $adminKlinik->klinik_id);

        // Super Admin tidak boleh membuat Admin Klinik kedua di klinik yang sama
        $this->post(route('admin.users.store'), [
            'name' => 'Admin KSS Kedua',
            'email' => 'admin.kss2@klinika.id',
            'klinik_id' => 'KSS-01',
            'roles' => ['admin_klinik'],
            'send_invitation' => '1',
        ])->assertSessionHas('error');
        $this->assertDatabaseMissing('users', ['email' => 'admin.kss2@klinika.id']);

        // Aktifkan Admin Klinik lalu login sebagai Admin Klinik untuk membuat akun staf
        $adminKlinik->update(['is_active' => true, 'activated_at' => now()]);
        $this->actingAs($adminKlinik);

        $response = $this->post(route('admin.users.store'), [
            'name' => 'Petugas Baru',
            'email' => 'petugas@klinika.id',
            'klinik_id' => 'KSS-01',
            'roles' => ['pendaftaran'],
            'send_invitation' => '1',
        ]);

        $user = User::where('email', 'petugas@klinika.id')->first();
        $this->assertNotNull($user);
        $this->assertEquals('KSS-01', $user->klinik_id);
        $this->assertTrue($user->hasRole('pendaftaran'));
        $this->assertFalse($user->is_active, 'Akun baru menunggu aktivasi, belum aktif');
        $this->assertNull($user->activated_at);
        $this->assertNull($user->password_changed_at);
        $response->assertRedirect(route('admin.users.create'));
        $response->assertSessionHas('success');
        $response->assertSessionHas('created_user');

        $capturedMail = null;
        Mail::assertSent(AccountActivationMail::class, function (AccountActivationMail $mail) use (&$capturedMail) {
            if (! $mail->hasTo('petugas@klinika.id')) {
                return false;
            }
            $capturedMail = $mail;

            return $mail->user->name === 'Petugas Baru'
                && $mail->roleLabel === 'Pendaftaran'
                && strlen($mail->initialPassword) >= 8;
        });

        $this->assertNotNull($capturedMail);
        $this->assertTrue(Hash::check($capturedMail->initialPassword, $user->password));
        $renderedHtml = $capturedMail->render();
        $this->assertStringContainsString('Petugas Baru', $renderedHtml);
        $this->assertStringContainsString('Pendaftaran', $renderedHtml);
        $this->assertStringContainsString($capturedMail->initialPassword, $renderedHtml);

        $this->post(route('logout'));

        $this->post(route('login'), [
            'email' => 'petugas@klinika.id',
            'password' => $capturedMail->initialPassword,
        ])->assertSessionHasErrors(['email']);
        $this->assertGuest();

        $this->get(route('account.activate', ['user' => $user->id]))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['email']);
        $this->assertFalse($user->fresh()->is_active);

        $this->get($capturedMail->activationUrl)
            ->assertRedirect(route('login'))
            ->assertSessionHas('success');

        $user->refresh();
        $this->assertTrue($user->is_active);
        $this->assertNotNull($user->activated_at);
        $this->assertNull($user->password_changed_at);

        $this->post(route('login'), [
            'email' => 'petugas@klinika.id',
            'password' => $capturedMail->initialPassword,
        ])->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($user);
        $this->assertNull($user->fresh()->password_changed_at);
    }

    public function test_users_are_isolated_per_clinic(): void
    {
        Mail::fake();

        $userKlinikA = User::factory()->create([
            'name' => 'Dokter Klinik A',
            'email' => 'dokter.a@klinika.id',
            'klinik_id' => 'KSS-01',
            'is_active' => true,
            'activated_at' => now(),
        ]);
        $userKlinikA->assignRole('dokter');

        // Saat Super Admin beralih mengelola Klinik B (KBS-02), akun Klinik A TIDAK muncul di Klinik B
        $this->post(route('admin.switch-clinic'), ['klinik_id' => 'KBS-02'])->assertRedirect();

        $this->get(route('admin.users.index'))
            ->assertOk()
            ->assertDontSee('Dokter Klinik A')
            ->assertDontSee('dokter.a@klinika.id');

        // Admin Klinik B juga tidak boleh melihat atau mengedit akun Klinik A
        $adminKlinikB = User::factory()->create([
            'name' => 'Admin Klinik B',
            'email' => 'admin.b@klinika.id',
            'klinik_id' => 'KBS-02',
            'is_active' => true,
            'activated_at' => now(),
        ]);
        $adminKlinikB->assignRole('admin_klinik');

        $this->actingAs($adminKlinikB);

        $this->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee('Admin Klinik B')
            ->assertDontSee('Dokter Klinik A');

        $this->get(route('admin.users.show', $userKlinikA))->assertForbidden();
        $this->get(route('admin.users.edit', $userKlinikA))->assertForbidden();

        // Saat Admin Klinik B membuat user baru, klinik_id otomatis terkunci ke KBS-02
        $this->post(route('admin.users.store'), [
            'name' => 'Perawat Klinik B',
            'email' => 'perawat.b@klinika.id',
            'klinik_id' => 'KSS-01', // mencoba paksa klinik lain -> diabaikan oleh backend
            'roles' => ['perawat'],
        ])->assertRedirect(route('admin.users.create'));

        $this->assertEquals('KBS-02', User::where('email', 'perawat.b@klinika.id')->value('klinik_id'));
    }

    public function test_can_render_edit_user_page_without_password_reset_option(): void
    {
        $user = User::factory()->create(['name' => 'Sinta Rahma', 'email' => 'sinta@klinika.test']);
        $user->assignRole('pendaftaran');

        $this->get(route('admin.users.edit', $user))
            ->assertOk()
            ->assertSee('Edit akun pengguna')
            ->assertSee('Sinta Rahma')
            ->assertSee('Kata sandi hanya dapat diubah pemilik akun')
            ->assertSee('Batas perubahan akses')
            ->assertSee('Validasi sebelum simpan')
            ->assertDontSee('Reset password (opsional)')
            ->assertDontSee('name="password"', false)
            ->assertDontSee('name="password_confirmation"', false);
    }

    public function test_update_user_updates_profile_but_cannot_change_password(): void
    {
        $user = User::factory()->create([
            'name' => 'Sinta Rahma',
            'email' => 'sinta@klinika.test',
            'password' => 'OriginalPass123!',
            'is_active' => true,
        ]);
        $user->assignRole('pendaftaran');

        $res = $this->put(route('admin.users.update', $user), [
            'name' => 'Sinta Rahma Updated',
            'email' => 'sinta.updated@klinika.test',
            'roles' => ['pendaftaran'],
            'is_active' => '1',
            'audit_note' => 'Perbarui informasi akun.',
            'password' => 'HijackedPassword123!',
            'password_confirmation' => 'HijackedPassword123!',
        ]);

        $res->assertRedirect(route('admin.users.show', $user));
        $user->refresh();

        $this->assertEquals('Sinta Rahma Updated', $user->name);
        $this->assertEquals('sinta.updated@klinika.test', $user->email);
        $this->assertTrue(Hash::check('OriginalPass123!', $user->password));
        $this->assertFalse(Hash::check('HijackedPassword123!', $user->password));
    }

    public function test_user_validation_fails_without_required_fields(): void
    {
        $this->post(route('admin.users.store'), [])
            ->assertSessionHasErrors(['name', 'email', 'roles']);
    }

    public function test_can_create_role_with_permissions(): void
    {
        $response = $this->post(route('admin.roles.store'), [
            'name' => 'auditor',
            'description' => 'Role audit internal',
            'permissions' => ['patient.view', 'report.view'],
        ]);

        $role = Role::findByName('auditor', 'web');
        $this->assertTrue($role->hasPermissionTo('patient.view'));
        $this->assertTrue($role->hasPermissionTo('report.view'));
        $response->assertRedirect(route('admin.roles.show', $role));
    }

    public function test_can_edit_role_and_update_permissions(): void
    {
        $role = Role::create(['name' => 'Koordinator Pendaftaran', 'guard_name' => 'web', 'description' => 'Awal']);
        $role->givePermissionTo('queue.view');

        $this->get(route('admin.roles.edit', $role))->assertOk()
            ->assertSee('Koordinator Pendaftaran')
            ->assertSee('Izin role • draf perubahan')
            ->assertSee('Dampak perubahan izin');

        $this->put(route('admin.roles.update', $role), [
            'name' => 'Koordinator Pendaftaran',
            'description' => 'Koordinasi operasional loket pendaftaran klinik.',
            'permissions' => ['queue.view', 'queue.cancel'],
        ])->assertRedirect(route('admin.roles.show', $role));

        $role->refresh();
        $this->assertEquals('Koordinasi operasional loket pendaftaran klinik.', $role->description);
        $this->assertTrue($role->hasPermissionTo('queue.cancel'));
    }

    public function test_can_create_and_update_permission(): void
    {
        $this->post(route('admin.permissions.store'), [
            'name' => 'audit.view',
            'description' => 'Melihat audit log',
        ])->assertRedirect(route('admin.permissions.index'));

        $permission = Permission::findByName('audit.view', 'web');
        $this->assertEquals('Melihat audit log', $permission->description);

        $this->put(route('admin.permissions.update', $permission), [
            'name' => 'audit.view',
            'description' => 'Lihat log audit',
        ])->assertRedirect(route('admin.permissions.index'));

        $this->assertEquals('Lihat log audit', $permission->fresh()->description);
    }

    public function test_super_admin_cannot_delete_or_deactivate_accounts_while_admin_klinik_can_deactivate_staff(): void
    {
        $super = User::where('email', 'superadmin@klinika.id')->firstOrFail();
        $staff = User::factory()->create(['klinik_id' => 'KSS-01', 'is_active' => true, 'activated_at' => now()]);
        $staff->assignRole('dokter');

        $this->delete(route('admin.users.destroy', $super))->assertForbidden();
        $this->delete(route('admin.users.destroy', $staff))->assertForbidden();
        $this->get(route('admin.users.deactivate', $staff))->assertForbidden();
        $this->post(route('admin.users.activate', $staff))->assertForbidden();
        $this->put(route('admin.users.update', $staff), [
            'name' => $staff->name,
            'email' => $staff->email,
            'roles' => ['dokter'],
            'is_active' => '0',
        ])->assertForbidden();

        $this->assertTrue($super->fresh()->is_active);
        $this->assertTrue($staff->fresh()->is_active);

        $adminKlinik = User::factory()->create(['klinik_id' => 'KSS-01', 'is_active' => true, 'activated_at' => now()]);
        $adminKlinik->assignRole('admin_klinik');

        $this->actingAs($adminKlinik);
        $this->delete(route('admin.users.destroy', $super))->assertForbidden();
        $this->delete(route('admin.users.destroy', $staff))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('success');

        $this->assertFalse($staff->fresh()->is_active);
    }

    public function test_seeded_super_admin_has_full_role(): void
    {
        $user = User::where('email', 'superadmin@klinika.id')->first();
        $this->assertTrue($user->hasRole('super_admin'));
        $this->assertTrue($user->can('user.view'));
        $this->assertTrue($user->can('role.update'));
    }

    public function test_non_super_admin_cannot_access_admin_routes(): void
    {
        $staff = User::factory()->create();
        $staff->assignRole('pendaftaran');

        $this->actingAs($staff);

        $this->get(route('admin.dashboard'))->assertForbidden();
        $this->get(route('admin.users.index'))->assertForbidden();
        $this->get(route('admin.roles.index'))->assertForbidden();
        $this->get(route('admin.permissions.index'))->assertForbidden();
        $this->get(route('admin.settings.index'))->assertForbidden();
        $this->get(route('admin.audits.index'))->assertForbidden();
    }

    public function test_super_admin_can_view_audits(): void
    {
        $this->get(route('admin.audits.index'))->assertOk()
            ->assertSee('Audit aktivitas')
            ->assertSee('Pencarian dan filter aktivitas')
            ->assertSee('AUD-SIM-004')
            ->assertSee('Detail aktivitas • AUD-SIM-004')
            ->assertSee('kontak.kss@klinika.test');
    }

    public function test_can_render_and_update_system_settings(): void
    {
        $this->get(route('admin.settings.index'))->assertOk()
            ->assertSee('Konfigurasi sistem')
            ->assertSee('Umum')
            ->assertSee('Autentikasi dan sesi')
            ->assertSee('Akses seluruh modul');

        $response = $this->post(route('admin.settings.update'), [
            'app_name' => 'Klinika Cloud RME',
            'app_locale' => 'Bahasa Indonesia',
            'app_timezone' => 'WIB • Asia/Jakarta',
            'app_date_format' => 'DD MMMM YYYY',
            'session_idle_timeout' => '30 menit',
            'session_max_lifetime' => '8 jam',
            'password_min_length' => '12 karakter',
            'admin_2fa_enabled' => 'Diaktifkan',
            'invitation_expiry' => '24 jam',
            'password_reset_expiry' => '60 menit',
            'notify_access_request' => 'Dalam aplikasi dan email',
            'notify_role_change' => 'Dalam aplikasi',
            'security_digest' => 'Harian • 17.00 WIB',
            'admin_email' => 'admin@klinika.id',
        ]);

        $response->assertRedirect(route('admin.settings.index'))
            ->assertSessionHas('success');

        $this->get(route('admin.settings.index'))
            ->assertSee('Klinika Cloud RME')
            ->assertSee('admin@klinika.id');
    }

    public function test_all_eight_roles_are_locked_to_their_permitted_modules(): void
    {
        $makeUser = function (string $role): User {
            $u = User::factory()->create(['klinik_id' => 'KSS-01', 'is_active' => true, 'activated_at' => now()]);
            $u->assignRole($role);

            return $u;
        };

        // 1. Admin Klinik: kelola operasional, poli, nakes, tarif layanan, pengguna klinik, satusehat, laporan; dilarang ke fitur pendaftaran/pasien/antrean/klinis/kasir/apotek/platform
        $adminKlinik = $makeUser('admin_klinik');
        $this->actingAs($adminKlinik);
        $this->get(route('admin.operasional'))
            ->assertOk()
            ->assertSee('Tarif layanan')
            ->assertSee('Integrasi SATUSEHAT')
            ->assertDontSee(route('patients.index'), false)
            ->assertDontSee(route('visits.index'), false)
            ->assertDontSee(route('queues.index'), false);
        $this->get(route('polis.index'))->assertOk();
        $this->get(route('practitioners.index'))->assertOk();
        $this->get(route('admin.users.index'))->assertOk();
        $this->get(route('admin.satusehat.index'))->assertOk();
        $this->get(route('manajemen.index'))->assertOk();

        $this->get(route('pendaftaran.dashboard'))->assertForbidden();
        $this->get(route('patients.index'))->assertForbidden();
        $this->get(route('patients.create'))->assertForbidden();
        $this->get(route('visits.index'))->assertForbidden();
        $this->get(route('visits.create'))->assertForbidden();
        $this->get(route('queues.index'))->assertForbidden();
        $this->get(route('perawat.index'))->assertForbidden();
        $this->get(route('dokter.index'))->assertForbidden();
        $this->get(route('apoteker.index'))->assertForbidden();
        $this->get(route('kasir.index'))->assertForbidden();
        $this->get(route('admin.roles.index'))->assertForbidden();
        $this->get(route('admin.permissions.index'))->assertForbidden();
        $this->get(route('admin.settings.index'))->assertForbidden();
        $this->get(route('admin.audits.index'))->assertForbidden();
        $this->get(route('admin.clinics.index'))->assertForbidden();

        // 2. Super Admin: akses penuh semua modul platform & operasional, kecuali kredensial SATUSEHAT klinik
        $superAdmin = User::where('email', 'superadmin@klinika.id')->firstOrFail();
        $this->actingAs($superAdmin);
        $this->get(route('admin.dashboard'))->assertOk();
        $this->get(route('admin.roles.index'))->assertOk();
        $this->get(route('admin.permissions.index'))->assertOk();
        $this->get(route('admin.settings.index'))->assertOk();
        $this->get(route('admin.audits.index'))->assertOk();
        $this->get(route('admin.clinics.index'))->assertOk();
        $this->get(route('polis.index'))->assertOk();
        $this->get(route('practitioners.index'))->assertOk();
        $this->get(route('perawat.index'))->assertOk();
        $this->get(route('dokter.index'))->assertOk();
        $this->get(route('apoteker.index'))->assertOk();
        $this->get(route('kasir.index'))->assertOk();
        $this->get(route('manajemen.index'))->assertOk();
        $this->get(route('admin.satusehat.index'))->assertForbidden();

        // 3. Perawat
        $this->actingAs($makeUser('perawat'));
        $this->get(route('perawat.index'))->assertOk();
        $this->get(route('queues.index'))->assertOk();
        $this->get(route('dokter.index'))->assertForbidden();
        $this->get(route('apoteker.index'))->assertForbidden();
        $this->get(route('kasir.index'))->assertForbidden();
        $this->get(route('pendaftaran.dashboard'))->assertForbidden();
        $this->get(route('polis.index'))->assertForbidden();
        $this->get(route('manajemen.index'))->assertForbidden();
        $this->get(route('admin.dashboard'))->assertForbidden();
        $this->post(route('visits.store'), [])->assertForbidden();

        // 4. Dokter
        $this->actingAs($makeUser('dokter'));
        $this->get(route('dokter.index'))->assertOk();
        $this->get(route('queues.index'))->assertOk();
        $this->get(route('perawat.index'))->assertForbidden();
        $this->get(route('apoteker.index'))->assertForbidden();
        $this->get(route('kasir.index'))->assertForbidden();
        $this->get(route('pendaftaran.dashboard'))->assertForbidden();
        $this->get(route('polis.index'))->assertForbidden();
        $this->get(route('manajemen.index'))->assertForbidden();
        $this->get(route('admin.dashboard'))->assertForbidden();
        $this->post(route('visits.store'), [])->assertForbidden();

        // 5. Pendaftaran
        $this->actingAs($makeUser('pendaftaran'));
        $this->get(route('pendaftaran.dashboard'))->assertOk();
        $this->get(route('patients.index'))->assertOk();
        $this->get(route('visits.index'))->assertOk();
        $this->get(route('queues.index'))->assertOk();
        $this->get(route('perawat.index'))->assertForbidden();
        $this->get(route('dokter.index'))->assertForbidden();
        $this->get(route('apoteker.index'))->assertForbidden();
        $this->get(route('kasir.index'))->assertForbidden();
        $this->get(route('polis.index'))->assertForbidden();
        $this->get(route('manajemen.index'))->assertForbidden();
        $this->get(route('admin.dashboard'))->assertForbidden();

        // 6. Apoteker
        $this->actingAs($makeUser('apoteker'));
        $this->get(route('apoteker.index'))->assertOk();
        $this->get(route('perawat.index'))->assertForbidden();
        $this->get(route('dokter.index'))->assertForbidden();
        $this->get(route('kasir.index'))->assertForbidden();
        $this->get(route('pendaftaran.dashboard'))->assertForbidden();
        $this->get(route('polis.index'))->assertForbidden();
        $this->get(route('manajemen.index'))->assertForbidden();
        $this->get(route('admin.dashboard'))->assertForbidden();
        $this->get(route('queues.index'))->assertForbidden();

        // 7. Kasir
        $this->actingAs($makeUser('kasir'));
        $this->get(route('kasir.index'))->assertOk();
        $this->get(route('perawat.index'))->assertForbidden();
        $this->get(route('dokter.index'))->assertForbidden();
        $this->get(route('apoteker.index'))->assertForbidden();
        $this->get(route('pendaftaran.dashboard'))->assertForbidden();
        $this->get(route('polis.index'))->assertForbidden();
        $this->get(route('manajemen.index'))->assertForbidden();
        $this->get(route('admin.dashboard'))->assertForbidden();
        $this->get(route('queues.index'))->assertForbidden();

        // 8. Manajemen
        $this->actingAs($makeUser('manajemen'));
        $this->get(route('manajemen.index'))->assertOk();
        $this->get(route('queues.index'))->assertOk();
        $this->get(route('perawat.index'))->assertForbidden();
        $this->get(route('dokter.index'))->assertForbidden();
        $this->get(route('apoteker.index'))->assertForbidden();
        $this->get(route('kasir.index'))->assertForbidden();
        $this->get(route('pendaftaran.dashboard'))->assertForbidden();
        $this->get(route('polis.index'))->assertForbidden();
        $this->get(route('admin.dashboard'))->assertForbidden();
        $this->post(route('visits.store'), [])->assertForbidden();
    }
}
