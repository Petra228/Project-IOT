<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AlertRule extends Model
{
    use HasFactory;

    protected $fillable = [
        'metric',
        'operator',
        'threshold',
        'device_id',
        'enabled',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'threshold' => 'float',
            'enabled' => 'boolean',
        ];
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    public function alerts(): HasMany
    {
        return $this->hasMany(Alert::class);
    }

    public function metricLabel(): string
    {
        return match ($this->metric) {
            'temperature' => 'Temperature',
            'humidity' => 'Humidity',
            'gas_index' => 'Gas Index',
            'device_offline' => 'Device Offline',
            default => ucfirst(str_replace('_', ' ', (string) $this->metric)),
        };
    }
}
