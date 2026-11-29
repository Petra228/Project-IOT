<?php

use App\Models\Device;
use App\Models\TelemetryReading;
use App\Models\User;
use Carbon\CarbonImmutable;
use App\Http\Controllers\Api\DeviceHistoryController;

it('allows historical date windows longer than 31 days', function (): void {
    $timezone = 'Asia/Jakarta';
    [$from, $to] = DeviceHistoryController::resolveDateWindow(
        '2020-01-01',
        '2026-01-31',
        $timezone
    );

    expect($from->format('Y-m-d'))->toBe('2020-01-01')
        ->and($to->format('Y-m-d'))->toBe('2026-01-31');
});

it('paginates hourly history at 24 rows per page and respects selected metrics', function (): void {
    $user = User::factory()->create(['temperature_unit' => 'c', 'timezone' => 'Asia/Jakarta']);
    $device = Device::factory()->create();

    $base = CarbonImmutable::now('Asia/Jakarta')->startOfHour();
    for ($h = 0; $h < 28; $h++) {
        TelemetryReading::factory()->create([
            'device_id' => $device->id,
            'recorded_at' => $base->subHours($h)->utc(),
            'temperature' => 25.0,
            'humidity' => 55.0,
            'gas_mv' => 450.0,
            'gas_index' => 100,
        ]);
    }

    $from = $base->subHours(28)->format('Y-m-d');
    $to = $base->format('Y-m-d');

    $this->actingAs($user)
        ->getJson("/api/devices/{$device->id}/history?from={$from}&to={$to}&metrics=temperature,humidity&page=1")
        ->assertOk()
        ->assertJsonCount(24, 'rows')
        ->assertJsonPath('pagination.lastPage', 2)
        ->assertJsonMissingPath('summary.gas_index');
});

it('streams RFC 4180 CSV export honoring user temperature unit and selected metrics', function (): void {
    $user = User::factory()->create([
        'temperature_unit' => 'f',
        'date_format' => 'YYYY-MM-DD',
        'timezone' => 'Asia/Jakarta',
    ]);
    $device = Device::factory()->create(['name' => 'Living Room']);
    session(['selected_device_id' => $device->id]);

    $recorded = CarbonImmutable::now('Asia/Jakarta')->startOfHour();
    TelemetryReading::factory()->create([
        'device_id' => $device->id,
        'recorded_at' => $recorded->utc(),
        'temperature' => 25.0,
        'humidity' => 60.0,
        'gas_mv' => 450.0,
        'gas_index' => 100,
    ]);

    $response = $this->actingAs($user)
        ->withSession(['selected_device_id' => $device->id])
        ->get('/history/export?metrics[]=temperature');

    $response->assertOk();
    $csv = $response->streamedContent();

    expect($csv)->toContain('Temperature (F)')
        ->and($csv)->toContain('77')
        ->and($csv)->not->toContain('Humidity (%)');
});
