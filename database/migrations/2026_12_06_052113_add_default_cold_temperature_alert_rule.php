<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $ruleExists = DB::table('alert_rules')
            ->where('metric', 'temperature')
            ->where('operator', 'lt')
            ->whereNull('device_id')
            ->exists();

        if (! $ruleExists) {
            DB::table('alert_rules')->insert([
                'metric' => 'temperature',
                'operator' => 'lt',
                'threshold' => 10.0,
                'device_id' => null,
                'enabled' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * Keep default rules during rollback because users may have changed their configuration.
     */
    public function down(): void {}
};
