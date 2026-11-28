<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TelemetryReading extends Model
{
    use HasFactory;

    protected $fillable = [
        'device_id',
        'recorded_at',
        'temperature',
        'humidity',
        'gas_mv',
        'gas_index',
        'reported_interval',
        'uptime_seconds',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'recorded_at' => 'datetime',
            'temperature' => 'float',
            'humidity' => 'float',
            'gas_mv' => 'float',
            'gas_index' => 'integer',
            'reported_interval' => 'integer',
            'uptime_seconds' => 'integer',
        ];
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    public function isWarmingUp(): bool
    {
        if ($this->uptime_seconds === null) {
            return false;
        }

        return $this->uptime_seconds < (int) config('aeromonitor.warmup_seconds', 180);
    }
}
