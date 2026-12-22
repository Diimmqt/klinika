<?php

namespace Tests\Feature;

use App\Models\ClinicService;
use App\Models\Invoice;
use App\Models\Patient;
use App\Models\Poli;
use App\Models\Queue;
use App\Models\User;
use App\Models\Visit;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ServiceTariffTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
    }

    public function test_only_admin_klinik_can_access_master_tarif_layanan(): void
    {
        $this->get(route('services.index'))->assertRedirect(route('login'));

        foreach (['super_admin', 'kasir', 'dokter', 'perawat', 'pendaftaran', 'apoteker', 'manajemen'] as $role) {
            $user = User::factory()->create(['klinik_id' => 'KSS-01', 'is_active' => true, 'activated_at' => now()]);
            $user->assignRole($role);

            $this->actingAs($user)->get(route('services.index'))->assertForbidden();
            $this->actingAs($user)->post(route('services.store'), [])->assertForbidden();
        }

        $adminKlinik = User::factory()->create(['klinik_id' => 'KSS-01', 'is_active' => true, 'activated_at' => now()]);
        $adminKlinik->assignRole('admin_klinik');

        $this->actingAs($adminKlinik)
            ->get(route('services.index'))
            ->assertOk()
            ->assertSee('Master Tarif Layanan')
            ->assertSee('Konsultasi Medis &amp; KIE', false)
            ->assertSee('Rp80.000');
    }

    public function test_admin_klinik_crud_with_dot_formatted_price_is_isolated_per_clinic(): void
    {
        $adminA = User::factory()->create(['klinik_id' => 'KSS-01', 'is_active' => true, 'activated_at' => now()]);
        $adminA->assignRole('admin_klinik');

        // 1. Tambah layanan baru dengan harga memakai titik pemisah ribuan
        $this->actingAs($adminA)
            ->post(route('services.store'), [
                'code' => 'srv-099',
                'name' => 'Jahit Luka Ringan',
                'category' => 'Tindakan Medis',
                'icd9_code' => '86.59',
                'price' => '125.000',
                'description' => 'Hecting luka kurang dari 5 cm.',
                'is_active' => '1',
            ])
            ->assertRedirect(route('services.index'))
            ->assertSessionHas('success');

        $serviceA = ClinicService::withoutClinicScope()
            ->where('klinik_id', 'KSS-01')
            ->where('code', 'SRV-099')
            ->firstOrFail();

        $this->assertSame(125000, $serviceA->price);
        $this->assertSame('125.000', $serviceA->dot_price);

        // Form edit menampilkan nilai harga bertitik ribuan pada input data-rupiah-input
        $this->actingAs($adminA)
            ->get(route('services.edit', $serviceA))
            ->assertOk()
            ->assertSee('data-rupiah-input', false)
            ->assertSee('value="125.000"', false);

        // Input non-numerik tetap ditolak validator
        $this->actingAs($adminA)
            ->post(route('services.store'), [
                'code' => 'SRV-100',
                'name' => 'Invalid',
                'category' => 'Tindakan Medis',
                'price' => 'abc',
                'is_active' => '1',
            ])
            ->assertSessionHasErrors(['price']);

        // 2. Edit harga layanan di KSS-01 tidak memengaruhi KBS-02
        $this->actingAs($adminA)
            ->put(route('services.update', $serviceA), [
                'code' => 'SRV-099',
                'name' => 'Jahit Luka Ringan',
                'category' => 'Tindakan Medis',
                'icd9_code' => '86.59',
                'price' => 'Rp 150.000',
                'is_active' => '1',
            ])
            ->assertRedirect(route('services.index'));

        $this->assertSame(150000, $serviceA->fresh()->price);

        // Toggle status & hapus
        $this->actingAs($adminA)->patch(route('services.toggle-status', $serviceA))->assertRedirect();
        $this->assertFalse($serviceA->fresh()->is_active);

        $this->actingAs($adminA)->delete(route('services.destroy', $serviceA))->assertRedirect(route('services.index'));
        $this->assertDatabaseMissing('clinic_services', ['id' => $serviceA->id]);
    }

    public function test_updated_clinic_tariff_applies_to_new_invoices_without_changing_paid_invoices(): void
    {
        $adminA = User::factory()->create(['klinik_id' => 'KSS-01', 'is_active' => true, 'activated_at' => now()]);
        $adminA->assignRole('admin_klinik');

        $poliA = Poli::create([
            'klinik_id' => 'KSS-01',
            'code' => 'POLI-UMUM',
            'name' => 'Poli Umum',
            'queue_prefix' => 'A',
            'is_active' => true,
        ]);

        $patient = Patient::create([
            'klinik_id' => 'KSS-01',
            'medical_record_number' => Patient::generateMedicalRecordNumber(),
            'nik' => '3273010101900055',
            'name' => 'Siti Tarif',
            'gender' => 'P',
            'birth_place' => 'Bandung',
            'birth_date' => '1992-01-01',
            'created_by' => $adminA->id,
        ]);

        $makeCompletedVisit = function (string $visitNumber) use ($patient, $poliA, $adminA): Visit {
            $visit = Visit::create([
                'klinik_id' => 'KSS-01',
                'visit_number' => $visitNumber,
                'patient_id' => $patient->id,
                'poli_id' => $poliA->id,
                'visit_date' => date('Y-m-d'),
                'status' => 'completed',
                'created_by' => $adminA->id,
                'complaint' => json_encode([
                    'nurse_assessment' => [
                        'keluhan_utama' => 'Demam',
                        'vital_signs' => ['sistolik' => 120, 'diastolik' => 80, 'suhu' => 37.5],
                        'is_draft' => false,
                    ],
                    'doctor_examination' => [
                        'soap' => ['subjective' => 'Demam', 'objective' => 'Normal', 'assessment' => 'Febris', 'plan' => 'Istirahat'],
                        'diagnosis' => [['code' => 'R50.9', 'name' => 'Fever', 'type' => 'primary']],
                        'actions' => [['name' => 'Konsultasi Medis & KIE', 'notes' => '']],
                        'prescriptions' => [],
                        'is_draft' => false,
                    ],
                ], JSON_UNESCAPED_UNICODE),
            ]);
            Queue::createForVisit($visit);

            return $visit;
        };

        // Kunjungan 1 dibayar dengan tarif awal (20.000 + 80.000 = 100.000)
        $visit1 = $makeCompletedVisit('VISIT-TARIF-001');
        $paidInvoice = Invoice::syncFromVisit($visit1);
        $this->assertSame(100000, $paidInvoice->total_amount);
        $paidInvoice->update(['status' => 'paid', 'paid_at' => now()]);

        // Admin Klinik KSS-01 menaikkan tarif Pemeriksaan awal -> 35.000 & Konsultasi -> 110.000
        $srvInitial = ClinicService::withoutClinicScope()->where('klinik_id', 'KSS-01')->where('code', 'SRV-001')->firstOrFail();
        $srvConsult = ClinicService::withoutClinicScope()->where('klinik_id', 'KSS-01')->where('code', 'SRV-002')->firstOrFail();

        $this->actingAs($adminA)->put(route('services.update', $srvInitial), [
            'code' => $srvInitial->code,
            'name' => $srvInitial->name,
            'category' => $srvInitial->category,
            'price' => '35.000',
            'is_active' => '1',
        ])->assertRedirect();

        $this->actingAs($adminA)->put(route('services.update', $srvConsult), [
            'code' => $srvConsult->code,
            'name' => $srvConsult->name,
            'category' => $srvConsult->category,
            'icd9_code' => $srvConsult->icd9_code,
            'price' => '110.000',
            'is_active' => '1',
        ])->assertRedirect();

        // Klinik lain (KBS-02) tetap memakai tarif default (20.000 & 80.000)
        $this->assertSame(20000, ClinicService::withoutClinicScope()->where('klinik_id', 'KBS-02')->where('code', 'SRV-001')->value('price'));
        $this->assertSame(80000, ClinicService::withoutClinicScope()->where('klinik_id', 'KBS-02')->where('code', 'SRV-002')->value('price'));

        // Kunjungan 2 otomatis memakai tarif baru (35.000 + 110.000 = 145.000)
        $visit2 = $makeCompletedVisit('VISIT-TARIF-002');
        $newInvoice = Invoice::syncFromVisit($visit2);
        $this->assertSame(145000, $newInvoice->total_amount);

        // Invoice 1 yang sudah lunas TIDAK berubah
        $this->assertSame(100000, Invoice::syncFromVisit($visit1->fresh())->total_amount);
    }

    public function test_cashier_can_add_master_service_with_locked_price_and_cannot_remove_rme_items(): void
    {
        $kasir = User::factory()->create(['klinik_id' => 'KSS-01', 'is_active' => true, 'activated_at' => now()]);
        $kasir->assignRole('kasir');

        $poli = Poli::create([
            'klinik_id' => 'KSS-01',
            'code' => 'POLI-UMUM',
            'name' => 'Poli Umum',
            'queue_prefix' => 'A',
            'is_active' => true,
        ]);

        $patient = Patient::create([
            'klinik_id' => 'KSS-01',
            'medical_record_number' => Patient::generateMedicalRecordNumber(),
            'nik' => '3273010101900077',
            'name' => 'Budi Kasir',
            'gender' => 'L',
            'birth_place' => 'Bandung',
            'birth_date' => '1991-02-02',
            'created_by' => $kasir->id,
        ]);

        $visit = Visit::create([
            'klinik_id' => 'KSS-01',
            'visit_number' => 'VISIT-KASIR-001',
            'patient_id' => $patient->id,
            'poli_id' => $poli->id,
            'visit_date' => date('Y-m-d'),
            'status' => 'completed',
            'created_by' => $kasir->id,
            'complaint' => json_encode([
                'doctor_examination' => [
                    'soap' => ['subjective' => 'Sakit', 'objective' => 'Baik', 'assessment' => 'ISPA', 'plan' => 'Istirahat'],
                    'diagnosis' => [['code' => 'J06.9', 'name' => 'ISPA', 'type' => 'primary']],
                    'actions' => [['name' => 'Konsultasi Medis & KIE', 'notes' => '']],
                    'prescriptions' => [],
                    'is_draft' => false,
                ],
            ], JSON_UNESCAPED_UNICODE),
        ]);
        Queue::createForVisit($visit);

        $invoice = Invoice::syncFromVisit($visit);
        $this->assertSame(80000, $invoice->total_amount);

        $extraService = ClinicService::withoutClinicScope()
            ->where('klinik_id', 'KSS-01')
            ->where('code', 'SRV-009')
            ->firstOrFail();

        // Kasir mencoba menyuntikkan price palsu (1000) -> tetap terkunci ke harga Master Tarif (15000 x 2 = 30000)
        $this->actingAs($kasir)
            ->post(route('kasir.items.add', $invoice->invoice_number), [
                'clinic_service_id' => $extraService->id,
                'quantity' => 2,
                'price' => 1000,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $invoice->refresh();
        $this->assertSame(110000, $invoice->total_amount);

        // Item Tambahan Kasir bertahan saat syncFromVisit dipanggil ulang
        $resynced = Invoice::syncFromVisit($visit);
        $this->assertSame(110000, $resynced->total_amount);

        // Kasir tidak boleh menghapus item RME (index 0)
        $this->actingAs($kasir)
            ->delete(route('kasir.items.remove', [$invoice->invoice_number, 0]))
            ->assertRedirect()
            ->assertSessionHas('error');
        $this->assertSame(110000, $invoice->fresh()->total_amount);

        // Kasir boleh menghapus item Tambahan Kasir (index 1)
        $this->actingAs($kasir)
            ->delete(route('kasir.items.remove', [$invoice->invoice_number, 1]))
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertSame(80000, $invoice->fresh()->total_amount);
    }
}
