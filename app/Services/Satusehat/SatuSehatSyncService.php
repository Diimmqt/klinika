<?php

namespace App\Services\Satusehat;

use App\Models\Clinic;
use App\Models\Patient;
use App\Models\Poli;
use App\Models\Practitioner;
use App\Models\SatuSehatSyncLog;
use App\Models\Visit;
use Illuminate\Support\Carbon;

class SatuSehatSyncService
{
    /** LOINC mapping for SATUSEHAT Observation (Tanda Vital). `ucum` = kode UCUM, `unit` = tampilan. */
    public const VITAL_LOINC = [
        'sistolik' => ['code' => '8480-6', 'display' => 'Systolic blood pressure', 'unit' => 'mmHg', 'ucum' => 'mm[Hg]'],
        'diastolik' => ['code' => '8462-4', 'display' => 'Diastolic blood pressure', 'unit' => 'mmHg', 'ucum' => 'mm[Hg]'],
        'nadi' => ['code' => '8867-4', 'display' => 'Heart rate', 'unit' => 'beats/minute', 'ucum' => '/min'],
        'respirasi' => ['code' => '9279-1', 'display' => 'Respiratory rate', 'unit' => 'breaths/minute', 'ucum' => '/min'],
        'suhu' => ['code' => '8310-5', 'display' => 'Body temperature', 'unit' => 'C', 'ucum' => 'Cel'],
        'spo2' => ['code' => '59408-5', 'display' => 'Oxygen saturation in Arterial blood by Pulse oximetry', 'unit' => '%', 'ucum' => '%'],
        'berat_badan' => ['code' => '29463-7', 'display' => 'Body weight', 'unit' => 'kg', 'ucum' => 'kg'],
        'tinggi_badan' => ['code' => '8302-2', 'display' => 'Body height', 'unit' => 'cm', 'ucum' => 'cm'],
    ];

    /** Referensi kode KFA Kemenkes umum (untuk pilihan cepat di form resep). */
    public const COMMON_KFA = [
        ['code' => '93000095', 'name' => 'Paracetamol 500 mg Tablet'],
        ['code' => '93000516', 'name' => 'Cetirizine 10 mg Tablet'],
        ['code' => '93000412', 'name' => 'Oralit 200 mL Sachet'],
        ['code' => '93000831', 'name' => 'Natrium Klorida 0,9% 100 mL'],
        ['code' => '93000189', 'name' => 'Amoxicillin 500 mg Kaplet'],
        ['code' => '93000231', 'name' => 'Omeprazole 20 mg Kapsul'],
        ['code' => '93000304', 'name' => 'Ibuprofen 400 mg Tablet'],
    ];

    // ── Tahap 5–6: master & pasien (per klinik) ──────────────────────────

    public function lookupPatientIhs(Patient $patient): ?string
    {
        $client = $this->clientFor($patient->klinik_id);
        if (! $client) {
            return null;
        }

        if (! empty($patient->nik)) {
            $query = ['identifier' => 'https://fhir.kemkes.go.id/id/nik|'.$patient->nik];
        } elseif (! empty($patient->mother_nik)) {
            $query = [
                'identifier' => 'https://fhir.kemkes.go.id/id/nik-ibu|'.$patient->mother_nik,
                'name' => $patient->name,
                'birthdate' => $patient->birth_date?->format('Y-m-d'),
                'gender' => $patient->gender === 'L' ? 'male' : 'female',
            ];
        } else {
            return null;
        }

        return $this->runLogged($client->clinic->code, 'Patient', $patient, null, $query, function () use ($client, $patient, $query) {
            $res = $client->get('Patient', $query);
            $ihs = $res['entry'][0]['resource']['id'] ?? null;
            if ($ihs) {
                $patient->update(['satusehat_ihs_number' => (string) $ihs]);
            }

            return [$ihs ? (string) $ihs : null, $res];
        });
    }

    public function lookupPractitionerIhs(Practitioner $practitioner): ?string
    {
        $client = $this->clientFor($practitioner->klinik_id);
        if (! $client || empty($practitioner->nik)) {
            return null;
        }

        $query = ['identifier' => 'https://fhir.kemkes.go.id/id/nik|'.$practitioner->nik];

        return $this->runLogged($client->clinic->code, 'Practitioner', $practitioner, null, $query, function () use ($client, $practitioner, $query) {
            $res = $client->get('Practitioner', $query);
            $ihs = $res['entry'][0]['resource']['id'] ?? null;
            if ($ihs) {
                $practitioner->update(['satusehat_practitioner_id' => (string) $ihs]);
            }

            return [$ihs ? (string) $ihs : null, $res];
        });
    }

