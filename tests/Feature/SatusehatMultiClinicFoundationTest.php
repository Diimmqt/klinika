<?php

namespace Tests\Feature;

use App\Models\Clinic;
use App\Models\Patient;
use App\Models\Poli;
use App\Models\User;
use App\Services\Satusehat\SatusehatClient;
use App\Services\Satusehat\SatusehatException;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SatusehatMultiClinicFoundationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
    }

    public function test_clinic_credentials_are_encrypted_at_rest_and_new_clinic_appears_dynamically(): void
    {
        $clinic = Clinic::create([
            'code' => 'KPR-04',
            'name' => 'Klinik Pratama Harapan',
            'city' => 'bogor',
            'is_active' => true,
            'satusehat_mode' => Clinic::MODE_SANDBOX,
            'satusehat_organization_id' => 'org-kpr-04',
            'satusehat_client_id' => 'client-id-kpr-04',
            'satusehat_client_secret' => 'super-secret-kpr-04',
        ]);

        // Pastikan Client Secret terenkripsi di database mentah dan disembunyikan saat serialisasi
        $rawSecret = DB::table('clinics')->where('id', $clinic->id)->value('satusehat_client_secret');
        $this->assertNotSame('super-secret-kpr-04', $rawSecret);
        $this->assertSame('super-secret-kpr-04', $clinic->fresh()->satusehat_client_secret);
        $this->assertArrayNotHasKey('satusehat_client_secret', $clinic->toArray());
        $this->assertSame('••••••••r-04', $clinic->maskedClientSecret());

        // Klinik baru otomatis masuk ke daftar opsi klinik seluruh aplikasi tanpa ubah kode
        $options = User::clinicOptions();
        $this->assertArrayHasKey('KPR-04', $options);
    }

    public function test_operational_data_and_poli_codes_are_isolated_per_clinic(): void
    {
        $staffA = User::factory()->create(['klinik_id' => 'KSS-01']);
        $staffA->assignRole('pendaftaran');

        $staffB = User::factory()->create(['klinik_id' => 'KBS-02']);
        $staffB->assignRole('pendaftaran');

        // Klinik A membuat Poli Umum (prefix A) & Pasien A
        $this->actingAs($staffA);
        $poliA = Poli::create([
            'code' => 'POLI-UMUM',
            'name' => 'Poli Umum Bandung',
            'queue_prefix' => 'A',
            'is_active' => true,
        ]);
        $patientA = Patient::create([
            'medical_record_number' => Patient::generateMedicalRecordNumber(),
            'nik' => '3273010101900001',
            'name' => 'Pasien Bandung',
            'gender' => 'L',
            'birth_place' => 'Bandung',
            'birth_date' => '1990-01-01',
            'created_by' => $staffA->id,
        ]);

        $this->assertSame('KSS-01', $poliA->klinik_id);
        $this->assertSame('KSS-01', $patientA->klinik_id);

        // Klinik B juga dapat memiliki kode POLI-UMUM (prefix A) sendiri & tidak melihat data Klinik A
        $this->actingAs($staffB);
        $poliB = Poli::create([
            'code' => 'POLI-UMUM',
            'name' => 'Poli Umum Cimahi',
            'queue_prefix' => 'A',
            'is_active' => true,
        ]);
        $patientB = Patient::create([
            'medical_record_number' => Patient::generateMedicalRecordNumber(),
            'nik' => '3273010101900001',
            'name' => 'Pasien Cimahi',
            'gender' => 'L',
            'birth_place' => 'Cimahi',
            'birth_date' => '1990-01-01',
            'created_by' => $staffB->id,
        ]);

        $this->assertSame('KBS-02', $poliB->klinik_id);
        $this->assertSame(['Poli Umum Cimahi'], Poli::pluck('name')->all());
        $this->assertSame(['Pasien Cimahi'], Patient::pluck('name')->all());
    }

    public function test_satusehat_client_isolates_tokens_per_clinic_caches_and_retries_on_401(): void
    {
        $clinicA = Clinic::where('code', 'KSS-01')->firstOrFail();
        $clinicA->update([
            'satusehat_mode' => Clinic::MODE_SANDBOX,
            'satusehat_organization_id' => 'org-a',
            'satusehat_client_id' => 'client-a',
            'satusehat_client_secret' => 'secret-a',
        ]);

        $clinicB = Clinic::where('code', 'KBS-02')->firstOrFail();
        $clinicB->update([
            'satusehat_mode' => Clinic::MODE_SANDBOX,
            'satusehat_organization_id' => 'org-b',
            'satusehat_client_id' => 'client-b',
            'satusehat_client_secret' => 'secret-b',
        ]);

        $clinicDisabled = Clinic::where('code', 'KMU-03')->firstOrFail();
        $this->assertFalse(SatusehatClient::forClinic($clinicDisabled)->isEnabled());

        $tokenCallsForA = 0;
        $patientCallsForA = 0;

        Http::fake(function (Request $request) use (&$tokenCallsForA, &$patientCallsForA) {
            if (str_contains($request->url(), '/accesstoken')) {
                $data = $request->data();
                if (($data['client_id'] ?? '') === 'client-a' && ($data['client_secret'] ?? '') === 'secret-a') {
                    $tokenCallsForA++;

                    return Http::response([
                        'access_token' => "token-klinik-a-{$tokenCallsForA}",
                        'expires_in' => '1799',
                    ], 200);
                }

                if (($data['client_id'] ?? '') === 'client-b' && ($data['client_secret'] ?? '') === 'secret-b') {
                    return Http::response([
                        'access_token' => 'token-klinik-b-1',
                        'expires_in' => '1799',
                    ], 200);
                }

                return Http::response(['error_description' => 'Invalid client credentials'], 401);
            }

            if (str_contains($request->url(), '/Patient')) {
                $patientCallsForA++;
                // Simulasikan token pertama dicabut (401), lalu percobaan ulang memakai token ke-2 berhasil
                if ($patientCallsForA === 1) {
                    return Http::response(['fault' => ['faultstring' => 'Access Token expired']], 401);
                }

                if ($request->hasHeader('Authorization', 'Bearer token-klinik-a-2')) {
                    return Http::response([
                        'resourceType' => 'Bundle',
                        'total' => 1,
                        'entry' => [['resource' => ['id' => 'P0001']]],
                    ], 200);
                }
            }

            if (str_contains($request->url(), '/Encounter')) {
                return Http::response([
                    'resourceType' => 'OperationOutcome',
                    'issue' => [[
                        'severity' => 'error',
                        'details' => ['text' => 'Invalid payload'],
                        'diagnostics' => 'Missing subject reference',
                    ]],
                ], 400);
            }

            return Http::response([], 404);
        });

        $clientA = SatusehatClient::forClinic($clinicA);
        $clientB = SatusehatClient::forClinic($clinicB);

        // Token Klinik A dan Klinik B terpisah & masing-masing di-cache
        $this->assertSame('token-klinik-a-1', $clientA->getAccessToken());
        $this->assertSame('token-klinik-a-1', $clientA->getAccessToken()); // dari cache, tidak nembak ulang
        $this->assertSame(1, $tokenCallsForA);

        $this->assertSame('token-klinik-b-1', $clientB->getAccessToken());
        $this->assertNotSame($clientA->tokenCacheKey(), $clientB->tokenCacheKey());

        // Saat FHIR request terkena 401, otomatis refresh token sekali lalu berhasil
        $bundle = $clientA->get('Patient', ['identifier' => 'https://fhir.kemkes.go.id/id/nik|3273010101900001']);
        $this->assertSame('P0001', $bundle['entry'][0]['resource']['id']);
        $this->assertSame(2, $tokenCallsForA);

        // Ekstraksi pesan OperationOutcome saat gagal
        try {
            $clientA->post('Encounter', ['resourceType' => 'Encounter']);
            $this->fail('Seharusnya melempar SatusehatException pada HTTP 400.');
        } catch (SatusehatException $e) {
            $this->assertSame(400, $e->statusCode);
            $this->assertStringContainsString('Invalid payload — Missing subject reference', $e->getMessage());
        }
    }

    public function test_super_admin_can_onboard_new_clinic_and_admin_klinik_cannot(): void
    {
        $superAdmin = User::where('email', 'superadmin@klinika.id')->firstOrFail();

        $this->actingAs($superAdmin)
            ->get(route('admin.clinics.index'))
            ->assertOk()
            ->assertSee('Klinik Sehat Sentosa')
            ->assertSee('Daftarkan klinik baru')
            ->assertDontSee('Integrasi SATUSEHAT');

        // Super Admin adalah pemilik platform RME: dilarang membuka/mengisi kredensial SATUSEHAT milik klinik
        $this->actingAs($superAdmin)->get(route('admin.satusehat.index'))->assertForbidden();
        $this->actingAs($superAdmin)->put(route('admin.satusehat.update'), [
            'satusehat_mode' => Clinic::MODE_SANDBOX,
        ])->assertForbidden();
        $this->actingAs($superAdmin)->post(route('admin.satusehat.test'))->assertForbidden();

        $response = $this->actingAs($superAdmin)
            ->post(route('admin.clinics.store'), [
                'code' => 'kpr-04',
                'name' => 'Klinik Pratama Baru',
                'city' => 'Surabaya',
                'fasyankes_code' => '1099887',
                'phone' => '081234567890',
                'redirect_to_user_create' => '1',
            ]);

        $response->assertRedirect(route('admin.users.create', ['role' => 'admin_klinik']));
        $this->assertSame('KPR-04', session('active_klinik_id'));
        $this->assertDatabaseHas('clinics', [
            'code' => 'KPR-04',
            'name' => 'Klinik Pratama Baru',
            'city' => 'Surabaya',
            'satusehat_mode' => Clinic::MODE_DISABLED,
        ]);

        // Admin Klinik dilarang mengakses daftar/onboarding seluruh klinik
        $adminKlinik = User::factory()->create(['klinik_id' => 'KBS-02']);
        $adminKlinik->assignRole('admin_klinik');

        $this->actingAs($adminKlinik)->get(route('admin.clinics.index'))->assertForbidden();
        $this->actingAs($adminKlinik)->post(route('admin.clinics.store'), [
            'code' => 'KPR-05',
            'name' => 'Klinik Ilegal',
            'city' => 'Malang',
        ])->assertForbidden();
    }

    public function test_admin_klinik_can_configure_and_test_own_satusehat_connection_isolated_from_other_clinics(): void
    {
        $adminB = User::factory()->create(['klinik_id' => 'KBS-02']);
        $adminB->assignRole('admin_klinik');

        $shouldSucceed = true;
        Http::fake(function (Request $request) use (&$shouldSucceed) {
            if (str_contains($request->url(), '/accesstoken')) {
                $data = $request->data();
                if ($shouldSucceed && ($data['client_id'] ?? '') === 'cid-kbs' && ($data['client_secret'] ?? '') === 'csec-kbs-rahasia') {
                    return Http::response(['access_token' => 'tok-kbs-ok', 'expires_in' => '1799'], 200);
                }

                return Http::response(['error_description' => 'Invalid client credentials'], 401);
            }

            return Http::response([], 404);
        });

        // 1. Simpan & Tes Koneksi untuk KBS-02 (meski mencoba menyuntikkan klinik_id lain, tetap terkunci ke KBS-02)
        $this->actingAs($adminB)
            ->put(route('admin.satusehat.update'), [
                'klinik_id' => 'KSS-01',
                'fasyankes_code' => '3200991',
                'satusehat_mode' => Clinic::MODE_SANDBOX,
                'satusehat_organization_id' => ' 1000999 ',
                'satusehat_client_id' => ' cid-kbs ',
                'satusehat_client_secret' => 'csec-kbs-rahasia',
                'submit_action' => 'save_and_test',
            ])
            ->assertRedirect(route('admin.satusehat.index'))
            ->assertSessionHas('success');

        $clinicB = Clinic::where('code', 'KBS-02')->firstOrFail();
        $clinicA = Clinic::where('code', 'KSS-01')->firstOrFail();

        $this->assertSame(Clinic::MODE_SANDBOX, $clinicB->satusehat_mode);
        $this->assertSame('1000999', $clinicB->satusehat_organization_id);
        $this->assertSame('cid-kbs', $clinicB->satusehat_client_id);
        $this->assertSame('csec-kbs-rahasia', $clinicB->satusehat_client_secret);
        $this->assertNotNull($clinicB->satusehat_connected_at);

        // Pastikan KSS-01 sama sekali tidak berubah
        $this->assertSame(Clinic::MODE_DISABLED, $clinicA->satusehat_mode);
        $this->assertNull($clinicA->satusehat_client_secret);

        // 2. Halaman pengaturan menampilkan nama klinik & secret tersamar, TIDAK pernah bocor plaintext secret
        $this->actingAs($adminB)
            ->get(route('admin.satusehat.index'))
            ->assertOk()
            ->assertSee('Klinik Bina Sehat')
            ->assertSee($clinicB->maskedClientSecret())
            ->assertDontSee('csec-kbs-rahasia');

        // 3. Simpan ulang tanpa mengisi Client Secret mempertahankan secret lama & tombol Tes Koneksi mandiri berjalan
        $this->actingAs($adminB)
            ->put(route('admin.satusehat.update'), [
                'fasyankes_code' => '3200992',
                'satusehat_mode' => Clinic::MODE_SANDBOX,
                'satusehat_organization_id' => '1000999',
                'satusehat_client_id' => 'cid-kbs',
                'satusehat_client_secret' => '',
                'submit_action' => 'save_only',
            ])
            ->assertRedirect(route('admin.satusehat.index'))
            ->assertSessionHas('success');

        $this->assertSame('csec-kbs-rahasia', $clinicB->fresh()->satusehat_client_secret);

        $this->actingAs($adminB)
            ->post(route('admin.satusehat.test'))
            ->assertRedirect(route('admin.satusehat.index'))
            ->assertSessionHas('success');

        // 4. Jika kredensial dicabut di Kemenkes (401), Tes Koneksi menampilkan error
        SatusehatClient::forClinic($clinicB->fresh())->forgetToken();
        $shouldSucceed = false;

        $this->actingAs($adminB)
            ->post(route('admin.satusehat.test'))
            ->assertRedirect(route('admin.satusehat.index'))
            ->assertSessionHas('error');
    }
}
