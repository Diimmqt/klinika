<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('medicines')) {
            Schema::create('medicines', function (Blueprint $table) {
                $table->id();
                $table->string('klinik_id', 30)->index();
                $table->string('code', 30);
                $table->string('name', 150);
                $table->string('strength', 100)->nullable();
                $table->string('unit', 50)->default('Tablet');
                $table->string('category', 80)->default('Umum');
                $table->string('kfa_code', 40)->nullable();
                $table->unsignedInteger('price')->default(0);
                $table->integer('stock')->default(0);
                $table->integer('min_stock')->default(10);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('medicine_batches')) {
            Schema::create('medicine_batches', function (Blueprint $table) {
                $table->id();
                $table->string('klinik_id', 30)->index();
                $table->foreignId('medicine_id')->constrained('medicines')->cascadeOnDelete();
                $table->string('batch_number', 80);
                $table->string('source_document', 80)->nullable();
                $table->date('expiry_date')->nullable();
                $table->integer('quantity')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('medicine_movements')) {
            Schema::create('medicine_movements', function (Blueprint $table) {
                $table->id();
                $table->string('klinik_id', 30)->index();
                $table->foreignId('medicine_id')->constrained('medicines')->cascadeOnDelete();
                $table->string('batch_number', 80)->nullable();
                $table->string('reference', 100);
                $table->integer('qty_in')->default(0);
                $table->integer('qty_out')->default(0);
                $table->integer('balance_after')->default(0);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('invoices')) {
            Schema::create('invoices', function (Blueprint $table) {
                $table->id();
                $table->string('klinik_id', 30)->index();
                $table->foreignId('visit_id')->unique()->constrained('visits')->cascadeOnDelete();
                $table->string('invoice_number', 50)->unique();
                $table->unsignedBigInteger('services_amount')->default(0);
                $table->unsignedBigInteger('medicines_amount')->default(0);
                $table->unsignedBigInteger('discount_amount')->default(0);
                $table->unsignedBigInteger('tax_amount')->default(0);
                $table->unsignedBigInteger('total_amount')->default(0);
                $table->string('status', 30)->default('unpaid');
                $table->json('items')->nullable();
                $table->timestamp('paid_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('payments')) {
            Schema::create('payments', function (Blueprint $table) {
                $table->id();
                $table->string('klinik_id', 30)->index();
                $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();
                $table->string('receipt_number', 50);
                $table->string('trx_number', 50);
                $table->string('payment_method', 30);
                $table->unsignedBigInteger('amount')->default(0);
                $table->unsignedBigInteger('amount_received')->default(0);
                $table->unsignedBigInteger('change_amount')->default(0);
                $table->string('notes', 500)->nullable();
                $table->unsignedBigInteger('cashier_id')->nullable();
                $table->string('cashier_name', 150)->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('cashier_shifts')) {
            Schema::create('cashier_shifts', function (Blueprint $table) {
                $table->id();
                $table->string('klinik_id', 30)->index();
                $table->date('shift_date');
                $table->string('shift_name', 60);
                $table->string('cashier_name', 150);
                $table->unsignedBigInteger('opening_cash')->default(0);
                $table->unsignedBigInteger('expected_cash')->default(0);
                $table->unsignedBigInteger('physical_cash')->default(0);
                $table->bigInteger('difference')->default(0);
                $table->string('notes', 500)->nullable();
                $table->timestamp('closed_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('cashier_shifts');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('medicine_movements');
        Schema::dropIfExists('medicine_batches');
        Schema::dropIfExists('medicines');
    }
};
