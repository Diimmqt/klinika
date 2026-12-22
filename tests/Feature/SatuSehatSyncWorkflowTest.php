<?php

namespace Tests\Feature;

use App\Jobs\SyncSatuSehat;
use App\Models\Clinic;
use App\Models\Medicine;
use App\Models\Patient;
use App\Models\Poli;
use App\Models\Practitioner;
use App\Models\SatuSehatSyncLog;
use App\Models\User;
use App\Models\Visit;
use App\Services\Satusehat\SatuSehatSyncService;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue as QueueFacade;
use Tests\TestCase;

class SatuSehatSyncWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected Clinic $clinicA;

    protected User $adminA;

    protected User $pendaftaranA;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        Cache::flush();

        $this->clinicA = Clinic::where('code', 'KSS-01')->firstOrFail();
        $this->clinicA->update([
            'satusehat_mode' => Clinic::MODE_SANDBOX,
            'satusehat_organization_id' => 'ORG-KSS-01',
            'satusehat_client_id' => 'cid-kss-01',
            'satusehat_client_secret' => 'csec-kss-01',
            'satusehat_connected_at' => now(),
        ]);

        $this->adminA = User::factory()->create(['klinik_id' => 'KSS-01', 'is_active' => true]);
        $this->adminA->assignRole('admin_klinik');

        $this->pendaftaranA = User::factory()->create(['klinik_id' => 'KSS-01', 'is_active' => true]);
        $this->pendaftaranA->assignRole('pendaftaran');
    }

    public function test_tahap5_poli_and_practitioner_sync_using_own_clinic_organization_and_token(): void
    {
        $sentLocationOrg = null;

        Http::fake(function (Request $request) use (&$sentLocationOrg) {
            if (str_contains($request->url(), '/accesstoken')) {
                return Http::response(['access_token' => 'tok-kss-01', 'expires_in' => 1799], 200);
            }
            if (str_contains($request->url(), '/Location')) {
                $sentLocationOrg = json_decode($request->body(), true)['managingOrganization']['reference'] ?? null;

                return Http::response(['resourceType' => 'Location', 'id' => 'LOC-KSS-01'], 201);
            }
            if (str_contains($request->url(), '/Practitioner')) {
                return Http::response([
                    'resourceType' => 'Bundle',
                    'entry' => [['resource' => ['resourceType' => 'Practitioner', 'id' => 'PRAC-KSS-01']]],
                ], 200);
            }

            return Http::response([], 404);
        });

        $this->actingAs($this->adminA)->post(route('polis.store'), [
            'code' => 'POLI-UMUM',
            'name' => 'Poli Umum KSS',
            'queue_prefix' => 'A',
            'is_active' => 1,
        ])->assertRedirect();

        $poli = Poli::forClinic('KSS-01')->where('code', 'POLI-UMUM')->firstOrFail();
        $this->assertSame('LOC-KSS-01', $poli->satusehat_location_id);
        $this->assertSame('Organization/ORG-KSS-01', $sentLocationOrg);

        $this->actingAs($this->adminA)->post(route('practitioners.store'), [
            'name' => 'dr. Andi KSS',
            'nik' => '3273010202850002',
            'practitioner_type' => 'dokter',
            'poli_ids' => [$poli->id],
            'is_active' => 1,
        ])->assertRedirect();

        $practitioner = Practitioner::forClinic('KSS-01')->where('name', 'dr. Andi KSS')->firstOrFail();
        $this->assertSame('PRAC-KSS-01', $practitioner->satusehat_practitioner_id);
    }

    public function test_tahap6_patient_with_without_nik_mother_nik_and_visit_waiting_label(): void
    {
        Http::fake([
            '*/accesstoken*' => Http::response(['access_token' => 'tok-kss-01', 'expires_in' => 1799], 200),
            '*/Patient*nik-ibu*' => Http::response([
                'resourceType' => 'Bundle',
                'entry' => [['resource' => ['resourceType' => 'Patient', 'id' => 'P-BAYI-KSS']]],
            ], 200),
            '*/Patient*' => Http::response([
                'resourceType' => 'Bundle',
                'entry' => [['resource' => ['resourceType' => 'Patient', 'id' => 'P-DEWASA-KSS']]],
            ], 200),
        ]);

        // 1. Pasien tanpa NIK tetap tersimpan lokal dg status Belum Sinkron IHS + tombol Cari Ulang IHS
        $this->actingAs($this->pendaftaranA)->post(route('patients.store'), [
            'name' => 'Tanpa KTP',
            'gender' => 'L',
            'birth_place' => 'Bandung',
            'birth_date' => '1990-01-01',
        ])->assertRedirect();

        $patient = Patient::forClinic('KSS-01')->where('name', 'Tanpa KTP')->firstOrFail();
        $this->assertNull($patient->satusehat_ihs_number);

        $this->actingAs($this->pendaftaranA)->get(route('patients.show', $patient))
            ->assertOk()
            ->assertSee('Belum Sinkron IHS')
            ->assertSee('Cari Ulang IHS');

        // 2. Kunjungan saat IHS/Location/Practitioner belum lengkap tetap tersimpan lokal dg label Menunggu Kelengkapan ID/NIK
        $poli = Poli::create([
            'klinik_id' => 'KSS-01',
            'code' => 'POLI-GIGI',
            'name' => 'Poli Gigi',
            'queue_prefix' => 'G',
            'is_active' => true,
        ]);

        $this->actingAs($this->pendaftaranA)->post(route('visits.store'), [
            'patient_id' => $patient->id,
            'poli_id' => $poli->id,
            'visit_date' => date('Y-m-d'),
            'complaint' => 'Sakit gigi',
        ])->assertRedirect();

        $visit = Visit::forClinic('KSS-01')->where('patient_id', $patient->id)->firstOrFail();
        $this->assertNotNull($visit->queue);
        $this->assertSame('Menunggu Kelengkapan ID/NIK', $visit->satusehat_state);

        // 3. Lengkapi NIK + Cari Ulang IHS
        $patient->update(['nik' => '3273010101900001']);
        $this->actingAs($this->pendaftaranA)->post(route('patients.sync-ihs', $patient))->assertRedirect();
        $this->assertSame('P-DEWASA-KSS', $patient->fresh()->satusehat_ihs_number);

        // 4. Bayi baru lahir pakai NIK Ibu
        $this->actingAs($this->pendaftaranA)->post(route('patients.store'), [
            'mother_nik' => '3273010101950009',
            'name' => 'Bayi Ny. Ani',
            'gender' => 'P',
            'birth_place' => 'Bandung',
            'birth_date' => date('Y-m-d'),
        ])->assertRedirect();

        $baby = Patient::forClinic('KSS-01')->where('name', 'Bayi Ny. Ani')->firstOrFail();
        $this->assertSame('P-BAYI-KSS', $baby->satusehat_ihs_number);
    }

    public function test_tahap7_chained_clinical_flow_nurse_doctor_dispense_finished(): void
    {
        Http::fake([
            '*/accesstoken*' => Http::response(['access_token' => 'tok-kss-01', 'expires_in' => 1799], 200),
            '*/Encounter/ENC-KSS-99' => Http::response(['resourceType' => 'Encounter', 'id' => 'ENC-KSS-99'], 200),
            '*/Encounter*' => Http::response(['resourceType' => 'Encounter', 'id' => 'ENC-KSS-99'], 201),
            '*/Observation' => Http::response(['resourceType' => 'Observation', 'id' => 'OBS-1'], 201),
            '*/AllergyIntolerance' => Http::response(['resourceType' => 'AllergyIntolerance', 'id' => 'ALG-1'], 201),
            '*/Condition' => Http::response(['resourceType' => 'Condition', 'id' => 'COND-1'], 201),
            '*/ClinicalImpression' => Http::response(['resourceType' => 'ClinicalImpression', 'id' => 'CI-1'], 201),
            '*/Procedure' => Http::response(['resourceType' => 'Procedure', 'id' => 'PROC-1'], 201),
            '*/Medication' => Http::response(['resourceType' => 'Medication', 'id' => 'MED-1'], 201),
            '*/MedicationRequest' => Http::response(['resourceType' => 'MedicationRequest', 'id' => 'MREQ-1'], 201),
            '*/MedicationDispense' => Http::response(['resourceType' => 'MedicationDispense', 'id' => 'MDISP-1'], 201),
        ]);

        $poli = Poli::create([
            'klinik_id' => 'KSS-01',
            'code' => 'POLI-UMUM',
            'name' => 'Poli Umum',
            'queue_prefix' => 'A',
            'satusehat_location_id' => 'LOC-KSS-01',
            'is_active' => true,
        ]);

        $dokterUser = User::factory()->create(['klinik_id' => 'KSS-01', 'is_active' => true]);
        $dokterUser->assignRole('dokter');

        $practitioner = Practitioner::create([
            'klinik_id' => 'KSS-01',
            'user_id' => $dokterUser->id,
            'name' => 'dr. Andi KSS',
            'nik' => '3273010202850002',
            'practitioner_type' => 'dokter',
            'satusehat_practitioner_id' => 'PRAC-KSS-01',
            'is_active' => true,
        ]);
        $practitioner->syncPoliAssignments([$poli->id]);

        $patient = Patient::create([
            'klinik_id' => 'KSS-01',
            'medical_record_number' => Patient::generateMedicalRecordNumber(),
            'nik' => '3273010101900001',
            'name' => 'Budi Santoso',
            'gender' => 'L',
            'birth_place' => 'Bandung',
            'birth_date' => '1990-01-01',
            'satusehat_ihs_number' => 'P-KSS-01',
            'created_by' => $this->adminA->id,
        ]);

        // 1. Pendaftaran -> Encounter Arrived
        $this->actingAs($this->pendaftaranA)->post(route('visits.store'), [
            'patient_id' => $patient->id,
            'poli_id' => $poli->id,
            'visit_date' => date('Y-m-d'),
            'complaint' => 'Demam',
        ])->assertRedirect();

        $visit = Visit::forClinic('KSS-01')->where('patient_id', $patient->id)->firstOrFail();
        $queue = $visit->queue;
        $this->assertSame('ENC-KSS-99', $visit->satusehat_encounter_id);

        // 2. Perawat -> Encounter In-Progress + Observation tanda vital
        $perawat = User::factory()->create(['klinik_id' => 'KSS-01', 'is_active' => true]);
        $perawat->assignRole('perawat');

        $this->actingAs($perawat)->post(route('perawat.examination.store', $queue), [
            'action' => 'submit',
            'keluhan_utama' => 'Demam 2 hari',
            'sistolik' => 120,
            'diastolik' => 80,
            'nadi' => 80,
            'suhu' => 38.1,
            'berat_badan' => 65,
            'kesadaran' => 'Compos mentis',
        ])->assertRedirect(route('perawat.index'));

        $this->assertDatabaseHas('satusehat_sync_logs', [
            'klinik_id' => 'KSS-01',
            'local_id' => $visit->id,
            'dedupe_key' => 'Encounter:in-progress',
            'status' => 'synced',
        ]);
        $this->assertSame(5, SatuSehatSyncLog::forClinic('KSS-01')->where('local_id', $visit->id)->where('resource_type', 'Observation')->where('status', 'synced')->count());

        // 3. Dokter -> Condition + Procedure + Medication + MedicationRequest (tunggu apotek untuk Finished)
        $this->actingAs($dokterUser)->post(route('dokter.examination.store', $queue), [
            'action' => 'submit',
            'subjective' => 'Demam 2 hari',
            'objective' => 'Suhu 38.1C',
            'assessment' => 'Febris',
            'plan' => 'Paracetamol 3x500mg',
            'diagnosis_code' => ['R50.9'],
            'diagnosis_name' => ['Fever, unspecified'],
            'actions' => [['name' => 'Konsultasi Medis & KIE', 'notes' => 'Istirahat cukup']],
            'prescriptions' => [[
                'kfa_code' => '93000095',
                'medicine_name' => 'Paracetamol 500mg',
                'dose' => '1 tab',
                'frequency' => '3x1',
                'instruction' => 'Sesudah makan',
                'quantity' => 10,
            ]],
        ])->assertRedirect(route('dokter.index'));

        $this->assertDatabaseHas('satusehat_sync_logs', ['klinik_id' => 'KSS-01', 'local_id' => $visit->id, 'resource_type' => 'Condition', 'status' => 'synced']);
        $this->assertDatabaseHas('satusehat_sync_logs', ['klinik_id' => 'KSS-01', 'local_id' => $visit->id, 'resource_type' => 'ClinicalImpression', 'status' => 'synced']);
        $this->assertDatabaseHas('satusehat_sync_logs', ['klinik_id' => 'KSS-01', 'local_id' => $visit->id, 'resource_type' => 'Procedure', 'status' => 'synced']);
        $this->assertDatabaseHas('satusehat_sync_logs', ['klinik_id' => 'KSS-01', 'local_id' => $visit->id, 'resource_type' => 'Medication', 'status' => 'synced']);
        $this->assertDatabaseHas('satusehat_sync_logs', ['klinik_id' => 'KSS-01', 'local_id' => $visit->id, 'resource_type' => 'MedicationRequest', 'status' => 'synced']);
        $this->assertDatabaseMissing('satusehat_sync_logs', ['klinik_id' => 'KSS-01', 'local_id' => $visit->id, 'dedupe_key' => 'Encounter:finished']);

        // 4. Apoteker serahkan obat -> MedicationDispense + Encounter Finished dg diagnosis utama
        $apoteker = User::factory()->create(['klinik_id' => 'KSS-01', 'is_active' => true]);
        $apoteker->assignRole('apoteker');

        $this->actingAs($apoteker)->post(route('apoteker.dispense', $visit))->assertRedirect();

        $this->assertDatabaseHas('satusehat_sync_logs', ['klinik_id' => 'KSS-01', 'local_id' => $visit->id, 'resource_type' => 'MedicationDispense', 'status' => 'synced']);
        $finished = SatuSehatSyncLog::forClinic('KSS-01')->where('local_id', $visit->id)->where('dedupe_key', 'Encounter:finished')->firstOrFail();
        $this->assertSame('synced', $finished->status);
        $this->assertSame('Condition/COND-1', $finished->payload['diagnosis'][0]['condition']['reference']);
        $this->assertSame(1, $finished->payload['diagnosis'][0]['rank']);
    }

    public function test_tahap8_queue_dispatch_retry_panel_and_cross_clinic_isolation(): void
    {
        QueueFacade::fake();

        $poliA = Poli::create([
            'klinik_id' => 'KSS-01',
            'code' => 'POLI-UMUM',
            'name' => 'Poli Umum',
            'queue_prefix' => 'A',
            'satusehat_location_id' => 'LOC-KSS-01',
            'is_active' => true,
        ]);

        $pracA = Practitioner::create([
            'klinik_id' => 'KSS-01',
            'name' => 'dr. KSS',
            'practitioner_type' => 'dokter',
            'satusehat_practitioner_id' => 'PRAC-KSS-01',
            'is_active' => true,
        ]);
        $pracA->syncPoliAssignments([$poliA->id]);

        $patientA = Patient::create([
            'klinik_id' => 'KSS-01',
            'medical_record_number' => Patient::generateMedicalRecordNumber(),
            'nik' => '3273010101900099',
            'name' => 'Agus Retry',
            'gender' => 'L',
            'birth_place' => 'Bandung',
            'birth_date' => '1991-03-03',
            'satusehat_ihs_number' => 'P-KSS-99',
            'created_by' => $this->adminA->id,
        ]);

        $this->actingAs($this->pendaftaranA)->post(route('visits.store'), [
            'patient_id' => $patientA->id,
            'poli_id' => $poliA->id,
            'visit_date' => date('Y-m-d'),
        ])->assertRedirect();

        QueueFacade::assertPushed(SyncSatuSehat::class, fn ($job) => $job->type === 'visit' && $job->stage === 'arrived' && $job->klinikId === 'KSS-01');

        $visitA = Visit::forClinic('KSS-01')->where('patient_id', $patientA->id)->firstOrFail();

        // Panel /admin/satusehat tetap aman dibuka saat kunjungan belum punya satusehat_sync_logs sama sekali
        $this->actingAs($this->adminA)->get(route('admin.satusehat.index'))
            ->assertOk()
            ->assertSee($visitA->visit_number);

        // Simulasikan gagal (503) lalu pulih saat retry
        Http::fake([
            '*/accesstoken*' => Http::sequence()
                ->push(['error' => 'unavailable'], 503)
                ->push(['access_token' => 'tok-ok', 'expires_in' => 1799], 200),
            '*/Encounter' => Http::response(['resourceType' => 'Encounter', 'id' => 'ENC-RECOVERED'], 201),
        ]);

        app(SatuSehatSyncService::class)->syncVisit($visitA, 'arrived');
        $this->assertDatabaseHas('satusehat_sync_logs', ['klinik_id' => 'KSS-01', 'local_id' => $visitA->id, 'status' => 'failed']);

        // Admin Klinik A melihat kunjungan & tombol Kirim Ulang (Retry)
        $this->actingAs($this->adminA)->get(route('admin.satusehat.index'))
            ->assertOk()
            ->assertSee('Status Sinkronisasi Kunjungan')
            ->assertSee($visitA->visit_number)
            ->assertSee('Kirim Ulang (Retry)');

        // Admin Klinik B TIDAK melihat & DILARANG retry kunjungan Klinik A maupun akses pendaftaran/buat kunjungan
        $adminB = User::factory()->create(['klinik_id' => 'KBS-02', 'is_active' => true]);
        $adminB->assignRole('admin_klinik');

        $pendaftaranB = User::factory()->create(['klinik_id' => 'KBS-02', 'is_active' => true]);
        $pendaftaranB->assignRole('pendaftaran');

        $this->actingAs($adminB)->post(route('visits.store'), [
            'patient_id' => $patientA->id,
            'poli_id' => $poliA->id,
            'visit_date' => date('Y-m-d'),
        ])->assertForbidden();

        $this->actingAs($pendaftaranB)->post(route('visits.store'), [
            'patient_id' => $patientA->id,
            'poli_id' => $poliA->id,
            'visit_date' => date('Y-m-d'),
        ])->assertSessionHasErrors(['patient_id', 'poli_id']);

        $this->actingAs($adminB)->get(route('admin.satusehat.index'))
            ->assertOk()
            ->assertDontSee($visitA->visit_number);

        $this->actingAs($adminB)->post(route('admin.satusehat.retry-visit', $visitA))
            ->assertNotFound(); // Global scope BelongsToClinic menyembunyikan visit Klinik A dari Klinik B

        // Retry berhasil untuk Klinik A dan kolom Tahap 4 ikut tersinkron
        app(SatuSehatSyncService::class)->syncVisit($visitA->fresh(), 'all');
        $visitA->refresh();
        $this->assertSame('ENC-RECOVERED', $visitA->satusehat_encounter_id);
        $this->assertSame(Visit::SYNC_SYNCED, $visitA->satusehat_sync_status);
        $this->assertNotNull($visitA->satusehat_synced_at);
        $this->assertNull($visitA->satusehat_sync_error);

        // Kunjungan tanpa log sync sama sekali tidak boleh memicu Undefined array key di /admin/satusehat
        Visit::create([
            'klinik_id' => 'KSS-01',
            'visit_number' => Visit::generateVisitNumber(),
            'patient_id' => $patientA->id,
            'poli_id' => $poliA->id,
            'visit_date' => date('Y-m-d'),
            'status' => 'registered',
            'created_by' => $this->adminA->id,
        ]);
        $this->actingAs($this->adminA)->get(route('admin.satusehat.index'))->assertOk();
    }

    public function test_fhir_payloads_use_utc_ucum_medication_type_and_reuse_location_id(): void
    {
        $posts = 0;
        Http::fake(function (Request $request) use (&$posts) {
            if (str_contains($request->url(), '/accesstoken')) {
                return Http::response(['access_token' => 'tok-kss-01', 'expires_in' => 1799], 200);
            }
            if (str_contains($request->url(), '/Location')) {
                if ($request->method() === 'GET') {
                    return Http::response([
                        'resourceType' => 'Bundle',
                        'type' => 'searchset',
                        'total' => 1,
                        'entry' => [['resource' => ['resourceType' => 'Location', 'id' => 'LOC-EXISTING']]],
                    ], 200);
                }
                $posts++;

                return Http::response(['resourceType' => 'Location', 'id' => 'LOC-NEW'], 201);
            }

            return Http::response([], 404);
        });

        $poli = Poli::create([
            'klinik_id' => 'KSS-01',
            'code' => 'POLI-REUSE',
            'name' => 'Poli Reuse',
            'queue_prefix' => 'R',
            'is_active' => true,
        ]);

        $this->assertSame('LOC-EXISTING', app(SatuSehatSyncService::class)->syncLocation($poli));
        $this->assertSame(0, $posts);
        $this->assertSame('LOC-EXISTING', $poli->fresh()->satusehat_location_id);

        $practitioner = Practitioner::create([
            'klinik_id' => 'KSS-01',
            'name' => 'dr. Payload',
            'practitioner_type' => 'dokter',
            'satusehat_practitioner_id' => 'PRAC-KSS-01',
            'is_active' => true,
        ]);
        $practitioner->syncPoliAssignments([$poli->id]);

        $patient = Patient::create([
            'klinik_id' => 'KSS-01',
            'medical_record_number' => Patient::generateMedicalRecordNumber(),
            'nik' => '3273010101900008',
            'name' => 'Siti Payload',
            'gender' => 'P',
            'birth_place' => 'Bandung',
            'birth_date' => '1992-02-02',
            'satusehat_ihs_number' => 'P-PAY-01',
            'created_by' => $this->adminA->id,
        ]);

        $visit = Visit::create([
            'klinik_id' => 'KSS-01',
            'visit_number' => 'VISIT-PAYLOAD-1',
            'patient_id' => $patient->id,
            'poli_id' => $poli->id,
            'practitioner_id' => $practitioner->id,
            'visit_date' => date('Y-m-d'),
            'status' => 'in_progress',
            'satusehat_encounter_id' => 'ENC-PAY-01',
            'complaint' => json_encode([
                'nurse_assessment' => [
                    'recorded_at' => '2026-12-09 10:00:00',
                    'vital_signs' => ['sistolik' => 120, 'nadi' => 80, 'suhu' => 37.5],
                ],
                'doctor_examination' => [
                    'is_draft' => false,
                    'examined_at' => '2026-12-09 11:00:00',
                    'diagnosis' => [['code' => 'J06.9', 'name' => 'Acute URI']],
                    'prescriptions' => [[
                        'kfa_code' => '93000095',
                        'medicine_name' => 'Paracetamol 500 mg Tablet',
                        'dose' => '1 tab',
                        'quantity' => 10,
                    ]],
                ],
            ]),
            'created_by' => $this->adminA->id,
        ]);
        $visit->load(['patient', 'poli', 'practitioner', 'clinic']);

        $service = app(SatuSehatSyncService::class);
        $encounter = $service->buildEncounterPayload($visit, 'ORG-KSS-01', 'arrived');
        $this->assertStringEndsWith('+00:00', $encounter['period']['start']);
        $this->assertSame('Practitioner/PRAC-KSS-01', $encounter['participant'][0]['individual']['reference']);

        $obs = $service->buildObservationPayloads($visit);
        $this->assertStringEndsWith('+00:00', $obs['Observation:8480-6']['effectiveDateTime']);
        $this->assertSame('mm[Hg]', $obs['Observation:8480-6']['valueQuantity']['code']);
        $this->assertSame('mmHg', $obs['Observation:8480-6']['valueQuantity']['unit']);
        $this->assertSame('/min', $obs['Observation:8867-4']['valueQuantity']['code']);
        $this->assertSame('Cel', $obs['Observation:8310-5']['valueQuantity']['code']);
        $this->assertSame('Practitioner/PRAC-KSS-01', $obs['Observation:8480-6']['performer'][0]['reference']);

        $condition = $service->buildConditionPayloads($visit)['Condition:J06.9'];
        $this->assertStringEndsWith('+00:00', $condition['recordedDate']);
        $this->assertSame('Practitioner/PRAC-KSS-01', $condition['recorder']['reference']);

        $med = $service->buildMedicationPayload($visit, 'ORG-KSS-01', $visit->prescriptions[0]);
        $this->assertSame('https://fhir.kemkes.go.id/r4/StructureDefinition/MedicationType', $med['extension'][0]['url']);
        $this->assertSame('NC', $med['extension'][0]['valueCodeableConcept']['coding'][0]['code']);
    }

    public function test_respirasi_tinggi_allergy_icd9_catalog_kfa_and_cancelled_visit_sync(): void
    {
        Http::fake([
            '*/accesstoken*' => Http::response(['access_token' => 'tok-kss-01', 'expires_in' => 1799], 200),
            '*/Encounter/ENC-EXT-1' => Http::response(['resourceType' => 'Encounter', 'id' => 'ENC-EXT-1'], 200),
            '*/Encounter*' => Http::response(['resourceType' => 'Encounter', 'id' => 'ENC-EXT-1'], 201),
            '*/Observation' => Http::response(['resourceType' => 'Observation', 'id' => 'OBS-EXT'], 201),
            '*/AllergyIntolerance' => Http::response(['resourceType' => 'AllergyIntolerance', 'id' => 'ALG-EXT'], 201),
            '*/Condition' => Http::response(['resourceType' => 'Condition', 'id' => 'COND-EXT'], 201),
            '*/ClinicalImpression' => Http::response(['resourceType' => 'ClinicalImpression', 'id' => 'CI-EXT'], 201),
            '*/Procedure' => Http::response(['resourceType' => 'Procedure', 'id' => 'PROC-EXT'], 201),
            '*/Medication' => Http::response(['resourceType' => 'Medication', 'id' => 'MED-EXT'], 201),
            '*/MedicationRequest' => Http::response(['resourceType' => 'MedicationRequest', 'id' => 'MREQ-EXT'], 201),
        ]);

        $poli = Poli::create([
            'klinik_id' => 'KSS-01',
            'code' => 'POLI-UMUM',
            'name' => 'Poli Umum',
            'queue_prefix' => 'A',
            'satusehat_location_id' => 'LOC-KSS-01',
            'is_active' => true,
        ]);

        $dokterUser = User::factory()->create(['klinik_id' => 'KSS-01', 'is_active' => true]);
        $dokterUser->assignRole('dokter');

        $practitioner = Practitioner::create([
            'klinik_id' => 'KSS-01',
            'user_id' => $dokterUser->id,
            'name' => 'dr. Lengkap',
            'practitioner_type' => 'dokter',
            'satusehat_practitioner_id' => 'PRAC-KSS-01',
            'is_active' => true,
        ]);
        $practitioner->syncPoliAssignments([$poli->id]);

        $patient = Patient::create([
            'klinik_id' => 'KSS-01',
            'medical_record_number' => Patient::generateMedicalRecordNumber(),
            'nik' => '3273010101900011',
            'name' => 'Pasien Lengkap',
            'gender' => 'P',
            'birth_place' => 'Bandung',
            'birth_date' => '1994-04-04',
            'satusehat_ihs_number' => 'P-EXT-1',
            'created_by' => $this->adminA->id,
        ]);

        Medicine::create([
            'klinik_id' => 'KSS-01',
            'code' => 'OBT-001',
            'name' => 'Paracetamol',
            'strength' => '500 mg',
            'unit' => 'Tablet',
            'kfa_code' => '93000095',
            'price' => 2000,
            'stock' => 20,
            'min_stock' => 5,
            'is_active' => true,
        ]);

        $this->actingAs($this->pendaftaranA)->post(route('visits.store'), [
            'patient_id' => $patient->id,
            'poli_id' => $poli->id,
            'visit_date' => date('Y-m-d'),
        ])->assertRedirect();

        $visit = Visit::forClinic('KSS-01')->where('patient_id', $patient->id)->firstOrFail();
        $queue = $visit->queue;

        $perawat = User::factory()->create(['klinik_id' => 'KSS-01', 'is_active' => true]);
        $perawat->assignRole('perawat');

        $this->actingAs($perawat)->post(route('perawat.examination.store', $queue), [
            'action' => 'submit',
            'keluhan_utama' => 'Batuk dan demam',
            'sistolik' => 118,
            'diastolik' => 76,
            'nadi' => 84,
            'respirasi' => 20,
            'suhu' => 37.8,
            'spo2' => 98,
            'berat_badan' => 56,
            'tinggi_badan' => 162,
            'kesadaran' => 'Compos mentis',
            'riwayat_alergi' => 'Alergi Amoxicillin',
        ])->assertRedirect(route('perawat.index'));

        $this->assertDatabaseHas('satusehat_sync_logs', [
            'klinik_id' => 'KSS-01',
            'local_id' => $visit->id,
            'dedupe_key' => 'Observation:9279-1',
            'status' => 'synced',
        ]);
        $this->assertDatabaseHas('satusehat_sync_logs', [
            'klinik_id' => 'KSS-01',
            'local_id' => $visit->id,
            'dedupe_key' => 'Observation:8302-2',
            'status' => 'synced',
        ]);
        $this->assertDatabaseHas('satusehat_sync_logs', [
            'klinik_id' => 'KSS-01',
            'local_id' => $visit->id,
            'resource_type' => 'AllergyIntolerance',
            'status' => 'synced',
        ]);

        // Dokter mengisi kode ICD-9-CM dan mengosongkan kfa_code -> otomatis diambil dari tabel medicines
        $this->actingAs($dokterUser)->post(route('dokter.examination.store', $queue), [
            'action' => 'submit',
            'subjective' => 'Demam 2 hari',
            'objective' => 'Faring hiperemis',
            'assessment' => 'ISPA ringan',
            'plan' => 'Paracetamol bila demam',
            'diagnosis_code' => ['J06.9'],
            'diagnosis_name' => ['Acute upper respiratory infection'],
            'actions' => [['code' => '89.03', 'name' => 'Konsultasi Medis & KIE', 'notes' => 'KIE hidrasi']],
            'prescriptions' => [[
                'medicine_name' => 'Paracetamol 500 mg',
                'kfa_code' => '',
                'dose' => '1 tab',
                'frequency' => '3x1',
                'instruction' => 'Sesudah makan',
                'quantity' => 10,
            ]],
        ])->assertRedirect(route('dokter.index'));

        $procLog = SatuSehatSyncLog::forClinic('KSS-01')->where('local_id', $visit->id)->where('resource_type', 'Procedure')->firstOrFail();
        $this->assertSame('89.03', $procLog->payload['code']['coding'][0]['code']);

        $medLog = SatuSehatSyncLog::forClinic('KSS-01')->where('local_id', $visit->id)->where('resource_type', 'Medication')->firstOrFail();
        $this->assertSame('93000095', $medLog->payload['code']['coding'][0]['code']);

        $ciLog = SatuSehatSyncLog::forClinic('KSS-01')->where('local_id', $visit->id)->where('resource_type', 'ClinicalImpression')->firstOrFail();
        $this->assertSame('ISPA ringan', $ciLog->payload['summary']);

        // Pembatalan kunjungan menyinkronkan Encounter status = cancelled
        $visitToCancel = Visit::create([
            'klinik_id' => 'KSS-01',
            'visit_number' => Visit::generateVisitNumber(),
            'patient_id' => $patient->id,
            'poli_id' => $poli->id,
            'practitioner_id' => $practitioner->id,
            'visit_date' => date('Y-m-d'),
            'status' => 'registered',
            'satusehat_encounter_id' => 'ENC-EXT-1',
            'created_by' => $this->adminA->id,
        ]);

        $this->actingAs($this->pendaftaranA)->delete(route('visits.destroy', $visitToCancel))->assertRedirect(route('visits.index'));

        $this->assertDatabaseHas('satusehat_sync_logs', [
            'klinik_id' => 'KSS-01',
            'local_id' => $visitToCancel->id,
            'dedupe_key' => 'Encounter:cancelled',
            'status' => 'synced',
        ]);
    }
}
