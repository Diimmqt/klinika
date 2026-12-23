<?php

namespace Tests\Feature;

use App\Models\Poli;
use App\Models\Practitioner;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminKlinikTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminKlinik;
    protected User $regularUser;
    protected Poli $poliUmum;
    protected Practitioner $dokter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);

        $this->adminKlinik = User::factory()->create([
            'name'      => 'Ratna Dewi',
            'email'     => 'ratna@klinika.id',
            'klinik_id' => 'KSS-01',
            'is_active' => true,
        ]);
        $this->adminKlinik->assignRole('admin_klinik');

        $this->regularUser = User::factory()->create([
            'name'      => 'User Biasa',
            'email'     => 'biasa@klinika.id',
            'klinik_id' => 'KSS-01',
            'is_active' => true,
        ]);

        $this->poliUmum = Poli::create([
            'klinik_id'    => 'KSS-01',
            'code'         => 'POL-01',
            'name'         => 'Poli Umum',
            'queue_prefix' => 'A',
            'is_active'    => true,
        ]);

        $this->dokter = Practitioner::create([
            'klinik_id'         => 'KSS-01',
            'name'              => 'dr. Andi Prasetyo',
            'practitioner_type' => 'dokter',
            'is_active'         => true,
        ]);
    }

    public function test_admin_klinik_dashboard_redirect(): void
    {
        $this->actingAs($this->adminKlinik);

        $response = $this->get(route('dashboard'));
        $response->assertRedirect(route('admin.operasional'));
    }

    public function test_operasional_page_renders_successfully(): void
    {
        $this->actingAs($this->adminKlinik);

        $response = $this->get(route('admin.operasional'));
        $response->assertOk();
        $response->assertSee('Operasional Klinik Sehat Sentosa');
        $response->assertSee('Kelola jadwal');
        $response->assertSee('Jadwal praktik');
        $response->assertSee(route('admin.master.jadwal-dokter'), false);
        $response->assertDontSee('Master data');
        $response->assertSee('Kunjungan hari ini');
        $response->assertSee('Kunjungan tujuh hari terakhir');
        $response->assertSee('Kesiapan layanan');
    }

    public function test_jadwal_praktik_crud_persists_to_schedules_table(): void
    {
        $this->actingAs($this->adminKlinik);

        $this->get(route('admin.master.jadwal-dokter'))
            ->assertOk()
            ->assertSee('Jadwal praktik')
            ->assertSee(route('admin.master.jadwal-dokter.create'), false)
            ->assertDontSee('name="start_time"', false);

        $this->get(route('admin.master.jadwal-dokter.create'))
            ->assertOk()
            ->assertSee('Tambah jadwal praktik')
            ->assertSee($this->dokter->name)
            ->assertSee($this->poliUmum->name);

        // Create
        $this->post(route('admin.master.jadwal-dokter.store'), [
            'practitioner_id' => $this->dokter->id,
            'poli_id'         => $this->poliUmum->id,
            'day_of_week'     => 2,
            'start_time'      => '08:00',
            'end_time'        => '12:00',
            'quota'           => 35,
            'is_active'       => '1',
        ])->assertRedirect(route('admin.master.jadwal-dokter'))
            ->assertSessionHas('success');

        $schedule = DB::table('schedules')
            ->where('practitioner_id', $this->dokter->id)
            ->where('poli_id', $this->poliUmum->id)
            ->where('day_of_week', 2)
            ->first();

        $this->assertNotNull($schedule);
        $this->assertSame('08:00:00', $schedule->start_time);
        $this->assertSame('12:00:00', $schedule->end_time);
        $this->assertSame(35, (int) $schedule->quota);
        $this->assertTrue((bool) $schedule->is_active);

        $this->get(route('admin.master.jadwal-dokter.edit', $schedule->id))
            ->assertOk()
            ->assertSee('Edit jadwal praktik')
            ->assertSee($this->dokter->name);

        // Update
        $this->put(route('admin.master.jadwal-dokter.update', $schedule->id), [
            'practitioner_id' => $this->dokter->id,
            'poli_id'         => $this->poliUmum->id,
            'day_of_week'     => 4,
            'start_time'      => '09:00',
            'end_time'        => '15:00',
            'quota'           => 25,
            'is_active'       => '1',
        ])->assertRedirect(route('admin.master.jadwal-dokter'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('schedules', [
            'id'              => $schedule->id,
            'day_of_week'     => 4,
            'start_time'      => '09:00:00',
            'end_time'        => '15:00:00',
            'quota'           => 25,
        ]);

        // Toggle status
        $this->patch(route('admin.master.jadwal-dokter.toggle', $schedule->id))
            ->assertRedirect(route('admin.master.jadwal-dokter'));

        $this->assertDatabaseHas('schedules', [
            'id'        => $schedule->id,
            'is_active' => 0,
        ]);

        // Delete
        $this->delete(route('admin.master.jadwal-dokter.destroy', $schedule->id))
            ->assertRedirect(route('admin.master.jadwal-dokter'));

        $this->assertDatabaseMissing('schedules', ['id' => $schedule->id]);
    }

    public function test_jadwal_praktik_validates_time_range_and_isolates_per_clinic(): void
    {
        $this->actingAs($this->adminKlinik);

        $this->post(route('admin.master.jadwal-dokter.store'), [
            'practitioner_id' => $this->dokter->id,
            'poli_id'         => $this->poliUmum->id,
            'day_of_week'     => 1,
            'start_time'      => '14:00',
            'end_time'        => '09:00',
        ])->assertSessionHasErrors('end_time');

        $scheduleId = DB::table('schedules')->insertGetId([
            'practitioner_id' => $this->dokter->id,
            'poli_id'         => $this->poliUmum->id,
            'day_of_week'     => 1,
            'start_time'      => '08:00:00',
            'end_time'        => '12:00:00',
            'quota'           => 20,
            'is_active'       => true,
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        $adminB = User::factory()->create([
            'klinik_id' => 'KBS-02',
            'is_active' => true,
        ]);
        $adminB->assignRole('admin_klinik');

        $this->actingAs($adminB);

        $this->get(route('admin.master.jadwal-dokter'))
            ->assertOk()
            ->assertDontSee($this->dokter->name);

        $this->post(route('admin.master.jadwal-dokter.store'), [
            'practitioner_id' => $this->dokter->id,
            'poli_id'         => $this->poliUmum->id,
            'day_of_week'     => 3,
            'start_time'      => '08:00',
            'end_time'        => '11:00',
        ])->assertSessionHasErrors(['practitioner_id', 'poli_id']);

        $this->get(route('admin.master.jadwal-dokter.edit', $scheduleId))->assertNotFound();
        $this->put(route('admin.master.jadwal-dokter.update', $scheduleId), [
            'practitioner_id' => $this->dokter->id,
            'poli_id'         => $this->poliUmum->id,
            'day_of_week'     => 1,
            'start_time'      => '08:00',
            'end_time'        => '12:00',
        ])->assertNotFound();

        $this->patch(route('admin.master.jadwal-dokter.toggle', $scheduleId))->assertNotFound();
        $this->delete(route('admin.master.jadwal-dokter.destroy', $scheduleId))->assertNotFound();
    }

    public function test_unauthorized_user_cannot_access_admin_pages(): void
    {
        $this->actingAs($this->regularUser);

        $this->get(route('admin.operasional'))->assertForbidden();
        $this->get(route('admin.master.jadwal-dokter'))->assertForbidden();
        $this->get(route('admin.master.jadwal-dokter.create'))->assertForbidden();
        $this->post(route('admin.master.jadwal-dokter.store'), [])->assertForbidden();
    }
}
