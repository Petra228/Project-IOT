<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AppSetting extends Model
{
    use HasFactory;

    protected $fillable = [
        'location_name',
        'date_format',
        'timezone',
        'temperature_unit',
        'last_backup_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_backup_at' => 'datetime',
        ];
    }

    /**
     * Return the single household settings row, creating it if absent.
     */
    public static function current(): self
    {
        $setting = static::query()->first();

        if ($setting !== null) {
            return $setting;
        }

        return static::query()->create([
            'location_name' => 'Main House',
            'date_format' => config('aeromonitor.default_date_format', 'DD/MM/YYYY'),
            'timezone' => config('aeromonitor.default_timezone', 'Asia/Jakarta'),
            'temperature_unit' => config('aeromonitor.default_temperature_unit', 'c'),
        ]);
    }
}