    public function syncLocation(Poli $poli): ?string
    {
        if ($poli->satusehat_location_id) {
            return $poli->satusehat_location_id;
        }

        $client = $this->clientFor($poli->klinik_id);
        if (! $client) {
            return null;
        }

        $orgId = (string) $client->organizationId();
        $payload = $this->buildLocationPayload($poli, $orgId);

        return $this->runLogged($client->clinic->code, 'Location', $poli, null, $payload, function () use ($client, $poli, $orgId, $payload) {
            $existing = $this->findIdByIdentifier(
                $client,
                'Location',
                "http://sys-ids.kemkes.go.id/location/{$orgId}",
                $poli->code
            );
            if ($existing) {
                $poli->update(['satusehat_location_id' => $existing]);

                return [$existing, ['resourceType' => 'Location', 'id' => $existing, '_deduplicated' => true]];
            }

            $res = $client->post('Location', $payload);
            $id = $this->requireId($res, 'Location');
            $poli->update(['satusehat_location_id' => $id]);

            return [$id, $res];
        });
    }

    // ── Tahap 6–7: kunjungan berantai (per klinik) ───────────────────────

    public function missingIds(Visit $visit): array
    {
        $visit->loadMissing([
            'patient' => fn ($q) => $q->withoutGlobalScope('clinic'),
            'poli' => fn ($q) => $q->withoutGlobalScope('clinic'),
        ]);
        $missing = [];

        if (empty($visit->patient?->satusehat_ihs_number)) {
            $missing[] = 'IHS Number pasien (NIK belum ada / belum ditemukan)';
        }
        if (empty($visit->poli?->satusehat_location_id)) {
            $missing[] = 'Location ID poli';
        }
        if (empty($visit->resolvePractitioner()?->satusehat_practitioner_id)) {
            $missing[] = 'Practitioner ID dokter';
        }

        return $missing;
    }

    /**
     * Kirim kunjungan sesuai tahap ($stage: arrived | inprogress | doctor | finish | all)
     * memakai token & Organization ID klinik tempat kunjungan berlangsung.
     *
     * @return array{status:string,synced:int,failed:int,missing?:array}
     */
    public function syncVisit(Visit $visit, string $stage = 'all'): array
    {
        $visit->loadMissing([
            'patient' => fn ($q) => $q->withoutGlobalScope('clinic'),
            'poli' => fn ($q) => $q->withoutGlobalScope('clinic'),
            'practitioner' => fn ($q) => $q->withoutGlobalScope('clinic'),
        ]);

        $c = ['synced' => 0, 'failed' => 0];
        $client = $this->clientFor($visit->klinik_id);

        if (! $client) {
            $visit->update(['satusehat_sync_status' => Visit::SYNC_SKIPPED, 'satusehat_sync_error' => null]);

            return ['status' => 'skipped'] + $c;
        }

        $orgId = (string) $client->organizationId();

        if ($stage === 'cancelled') {
            if (! $visit->satusehat_encounter_id) {
                $visit->update(['satusehat_sync_status' => Visit::SYNC_SKIPPED, 'satusehat_sync_error' => null]);

                return ['status' => 'skipped'] + $c;
            }

            $this->updateEncounter($client, $visit, $orgId, 'cancelled', $c);
            $failed = $c['failed'] > 0;
            $visit->update([
                'satusehat_sync_status' => $failed ? Visit::SYNC_FAILED : Visit::SYNC_SYNCED,
                'satusehat_synced_at' => $failed ? $visit->satusehat_synced_at : now(),
                'satusehat_sync_error' => $failed ? 'Gagal memperbarui status cancelled ke SATUSEHAT.' : null,
            ]);

            return ['status' => $failed ? 'failed' : 'synced'] + $c;
        }

        $this->fillMissingIds($visit);

        if ($missing = $this->missingIds($visit)) {
            $reason = 'Menunggu kelengkapan: '.implode(', ', $missing);
            $this->queuePending($visit, $orgId, $reason);
            $visit->update([
                'satusehat_sync_status' => Visit::SYNC_PENDING,
                'satusehat_sync_error' => $reason,
            ]);

            return ['status' => 'pending', 'missing' => $missing] + $c;
        }

        $stages = $stage === 'all' ? ['arrived', 'inprogress', 'doctor', 'finish'] : [$stage];

        foreach ($stages as $s) {
            if (! $this->ensureEncounter($client, $visit, $orgId, $c)) {
                $lastErr = SatuSehatSyncLog::withoutClinicScope()
                    ->where('local_type', Visit::class)->where('local_id', $visit->id)
                    ->where('status', 'failed')->latest('id')->value('error_message');
                $visit->update([
                    'satusehat_sync_status' => Visit::SYNC_FAILED,
                    'satusehat_sync_error' => $lastErr,
                ]);

                return ['status' => 'failed'] + $c;
            }

            match ($s) {
                'inprogress' => $this->stageInProgress($client, $visit, $orgId, $c),
                'doctor' => $this->stageDoctor($client, $visit, $orgId, $c),
                'finish' => $this->stageFinish($client, $visit, $orgId, $c),
                default => null,
            };
        }

        $failed = $c['failed'] > 0;
        $lastErr = $failed
            ? SatuSehatSyncLog::withoutClinicScope()
                ->where('local_type', Visit::class)->where('local_id', $visit->id)
                ->whereIn('status', ['failed', 'pending'])->latest('id')->value('error_message')
            : null;

        $visit->update([
            'satusehat_sync_status' => $failed ? Visit::SYNC_FAILED : Visit::SYNC_SYNCED,
            'satusehat_synced_at' => $failed ? $visit->satusehat_synced_at : now(),
            'satusehat_sync_error' => $lastErr,
        ]);

        return ['status' => $failed ? 'partial' : 'synced'] + $c;
    }

