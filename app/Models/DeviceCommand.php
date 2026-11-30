<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeviceCommand extends Model
{
    use HasFactory;

    protected $fillable = [
        'device_id',
        'command',
        'status',
        'queued_by',
        'queued_at',
        'confirmed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'queued_at' => 'datetime',
            'confirmed_at' => 'datetime',
        ];
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'queued_by');
    }

    public function commandType(): string
    {
        if (str_starts_with($this->command, 'INTERVAL_')) {
            return 'interval';
        }

        if (in_array($this->command, ['PAUSE', 'RESUME'], true)) {
            return 'power';
        }

        return 'restart';
    }

    public function intervalValue(): ?int
    {
        if (! str_starts_with($this->command, 'INTERVAL_')) {
            return null;
        }

        return (int) substr($this->command, strlen('INTERVAL_'));
    }

    public function humanLabel(): string
    {
        $base = match (true) {
            str_starts_with($this->command, 'INTERVAL_') => 'Interval '.$this->intervalValue().' s',
            $this->command === 'PAUSE' => 'Pause',
            $this->command === 'RESUME' => 'Resume',
            default => 'Restart',
        };

        return match ($this->status) {
            'queued' => $base.' queued '.$this->queued_at?->diffForHumans(),
            'confirmed' => $base.' confirmed',
            'expired' => $base.' expired',
            'superseded' => $base.' superseded',
            'failed' => $base.' failed',
            default => $base.' '.$this->status,
        };
    }
}
