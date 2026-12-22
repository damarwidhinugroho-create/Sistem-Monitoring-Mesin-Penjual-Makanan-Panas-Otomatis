<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alerts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('machine_id')->index();
            $table->string('slot_id')->nullable()->index();
            $table->string('slot_code')->nullable()->index();
            $table->string('type', 50)->index();
            $table->string('priority', 20)->index();
            $table->string('status', 20)->default('unresolved')->index();
            $table->text('detail');
            $table->string('fingerprint', 191)->unique();
            $table->timestamp('triggered_at')->index();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alerts');
    }
};
