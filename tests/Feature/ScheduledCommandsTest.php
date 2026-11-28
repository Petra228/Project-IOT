<?php

use App\Models\Alert;
use App\Models\AlertRule;
use App\Models\AppSetting;
use App\Models\Device;
use App\Models\DeviceCommand;
use App\Models\TelemetryReading;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

it('continues aeromonitor:sync even when mail delivery throws', function (): void {
    Http::fake([
        'https://api.thingspeak.com/channels/*/feeds.json*' => Http::response([
            'feeds' => [
                [
                    'created_at' => now()->subSeconds(15)->utc()->format('Y-m-d\TH:i:s\Z'),
                    'field1' => '35',
                    'field2' => '55',
                    'field3' => '450',
                    'field4' => '60',
                    'field5' => '400',
                ],
            ],
        ], 200),
    ]);

    User::factory()->create(['email_alerts' => true]);
    $device = Device::factory()->create(['last_synced_at' => null, 'last_evaluated_at' => null]);
    AlertRule::factory()->create(['metric' => 'temperature', 'operator' => 'gt', 'threshold' => 32.0, 'enabled' => true]);

    Mail::shouldReceive('send')->andThrow(new RuntimeException('SMTP down'));

    $this->artisan('aeromonitor:sync')->assertExitCode(0);

    expect(Alert::query()->where('device_id', $device->id)->count())->toBe(1);
});

it('prunes telemetry older than retention days and commands older than 30 days', function (): void {
    config()->set('aeromonitor.retention_days', 90);
    $device = Device::factory()->create();

    TelemetryReading::factory()->create(['device_id' => $device->id, 'recorded_at' => now()->subDays(95)]);
    TelemetryReading::factory()->create(['device_id' => $device->id, 'recorded_at' => now()->subDays(10)]);

    DeviceCommand::factory()->create(['device_id' => $device->id, 'queued_at' => now()->subDays(35)]);
    DeviceCommand::factory()->create(['device_id' => $device->id, 'queued_at' => now()->subDays(5)]);

    $this->artisan('aeromonitor:prune')->assertExitCode(0);

    expect(TelemetryReading::count())->toBe(1)
        ->and(DeviceCommand::count())->toBe(1);
});

it('creates household user via aeromonitor:create-user', function (): void {
    $this->artisan('aeromonitor:create-user', [
        '--name' => 'New Member',
        '--email' => 'newmember@aeromonitor.local',
        '--password' => 'secret1234',
    ])->assertExitCode(0);

    expect(User::query()->where('email', 'newmember@aeromonitor.local')->exists())->toBeTrue();
});

it('creates SQLite VACUUM INTO backup and retains latest 7 files', function (): void {
    $tempDb = storage_path('framework/testing-backup-source.sqlite');
    File::ensureDirectoryExists(dirname($tempDb));
    File::delete($tempDb);
    touch($tempDb);

    $backupDir = storage_path('app/backups');
    File::ensureDirectoryExists($backupDir);
    foreach (File::glob($backupDir.DIRECTORY_SEPARATOR.'aeromonitor-*.sqlite') as $existing) {
        File::delete($existing);
    }

    // Create 8 dummy old backup files
    for ($i = 1; $i <= 8; $i++) {
        $date = now()->subDays($i)->format('Y-m-d');
        touch($backupDir.DIRECTORY_SEPARATOR."aeromonitor-{$date}.sqlite");
    }

    $originalDefault = DB::getDefaultConnection();
    config()->set('database.connections.backup_test', [
        'driver' => 'sqlite',
        'database' => $tempDb,
        'prefix' => '',
        'foreign_key_constraints' => true,
    ]);

    try {
        DB::setDefaultConnection('backup_test');
        DB::connection('backup_test')->statement('CREATE TABLE IF NOT EXISTS app_settings (id INTEGER PRIMARY KEY AUTOINCREMENT, location_name TEXT, date_format TEXT, timezone TEXT, temperature_unit TEXT, last_backup_at TEXT, created_at TEXT, updated_at TEXT)');

        $this->artisan('aeromonitor:backup')->assertExitCode(0);

        $files = File::glob($backupDir.DIRECTORY_SEPARATOR.'aeromonitor-*.sqlite');
        expect(count($files))->toBe(7)
            ->and(AppSetting::current()->last_backup_at)->not->toBeNull();
    } finally {
        DB::setDefaultConnection($originalDefault);
        DB::purge('backup_test');
        foreach (File::glob($backupDir.DIRECTORY_SEPARATOR.'aeromonitor-*.sqlite') as $file) {
            File::delete($file);
        }
        File::delete($tempDb);
    }
});

it('runs aeromonitor:backfill command cleanly', function (): void {
    Http::fake([
        'https://api.thingspeak.com/channels/*/feeds.json*' => Http::response([
            'channel' => [
                'created_at' => now()->subDays(3)->utc()->format('Y-m-d\TH:i:s\Z'),
            ],
            'feeds' => [
                [
                    'created_at' => now()->subHours(2)->utc()->format('Y-m-d\TH:i:s\Z'),
                    'field1' => '24',
                    'field2' => '52',
                    'field3' => '410',
                    'field4' => '60',
                    'field5' => '600',
                ],
            ],
        ], 200),
    ]);

    $device = Device::factory()->create(['thingspeak_channel_id' => '777888']);

    $this->artisan('aeromonitor:backfill', ['--device' => $device->id])
        ->assertExitCode(0);

    expect($device->readings()->count())->toBeGreaterThanOrEqual(1);
});
