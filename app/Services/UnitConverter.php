<?php

namespace App\Services;

use Carbon\CarbonInterface;

class UnitConverter
{
    public static function celsiusToFahrenheit(?float $celsius): ?float
    {
        if ($celsius === null) {
            return null;
        }

        return ($celsius * 9.0 / 5.0) + 32.0;
    }

    public static function fahrenheitToCelsius(?float $fahrenheit): ?float
    {
        if ($fahrenheit === null) {
            return null;
        }

        return ($fahrenheit - 32.0) * 5.0 / 9.0;
    }

    public static function displayTemperature(?float $celsius, string $unit = 'c'): ?int
    {
        if ($celsius === null) {
            return null;
        }

        $value = $unit === 'f' ? self::celsiusToFahrenheit($celsius) : $celsius;

        return (int) round((float) $value);
    }

    public static function displayHumidity(?float $humidity): ?int
    {
        if ($humidity === null) {
            return null;
        }

        return (int) round($humidity);
    }

    public static function computeGasIndex(?float $gasMv, ?float $baselineMv, ?int $uptimeSeconds = null): ?int
    {
        if ($gasMv === null || $baselineMv === null || $baselineMv <= 0) {
            return null;
        }

        $warmup = (int) config('aeromonitor.warmup_seconds', 180);

        if ($uptimeSeconds !== null && $uptimeSeconds < $warmup) {
            return null;
        }

        return (int) round(($gasMv / $baselineMv) * 100);
    }

    /**
     * @return array{label: string, tone: string}
     */
    public static function temperatureStatus(?float $celsius): array
    {
        if ($celsius === null) {
            return ['label' => 'N/A', 'tone' => 'neutral'];
        }

        $coldMax = (float) config('aeromonitor.thresholds.temperature.cold_max', 18.0);
        $comfortableMax = (float) config('aeromonitor.thresholds.temperature.comfortable_max', 28.0);
        $warmMax = (float) config('aeromonitor.thresholds.temperature.warm_max', 32.0);

        if ($celsius < $coldMax) {
            return ['label' => 'Cold', 'tone' => 'warn'];
        }

        if ($celsius <= $comfortableMax) {
            return ['label' => 'Comfortable', 'tone' => 'ok'];
        }

        if ($celsius <= $warmMax) {
            return ['label' => 'Warm', 'tone' => 'warn'];
        }

        return ['label' => 'Hot', 'tone' => 'danger'];
    }

    /**
     * @return array{label: string, tone: string}
     */
    public static function humidityStatus(?float $humidity): array
    {
        if ($humidity === null) {
            return ['label' => 'N/A', 'tone' => 'neutral'];
        }

        $dryMax = (float) config('aeromonitor.thresholds.humidity.dry_max', 30.0);
        $optimalMax = (float) config('aeromonitor.thresholds.humidity.optimal_max', 65.0);
        $humidMax = (float) config('aeromonitor.thresholds.humidity.humid_max', 75.0);

        if ($humidity < $dryMax) {
            return ['label' => 'Dry', 'tone' => 'warn'];
        }

        if ($humidity <= $optimalMax) {
            return ['label' => 'Optimal', 'tone' => 'ok'];
        }

        if ($humidity <= $humidMax) {
            return ['label' => 'Humid', 'tone' => 'warn'];
        }

        return ['label' => 'Very Humid', 'tone' => 'danger'];
    }

    /**
     * @return array{label: string, tone: string}
     */
    public static function gasStatus(?int $gasIndex, bool $hasBaseline, ?int $uptimeSeconds = null): array
    {
        if (! $hasBaseline) {
            return ['label' => 'Uncalibrated', 'tone' => 'neutral'];
        }

        $warmup = (int) config('aeromonitor.warmup_seconds', 180);

        if ($uptimeSeconds !== null && $uptimeSeconds < $warmup) {
            return ['label' => 'Warming up', 'tone' => 'neutral'];
        }

        if ($gasIndex === null) {
            return ['label' => 'N/A', 'tone' => 'neutral'];
        }

        $goodMax = (int) config('aeromonitor.thresholds.gas_index.good_max', 150);
        $moderateMax = (int) config('aeromonitor.thresholds.gas_index.moderate_max', 250);
        $poorMax = (int) config('aeromonitor.thresholds.gas_index.poor_max', 400);

        if ($gasIndex <= $goodMax) {
            return ['label' => 'Good', 'tone' => 'ok'];
        }

        if ($gasIndex <= $moderateMax) {
            return ['label' => 'Moderate', 'tone' => 'warn'];
        }

        if ($gasIndex <= $poorMax) {
            return ['label' => 'Poor', 'tone' => 'warn'];
        }

        return ['label' => 'Very Poor', 'tone' => 'danger'];
    }

    public static function phpDatePattern(string $dateFormat): string
    {
        return match ($dateFormat) {
            'MM/DD/YYYY' => 'm/d/Y',
            'YYYY-MM-DD' => 'Y-m-d',
            default => 'd/m/Y',
        };
    }

    public static function formatDate(
        ?CarbonInterface $timestamp,
        string $dateFormat = 'DD/MM/YYYY',
        string $timezone = 'Asia/Jakarta',
        bool $withTime = true
    ): ?string {
        if ($timestamp === null) {
            return null;
        }

        $pattern = self::phpDatePattern($dateFormat).($withTime ? ' H:i' : '');

        return $timestamp->copy()->setTimezone($timezone)->format($pattern);
    }
}