    public function retrySyncLog(SatuSehatSyncLog $log): SatuSehatSyncLog
    {
        if (! $this->clientFor($log->klinik_id)) {
            $log->update([
                'attempts' => $log->attempts + 1,
                'status' => 'failed',
                'error_message' => "SATUSEHAT klinik {$log->klinik_id} nonaktif atau kredensial belum lengkap.",
            ]);

            return $log->fresh();
        }

        $model = class_exists($log->local_type)
            ? $log->local_type::withoutGlobalScope('clinic')->find($log->local_id)
            : null;

        match (true) {
            $model instanceof Visit => $this->syncVisit($model),
            $model instanceof Patient => $this->lookupPatientIhs($model),
            $model instanceof Practitioner => $this->lookupPractitionerIhs($model),
            $model instanceof Poli => $this->syncLocation($model),
            default => $log->update(['status' => 'failed', 'error_message' => 'Data lokal sudah tidak ditemukan.']),
        };

        return $log->fresh();
    }

    private function clientFor(?string $klinikCode): ?SatusehatClient
    {
        if (empty($klinikCode)) {
            return null;
        }

        $clinic = Clinic::findByCode($klinikCode);

        return ($clinic && $clinic->isSatusehatEnabled()) ? SatusehatClient::forClinic($clinic) : null;
    }

    private function fillMissingIds(Visit $visit): void
    {
        if ($visit->patient && empty($visit->patient->satusehat_ihs_number)) {
            $this->lookupPatientIhs($visit->patient);
            $visit->patient->refresh();
        }

        if ($visit->poli && empty($visit->poli->satusehat_location_id)) {
            $this->syncLocation($visit->poli);
            $visit->poli->refresh();
        }

        $doctor = $visit->resolvePractitioner();
        if ($doctor && empty($doctor->satusehat_practitioner_id) && ! empty($doctor->nik)) {
            $this->lookupPractitionerIhs($doctor);
            $doctor->refresh();
        }
    }

    private function ensureEncounter(SatusehatClient $client, Visit $visit, string $orgId, array &$c): ?string
    {
        if ($visit->satusehat_encounter_id) {
            return $visit->satusehat_encounter_id;
        }

        $payload = $this->buildEncounterPayload($visit, $orgId, 'arrived');
        $id = $this->runLogged($client->clinic->code, 'Encounter', $visit, 'Encounter:arrived', $payload, function () use ($client, $visit, $orgId, $payload) {
            $existing = $this->findIdByIdentifier(
                $client,
                'Encounter',
                "http://sys-ids.kemkes.go.id/encounter/{$orgId}",
                $visit->visit_number
            );
            if ($existing) {
                $visit->update(['satusehat_encounter_id' => $existing]);

                return [$existing, ['resourceType' => 'Encounter', 'id' => $existing, '_deduplicated' => true]];
            }

            $res = $client->post('Encounter', $payload);
            $id = $this->requireId($res, 'Encounter');
            $visit->update(['satusehat_encounter_id' => $id]);

            return [$id, $res];
        });

        $id ? $c['synced']++ : $c['failed']++;

        return $id;
    }

    private function updateEncounter(SatusehatClient $client, Visit $visit, string $orgId, string $status, array &$c, array $conditionIds = []): void
    {
        $payload = $this->buildEncounterPayload($visit, $orgId, $status, $conditionIds);

        $this->sendOnce($client, 'Encounter', $visit, "Encounter:{$status}", $payload, $c, 'put', "Encounter/{$visit->satusehat_encounter_id}");
    }

    private function stageInProgress(SatusehatClient $client, Visit $visit, string $orgId, array &$c): void
    {
        $assessment = $visit->assessment_data;
        if (empty($assessment['vital_signs']) || ($assessment['is_draft'] ?? false)) {
            return;
        }

        $this->updateEncounter($client, $visit, $orgId, 'in-progress', $c);

        foreach ($this->buildObservationPayloads($visit) as $key => $payload) {
            $this->sendOnce($client, 'Observation', $visit, $key, $payload, $c);
        }

        $allergy = trim((string) ($assessment['riwayat_alergi'] ?? ''));
        if ($allergy !== '' && ! in_array(strtolower($allergy), ['-', 'tidak ada', 'none'], true)) {
            $this->sendOnce($client, 'AllergyIntolerance', $visit, 'AllergyIntolerance:0', $this->buildAllergyPayload($visit, $orgId, $allergy), $c);
        }
    }

