<?php

namespace App\Jobs;

use App\Models\Clinic;
use App\Models\Patient;
use App\Models\Poli;
use App\Models\Practitioner;
use App\Models\SatuSehatSyncLog;
use App\Models\User;
use App\Models\Visit;
use App\Services\Satusehat\SatuSehatSyncService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Job latar belakang untuk seluruh pengiriman SATUSEHAT per klinik.
 */
class SyncSatuSehat implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 120;

    public function __construct(
        public string $type,          // visit | patient | practitioner | poli | log
        public int $id,
        public ?string $stage = null, // visit: arrived|inprogress|doctor|finish|all
        public ?string $klinikId = null,
    ) {}

    /**
     * Dispatch aman ke queue latar belakang memakai status SATUSEHAT milik klinik terkait.
     * Jika $requireConnected = true (Tahap 5 otomatis), hanya jalan saat status klinik sudah Terhubung.
     */
    public static function send(string $type, int $id, ?string $stage = null, ?string $klinikId = null, bool $requireConnected = false): void
    {
        try {
            $code = $klinikId ?: User::activeClinicCode();
            $clinic = Clinic::findByCode($code);

            if (! $clinic || ! $clinic->isSatusehatEnabled()) {
                return;
            }

            if ($requireConnected && ! $clinic->isSatusehatConnected()) {
                return;
            }

            static::dispatch($type, $id, $stage, $clinic->code)->afterCommit();
        } catch (\Throwable $e) {
            Log::warning('SATUSEHAT dispatch gagal: '.$e->getMessage());
        }
    }

    public function handle(SatuSehatSyncService $service): void
    {
        match ($this->type) {
            'visit' => ($v = Visit::withoutClinicScope()->find($this->id)) ? $service->syncVisit($v, $this->stage ?? 'all') : null,
            'patient' => ($p = Patient::withoutClinicScope()->find($this->id)) ? $service->lookupPatientIhs($p) : null,
            'practitioner' => ($p = Practitioner::withoutClinicScope()->find($this->id)) ? $service->lookupPractitionerIhs($p) : null,
            'poli' => ($p = Poli::withoutClinicScope()->find($this->id)) ? $service->syncLocation($p) : null,
            'log' => ($l = SatuSehatSyncLog::withoutClinicScope()->find($this->id)) ? $service->retrySyncLog($l) : null,
            default => null,
        };
    }
}
