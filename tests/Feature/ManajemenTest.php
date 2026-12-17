<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Medicine;
use App\Models\MedicineBatch;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\Poli;
use App\Models\Practitioner;
use App\Models\Queue;
use App\Models\User;
use App\Models\Visit;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ManajemenTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
    }
    public function test_manajemen_pages_require_auth_and_authorized_role(): void
    {
        $pages = [
            '/manajemen' => 'Laporan Klinik',
            '/manajemen/kunjungan' => 'Statistik Kunjungan Pasien',
            '/manajemen/transaksi' => 'Laporan Transaksi',
            '/manajemen/farmasi' => 'Laporan Farmasi',
            '/manajemen/operasional' => 'Pemantauan Operasional Klinik',
        ];

        // Guest harus di-redirect ke halaman login
        foreach (array_keys($pages) as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }

        // Role yang tidak berwenang harus mendapat 403
        $staff = User::factory()->create([
            'klinik_id' => 'KSS-01',
            'is_active' => true,
            'activated_at' => now(),
        ]);
        $staff->assignRole('pendaftaran');

        foreach (array_keys($pages) as $url) {
            $this->actingAs($staff)->get($url)->assertForbidden();
        }

        // Role manajemen terautentikasi dapat mengakses seluruh halaman
        $manajemenUser = User::factory()->create([
            'klinik_id' => 'KSS-01',
            'is_active' => true,
            'activated_at' => now(),
        ]);
        $manajemenUser->assignRole('manajemen');

        foreach ($pages as $url => $heading) {
            $response = $this->actingAs($manajemenUser)->get($url);

            $response->assertOk();
            $response->assertSee($heading);
            $response->assertSee('Read-Only');

            // Navigasi antarhalaman Role Manajemen harus tampil di sidebar
            $response->assertSee(route('manajemen.index'));
            $response->assertSee(route('manajemen.visits'));
            $response->assertSee(route('manajemen.transactions'));
            $response->assertSee(route('manajemen.pharmacy'));
            $response->assertSee(route('manajemen.operations'));
        }
    }

    public function test_manajemen_filters_work_via_get_query_parameters(): void
    {
        $manajemenUser = User::factory()->create([
            'klinik_id' => 'KSS-01',
            'is_active' => true,
            'activated_at' => now(),
        ]);
        $manajemenUser->assignRole('manajemen');

        $this->actingAs($manajemenUser)->get('/manajemen?period=30_hari')
            ->assertOk()
            ->assertSee('30 Hari Terakhir');

        $this->actingAs($manajemenUser)->get('/manajemen/kunjungan?period=hari_ini&poli=Poli+Gigi')
            ->assertOk()
            ->assertSee('Hari Ini');

        $this->actingAs($manajemenUser)->get('/manajemen/transaksi?metode=QRIS&status=Lunas')
            ->assertOk();

        $this->actingAs($manajemenUser)->get('/manajemen/farmasi?status=Menipis&q=Amoxicillin')
            ->assertOk();

        $this->actingAs($manajemenUser)->get('/manajemen/operasional?poli=Poli+Umum&status=Bertugas')
            ->assertOk();
    }

    public function test_manajemen_routes_and_views_are_strictly_read_only(): void
    {
        foreach (Route::getRoutes() as $route) {
            if (str_starts_with((string) $route->getName(), 'manajemen.')) {
                $methods = $route->methods();
                $this->assertEqualsCanonicalizing(['GET', 'HEAD'], $methods, 'Route ' . $route->getName() . ' harus read-only.');
            }
        }

        $manajemenUser = User::factory()->create([
            'klinik_id' => 'KSS-01',
            'is_active' => true,
            'activated_at' => now(),
        ]);
        $manajemenUser->assignRole('manajemen');

        foreach (['/manajemen', '/manajemen/kunjungan', '/manajemen/transaksi', '/manajemen/farmasi', '/manajemen/operasional'] as $url) {
            $html = $this->actingAs($manajemenUser)->get($url)->getContent();
            $this->assertSame(1, preg_match('/<main\b[^>]*>(.*)<\/main>/is', $html, $matches));
            $mainHtml = $matches[1];

            $this->assertDoesNotMatchRegularExpression('/method=["\'](post|put|patch|delete)["\']/i', $mainHtml);
            $this->assertStringNotContainsString('name="_method"', $mainHtml);
        }
    }

    public function test_authenticated_manajemen_renders_all_pages_with_populated_clinic_data(): void
    {
        $manajemenUser = User::factory()->create([
            'klinik_id' => 'KSS-01',
            'is_active' => true,
            'activated_at' => now(),
        ]);
        $manajemenUser->assignRole('manajemen');

        $poli = Poli::create([
            'klinik_id' => 'KSS-01',
            'code' => 'PO-001',
            'name' => 'Poli Umum',
            'queue_prefix' => 'A',
            'is_active' => true,
        ]);

        $doctor = Practitioner::create([
            'klinik_id' => 'KSS-01',
            'name' => 'Dr. Dimitar',
            'practitioner_type' => 'dokter',
            'is_active' => true,
        ]);
        $doctor->syncPoliAssignments([$poli->id]);

        $patient = Patient::create([
            'klinik_id' => 'KSS-01',
            'medical_record_number' => 'RM-2026-00050',
            'nik' => '3273015405880002',
            'name' => 'Dimitar Bayanaka',
            'gender' => 'L',
            'birth_place' => 'Bandung',
            'birth_date' => '2000-05-14',
            'created_by' => $manajemenUser->id,
        ]);

        $med = Medicine::create([
            'klinik_id' => 'KSS-01',
            'code' => 'OBT-001',
            'name' => 'Paracetamol',
            'strength' => '500 mg',
            'unit' => 'Tablet',
            'category' => 'Analgesik',
            'price' => 2000,
            'stock' => 5,
            'min_stock' => 20,
            'is_active' => true,
        ]);

        MedicineBatch::create([
            'klinik_id' => 'KSS-01',
            'medicine_id' => $med->id,
            'batch_number' => 'PCM-01',
            'expiry_date' => now()->addDays(30)->toDateString(),
            'quantity' => 5,
        ]);

        $visit = Visit::create([
            'klinik_id' => 'KSS-01',
            'visit_number' => 'VISIT-20261210-0001',
            'patient_id' => $patient->id,
            'poli_id' => $poli->id,
            'practitioner_id' => $doctor->id,
            'visit_date' => date('Y-m-d'),
            'status' => 'completed',
            'medication_dispensed_at' => now(),
            'created_by' => $manajemenUser->id,
            'complaint' => json_encode([
                'nurse_assessment' => [
                    'keluhan_utama' => 'Demam',
                    'vital_signs' => ['sistolik' => 120, 'diastolik' => 80, 'suhu' => 38.0],
                    'is_draft' => false,
                ],
                'doctor_examination' => [
                    'soap' => ['subjective' => 'Demam', 'objective' => '38 C', 'assessment' => 'ISPA', 'plan' => 'Paracetamol'],
                    'diagnosis' => [['code' => 'J06.9', 'name' => 'ISPA', 'type' => 'primary']],
                    'actions' => [['name' => 'Konsultasi Medis & KIE', 'notes' => '']],
                    'prescriptions' => [['medicine_name' => 'Paracetamol 500 mg', 'quantity' => 10]],
                    'doctor_name' => 'Dr. Dimitar',
                    'examined_at' => now()->format('Y-m-d H:i:s'),
                    'is_draft' => false,
                ],
            ], JSON_UNESCAPED_UNICODE),
        ]);
        Queue::createForVisit($visit);

        $invoice = Invoice::syncFromVisit($visit);
        Payment::create([
            'klinik_id' => 'KSS-01',
            'invoice_id' => $invoice->id,
            'receipt_number' => 'KWT-0001',
            'trx_number' => 'TRX-0001',
            'payment_method' => 'Tunai',
            'amount' => $invoice->total_amount,
            'amount_received' => $invoice->total_amount,
            'change_amount' => 0,
            'cashier_name' => 'Kasir',
        ]);
        $invoice->update(['status' => 'paid', 'paid_at' => now()]);

        $this->actingAs($manajemenUser)
            ->get(route('dashboard'))
            ->assertRedirect(route('manajemen.index'));

        $this->actingAs($manajemenUser)->get(route('manajemen.index'))
            ->assertOk()
            ->assertSee('Poli Umum');

        $this->actingAs($manajemenUser)->get(route('manajemen.visits'))
            ->assertOk()
            ->assertSee('Poli Umum');

        $this->actingAs($manajemenUser)->get(route('manajemen.transactions'))
            ->assertOk()
            ->assertSee($invoice->invoice_number)
            ->assertSee('Dimitar Bayanaka');

        $this->actingAs($manajemenUser)->get(route('manajemen.pharmacy'))
            ->assertOk()
            ->assertSee('Paracetamol 500 mg');

        $this->actingAs($manajemenUser)->get(route('manajemen.operations'))
            ->assertOk()
            ->assertSee('Poli Umum')
            ->assertSee('Dr. Dimitar');
    }
}