    private function stageDoctor(SatusehatClient $client, Visit $visit, string $orgId, array &$c): void
    {
        if (! $this->doctorFinished($visit)) {
            return;
        }

        foreach ($this->buildConditionPayloads($visit) as $key => $payload) {
            $this->sendOnce($client, 'Condition', $visit, $key, $payload, $c);
        }

        if ($impression = $this->buildClinicalImpressionPayload($visit, $orgId)) {
            $this->sendOnce($client, 'ClinicalImpression', $visit, 'ClinicalImpression:soap', $impression, $c);
        }

        foreach ($this->buildProcedurePayloads($visit) as $key => $payload) {
            $this->sendOnce($client, 'Procedure', $visit, $key, $payload, $c);
        }

        foreach ($visit->prescriptions as $i => $rx) {
            if (trim((string) ($rx['medicine_name'] ?? '')) === '') {
                continue;
            }

            if (trim((string) ($rx['kfa_code'] ?? '')) === '') {
                $this->queuePending($visit, $orgId, "Obat '{$rx['medicine_name']}' belum memiliki kode KFA.", "Medication:{$i}", 'Medication');
                $c['failed']++;

                continue;
            }

            $medId = $this->sendOnce($client, 'Medication', $visit, "Medication:{$i}", $this->buildMedicationPayload($visit, $orgId, $rx), $c);
            if ($medId) {
                $this->sendOnce($client, 'MedicationRequest', $visit, "MedicationRequest:{$i}", $this->buildMedicationRequestPayload($visit, $orgId, $i, $rx, $medId), $c);
            }
        }
    }

    private function stageFinish(SatusehatClient $client, Visit $visit, string $orgId, array &$c): void
    {
        if (! $this->doctorFinished($visit)) {
            return;
        }

        $hasRx = collect($visit->prescriptions)->contains(fn ($rx) => trim((string) ($rx['medicine_name'] ?? '')) !== '');
        if ($hasRx && ! $visit->medication_dispensed_at) {
            return;
        }

        foreach ($visit->prescriptions as $i => $rx) {
            $medId = $this->syncedId($visit, 'Medication', "Medication:{$i}");
            $reqId = $this->syncedId($visit, 'MedicationRequest', "MedicationRequest:{$i}");
            if ($medId && $reqId) {
                $this->sendOnce($client, 'MedicationDispense', $visit, "MedicationDispense:{$i}", $this->buildMedicationDispensePayload($visit, $orgId, $rx, $medId, $reqId), $c);
            }
        }

        $conditionIds = SatuSehatSyncLog::withoutClinicScope()
            ->where('klinik_id', $visit->klinik_id)
            ->where('resource_type', 'Condition')
            ->where('local_type', Visit::class)
            ->where('local_id', $visit->id)
            ->where('status', 'synced')
            ->orderBy('id')
            ->pluck('satusehat_id')
            ->all();

        $this->updateEncounter($client, $visit, $orgId, 'finished', $c, $conditionIds);
    }

    private function doctorFinished(Visit $visit): bool
    {
        $exam = $visit->doctor_examination;

        return ! empty($exam) && ! ($exam['is_draft'] ?? false);
    }

    // ── FHIR R4 Payload Builders (Kemenkes SATUSEHAT Standard) ───────────

    public function buildLocationPayload(Poli $poli, string $orgId): array
    {
        return [
            'resourceType' => 'Location',
            'identifier' => [[
                'system' => "http://sys-ids.kemkes.go.id/location/{$orgId}",
                'value' => $poli->code,
            ]],
            'status' => $poli->is_active ? 'active' : 'inactive',
            'name' => $poli->name,
            'mode' => 'instance',
            'physicalType' => [
                'coding' => [[
                    'system' => 'http://terminology.hl7.org/CodeSystem/location-physical-type',
                    'code' => 'ro',
                    'display' => 'Room',
                ]],
            ],
            'managingOrganization' => [
                'reference' => "Organization/{$orgId}",
            ],
        ];
    }

