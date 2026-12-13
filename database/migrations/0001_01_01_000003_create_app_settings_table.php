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
        Schema::create('app_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('location_name')->default('Main House');
            $table->string('date_format', 16)->default('DD/MM/YYYY');
            $table->string('timezone', 32)->default('Asia/Jakarta');
            $table->string('temperature_unit', 1)->default('c');
            $table->timestamp('last_backup_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('app_settings');
    }
};
