<?php

use App\Models\ClinicService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('clinic_services')) {
            Schema::create('clinic_services', function (Blueprint $table) {
                $table->id();
                $table->string('klinik_id', 30)->index();
                $table->string('code', 30);
                $table->string('name', 150);
                $table->string('category', 50)->default('Tindakan Medis');
                $table->string('icd9_code', 20)->nullable();
                $table->unsignedBigInteger('price')->default(0);
                $table->string('description', 255)->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->unique(['klinik_id', 'code'], 'clinic_services_klinik_code_unique');
            });
        }

        $clinicCodes = Schema::hasTable('clinics')
            ? DB::table('clinics')->pluck('code')->all()
            : [];

        if ($clinicCodes === []) {
            $clinicCodes = ['KSS-01', 'KBS-02', 'KMU-03'];
        }

        foreach ($clinicCodes as $code) {
            ClinicService::seedDefaultsForClinic((string) $code);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('clinic_services');
    }
};
