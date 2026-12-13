<?php

namespace App\Console\Commands;

use App\Models\AppSetting;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class CreateUserCommand extends Command
{
    protected $signature = 'aeromonitor:create-user
                            {--name= : Full name of the household member}
                            {--email= : Email address}
                            {--password= : Password (minimum 8 characters)}';

    protected $description = 'Create a household member account for AeroMonitor';

    public function handle(): int
    {
        $name = $this->option('name') ?: $this->ask('Name');
        $email = $this->option('email') ?: $this->ask('Email');
        $password = $this->option('password') ?: $this->secret('Password (min 8 chars)');

        $validator = Validator::make([
            'name' => $name,
            'email' => $email,
            'password' => $password,
        ], [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $settings = AppSetting::current();

        $user = User::query()->create([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make((string) $password),
            'date_format' => $settings->date_format,
            'timezone' => $settings->timezone,
            'temperature_unit' => $settings->temperature_unit,
            'email_alerts' => true,
        ]);

        $this->info("Created household member {$user->email}.");

        return self::SUCCESS;
    }
}
