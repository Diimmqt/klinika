<?php

namespace Tests\Feature;

use App\Models\Medicine;
use App\Models\MedicineBatch;
use App\Models\Patient;
use App\Models\Poli;
use App\Models\Queue;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ApotekerTest extends TestCase
{
    use RefreshDatabase;

    protected User $apotekerUser;
    protected User $otherUser;
    protected Visit $visit;
    protected Medicine $paracetamol;
    protected Medicine $cetirizine;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'apoteker', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);

        $this->apotekerUser = User::create([
            'name'     => 'Rina Susanti',
            'email'    => 'apoteker@klinika.test',
            'klinik_id' => 'KSS-01',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);
        $this->apotekerUser->assignRole('apoteker');

        $this->otherUser = User::create([
            'name'     => 'Other User',
            'email'    => 'other@klinika.test',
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
            'medical_record_number' => 'RM-2026-00010',
            'nik' => '3273015405880002',
            'name' => 'Dimitar Bayanaka',
            'gender' => 'L',
            'birth_place' => 'Bandung',
            'birth_date' => '2000-05-14',
            'phone' => '081234567890',
            'created_by' => $this->apotekerUser->id,
        ]);

        $this->paracetamol = Medicine::create([
            'klinik_id' => 'KSS-01',
            'code' => 'OBT-001',
            'name' => 'Paracetamol',
            'strength' => '500 mg',
            'unit' => 'Tablet',
            'kfa_code' => '93000095',
            'price' => 2000,
            'stock' => 230,
            'min_stock' => 50,
            'is_active' => true,
        ]);

        MedicineBatch::create([
            'klinik_id' => 'KSS-01',
            'medicine_id' => $this->paracetamol->id,
            'batch_number' => 'PCM-2607-A',
            'source_document' => 'PO-001',
            'expiry_date' => now()->addYear()->toDateString(),
            'quantity' => 230,
        ]);

        $this->cetirizine = Medicine::create([
            'klinik_id' => 'KSS-01',
            'code' => 'OBT-002',
            'name' => 'Cetirizine',
            'strength' => '10 mg',
            'unit' => 'Tablet',
            'price' => 5000,
            'stock' => 7,
            'min_stock' => 20,
            'is_active' => true,
        ]);

        MedicineBatch::create([
            'klinik_id' => 'KSS-01',
            'medicine_id' => $this->cetirizine->id,
            'batch_number' => 'CTZ-2608-B',
            'source_document' => 'PO-002',
            'expiry_date' => now()->addYear()->toDateString(),
            'quantity' => 7,
        ]);

        $this->visit = Visit::create([
            'klinik_id' => 'KSS-01',
            'visit_number' => 'VISIT-20261209-0001',
            'patient_id' => $patient->id,
            'poli_id' => $poli->id,
            'visit_date' => date('Y-m-d'),
            'status' => 'completed',
            'created_by' => $this->apotekerUser->id,
            'complaint' => json_encode([
                'nurse_assessment' => [
                    'keluhan_utama' => 'Demam tinggi',
                    'vital_signs' => ['sistolik' => 115, 'diastolik' => 75, 'suhu' => 38.2],
                    'is_draft' => false,
                ],
                'doctor_examination' => [
                    'soap' => ['subjective' => 'Demam', 'objective' => '38.2 C', 'assessment' => 'ISPA', 'plan' => 'Paracetamol'],
                    'diagnosis' => [['code' => 'J06.9', 'name' => 'ISPA', 'type' => 'primary']],
                    'actions' => [['name' => 'Konsultasi Medis & KIE', 'notes' => '']],
                    'prescriptions' => [
                        [
                            'medicine_name' => 'Paracetamol 500 mg',
                            'kfa_code' => '93000095',
                            'dose' => '1 tab',
                            'frequency' => '3x1',
                            'instruction' => 'Sesudah makan',
                            'quantity' => 10,
                        ],
                    ],
                    'doctor_name' => 'Dr. Dimitar',
                    'examined_at' => now()->format('Y-m-d H:i:s'),
                    'is_draft' => false,
                ],
            ], JSON_UNESCAPED_UNICODE),
        ]);
        Queue::createForVisit($this->visit);
    }

    public function test_dashboard_redirects_to_apoteker_index(): void
    {
        $response = $this->actingAs($this->apotekerUser)->get(route('dashboard'));
        $response->assertRedirect(route('apoteker.index'));
    }

    public function test_dashboard_renders_real_prescriptions_and_stock(): void
    {
        $response = $this->actingAs($this->apotekerUser)->get(route('apoteker.index'));
        $response->assertOk();
        $response->assertSee('Pelayanan farmasi');
        $response->assertSee('Menunggu verifikasi');
        $response->assertSee($this->visit->rx_number);
        $response->assertSee('Dimitar Bayanaka');
        $response->assertSee('Cetirizine 10 mg');
    }

    public function test_resep_index_renders(): void
    {
        $response = $this->actingAs($this->apotekerUser)->get(route('apoteker.resep.index'));
        $response->assertOk();
        $response->assertSee('Daftar resep');
        $response->assertSee($this->visit->rx_number);
        $response->assertSee('Dr. Dimitar');
    }

    public function test_resep_show_and_dispense_deducts_stock_and_marks_dispensed(): void
    {
        $response = $this->actingAs($this->apotekerUser)->get(route('apoteker.resep.show', $this->visit->rx_number));
        $response->assertOk();
        $response->assertSee($this->visit->rx_number);
        $response->assertSee('Dimitar Bayanaka');
        $response->assertSee('Paracetamol 500 mg');
        $response->assertSee('Catat penyerahan obat');

        $dispense = $this->actingAs($this->apotekerUser)->post(route('apoteker.dispense', $this->visit), [
            'pharmacist_notes' => 'Diserahkan lengkap',
        ]);
        $dispense->assertRedirect();

        $this->visit->refresh();
        $this->assertNotNull($this->visit->medication_dispensed_at);
        $this->assertSame('Diserahkan', $this->visit->pharmacy_status);
        $this->assertSame(220, $this->paracetamol->fresh()->stock);
        $this->assertDatabaseHas('medicine_movements', [
            'medicine_id' => $this->paracetamol->id,
            'reference' => $this->visit->rx_number,
            'qty_out' => 10,
            'balance_after' => 220,
        ]);
    }

    public function test_obat_index_renders_and_edit_form(): void
    {
        $response = $this->actingAs($this->apotekerUser)->get(route('apoteker.obat.index'));
        $response->assertOk();
        $response->assertSee('Data obat');
        $response->assertSee('Paracetamol');
        $response->assertSee('OBT-002');

        $editResponse = $this->actingAs($this->apotekerUser)->get(route('apoteker.obat.index', ['edit' => 'OBT-002']));
        $editResponse->assertOk();
        $editResponse->assertSee('Edit obat');
        $editResponse->assertSee('Cetirizine');
        $editResponse->assertSee('Simpan obat');
    }

    public function test_obat_store_creates_real_medicine(): void
    {
        $response = $this->actingAs($this->apotekerUser)->post(route('apoteker.obat.store'), [
            'nama' => 'Amoxicillin',
            'kekuatan' => '500 mg',
            'bentuk' => 'Kapsul',
            'harga' => 4500,
            'min' => 30,
            'status' => 'Aktif',
        ]);
        $response->assertRedirect(route('apoteker.obat.index'));
        $this->assertDatabaseHas('medicines', [
            'name' => 'Amoxicillin',
            'price' => 4500,
            'min_stock' => 30,
        ]);
    }

    public function test_stok_index_and_store_persists_batch_and_movement(): void
    {
        $response = $this->actingAs($this->apotekerUser)->get(route('apoteker.stok.index', ['mutasi' => 'CTZ-2608-B']));
        $response->assertOk();
        $response->assertSee('Stok obat');
        $response->assertSee('Cetirizine 10 mg');
        $response->assertSee('Stok rendah');
        $response->assertSee('Mutasi');

        $store = $this->actingAs($this->apotekerUser)->post(route('apoteker.stok.store'), [
            'medicine_id' => $this->cetirizine->id,
            'jumlah' => 100,
            'batch' => 'CTZ-2610-C',
            'kadaluwarsa' => '2027-10-31',
            'dokumen' => 'PO-001',
        ]);
        $store->assertRedirect(route('apoteker.stok.index', ['mutasi' => 'CTZ-2610-C']));

        $this->assertSame(107, $this->cetirizine->fresh()->stock);
        $this->assertDatabaseHas('medicine_batches', [
            'medicine_id' => $this->cetirizine->id,
            'batch_number' => 'CTZ-2610-C',
            'quantity' => 100,
        ]);
    }

    public function test_unauthorized_user_cannot_access(): void
    {
        $response = $this->actingAs($this->otherUser)->get(route('apoteker.index'));
        $response->assertStatus(403);
    }
}
