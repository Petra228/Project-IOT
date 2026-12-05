<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Device extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'location_label',
        'model',
        'firmware_version',
        'thingspeak_channel_id',
        'thingspeak_read_api_key',
        'talkback_app_id',
        'talkback_api_key',
        'publish_interval',
        'is_paused',
        'paused_at',
        'gas_baseline_mv',
        'calibrated_at',
        'last_seen_at',
        'last_synced_at',
        'last_evaluated_at',
    ];

    protected $hidden = [
        'thingspeak_read_api_key',
        'talkback_api_key',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'thingspeak_read_api_key' => 'encrypted',
            'talkback_api_key' => 'encrypted',
            'publish_interval' => 'integer',
            'is_paused' => 'boolean',
            'paused_at' => 'datetime',
            'gas_baseline_mv' => 'float',
            'calibrated_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'last_synced_at' => 'datetime',
            'last_evaluated_at' => 'datetime',
        ];
    }

    public function readings(): HasMany
    {
        return $this->hasMany(TelemetryReading::class);
    }

    public function latestReading(): HasOne
    {
        return $this->hasOne(TelemetryReading::class)->latestOfMany('recorded_at');
    }

    public function alerts(): HasMany
    {
        return $this->hasMany(Alert::class);
    }

    public function alertRules(): HasMany
    {
        return $this->hasMany(AlertRule::class);
    }

    public function commands(): HasMany
    {
        return $this->hasMany(DeviceCommand::class);
    }

    public function latestCommand(): HasOne
    {
        return $this->hasOne(DeviceCommand::class)->latestOfMany('queued_at');
    }

    /**
     * Offline threshold in seconds: max(3 * publish_interval, 120s).
     */
    public function offlineAfterSeconds(): int
    {
        $multiplier = (int) config('aeromonitor.offline_multiplier', 3);
        $minSeconds = (int) config('aeromonitor.offline_min_seconds', 120);
        $interval = max(1, (int) $this->publish_interval);

        return max($multiplier * $interval, $minSeconds);
    }

    public function isPaused(): bool
    {
        return (bool) $this->is_paused;
    }

    public function isOnline(?CarbonInterface $now = null): bool
    {
        if ($this->isPaused()) {
            return false;
        }

        if ($this->last_seen_at === null) {
            return false;
        }

        $now ??= now();

        return $this->last_seen_at->diffInSeconds($now, false) <= $this->offlineAfterSeconds();
    }

    public function connectionStatus(?CarbonInterface $now = null): string
    {
        if ($this->isPaused()) {
            return 'paused';
        }

        return $this->isOnline($now) ? 'online' : 'offline';
    }

    public function isThingspeakKeyConfigured(): bool
    {
        return is_string($this->thingspeak_read_api_key) && $this->thingspeak_read_api_key !== '';
    }

    public function isTalkbackConfigured(): bool
    {
        return is_string($this->talkback_app_id)
            && $this->talkback_app_id !== ''
            && is_string($this->talkback_api_key)
            && $this->talkback_api_key !== '';
    }

    /**
     * Calibration state: 'uncalibrated', 'due', or 'calibrated'.
     */
    public function calibrationState(?CarbonInterface $now = null): string
    {
        if ($this->gas_baseline_mv === null || $this->gas_baseline_mv <= 0 || $this->calibrated_at === null) {
            return 'uncalibrated';
        }

        $now ??= now();
        $dueDays = (int) config('aeromonitor.calibration_due_days', 30);

        if ($this->calibrated_at->diffInDays($now, false) >= $dueDays) {
            return 'due';
        }

        return 'calibrated';
    }

    public function isCalibrationDue(?CarbonInterface $now = null): bool
    {
        return $this->calibrationState($now) === 'due';
    }

    public function dailyMessagesEstimate(): int
    {
        if ($this->isPaused()) {
            return 0;
        }

        $interval = max(1, (int) $this->publish_interval);

        return (int) round(86400 / $interval);
    }
}
