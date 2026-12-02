<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('polis') && ! Schema::hasColumn('polis', 'satusehat_location_id')) {
            Schema::table('polis', function (Blueprint $table) {
                $table->string('satusehat_location_id', 100)->nullable()->after('queue_prefix');
            });
        }

        if (Schema::hasTable('practitioners') && ! Schema::hasColumn('practitioners', 'nik')) {
            Schema::table('practitioners', function (Blueprint $table) {
                $table->string('nik', 16)->nullable()->after('name');
                $table->unique(['klinik_id', 'nik'], 'practitioners_klinik_nik_unique');
            });
        }

        if (Schema::hasTable('visits')) {
            Schema::table('visits', function (Blueprint $table) {
                if (! Schema::hasColumn('visits', 'satusehat_encounter_id')) {
                    $table->string('satusehat_encounter_id', 100)->nullable()->index()->after('complaint');
                }
                if (! Schema::hasColumn('visits', 'satusehat_sync_status')) {
                    $table->string('satusehat_sync_status', 20)->default('pending')->index()->after('satusehat_encounter_id');
                }
                if (! Schema::hasColumn('visits', 'satusehat_synced_at')) {
                    $table->timestamp('satusehat_synced_at')->nullable()->after('satusehat_sync_status');
                }
                if (! Schema::hasColumn('visits', 'satusehat_sync_error')) {
                    $table->text('satusehat_sync_error')->nullable()->after('satusehat_synced_at');
                }
                if (! Schema::hasColumn('visits', 'satusehat_meta')) {
                    $table->json('satusehat_meta')->nullable()->after('satusehat_sync_error');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('visits')) {
            $cols = array_values(array_filter(
                ['satusehat_encounter_id', 'satusehat_sync_status', 'satusehat_synced_at', 'satusehat_sync_error', 'satusehat_meta'],
                fn (string $col) => Schema::hasColumn('visits', $col)
            ));

            if ($cols !== []) {
                Schema::table('visits', function (Blueprint $table) use ($cols) {
                    $table->dropColumn($cols);
                });
            }
        }

        if (Schema::hasTable('practitioners') && Schema::hasColumn('practitioners', 'nik')) {
            Schema::table('practitioners', function (Blueprint $table) {
                try {
                    $table->dropUnique('practitioners_klinik_nik_unique');
                } catch (\Throwable) {
                }
                $table->dropColumn('nik');
            });
        }

        if (Schema::hasTable('polis') && Schema::hasColumn('polis', 'satusehat_location_id')) {
            Schema::table('polis', function (Blueprint $table) {
                $table->dropColumn('satusehat_location_id');
            });
        }
    }
};
