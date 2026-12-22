<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shelf_lives', function (Blueprint $table) {
            $table->id();
            $table->string('slot_code')->unique();
            $table->string('product_name');
            $table->timestamp('last_restocked_at')->index();
            $table->unsignedTinyInteger('shelf_life_hours')->default(12);
            $table->timestamps();
        });
    }
};
