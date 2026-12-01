<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('clinics')) {
            Schema::create('clinics', function (Blueprint $table) {
                $table->id();
                $table->string('code', 20)->unique();
                $table->string('name');
                $table->string('city')->nullable();
                $table->text('address')->nullable();
                $table->string('phone', 50)->nullable();
                $table->string('fasyankes_code', 50)->nullable();
                $table->boolean('is_active')->default(true);
                $table->string('satusehat_mode', 20)->default('disabled'); // disabled | sandbox | production
                $table->string('satusehat_organization_id')->nullable();
                $table->text('satusehat_client_id')->nullable();
                $table->text('satusehat_client_secret')->nullable();
                $table->timestamp('satusehat_connected_at')->nullable();
                $table->timestamps();
            });
        }

        $now = now();
        $defaultClinics = [
            ['code' => 'KSS-01', 'name' => 'Klinik Sehat Sentosa', 'city' => 'Bandung'],
            ['code' => 'KBS-02', 'name' => 'Klinik Bina Sehat', 'city' => 'Cimahi'],
            ['code' => 'KMU-03', 'name' => 'Klinik Medika Utama', 'city' => 'Garut'],
        ];

        foreach ($defaultClinics as $clinic) {
            DB::table('clinics')->updateOrInsert(
                ['code' => $clinic['code']],
                [
                    'name' => $clinic['name'],
                    'city' => $clinic['city'],
                    'is_active' => true,
                    'updated_at' => $now,
                    'created_at' => $now,
                ]
            );
        }

        if (Schema::hasTable('polis')) {
            Schema::table('polis', function (Blueprint $table) {
                if (! Schema::hasColumn('polis', 'klinik_id')) {
                    $table->string('klinik_id', 20)->default('KSS-01')->index()->after('id');
                }
            });

            // Ubah unique global code & queue_prefix menjadi per klinik agar tiap klinik dapat memiliki Poli Umum (A)
            Schema::table('polis', function (Blueprint $table) {
                try {
                    $table->dropUnique('polis_code_unique');
                } catch (\Throwable) {
                }
                try {
                    $table->dropUnique('polis_queue_prefix_unique');
                } catch (\Throwable) {
                }
                $table->unique(['klinik_id', 'code'], 'polis_klinik_code_unique');
                $table->unique(['klinik_id', 'queue_prefix'], 'polis_klinik_prefix_unique');
            });
        }

        if (Schema::hasTable('practitioners') && ! Schema::hasColumn('practitioners', 'klinik_id')) {
            Schema::table('practitioners', function (Blueprint $table) {
                $table->string('klinik_id', 20)->default('KSS-01')->index()->after('id');
            });
        }

        if (Schema::hasTable('patients')) {
            Schema::table('patients', function (Blueprint $table) {
                if (! Schema::hasColumn('patients', 'klinik_id')) {
                    $table->string('klinik_id', 20)->default('KSS-01')->index()->after('id');
                }
            });

            Schema::table('patients', function (Blueprint $table) {
                try {
                    $table->dropUnique('patients_nik_unique');
                } catch (\Throwable) {
                }
                $table->unique(['klinik_id', 'nik'], 'patients_klinik_nik_unique');
            });
        }

        if (Schema::hasTable('visits') && ! Schema::hasColumn('visits', 'klinik_id')) {
            Schema::table('visits', function (Blueprint $table) {
                $table->string('klinik_id', 20)->default('KSS-01')->index()->after('id');
            });
        }

        if (Schema::hasTable('queues') && ! Schema::hasColumn('queues', 'klinik_id')) {
            Schema::table('queues', function (Blueprint $table) {
                $table->string('klinik_id', 20)->default('KSS-01')->index()->after('id');
            });
        }
    }

    public function down(): void
    {
        foreach (['queues', 'visits', 'practitioners'] as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'klinik_id')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->dropColumn('klinik_id');
                });
            }
        }

        if (Schema::hasTable('patients') && Schema::hasColumn('patients', 'klinik_id')) {
            Schema::table('patients', function (Blueprint $table) {
                try {
                    $table->dropUnique('patients_klinik_nik_unique');
                } catch (\Throwable) {
                }
                $table->dropColumn('klinik_id');
                $table->unique('nik', 'patients_nik_unique');
            });
        }

        if (Schema::hasTable('polis') && Schema::hasColumn('polis', 'klinik_id')) {
            Schema::table('polis', function (Blueprint $table) {
                try {
                    $table->dropUnique('polis_klinik_code_unique');
                    $table->dropUnique('polis_klinik_prefix_unique');
                } catch (\Throwable) {
                }
                $table->dropColumn('klinik_id');
                $table->unique('code', 'polis_code_unique');
                $table->unique('queue_prefix', 'polis_queue_prefix_unique');
            });
        }

        Schema::dropIfExists('clinics');
    }
};
