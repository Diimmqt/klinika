<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('polis', function (Blueprint $table) {
            if (! Schema::hasColumn('polis', 'satusehat_location_id')) {
                $table->string('satusehat_location_id')->nullable()->after('queue_prefix');
            }
        });

        Schema::table('practitioners', function (Blueprint $table) {
            if (! Schema::hasColumn('practitioners', 'nik')) {
                $table->string('nik', 16)->nullable()->after('name');
            }
        });

        Schema::table('patients', function (Blueprint $table) {
            if (! Schema::hasColumn('patients', 'mother_nik')) {
                $table->string('mother_nik', 16)->nullable()->after('nik');
            }
        });

        Schema::table('visits', function (Blueprint $table) {
            if (! Schema::hasColumn('visits', 'satusehat_encounter_id')) {
                $table->string('satusehat_encounter_id')->nullable()->after('status');
            }
            if (! Schema::hasColumn('visits', 'medication_dispensed_at')) {
                $table->timestamp('medication_dispensed_at')->nullable()->after('satusehat_encounter_id');
            }
        });

        if (! Schema::hasTable('satusehat_sync_logs')) {
            Schema::create('satusehat_sync_logs', function (Blueprint $table) {
                $table->id();
                $table->string('klinik_id', 20)->default('KSS-01')->index();
                $table->string('resource_type', 40);
                $table->string('local_type', 80);
                $table->unsignedBigInteger('local_id');
                $table->string('dedupe_key', 120)->nullable();
                $table->string('satusehat_id')->nullable();
                $table->string('status', 20)->default('pending'); // pending | synced | failed
                $table->unsignedTinyInteger('attempts')->default(0);
                $table->json('payload')->nullable();
                $table->json('response')->nullable();
                $table->text('error_message')->nullable();
                $table->timestamp('synced_at')->nullable();
                $table->timestamps();

                $table->index(['klinik_id', 'resource_type', 'status']);
                $table->index(['local_type', 'local_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('satusehat_sync_logs');

        Schema::table('visits', function (Blueprint $table) {
            foreach (['satusehat_encounter_id', 'medication_dispensed_at'] as $col) {
                if (Schema::hasColumn('visits', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('patients', function (Blueprint $table) {
            if (Schema::hasColumn('patients', 'mother_nik')) {
                $table->dropColumn('mother_nik');
            }
        });

        Schema::table('practitioners', function (Blueprint $table) {
            if (Schema::hasColumn('practitioners', 'nik')) {
                $table->dropColumn('nik');
            }
        });

        Schema::table('polis', function (Blueprint $table) {
            if (Schema::hasColumn('polis', 'satusehat_location_id')) {
                $table->dropColumn('satusehat_location_id');
            }
        });
    }
};