    public function buildEncounterPayload(Visit $visit, string $orgId, ?string $fhirStatus = null, array $conditionIds = []): array
    {
        $fhirStatus ??= match ($visit->status) {
            'completed' => 'finished',
            'in_progress' => 'in-progress',
            'cancelled' => 'cancelled',
            default => 'arrived',
        };

        $start = $this->fhirDateTime($visit->created_at);
        $now = $this->fhirDateTime();

        $history = match ($fhirStatus) {
            'in-progress' => [
                ['status' => 'arrived', 'period' => ['start' => $start, 'end' => $now]],
                ['status' => 'in-progress', 'period' => ['start' => $now]],
            ],
            'finished' => [
                ['status' => 'arrived', 'period' => ['start' => $start, 'end' => $start]],
                ['status' => 'in-progress', 'period' => ['start' => $start, 'end' => $now]],
                ['status' => 'finished', 'period' => ['start' => $now, 'end' => $now]],
            ],
            'cancelled' => [
                ['status' => 'arrived', 'period' => ['start' => $start, 'end' => $now]],
                ['status' => 'cancelled', 'period' => ['start' => $now, 'end' => $now]],
            ],
            default => [['status' => $fhirStatus, 'period' => ['start' => $start]]],
        };

        $payload = [
            'resourceType' => 'Encounter',
            'identifier' => [[
                'system' => "http://sys-ids.kemkes.go.id/encounter/{$orgId}",
                'value' => $visit->visit_number,
            ]],
            'status' => $fhirStatus,
            'class' => [
                'system' => 'http://terminology.hl7.org/CodeSystem/v3-ActCode',
                'code' => 'AMB',
                'display' => 'ambulatory',
            ],
            'subject' => [
                'reference' => 'Patient/'.($visit->patient?->satusehat_ihs_number ?? 'PENDING'),
                'display' => $visit->patient?->name ?? '-',
            ],
            'period' => in_array($fhirStatus, ['finished', 'cancelled'], true)
                ? ['start' => $start, 'end' => $now]
                : ['start' => $start],
            'statusHistory' => $history,
            'serviceProvider' => [
                'reference' => "Organization/{$orgId}",
            ],
        ];

        if ($visit->satusehat_encounter_id) {
            $payload['id'] = $visit->satusehat_encounter_id;
        }

        if ($practitioner = $this->practitionerRef($visit)) {
            $payload['participant'] = [[
                'type' => [[
                    'coding' => [[
                        'system' => 'http://terminology.hl7.org/CodeSystem/v3-ParticipationType',
                        'code' => 'ATND',
                        'display' => 'attender',
                    ]],
                ]],
                'individual' => $practitioner,
            ]];
        }

        if ($visit->poli?->satusehat_location_id) {
            $payload['location'] = [[
                'location' => [
                    'reference' => 'Location/'.$visit->poli->satusehat_location_id,
                    'display' => $visit->poli->name,
                ],
            ]];
        }

        if ($fhirStatus === 'finished' && $conditionIds) {
            $payload['diagnosis'] = collect($conditionIds)->values()->map(fn ($id, $i) => [
                'condition' => ['reference' => "Condition/{$id}"],
                'use' => ['coding' => [[
                    'system' => 'http://terminology.hl7.org/CodeSystem/diagnosis-role',
                    'code' => 'DD',
                    'display' => 'Discharge diagnosis',
                ]]],
                'rank' => $i + 1,
            ])->all();
        }

        return $payload;
    }

    public function buildAllergyPayload(Visit $visit, string $orgId, string $allergyText): array
    {
        return array_filter([
            'resourceType' => 'AllergyIntolerance',
            'identifier' => $orgId === '' ? null : [[
                'system' => "http://sys-ids.kemkes.go.id/allergy/{$orgId}",
                'use' => 'official',
                'value' => $visit->visit_number.'-ALG-1',
            ]],
            'clinicalStatus' => [
                'coding' => [[
                    'system' => 'http://terminology.hl7.org/CodeSystem/allergyintolerance-clinical',
                    'code' => 'active',
                    'display' => 'Active',
                ]],
            ],
            'verificationStatus' => [
                'coding' => [[
                    'system' => 'http://terminology.hl7.org/CodeSystem/allergyintolerance-verification',
                    'code' => 'confirmed',
                    'display' => 'Confirmed',
                ]],
            ],
            'category' => ['medication'],
            'code' => ['text' => $allergyText],
            'patient' => [
                'reference' => 'Patient/'.($visit->patient?->satusehat_ihs_number ?? 'PENDING'),
                'display' => $visit->patient?->name ?? '-',
            ],
            'encounter' => ['reference' => 'Encounter/'.($visit->satusehat_encounter_id ?? 'PENDING')],
            'recordedDate' => $this->fhirDateTime($visit->assessment_data['recorded_at'] ?? $visit->updated_at),
            'recorder' => $this->practitionerRef($visit),
        ]);
    }

    public function buildClinicalImpressionPayload(Visit $visit, string $orgId): ?array
    {
        $exam = $visit->doctor_examination;
        $soap = $exam['soap'] ?? [];
        $summary = trim((string) ($soap['assessment'] ?? ''));
        $description = trim(implode("\n", array_filter([
            ! empty($soap['subjective']) ? 'S: '.$soap['subjective'] : null,
            ! empty($soap['objective']) ? 'O: '.$soap['objective'] : null,
            ! empty($soap['plan']) ? 'P: '.$soap['plan'] : null,
        ])));

        if ($summary === '' && $description === '') {
            return null;
        }

        return array_filter([
            'resourceType' => 'ClinicalImpression',
            'identifier' => $orgId === '' ? null : [[
                'system' => "http://sys-ids.kemkes.go.id/clinicalimpression/{$orgId}",
                'use' => 'official',
                'value' => $visit->visit_number.'-CI-1',
            ]],
            'status' => 'completed',
            'description' => $description !== '' ? $description : null,
            'subject' => [
                'reference' => 'Patient/'.($visit->patient?->satusehat_ihs_number ?? 'PENDING'),
                'display' => $visit->patient?->name ?? '-',
            ],
            'encounter' => ['reference' => 'Encounter/'.($visit->satusehat_encounter_id ?? 'PENDING')],
            'effectiveDateTime' => $this->fhirDateTime($exam['examined_at'] ?? $visit->updated_at),
            'date' => $this->fhirDateTime($exam['examined_at'] ?? $visit->updated_at),
            'assessor' => $this->practitionerRef($visit),
            'summary' => $summary !== '' ? $summary : null,
        ]);
    }

