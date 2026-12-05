<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('telemetry_readings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('device_id')->constrained()->cascadeOnDelete();
            $table->timestamp('recorded_at');
            $table->float('temperature')->nullable();
            $table->float('humidity')->nullable();
            $table->float('gas_mv')->nullable();
            $table->integer('gas_index')->nullable();
            $table->unsignedInteger('reported_interval')->nullable();
            $table->unsignedBigInteger('uptime_seconds')->nullable();
            $table->timestamps();

            $table->unique(['device_id', 'recorded_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('telemetry_readings');
    }
};
