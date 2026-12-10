<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Medicine;
use App\Models\Patient;
use App\Models\Poli;
use App\Models\Queue;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CashierTest extends TestCase
{
    use RefreshDatabase;

    protected User $cashierUser;
    protected User $unauthorizedUser;
    protected Visit $visit;
    protected Invoice $invoice;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'kasir', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);

        $this->cashierUser = User::create([
            'name' => 'Budi Hartono',
            'email' => 'kasir@klinika.id',
            'klinik_id' => 'KSS-01',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);
        $this->cashierUser->assignRole('kasir');

        $this->unauthorizedUser = User::create([
            'name' => 'Pengguna Lain',
            'email' => 'other@klinika.id',
            'klinik_id' => 'KSS-01',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);

        $poli = Poli::create([
            'klinik_id' => 'KSS-01',
            'code' => 'PO-001',
            'name' => 'Poli Umum',
            'queue_prefix' => 'A',
            'is_active' => true,
        ]);

        $patient = Patient::create([
            'klinik_id' => 'KSS-01',
            'medical_record_number' => 'RM-2026-00020',
            'nik' => '3273015405880002',
            'name' => 'Dimitar Bayanaka',
            'gender' => 'L',
            'birth_place' => 'Bandung',
            'birth_date' => '2000-05-14',
            'phone' => '081234567890',
            'created_by' => $this->cashierUser->id,
        ]);

        Medicine::create([
            'klinik_id' => 'KSS-01',
            'code' => 'OBT-001',
            'name' => 'Paracetamol',
            'strength' => '500 mg',
            'unit' => 'Tablet',
            'kfa_code' => '93000095',
            'price' => 2000,
            'stock' => 100,
            'min_stock' => 20,
            'is_active' => true,
        ]);

        $this->visit = Visit::create([
            'klinik_id' => 'KSS-01',
            'visit_number' => 'VISIT-20261209-0001',
            'patient_id' => $patient->id,
            'poli_id' => $poli->id,
            'visit_date' => date('Y-m-d'),
            'status' => 'completed',
            'medication_dispensed_at' => now(),
            'created_by' => $this->cashierUser->id,
            'complaint' => json_encode([
                'nurse_assessment' => [
                    'keluhan_utama' => 'Demam',
                    'vital_signs' => ['sistolik' => 120, 'diastolik' => 80, 'suhu' => 38.0],
                    'is_draft' => false,
                ],
                'doctor_examination' => [
                    'soap' => ['subjective' => 'Demam', 'objective' => '38 C', 'assessment' => 'ISPA', 'plan' => 'Obat'],
                    'diagnosis' => [['code' => 'J06.9', 'name' => 'ISPA', 'type' => 'primary']],
                    'actions' => [['name' => 'Konsultasi Medis & KIE', 'notes' => '']],
                    'prescriptions' => [
                        ['medicine_name' => 'Paracetamol 500 mg', 'kfa_code' => '93000095', 'quantity' => 10],
                    ],
                    'doctor_name' => 'Dr. Dimitar',
                    'examined_at' => now()->format('Y-m-d H:i:s'),
                    'is_draft' => false,
                ],
            ], JSON_UNESCAPED_UNICODE),
        ]);
        Queue::createForVisit($this->visit);

        $this->invoice = Invoice::syncFromVisit($this->visit);
    }

    public function test_can_render_cashier_dashboard_with_real_unpaid_invoice(): void
    {
        $response = $this->actingAs($this->cashierUser)->get(route('kasir.index'));

        $response->assertStatus(200);
        $response->assertSee('Kas dan tagihan hari ini');
        $response->assertSee($this->invoice->invoice_number);
        $response->assertSee('Dimitar Bayanaka');
        $response->assertSee('Rp120.000');
    }

    public function test_can_render_and_filter_cashier_invoices_page(): void
    {
        $response = $this->actingAs($this->cashierUser)->get(route('kasir.invoices'));
        $response->assertStatus(200);
        $response->assertSee($this->invoice->invoice_number);
        $response->assertSee('Dimitar Bayanaka');

        $searchHit = $this->actingAs($this->cashierUser)->get(route('kasir.invoices', ['search' => 'Dimitar']));
        $searchHit->assertOk()->assertSee('Dimitar Bayanaka');

        $searchMiss = $this->actingAs($this->cashierUser)->get(route('kasir.invoices', ['search' => 'TidakAdaPasien']));
        $searchMiss->assertOk()->assertDontSee('Dimitar Bayanaka');
    }

    public function test_can_render_invoice_detail_payment_confirm_and_process_payment(): void
    {
        $this->actingAs($this->cashierUser)
            ->get(route('kasir.show', $this->invoice->invoice_number))
            ->assertOk()
            ->assertSee('Invoice ' . $this->invoice->invoice_number)
            ->assertSee('Pemeriksaan awal')
            ->assertSee('Paracetamol 500 mg')
            ->assertSee('Rp120.000');

        $this->actingAs($this->cashierUser)
            ->get(route('kasir.payment', $this->invoice->invoice_number))
            ->assertOk()
            ->assertSee('Metode dan nominal pembayaran');

        $this->actingAs($this->cashierUser)
            ->get(route('kasir.confirm', [
                'invoice' => $this->invoice->invoice_number,
                'payment_method' => 'Tunai',
                'amount_received' => '150.000',
            ]))
            ->assertOk()
            ->assertSee('Konfirmasi pembayaran Rp120.000?')
            ->assertSee('Rp30.000');

        $response = $this->actingAs($this->cashierUser)->post(route('kasir.process-payment', $this->invoice->invoice_number), [
            'payment_method' => 'Tunai',
            'amount_received' => '150.000',
            'notes' => 'Lunas',
        ]);

        $response->assertRedirect(route('kasir.receipt', $this->invoice->invoice_number));
        $this->assertSame('paid', $this->invoice->fresh()->status);
        $this->assertDatabaseHas('payments', [
            'invoice_id' => $this->invoice->id,
            'payment_method' => 'Tunai',
            'amount' => 120000,
            'amount_received' => 150000,
            'change_amount' => 30000,
        ]);

        $this->actingAs($this->cashierUser)
            ->get(route('kasir.receipt', $this->invoice->invoice_number))
            ->assertOk()
            ->assertSee('Pembayaran berhasil')
            ->assertSee('Dimitar Bayanaka');
    }

    public function test_billing_creation_and_rekap_shift_use_real_data(): void
    {
        $this->actingAs($this->cashierUser)
            ->get(route('kasir.billing.create'))
            ->assertOk()
            ->assertSee('Penyusunan tagihan')
            ->assertSee($this->visit->visit_number)
            ->assertSee('Dimitar Bayanaka');

        $this->actingAs($this->cashierUser)
            ->post(route('kasir.billing.store'), ['visit_id' => $this->visit->id])
            ->assertRedirect(route('kasir.show', $this->invoice->invoice_number));

        $this->actingAs($this->cashierUser)
            ->post(route('kasir.tutup-shift'), ['kas_fisik' => 0, 'tanggal' => date('Y-m-d')])
            ->assertRedirect(route('kasir.rekap'));

        $this->assertDatabaseHas('cashier_shifts', [
            'cashier_name' => 'Budi Hartono',
            'physical_cash' => 0,
        ]);
    }

    public function test_payment_validation_fails_for_invalid_or_insufficient_input(): void
    {
        $this->actingAs($this->cashierUser)
            ->post(route('kasir.process-payment', $this->invoice->invoice_number), [
                'payment_method' => 'InvalidMethod',
            ])
            ->assertSessionHasErrors(['payment_method', 'amount_received']);

        $this->actingAs($this->cashierUser)
            ->post(route('kasir.process-payment', $this->invoice->invoice_number), [
                'payment_method' => 'Tunai',
                'amount_received' => '50.000',
            ])
            ->assertSessionHasErrors(['amount_received']);
    }

    public function test_unauthorized_user_cannot_access_cashier_routes(): void
    {
        $this->actingAs($this->unauthorizedUser)->get(route('kasir.index'))->assertStatus(403);
        $this->actingAs($this->unauthorizedUser)->get(route('kasir.invoices'))->assertStatus(403);
        $this->actingAs($this->unauthorizedUser)->get(route('kasir.show', $this->invoice->invoice_number))->assertStatus(403);
        $this->actingAs($this->unauthorizedUser)->get(route('kasir.payment', $this->invoice->invoice_number))->assertStatus(403);
        $this->actingAs($this->unauthorizedUser)->get(route('kasir.confirm', $this->invoice->invoice_number))->assertStatus(403);
        $this->actingAs($this->unauthorizedUser)->get(route('kasir.receipt', $this->invoice->invoice_number))->assertStatus(403);
        $this->actingAs($this->unauthorizedUser)->get(route('kasir.billing.create'))->assertStatus(403);
    }
}