    /** @return array<string,array> */
    public function buildConditionPayloads(Visit $visit): array
    {
        $patientRef = 'Patient/'.($visit->patient?->satusehat_ihs_number ?? 'PENDING');
        $encounterRef = 'Encounter/'.($visit->satusehat_encounter_id ?? 'PENDING');
        $orgId = (string) ($visit->clinic?->satusehat_organization_id ?? '');
        $recorded = $this->fhirDateTime($visit->doctor_examination['examined_at'] ?? $visit->updated_at);
        $recorder = $this->practitionerRef($visit);
        $payloads = [];

        foreach ($visit->diagnoses as $diag) {
            if (empty($diag['code'])) {
                continue;
            }

            $payloads["Condition:{$diag['code']}"] = array_filter([
                'resourceType' => 'Condition',
                'identifier' => $orgId === '' ? null : [[
                    'system' => "http://sys-ids.kemkes.go.id/condition/{$orgId}",
                    'value' => $visit->visit_number.'-'.$diag['code'],
                ]],
                'clinicalStatus' => [
                    'coding' => [[
                        'system' => 'http://terminology.hl7.org/CodeSystem/condition-clinical',
                        'code' => 'active',
                        'display' => 'Active',
                    ]],
                ],
                'category' => [[
                    'coding' => [[
                        'system' => 'http://terminology.hl7.org/CodeSystem/condition-category',
                        'code' => 'encounter-diagnosis',
                        'display' => 'Encounter Diagnosis',
                    ]],
                ]],
                'code' => [
                    'coding' => [[
                        'system' => 'http://hl7.org/fhir/sid/icd-10',
                        'code' => $diag['code'],
                        'display' => $diag['name'] ?: $diag['code'],
                    ]],
                ],
                'subject' => [
                    'reference' => $patientRef,
                    'display' => $visit->patient?->name ?? '-',
                ],
                'encounter' => ['reference' => $encounterRef],
                'recordedDate' => $recorded,
                'recorder' => $recorder,
            ]);
        }

        return $payloads;
    }

    /** @return array<string,array> */
    public function buildObservationPayloads(Visit $visit): array
    {
        $assessment = $visit->assessment_data;
        $vitals = $assessment['vital_signs'] ?? [];
        $patientRef = 'Patient/'.($visit->patient?->satusehat_ihs_number ?? 'PENDING');
        $encounterRef = 'Encounter/'.($visit->satusehat_encounter_id ?? 'PENDING');
        $effectiveAt = $this->fhirDateTime($assessment['recorded_at'] ?? $visit->updated_at);
        $performer = $this->practitionerRef($visit);

        $payloads = [];

        foreach (self::VITAL_LOINC as $key => $loinc) {
            if (! isset($vitals[$key]) || $vitals[$key] === '' || ! is_numeric($vitals[$key])) {
                continue;
            }

            $payloads["Observation:{$loinc['code']}"] = array_filter([
                'resourceType' => 'Observation',
                'status' => 'final',
                'category' => [[
                    'coding' => [[
                        'system' => 'http://terminology.hl7.org/CodeSystem/observation-category',
                        'code' => 'vital-signs',
                        'display' => 'Vital Signs',
                    ]],
                ]],
                'code' => [
                    'coding' => [[
                        'system' => 'http://loinc.org',
                        'code' => $loinc['code'],
                        'display' => $loinc['display'],
                    ]],
                ],
                'subject' => ['reference' => $patientRef],
                'encounter' => ['reference' => $encounterRef],
                'effectiveDateTime' => $effectiveAt,
                'issued' => $this->fhirInstant($assessment['recorded_at'] ?? $visit->updated_at),
                'performer' => $performer ? [$performer] : null,
                'valueQuantity' => [
                    'value' => (float) $vitals[$key],
                    'unit' => $loinc['unit'],
                    'system' => 'http://unitsofmeasure.org',
                    'code' => $loinc['ucum'] ?? $loinc['unit'],
                ],
            ]);
        }

        return $payloads;
    }

    /** @return array<string,array> */
    public function buildProcedurePayloads(Visit $visit): array
    {
        $patientRef = 'Patient/'.($visit->patient?->satusehat_ihs_number ?? 'PENDING');
        $encounterRef = 'Encounter/'.($visit->satusehat_encounter_id ?? 'PENDING');
        $at = $this->fhirDateTime($visit->doctor_examination['examined_at'] ?? null);
        $performer = $this->practitionerRef($visit);
        $payloads = [];

        foreach ($visit->actions as $i => $action) {
            $name = trim((string) ($action['name'] ?? ''));
            if ($name === '') {
                continue;
            }

            $code = ['text' => $name];
            if (! empty($action['code'])) {
                $code['coding'] = [[
                    'system' => 'http://hl7.org/fhir/sid/icd-9-cm',
                    'code' => $action['code'],
                    'display' => $name,
                ]];
            }

            $payload = [
                'resourceType' => 'Procedure',
                'status' => 'completed',
                'category' => ['text' => 'Tindakan medis'],
                'code' => $code,
                'subject' => ['reference' => $patientRef, 'display' => $visit->patient?->name ?? '-'],
                'encounter' => ['reference' => $encounterRef],
                'performedPeriod' => ['start' => $at, 'end' => $at],
            ];

            if ($performer) {
                $payload['performer'] = [['actor' => $performer]];
            }

            if (! empty($action['notes'])) {
                $payload['note'] = [['text' => $action['notes']]];
            }

            $payloads["Procedure:{$i}"] = $payload;
        }

        return $payloads;
    }

