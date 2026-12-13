<?php

namespace Database\Seeders;

use App\Models\AppSetting;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    /**
     * Seed the default household member account.
     */
    public function run(): void
    {
        $settings = AppSetting::current();

        User::query()->updateOrCreate(
            ['email' => 'demo@aeromonitor.local'],
            [
                'name' => 'Household Member',
                'password' => Hash::make('password'),
                'date_format' => $settings->date_format,
                'timezone' => $settings->timezone,
                'temperature_unit' => $settings->temperature_unit,
                'email_alerts' => true,
            ]
        );
    }
}
