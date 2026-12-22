<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('discarded_products', function (Blueprint $table) {
            $table->id();
            $table->string('slot_code')->index();
            $table->string('product_name');
            $table->unsignedInteger('quantity');
            $table->timestamp('restocked_at')->index();
            $table->string('operator_name')->nullable();
            $table->timestamps();
        });
    }
};