    public function buildMedicationPayload(Visit $visit, string $orgId, array $rx): array
    {
        return [
            'resourceType' => 'Medication',
            'identifier' => [[
                'system' => "http://sys-ids.kemkes.go.id/medication/{$orgId}",
                'use' => 'official',
                'value' => $visit->visit_number.'-'.$rx['kfa_code'],
            ]],
            'code' => ['coding' => [[
                'system' => 'http://sys-ids.kemkes.go.id/kfa',
                'code' => $rx['kfa_code'],
                'display' => $rx['medicine_name'],
            ]]],
            'status' => 'active',
            'extension' => [[
                'url' => 'https://fhir.kemkes.go.id/r4/StructureDefinition/MedicationType',
                'valueCodeableConcept' => [
                    'coding' => [[
                        'system' => 'http://terminology.kemkes.go.id/CodeSystem/medication-type',
                        'code' => 'NC',
                        'display' => 'Non-compound',
                    ]],
                ],
            ]],
        ];
    }

    public function buildMedicationRequestPayload(Visit $visit, string $orgId, int $idx, array $rx, string $medicationId): array
    {
        $dosageText = trim(implode(' ', array_filter([
            $rx['dose'] ?? '',
            $rx['frequency'] ?? '',
            $rx['instruction'] ?? '',
        ])));

        $payload = [
            'resourceType' => 'MedicationRequest',
            'identifier' => [[
                'system' => "http://sys-ids.kemkes.go.id/prescription/{$orgId}",
                'use' => 'official',
                'value' => $visit->visit_number.'-RX'.($idx + 1),
            ]],
            'status' => 'active',
            'intent' => 'order',
            'category' => [[
                'coding' => [[
                    'system' => 'http://terminology.hl7.org/CodeSystem/medicationrequest-category',
                    'code' => 'outpatient',
                    'display' => 'Outpatient',
                ]],
            ]],
            'medicationReference' => ['reference' => "Medication/{$medicationId}", 'display' => $rx['medicine_name']],
            'subject' => [
                'reference' => 'Patient/'.($visit->patient?->satusehat_ihs_number ?? 'PENDING'),
                'display' => $visit->patient?->name ?? '-',
            ],
            'encounter' => ['reference' => 'Encounter/'.($visit->satusehat_encounter_id ?? 'PENDING')],
            'authoredOn' => $this->fhirDateTime(),
            'dosageInstruction' => [['text' => $dosageText !== '' ? $dosageText : 'Sesuai petunjuk dokter']],
            'dispenseRequest' => [
                'quantity' => ['value' => max(1, (int) ($rx['quantity'] ?? 1))],
            ],
        ];

        if ($requester = $this->practitionerRef($visit)) {
            $payload['requester'] = $requester;
        }

        return $payload;
    }

    public function buildMedicationDispensePayload(Visit $visit, string $orgId, array $rx, string $medicationId, string $requestId): array
    {
        $handedOver = $this->fhirDateTime($visit->medication_dispensed_at);

        $payload = [
            'resourceType' => 'MedicationDispense',
            'identifier' => [[
                'system' => "http://sys-ids.kemkes.go.id/prescription/{$orgId}",
                'use' => 'official',
                'value' => $visit->visit_number.'-DISP-'.$rx['kfa_code'],
            ]],
            'status' => 'completed',
            'category' => ['coding' => [[
                'system' => 'http://terminology.hl7.org/fhir/CodeSystem/medicationdispense-category',
                'code' => 'outpatient',
                'display' => 'Outpatient',
            ]]],
            'medicationReference' => ['reference' => "Medication/{$medicationId}", 'display' => $rx['medicine_name']],
            'subject' => [
                'reference' => 'Patient/'.($visit->patient?->satusehat_ihs_number ?? 'PENDING'),
                'display' => $visit->patient?->name ?? '-',
            ],
            'context' => ['reference' => 'Encounter/'.($visit->satusehat_encounter_id ?? 'PENDING')],
            'authorizingPrescription' => [['reference' => "MedicationRequest/{$requestId}"]],
            'quantity' => ['value' => max(1, (int) ($rx['quantity'] ?? 1))],
            'whenHandedOver' => $handedOver,
        ];

        if ($visit->poli?->satusehat_location_id) {
            $payload['location'] = ['reference' => 'Location/'.$visit->poli->satusehat_location_id];
        }

        if ($performer = $this->practitionerRef($visit)) {
            $payload['performer'] = [['actor' => $performer]];
        }

        return $payload;
    }

    // ── Internals ────────────────────────────────────────────────────────

