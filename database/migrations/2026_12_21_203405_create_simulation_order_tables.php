<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_code', 50)->unique();
            $table->string('status', 30)->index();
            $table->decimal('total_amount', 12, 2);
            $table->unsignedInteger('machine_id')->index();
            $table->boolean('is_simulated')->default(true)->index();
            $table->string('source', 30)->default('simulation');
            $table->timestamps();
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->string('product_id', 100)->nullable();
            $table->string('product_name');
            $table->string('slot_id', 20)->index();
            $table->unsignedInteger('qty');
            $table->decimal('unit_price', 12, 2);
            $table->decimal('subtotal', 12, 2);
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->string('payment_method', 30);
            $table->decimal('amount', 12, 2);
            $table->string('status', 30)->index();
            $table->string('idempotency_key', 100)->unique();
            $table->timestamps();
        });

        Schema::create('dispense_confirmations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->string('slot_code', 20)->index();
            $table->string('status', 30);
            $table->timestamp('confirmed_at')->index();
            $table->timestamps();
        });
    }
};
