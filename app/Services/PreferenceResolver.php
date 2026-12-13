<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\User;

class PreferenceResolver
{
    /**
     * Resolve household and user display preferences.
     *
     * @return array{
     *     location_name: string,
     *     date_format: string,
     *     timezone: string,
     *     temperature_unit: string,
     *     email_alerts: bool
     * }
     */
    public function resolve(?User $user): array
    {
        $appSetting = AppSetting::current();

        $allowedTimezones = config('aeromonitor.allowed_timezones', ['Asia/Jakarta', 'Asia/Makassar', 'Asia/Jayapura', 'UTC']);
        $allowedFormats = config('aeromonitor.allowed_date_formats', ['DD/MM/YYYY', 'MM/DD/YYYY', 'YYYY-MM-DD']);

        $defaultFormat = in_array($appSetting->date_format, $allowedFormats, true)
            ? $appSetting->date_format
            : (string) config('aeromonitor.default_date_format', 'DD/MM/YYYY');

        $defaultTimezone = in_array($appSetting->timezone, $allowedTimezones, true)
            ? $appSetting->timezone
            : (string) config('aeromonitor.default_timezone', 'Asia/Jakarta');

        $defaultUnit = in_array($appSetting->temperature_unit, ['c', 'f'], true)
            ? $appSetting->temperature_unit
            : (string) config('aeromonitor.default_temperature_unit', 'c');

        if ($user === null) {
            return [
                'location_name' => $appSetting->location_name,
                'date_format' => $defaultFormat,
                'timezone' => $defaultTimezone,
                'temperature_unit' => $defaultUnit,
                'email_alerts' => false,
            ];
        }

        $dateFormat = in_array($user->date_format, $allowedFormats, true) ? $user->date_format : $defaultFormat;
        $timezone = in_array($user->timezone, $allowedTimezones, true) ? $user->timezone : $defaultTimezone;
        $temperatureUnit = in_array($user->temperature_unit, ['c', 'f'], true) ? $user->temperature_unit : $defaultUnit;

        return [
            'location_name' => $appSetting->location_name,
            'date_format' => $dateFormat,
            'timezone' => $timezone,
            'temperature_unit' => $temperatureUnit,
            'email_alerts' => (bool) $user->email_alerts,
        ];
    }
}