    private function sendOnce(SatusehatClient $client, string $type, Visit $visit, string $key, array $payload, array &$c, string $method = 'post', ?string $path = null): ?string
    {
        if ($done = $this->syncedId($visit, $type, $key)) {
            return $done;
        }

        $id = $this->runLogged($client->clinic->code, $type, $visit, $key, $payload, function () use ($client, $type, $payload, $method, $path) {
            $res = $client->{$method}($path ?? $type, $payload);

            return [$this->requireId($res, $type), $res];
        });

        $id ? $c['synced']++ : $c['failed']++;

        return $id;
    }

    private function syncedId(Visit $visit, string $type, string $key): ?string
    {
        return SatuSehatSyncLog::withoutClinicScope()
            ->where([
                'klinik_id' => $visit->klinik_id,
                'resource_type' => $type,
                'local_type' => Visit::class,
                'local_id' => $visit->id,
                'dedupe_key' => $key,
                'status' => 'synced',
            ])
            ->value('satusehat_id');
    }

    private function runLogged(string $klinikId, string $resourceType, object $local, ?string $key, array $payload, callable $fn): ?string
    {
        $log = SatuSehatSyncLog::withoutClinicScope()
            ->where([
                'klinik_id' => $klinikId,
                'resource_type' => $resourceType,
                'local_type' => get_class($local),
                'local_id' => $local->getKey(),
                'dedupe_key' => $key,
            ])
            ->where('status', '!=', 'synced')
            ->first();

        if ($log) {
            $log->update(['status' => 'pending', 'attempts' => $log->attempts + 1, 'payload' => $payload]);
        } else {
            $log = SatuSehatSyncLog::create([
                'klinik_id' => $klinikId,
                'resource_type' => $resourceType,
                'local_type' => get_class($local),
                'local_id' => $local->getKey(),
                'dedupe_key' => $key,
                'status' => 'pending',
                'attempts' => 1,
                'payload' => $payload,
            ]);
        }

        try {
            [$id, $res] = $fn();
            $log->update([
                'satusehat_id' => $id,
                'status' => $id ? 'synced' : 'failed',
                'response' => $res,
                'error_message' => $id ? null : "Resource {$resourceType} tidak ditemukan pada respons SATUSEHAT.",
                'synced_at' => $id ? now() : null,
            ]);

            return $id;
        } catch (\Throwable $e) {
            $log->update([
                'status' => 'failed',
                'error_message' => $e->getMessage(),
            ]);

            return null;
        }
    }

    private function queuePending(Visit $visit, string $orgId, string $reason, string $key = 'Encounter:arrived', string $type = 'Encounter'): SatuSehatSyncLog
    {
        $existing = SatuSehatSyncLog::withoutClinicScope()
            ->where([
                'klinik_id' => $visit->klinik_id,
                'resource_type' => $type,
                'local_type' => Visit::class,
                'local_id' => $visit->id,
                'dedupe_key' => $key,
                'status' => 'pending',
            ])
            ->first();

        $attrs = [
            'payload' => $type === 'Encounter' ? $this->buildEncounterPayload($visit, $orgId, 'arrived') : null,
            'error_message' => $reason,
        ];

        if ($existing) {
            $existing->update($attrs);

            return $existing;
        }

        return SatuSehatSyncLog::create([
            'klinik_id' => $visit->klinik_id,
            'resource_type' => $type,
            'local_type' => Visit::class,
            'local_id' => $visit->id,
            'dedupe_key' => $key,
            'status' => 'pending',
            ...$attrs,
        ]);
    }

    private function practitionerRef(Visit $visit): ?array
    {
        $practitioner = $visit->resolvePractitioner();
        if (! $practitioner?->satusehat_practitioner_id) {
            return null;
        }

        return [
            'reference' => 'Practitioner/'.$practitioner->satusehat_practitioner_id,
            'display' => $practitioner->name,
        ];
    }

    private function findIdByIdentifier(SatusehatClient $client, string $resource, string $system, string $value): ?string
    {
        try {
            $res = $client->get($resource, ['identifier' => $system.'|'.$value]);
        } catch (SatusehatException $e) {
            if ($e->statusCode === 401 || $e->statusCode >= 500 || str_contains($e->getMessage(), 'Access Token')) {
                throw $e;
            }

            return null;
        } catch (\Throwable) {
            return null;
        }

        if (($res['resourceType'] ?? null) !== 'Bundle') {
            return null;
        }

        $id = $res['entry'][0]['resource']['id'] ?? null;

        return $id ? (string) $id : null;
    }

    /** SATUSEHAT meminta dateTime dalam UTC +00:00. */
    private function fhirDateTime(\DateTimeInterface|string|null $value = null): string
    {
        $dt = $value ? Carbon::parse($value) : now();

        return $dt->copy()->utc()->format('Y-m-d\TH:i:sP');
    }

    private function fhirInstant(\DateTimeInterface|string|null $value = null): string
    {
        $dt = $value ? Carbon::parse($value) : now();

        return $dt->copy()->utc()->format('Y-m-d\TH:i:s.000P');
    }

    private function requireId(array $response, string $resourceType): string
    {
        if (empty($response['id'])) {
            throw new SatusehatException("Respons {$resourceType} SATUSEHAT tidak mengandung ID.");
        }

        return (string) $response['id'];
    }
}
