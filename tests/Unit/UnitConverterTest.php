<?php

use App\Services\UnitConverter;
use Carbon\CarbonImmutable;

it('converts between celsius and fahrenheit and displays whole numbers', function (): void {
    expect(UnitConverter::celsiusToFahrenheit(0.0))->toBe(32.0)
        ->and(UnitConverter::celsiusToFahrenheit(25.0))->toBe(77.0)
        ->and(UnitConverter::fahrenheitToCelsius(77.0))->toBe(25.0)
        ->and(UnitConverter::displayTemperature(24.6, 'c'))->toBe(25)
        ->and(UnitConverter::displayTemperature(24.6, 'f'))->toBe(76)
        ->and(UnitConverter::displayHumidity(55.4))->toBe(55)
        ->and(UnitConverter::displayTemperature(null, 'c'))->toBeNull();
});

it('classifies temperature, humidity, and gas index thresholds per PRD §5', function (): void {
    expect(UnitConverter::temperatureStatus(17.9)['label'])->toBe('Cold')
        ->and(UnitConverter::temperatureStatus(24.0)['label'])->toBe('Comfortable')
        ->and(UnitConverter::temperatureStatus(30.0)['label'])->toBe('Warm')
        ->and(UnitConverter::temperatureStatus(32.1)['label'])->toBe('Hot')
        ->and(UnitConverter::humidityStatus(29.0)['label'])->toBe('Dry')
        ->and(UnitConverter::humidityStatus(50.0)['label'])->toBe('Optimal')
        ->and(UnitConverter::humidityStatus(70.0)['label'])->toBe('Humid')
        ->and(UnitConverter::humidityStatus(76.0)['label'])->toBe('Very Humid')
        ->and(UnitConverter::gasStatus(null, false)['label'])->toBe('Uncalibrated')
        ->and(UnitConverter::gasStatus(110, true, 120)['label'])->toBe('Warming up')
        ->and(UnitConverter::gasStatus(100, true, 300)['label'])->toBe('Good')
        ->and(UnitConverter::gasStatus(200, true, 300)['label'])->toBe('Moderate')
        ->and(UnitConverter::gasStatus(300, true, 300)['label'])->toBe('Poor')
        ->and(UnitConverter::gasStatus(450, true, 300)['label'])->toBe('Very Poor');
});

it('computes gas index only when calibrated and past warm-up', function (): void {
    expect(UnitConverter::computeGasIndex(450, null, 300))->toBeNull()
        ->and(UnitConverter::computeGasIndex(450, 450, 120))->toBeNull()
        ->and(UnitConverter::computeGasIndex(675, 450, 180))->toBe(150);
});

it('formats UTC timestamps in the target timezone and date format', function (): void {
    $utc = CarbonImmutable::parse('2026-11-28 03:30:00', 'UTC');

    expect(UnitConverter::formatDate($utc, 'DD/MM/YYYY', 'Asia/Jakarta'))->toBe('28/11/2026 10:30')
        ->and(UnitConverter::formatDate($utc, 'MM/DD/YYYY', 'Asia/Makassar'))->toBe('11/28/2026 11:30')
        ->and(UnitConverter::formatDate($utc, 'YYYY-MM-DD', 'UTC', false))->toBe('2026-11-28');
});
