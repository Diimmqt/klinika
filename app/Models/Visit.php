<?php

namespace App\Models;

use App\Models\Concerns\BelongsToClinic;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;

class Visit extends Model
{
    use BelongsToClinic, HasFactory;

    public const SYNC_PENDING = 'pending';

    public const SYNC_SYNCED = 'synced';

    public const SYNC_FAILED = 'failed';

    public const SYNC_SKIPPED = 'skipped';

    protected $table = 'visits';

    protected $fillable = [
        'klinik_id',
        'visit_number',
        'patient_id',
        'poli_id',
        'practitioner_id',
        'visit_date',
        'status',
        'satusehat_encounter_id',
        'medication_dispensed_at',
        'complaint',
        'satusehat_sync_status',
        'satusehat_synced_at',
        'satusehat_sync_error',
        'satusehat_meta',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'visit_date' => 'date',
            'medication_dispensed_at' => 'datetime',
            'satusehat_synced_at' => 'datetime',
            'satusehat_meta' => 'array',
        ];
    }

    /** Dokter penanggung jawab milik klinik kunjungan ini. */
    public function resolvePractitioner(): ?Practitioner
    {
        if ($this->practitioner) {
            return $this->practitioner;
        }

        $doctor = Practitioner::withoutClinicScope()
            ->where('klinik_id', $this->klinik_id)
            ->where('is_active', true)
            ->where('practitioner_type', 'dokter')
            ->whereNotNull('satusehat_practitioner_id')
            ->whereHas('polis', fn ($q) => $q->withoutGlobalScope('clinic')->where('polis.id', $this->poli_id))
            ->first();

        if ($doctor) {
            $this->update(['practitioner_id' => $doctor->id]);
            $this->setRelation('practitioner', $doctor);
        }

        return $doctor;
    }

    /** Status SATUSEHAT kunjungan ini berdasarkan mode klinik tempat kunjungan berlangsung. */
    public function getSatusehatStateAttribute(): ?string
    {
        $service = app(\App\Services\Satusehat\SatuSehatSyncService::class);
        $clinic = $this->clinic ?? Clinic::findByCode((string) $this->klinik_id);

        if (! $clinic || ! $clinic->isSatusehatEnabled()) {
            return null;
        }

        if ($this->satusehat_encounter_id) {
            return 'Terkirim';
        }

        return $service->missingIds($this) ? 'Menunggu Kelengkapan ID/NIK' : 'Menunggu Pengiriman';
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function poli(): BelongsTo
    {
        return $this->belongsTo(Poli::class);
    }

    public function queue(): HasOne
    {
        return $this->hasOne(Queue::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function practitioner(): BelongsTo
    {
        return $this->belongsTo(Practitioner::class);
    }

    /**
     * Decode complaint payload, supporting both legacy raw text and structured clinical JSON.
     */
    public function getClinicalPayloadAttribute(): array
    {
        if (empty($this->complaint)) {
            return [];
        }

        $decoded = json_decode($this->complaint, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            return $decoded;
        }

        return ['keluhan_utama' => $this->complaint];
    }

    /**
     * Data pemeriksaan awal dan tanda vital perawat.
     */
    public function getAssessmentDataAttribute(): array
    {
        $payload = $this->clinical_payload;

        // Mendukung format payload baru (bersarang) atau format perawat sebelumnya
        if (isset($payload['nurse_assessment']) && is_array($payload['nurse_assessment'])) {
            return $payload['nurse_assessment'];
        }

        return $payload;
    }

    /**
     * Data pemeriksaan medis dokter (SOAP, Diagnosis, Tindakan, Resep).
     */
    public function getDoctorExaminationAttribute(): array
    {
        $payload = $this->clinical_payload;

        return $payload['doctor_examination'] ?? [];
    }

    /**
     * Catatan SOAP dokter.
     */
    public function getSoapAttribute(): array
    {
        return $this->doctor_examination['soap'] ?? [
            'subjective' => '',
            'objective' => '',
            'assessment' => '',
            'plan' => '',
        ];
    }

    /**
     * Daftar diagnosis dokter (kode ICD-10).
     */
    public function getDiagnosesAttribute(): array
    {
        return $this->doctor_examination['diagnosis'] ?? [];
    }

    /**
     * Tindakan medis dokter.
     */
    public function getActionsAttribute(): array
    {
        return $this->doctor_examination['actions'] ?? [];
    }

    /**
     * Resep obat dokter.
     */
    public function getPrescriptionsAttribute(): array
    {
        return $this->doctor_examination['prescriptions'] ?? [];
    }

    public function getCleanComplaintAttribute(): string
    {
        if (empty($this->complaint)) {
            return '';
        }

        $decoded = json_decode((string) $this->complaint, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            return trim((string) (
                $this->assessment_data['keluhan_utama']
                ?? $this->doctor_examination['soap']['subjective']
                ?? ''
            ));
        }

        return trim((string) $this->complaint);
    }

    public function getRxNumberAttribute(): string
    {
        if (preg_match('/(\d{8}-\d+)$/', (string) $this->visit_number, $m)) {
            return 'RX-' . $m[1];
        }

        return 'RX-' . str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
    }

    public function getPharmacyDataAttribute(): array
    {
        return $this->clinical_payload['pharmacy'] ?? [];
    }

    public function getPharmacyStatusAttribute(): string
    {
        if ($this->medication_dispensed_at) {
            return 'Diserahkan';
        }

        return match ($this->pharmacy_data['status'] ?? '') {
            'diracik' => 'Diracik',
            'siap_diserahkan' => 'Siap diserahkan',
            'diserahkan' => 'Diserahkan',
            default => 'Menunggu verifikasi',
        };
    }

    public function invoice(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Invoice::class);
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'registered' => 'Terdaftar',
            'in_progress' => 'Sedang Dilayani',
            'completed' => 'Selesai',
            'cancelled' => 'Dibatalkan',
            default => ucfirst($this->status),
        };
    }

    public function getSatusehatSyncLabelAttribute(): string
    {
        return match ($this->satusehat_sync_status) {
            self::SYNC_SYNCED => 'Terkirim',
            self::SYNC_FAILED => 'Gagal Kirim',
            self::SYNC_SKIPPED => 'Lokal (Dilewati)',
            default => 'Menunggu Sinkronisasi',
        };
    }

    /**
     * Generate nomor kunjungan atomic menggunakan tabel number_sequences.
     */
    public static function generateVisitNumber(): string
    {
        return DB::transaction(function () {
            $periodKey = date('Ymd');

            $sequence = DB::table('number_sequences')
                ->where('sequence_name', 'visit')
                ->where('period_key', $periodKey)
                ->lockForUpdate()
                ->first();

            if (! $sequence) {
                $nextNumber = 1;
                DB::table('number_sequences')->insert([
                    'sequence_name' => 'visit',
                    'period_key' => $periodKey,
                    'last_number' => $nextNumber,
                    'updated_at' => now(),
                ]);
            } else {
                $nextNumber = $sequence->last_number + 1;
                DB::table('number_sequences')
                    ->where('id', $sequence->id)
                    ->update([
                        'last_number' => $nextNumber,
                        'updated_at' => now(),
                    ]);
            }

            return sprintf('VISIT-%s-%04d', $periodKey, $nextNumber);
        });
    }
}
