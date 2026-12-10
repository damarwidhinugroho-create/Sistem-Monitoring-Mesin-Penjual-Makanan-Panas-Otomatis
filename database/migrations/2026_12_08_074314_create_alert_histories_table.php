<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alert_histories', function (Blueprint $table) {
            $table->id();
            $table->string('device_id')->index();
            $table->decimal('min_threshold', 5, 2);
            $table->decimal('triggered_temperature', 5, 2);
            $table->string('status', 20)->default('open'); // open | resolved
            $table->boolean('telegram_sent')->default(false);
            $table->timestamp('triggered_at')->useCurrent();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });
    }
};
