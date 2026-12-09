<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('temperature_logs', function (Blueprint $table) {
            $table->id();
            $table->string('device_id')->index();
            $table->decimal('temperature', 5, 2);
            $table->string('status', 20)->default('normal'); // normal | low
            $table->timestamp('recorded_at')->useCurrent()->index();
            $table->timestamps();
        });
    }
};
