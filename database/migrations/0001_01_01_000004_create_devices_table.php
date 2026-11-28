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
        Schema::create('devices', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('location_label');
            $table->string('model')->default('ESP32 + DHT11 + MQ-135');
            $table->string('firmware_version')->nullable();
            $table->string('thingspeak_channel_id');
            $table->text('thingspeak_read_api_key')->nullable();
            $table->string('talkback_app_id')->nullable();
            $table->text('talkback_api_key')->nullable();
            $table->unsignedInteger('publish_interval')->default(60);
            $table->float('gas_baseline_mv')->nullable();
            $table->timestamp('calibrated_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamp('last_evaluated_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('devices');
    }
};
