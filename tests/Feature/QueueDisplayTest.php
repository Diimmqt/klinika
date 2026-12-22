<?php

namespace Tests\Feature;

use App\Models\Patient;
use App\Models\Poli;
use App\Models\Queue;
use App\Models\User;
use App\Models\Visit;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QueueDisplayTest extends TestCase
{
    use RefreshDatabase;

    protected User $pendaftaran;

    protected Poli $poliA;

    protected Patient $patientA;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);

        $this->pendaftaran = User::factory()->create([
            'klinik_id' => 'KSS-01',
            'is_active' => true,
            'activated_at' => now(),
        ]);
        $this->pendaftaran->assignRole('pendaftaran');

        $this->poliA = Poli::create([
            'klinik_id' => 'KSS-01',
            'code' => 'POLI-UMUM',
            'name' => 'Poli Umum',
            'queue_prefix' => 'A',
            'is_active' => true,
        ]);

        $this->patientA = Patient::create([
            'klinik_id' => 'KSS-01',
            'medical_record_number' => Patient::generateMedicalRecordNumber(),
            'nik' => '3273010101900015',
            'name' => 'Budi Santoso',
            'gender' => 'L',
            'birth_place' => 'Bandung',
            'birth_date' => '1990-01-01',
            'created_by' => $this->pendaftaran->id,
        ]);
    }

    public function test_queue_pages_link_to_tv_display_and_display_page_renders(): void
    {
        $perawat = User::factory()->create(['klinik_id' => 'KSS-01', 'is_active' => true]);
        $perawat->assignRole('perawat');
        $dokter = User::factory()->create(['klinik_id' => 'KSS-01', 'is_active' => true]);
        $dokter->assignRole('dokter');

        $this->actingAs($this->pendaftaran)
            ->get(route('queues.index'))
            ->assertOk()
            ->assertSee(route('queues.display'))
            ->assertSee('Layar TV Antrean');

        $this->actingAs($perawat)
            ->get(route('perawat.queue'))
            ->assertOk()
            ->assertSee(route('queues.display'));

        $this->actingAs($dokter)
            ->get(route('dokter.queue'))
            ->assertOk()
            ->assertSee(route('queues.display'));

        $this->actingAs($this->pendaftaran)
            ->get(route('queues.display'))
            ->assertOk()
            ->assertSee('Layar Informasi Antrean Ruang Tunggu')
            ->assertSee('Poli Umum');
    }

    public function test_display_data_reflects_realtime_queue_and_clinical_transitions(): void
    {
        $visit = Visit::create([
            'klinik_id' => 'KSS-01',
            'visit_number' => Visit::generateVisitNumber(),
            'patient_id' => $this->patientA->id,
            'poli_id' => $this->poliA->id,
            'visit_date' => date('Y-m-d'),
            'status' => 'registered',
            'created_by' => $this->pendaftaran->id,
        ]);
        $queue = Queue::createForVisit($visit);

        // 1. Menunggu
        $res1 = $this->actingAs($this->pendaftaran)->getJson(route('queues.display.data'))->assertOk()->json();
        $this->assertNull($res1['spotlight']);
        $this->assertSame(1, $res1['stats']['menunggu']);
        $this->assertSame($queue->queue_code, $res1['waiting'][0]['queue_code']);
        $this->assertSame('Menunggu Panggilan', $res1['waiting'][0]['stage_label']);

        // 2. Dipanggil -> masuk spotlight + event_id naik
        $this->actingAs($this->pendaftaran)
            ->patch(route('queues.update-status', $queue), ['status' => 'dipanggil'])
            ->assertRedirect();

        $res2 = $this->actingAs($this->pendaftaran)->getJson(route('queues.display.data'))->assertOk()->json();
        $this->assertSame($queue->queue_code, $res2['spotlight']['queue_code']);
        $this->assertSame('dipanggil', $res2['spotlight']['status']);
        $this->assertSame('dipanggil', $res2['event_type']);
        $this->assertGreaterThan($res1['event_id'], $res2['event_id']);
        $this->assertNotSame($res1['version'], $res2['version']);

        // 3. Panggil ulang -> latest_call_id & version tetap naik agar TV memanggil ulang
        $this->actingAs($this->pendaftaran)
            ->patch(route('queues.update-status', $queue), ['status' => 'dipanggil'])
            ->assertRedirect();

        $res3 = $this->actingAs($this->pendaftaran)->getJson(route('queues.display.data'))->assertOk()->json();
        $this->assertGreaterThan($res2['latest_call_id'], $res3['latest_call_id']);
        $this->assertNotSame($res2['version'], $res3['version']);

        // 4. Sedang dilayani -> status & stage di spotlight berubah real-time (latest_call_id tetap terbaca)
        $this->actingAs($this->pendaftaran)
            ->patch(route('queues.update-status', $queue), ['status' => 'sedang_dilayani'])
            ->assertRedirect();

        $res4 = $this->actingAs($this->pendaftaran)->getJson(route('queues.display.data'))->assertOk()->json();
        $this->assertSame('sedang_dilayani', $res4['spotlight']['status']);
        $this->assertSame('Sedang Diproses / Dilayani', $res4['spotlight']['stage_label']);
        $this->assertSame($res3['latest_call_id'], $res4['latest_call_id']);
        $this->assertSame($res3['latest_essential_log_id'], $res4['latest_essential_log_id']);
        $this->assertSame(1, $res4['stats']['sedang_dilayani']);

        // 5. Perawat selesai skrining -> Menunggu Dokter
        $queue->updateStatus('selesai', $this->pendaftaran->id);
        $visit->update(['status' => 'in_progress']);

        $res5 = $this->actingAs($this->pendaftaran)->getJson(route('queues.display.data'))->assertOk()->json();
        $this->assertSame('Menunggu Dokter', $res5['waiting'][0]['stage_label']);

        // 6. Dokter selesai dengan resep -> Menunggu Obat, lalu Diracik -> Siap diserahkan
        $visit->update([
            'status' => 'completed',
            'complaint' => json_encode([
                'doctor_examination' => [
                    'is_draft' => false,
                    'prescriptions' => [['medicine_name' => 'Paracetamol', 'quantity' => 10]],
                ],
            ]),
        ]);

        $res6 = $this->actingAs($this->pendaftaran)->getJson(route('queues.display.data'))->assertOk()->json();
        $this->assertSame('Menunggu Obat (Apotek)', $res6['waiting'][0]['stage_label']);

        $apoteker = User::factory()->create(['klinik_id' => 'KSS-01', 'is_active' => true]);
        $apoteker->assignRole('apoteker');

        $this->actingAs($apoteker)
            ->post(route('apoteker.resep.status', $visit), ['status' => 'diracik'])
            ->assertRedirect();
        $res6b = $this->actingAs($this->pendaftaran)->getJson(route('queues.display.data'))->assertOk()->json();
        $this->assertSame('Obat Sedang Diracik (Apotek)', $res6b['waiting'][0]['stage_label']);
        $this->assertNotSame($res6['version'], $res6b['version']);

        $this->actingAs($apoteker)
            ->post(route('apoteker.resep.status', $visit), ['status' => 'siap_diserahkan'])
            ->assertRedirect();
        $res6c = $this->actingAs($this->pendaftaran)->getJson(route('queues.display.data'))->assertOk()->json();
        $this->assertSame('Obat Siap Diserahkan (Apotek)', $res6c['waiting'][0]['stage_label']);
        $this->assertCount(1, $res6c['pharmacy_ready_events']);
        $this->assertSame('pharmacy_ready', $res6c['pharmacy_ready_events'][0]['kind']);
        $this->assertSame('Loket Apotek', $res6c['pharmacy_ready_events'][0]['poli_name']);

        // 7. Obat diserahkan -> Selesai (keluar dari daftar aktif menunggu & pharmacy_ready_events)
        $visit->update(['medication_dispensed_at' => now()]);

        $res7 = $this->actingAs($this->pendaftaran)->getJson(route('queues.display.data'))->assertOk()->json();
        $this->assertSame([], $res7['waiting']);
        $this->assertSame([], $res7['pharmacy_ready_events']);
        $this->assertSame(1, $res7['stats']['selesai']);

        // 8. Langsung menunggu -> sedang_dilayani juga memicu essential_event bertipe 'serve'
        $visitDirect = Visit::create([
            'klinik_id' => 'KSS-01',
            'visit_number' => Visit::generateVisitNumber(),
            'patient_id' => $this->patientA->id,
            'poli_id' => $this->poliA->id,
            'visit_date' => date('Y-m-d'),
            'status' => 'registered',
            'created_by' => $this->pendaftaran->id,
        ]);
        $queueDirect = Queue::createForVisit($visitDirect);
        $queueDirect->updateStatus('sedang_dilayani', $this->pendaftaran->id);

        $resDirect = $this->actingAs($this->pendaftaran)->getJson(route('queues.display.data'))->assertOk()->json();
        $lastEv = collect($resDirect['essential_events'])->last();
        $this->assertSame('serve', $lastEv['kind']);
        $this->assertSame($queueDirect->queue_code, $lastEv['queue_code']);
    }

    public function test_display_isolates_clinics_and_masks_patient_names_for_guest_tv(): void
    {
        $visitA = Visit::create([
            'klinik_id' => 'KSS-01',
            'visit_number' => Visit::generateVisitNumber(),
            'patient_id' => $this->patientA->id,
            'poli_id' => $this->poliA->id,
            'visit_date' => date('Y-m-d'),
            'status' => 'registered',
            'created_by' => $this->pendaftaran->id,
        ]);
        $queueA = Queue::createForVisit($visitA);
        $queueA->updateStatus('dipanggil', $this->pendaftaran->id);

        $poliB = Poli::create([
            'klinik_id' => 'KBS-02',
            'code' => 'POLI-GIGI',
            'name' => 'Poli Gigi B',
            'queue_prefix' => 'G',
            'is_active' => true,
        ]);
        $patientB = Patient::create([
            'klinik_id' => 'KBS-02',
            'medical_record_number' => Patient::generateMedicalRecordNumber(),
            'nik' => '3273010101900099',
            'name' => 'Rahasia Klinik B',
            'gender' => 'P',
            'birth_place' => 'Cimahi',
            'birth_date' => '1991-02-02',
            'created_by' => $this->pendaftaran->id,
        ]);
        $visitB = Visit::create([
            'klinik_id' => 'KBS-02',
            'visit_number' => Visit::generateVisitNumber(),
            'patient_id' => $patientB->id,
            'poli_id' => $poliB->id,
            'visit_date' => date('Y-m-d'),
            'status' => 'registered',
            'created_by' => $this->pendaftaran->id,
        ]);
        $queueB = Queue::createForVisit($visitB);
        $queueB->updateStatus('dipanggil', $this->pendaftaran->id);

        // Staf KSS-01 mencoba akses ?klinik=KBS-02 tetap terkunci ke KSS-01
        $resStaff = $this->actingAs($this->pendaftaran)
            ->getJson(route('queues.display.data', ['klinik' => 'KBS-02']))
            ->assertOk()
            ->json();
        $this->assertSame('KSS-01', $resStaff['klinik_id']);
        $this->assertSame($queueA->queue_code, $resStaff['spotlight']['queue_code']);

        // Guest TV KSS-01 hanya melihat nama tersamarkan (tanpa PII nama asli)
        $this->post(route('logout'));
        $guestRes = $this->getJson(route('queues.display.data', ['klinik' => 'KSS-01']))
            ->assertOk()
            ->assertDontSee('Budi Santoso')
            ->assertDontSee('Rahasia Klinik B')
            ->json();

        $this->assertSame('B*** S*****', $guestRes['spotlight']['patient_name']);
        $this->assertSame('B*** S*****', $guestRes['spotlight']['patient_masked']);

        $displayPage = $this->get(route('queues.display', ['klinik' => 'KSS-01']))
            ->assertOk()
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertDontSee('Budi Santoso');
        $this->assertStringContainsString('no-store', (string) $displayPage->headers->get('Cache-Control'));

        // Parameter klinik invalid fallback aman ke klinik aktif pertama
        $invalidRes = $this->getJson(route('queues.display.data', ['klinik' => '<script>INVALID</script>']))
            ->assertOk()
            ->json();
        $this->assertSame('KSS-01', $invalidRes['klinik_id']);

        // Akun nonaktif tidak boleh mendapat akses data penuh / terblokir EnsureUserIsActive
        $inactive = User::factory()->create(['klinik_id' => 'KSS-01', 'is_active' => false]);
        $this->actingAs($inactive)
            ->get(route('queues.display.data'))
            ->assertRedirect(route('login'));
    }

    public function test_display_escapes_xss_in_poli_and_patient_names(): void
    {
        $xssPoli = Poli::create([
            'klinik_id' => 'KSS-01',
            'code' => 'POLI-XSS',
            'name' => '<script>alert(1)</script>',
            'queue_prefix' => 'X',
            'is_active' => true,
        ]);
        $xssPatient = Patient::create([
            'klinik_id' => 'KSS-01',
            'medical_record_number' => Patient::generateMedicalRecordNumber(),
            'nik' => '3273010101900077',
            'name' => '"><img src=x onerror=alert(1)>',
            'gender' => 'L',
            'birth_place' => 'Bandung',
            'birth_date' => '1993-03-03',
            'created_by' => $this->pendaftaran->id,
        ]);
        $visit = Visit::create([
            'klinik_id' => 'KSS-01',
            'visit_number' => Visit::generateVisitNumber(),
            'patient_id' => $xssPatient->id,
            'poli_id' => $xssPoli->id,
            'visit_date' => date('Y-m-d'),
            'status' => 'registered',
            'created_by' => $this->pendaftaran->id,
        ]);
        $queue = Queue::createForVisit($visit);
        $queue->updateStatus('dipanggil', $this->pendaftaran->id);

        $this->actingAs($this->pendaftaran)
            ->get(route('queues.display'))
            ->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertDontSee('<img src=x', false);
    }

    public function test_display_can_be_filtered_independently_per_poli(): void
    {
        $poliB = Poli::create([
            'klinik_id' => 'KSS-01',
            'code' => 'POLI-GIGI',
            'name' => 'Poli Gigi',
            'queue_prefix' => 'B',
            'is_active' => true,
        ]);

        $poliOtherClinic = Poli::create([
            'klinik_id' => 'KBS-02',
            'code' => 'POLI-LAIN',
            'name' => 'Poli Klinik Sebelah',
            'queue_prefix' => 'Z',
            'is_active' => true,
        ]);

        $visitA = Visit::create([
            'klinik_id' => 'KSS-01',
            'visit_number' => Visit::generateVisitNumber(),
            'patient_id' => $this->patientA->id,
            'poli_id' => $this->poliA->id,
            'visit_date' => date('Y-m-d'),
            'status' => 'registered',
            'created_by' => $this->pendaftaran->id,
        ]);
        $queueA = Queue::createForVisit($visitA);
        $queueA->updateStatus('dipanggil', $this->pendaftaran->id);

        $visitB = Visit::create([
            'klinik_id' => 'KSS-01',
            'visit_number' => Visit::generateVisitNumber(),
            'patient_id' => $this->patientA->id,
            'poli_id' => $poliB->id,
            'visit_date' => date('Y-m-d'),
            'status' => 'registered',
            'created_by' => $this->pendaftaran->id,
        ]);
        $queueB = Queue::createForVisit($visitB);
        $queueB->updateStatus('dipanggil', $this->pendaftaran->id);

        // Monitor Antrean menampilkan link TV khusus per poli
        $this->actingAs($this->pendaftaran)
            ->get(route('queues.index'))
            ->assertOk()
            ->assertSee(route('queues.display', ['poli' => 'POLI-UMUM']))
            ->assertSee(route('queues.display', ['poli' => 'POLI-GIGI']));

        // Display khusus Poli Umum hanya memuat antrean & panggilan Poli Umum
        $this->actingAs($this->pendaftaran)
            ->get(route('queues.display', ['poli' => 'POLI-UMUM']))
            ->assertOk()
            ->assertSee('Display Antrean Khusus Poli Umum');

        $resA = $this->actingAs($this->pendaftaran)
            ->getJson(route('queues.display.data', ['poli' => 'POLI-UMUM']))
            ->assertOk()
            ->json();

        $this->assertSame('POLI-UMUM', $resA['selected_poli']['code']);
        $this->assertCount(1, $resA['polis']);
        $this->assertSame('POLI-UMUM', $resA['polis'][0]['code']);
        $this->assertSame($queueA->queue_code, $resA['spotlight']['queue_code']);
        $this->assertSame([$queueA->queue_code], collect($resA['waiting'])->pluck('queue_code')->all());
        $this->assertSame([$queueA->queue_code], collect($resA['essential_events'])->pluck('queue_code')->all());

        // Display khusus Poli Gigi hanya memuat antrean & panggilan Poli Gigi
        $resB = $this->actingAs($this->pendaftaran)
            ->getJson(route('queues.display.data', ['poli' => 'POLI-GIGI']))
            ->assertOk()
            ->json();

        $this->assertSame('POLI-GIGI', $resB['selected_poli']['code']);
        $this->assertCount(1, $resB['polis']);
        $this->assertSame($queueB->queue_code, $resB['spotlight']['queue_code']);
        $this->assertSame([$queueB->queue_code], collect($resB['waiting'])->pluck('queue_code')->all());
        $this->assertSame([$queueB->queue_code], collect($resB['essential_events'])->pluck('queue_code')->all());

        // Poli milik klinik lain tidak bisa diakses dari klinik KSS-01 (aman fallback ke semua poli KSS-01)
        $resCross = $this->actingAs($this->pendaftaran)
            ->getJson(route('queues.display.data', ['poli' => $poliOtherClinic->id]))
            ->assertOk()
            ->json();
        $this->assertNull($resCross['selected_poli']);
        $this->assertCount(2, $resCross['polis']);

        // Resep siap diserahkan milik Poli Umum HANYA muncul pada TV Poli Umum, TIDAK bocor ke TV Poli Gigi
        $queueA->updateStatus('selesai', $this->pendaftaran->id);
        $visitA->update([
            'status' => 'completed',
            'complaint' => json_encode([
                'doctor_examination' => [
                    'is_draft' => false,
                    'prescriptions' => [['medicine_name' => 'Paracetamol', 'quantity' => 5]],
                ],
                'pharmacy' => ['status' => 'siap_diserahkan'],
            ]),
        ]);

        $rxResA = $this->actingAs($this->pendaftaran)->getJson(route('queues.display.data', ['poli' => 'POLI-UMUM']))->assertOk()->json();
        $rxResB = $this->actingAs($this->pendaftaran)->getJson(route('queues.display.data', ['poli' => 'POLI-GIGI']))->assertOk()->json();
        $this->assertCount(1, $rxResA['pharmacy_ready_events']);
        $this->assertSame($queueA->queue_code, $rxResA['pharmacy_ready_events'][0]['queue_code']);
        $this->assertSame([], $rxResB['pharmacy_ready_events']);
    }

    public function test_nurse_draft_doctor_recall_security_and_cancelled_visit_isolation(): void
    {
        $perawat = User::factory()->create(['klinik_id' => 'KSS-01', 'is_active' => true]);
        $perawat->assignRole('perawat');
        $dokter = User::factory()->create(['klinik_id' => 'KSS-01', 'is_active' => true]);
        $dokter->assignRole('dokter');
        $kasir = User::factory()->create(['klinik_id' => 'KSS-01', 'is_active' => true]);
        $kasir->assignRole('kasir');

        $visit = Visit::create([
            'klinik_id' => 'KSS-01',
            'visit_number' => Visit::generateVisitNumber(),
            'patient_id' => $this->patientA->id,
            'poli_id' => $this->poliA->id,
            'visit_date' => date('Y-m-d'),
            'status' => 'registered',
            'created_by' => $this->pendaftaran->id,
        ]);
        $queue = Queue::createForVisit($visit);

        // 1. Draf perawat mengubah queue ke sedang_dilayani tanpa memicu log 'dipanggil' palsu
        $this->actingAs($perawat)
            ->post(route('perawat.examination.store', $queue), [
                'action' => 'draft',
                'keluhan_utama' => 'Demam',
            ])
            ->assertRedirect(route('perawat.examination', $queue));
        $this->assertDatabaseMissing('queue_status_logs', [
            'queue_id' => $queue->id,
            'to_status' => 'dipanggil',
        ]);

        // 2. Perawat submit -> Menunggu Dokter; lalu Dokter memanggil pasien via tombol Panggil di antrean dokter
        $this->actingAs($perawat)
            ->post(route('perawat.examination.store', $queue), [
                'action' => 'submit',
                'keluhan_utama' => 'Demam',
                'sistolik' => 120,
                'diastolik' => 80,
                'nadi' => 80,
                'suhu' => 37.5,
                'berat_badan' => 60,
                'kesadaran' => 'Compos mentis',
            ])
            ->assertRedirect(route('perawat.index'));

        $this->actingAs($dokter)
            ->get(route('dokter.queue'))
            ->assertOk()
            ->assertSee('Panggil');

        $this->actingAs($dokter)
            ->patch(route('queues.update-status', $queue), ['status' => 'dipanggil'])
            ->assertRedirect();

        $afterDoctorCall = $this->actingAs($dokter)->getJson(route('queues.display.data'))->assertOk()->json();
        $this->assertSame($queue->queue_code, $afterDoctorCall['spotlight']['queue_code']);
        $this->assertSame('dipanggil', $afterDoctorCall['spotlight']['status']);

        // Simpan draf dokter mengembalikan queue menjadi sedang_dilayani
        $this->actingAs($dokter)
            ->post(route('dokter.examination.store', $queue), [
                'action' => 'draft',
                'subjective' => 'Demam sejak kemarin',
            ])
            ->assertRedirect(route('dokter.examination', $queue));
        $this->assertSame('sedang_dilayani', $queue->fresh()->status);

        // 3. RBAC & Isolasi Klinik: kasir dilarang membuka /queues atau memanggil antrean; klinik lain 404
        $this->actingAs($kasir)->get(route('queues.index'))->assertForbidden();
        $this->actingAs($kasir)->patch(route('queues.update-status', $queue), ['status' => 'dipanggil'])->assertForbidden();

        $staffOtherClinic = User::factory()->create(['klinik_id' => 'KBS-02', 'is_active' => true]);
        $staffOtherClinic->assignRole('dokter');
        $this->actingAs($staffOtherClinic)
            ->patch(route('queues.update-status', $queue), ['status' => 'dipanggil'])
            ->assertNotFound();

        // 4. Kunjungan dibatalkan tidak tampil di antrean dan tidak bisa dipanggil
        $this->actingAs($this->pendaftaran)
            ->delete(route('visits.destroy', $visit))
            ->assertRedirect(route('visits.index'));
        $this->actingAs($dokter)
            ->patch(route('queues.update-status', $queue), ['status' => 'dipanggil'])
            ->assertRedirect()
            ->assertSessionHas('error');

        $afterCancel = $this->getJson(route('queues.display.data'))->assertOk();
        $afterCancel->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertSame([], $afterCancel->json('waiting'));
        $this->assertNull($afterCancel->json('spotlight'));
    }
}
