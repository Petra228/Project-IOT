<?php

namespace App\Services;

use App\Models\Alert;
use App\Models\AlertRule;
use App\Models\Device;
use App\Models\TelemetryReading;
use App\Models\User;
use App\Notifications\AlertTriggered;
use Illuminate\Support\Facades\Log;
use Throwable;

class AlertEvaluator
{
    /**
     * Evaluate all enabled rules for a device against new readings and online status (PRD FR-3).
     */
    public function evaluateDevice(Device $device): void
    {
        $rules = AlertRule::query()
            ->where('enabled', true)
            ->where(function ($query) use ($device): void {
                $query->whereNull('device_id')
                    ->orWhere('device_id', $device->id);
            })
            ->get();

        if ($rules->isEmpty()) {
            $latestRecorded = $device->readings()->max('recorded_at');
            if ($latestRecorded !== null) {
                $device->forceFill(['last_evaluated_at' => $latestRecorded])->save();
            }

            return;
        }

        $newReadingsQuery = $device->readings()->orderBy('recorded_at');
        if ($device->last_evaluated_at !== null) {
            $newReadingsQuery->where('recorded_at', '>', $device->last_evaluated_at);
        }
        $newReadings = $newReadingsQuery->get();

        foreach ($rules as $rule) {
            if ($rule->metric === 'device_offline') {
                $this->evaluateOfflineRule($rule, $device);

                continue;
            }

            foreach ($newReadings as $reading) {
                $this->evaluateMetricReading($rule, $device, $reading);
            }
        }

        if ($newReadings->isNotEmpty()) {
            $device->forceFill([
                'last_evaluated_at' => $newReadings->last()->recorded_at,
            ])->save();
        }
    }

    /**
     * Immediately resolve all open alerts belonging to a disabled or deleted rule (PRD FR-3.7).
     */
    public function resolveForRule(AlertRule $rule): void
    {
        Alert::query()
            ->where('alert_rule_id', $rule->id)
            ->whereIn('status', ['active', 'acknowledged'])
            ->update([
                'status' => 'resolved',
                'resolved_at' => now(),
                'updated_at' => now(),
            ]);
    }

    private function evaluateMetricReading(AlertRule $rule, Device $device, TelemetryReading $reading): void
    {
        $value = $this->extractMetricValue($reading, $rule->metric);

        if ($value === null) {
            return;
        }

        $breached = $this->isConditionMet($value, $rule->operator, $rule->threshold);

        $openAlert = Alert::query()
            ->where('alert_rule_id', $rule->id)
            ->where('device_id', $device->id)
            ->whereIn('status', ['active', 'acknowledged'])
            ->first();

        if ($breached) {
            if ($openAlert !== null) {
                if ($openAlert->in_range_count !== 0) {
                    $openAlert->update(['in_range_count' => 0]);
                }

                return;
            }

            $alert = Alert::query()->create([
                'alert_rule_id' => $rule->id,
                'device_id' => $device->id,
                'metric' => $rule->metric,
                'value' => $value,
                'threshold' => $rule->threshold,
                'title' => $this->buildTitle($rule),
                'message' => $this->buildMessage($rule, $device, $value),
                'status' => 'active',
                'triggered_at' => $reading->recorded_at ?? now(),
                'in_range_count' => 0,
            ]);

            $this->notifyUsers($alert);

            return;
        }

        if ($openAlert !== null) {
            $nextCount = $openAlert->in_range_count + 1;

            if ($nextCount >= 2) {
                $openAlert->update([
                    'status' => 'resolved',
                    'resolved_at' => $reading->recorded_at ?? now(),
                    'in_range_count' => $nextCount,
                ]);
            } else {
                $openAlert->update([
                    'in_range_count' => $nextCount,
                ]);
            }
        }
    }

    private function evaluateOfflineRule(AlertRule $rule, Device $device): void
    {
        if ($device->isPaused()) {
            return;
        }

        $online = $device->isOnline();

        $openAlert = Alert::query()
            ->where('alert_rule_id', $rule->id)
            ->where('device_id', $device->id)
            ->whereIn('status', ['active', 'acknowledged'])
            ->first();

        if (! $online) {
            if ($openAlert !== null) {
                return;
            }

            $alert = Alert::query()->create([
                'alert_rule_id' => $rule->id,
                'device_id' => $device->id,
                'metric' => 'device_offline',
                'value' => null,
                'threshold' => null,
                'title' => 'Device Offline',
                'message' => "{$device->name} ({$device->location_label}) stopped reporting within its offline window.",
                'status' => 'active',
                'triggered_at' => now(),
                'in_range_count' => 0,
            ]);

            $this->notifyUsers($alert);

            return;
        }

        if ($openAlert !== null) {
            $openAlert->update([
                'status' => 'resolved',
                'resolved_at' => now(),
            ]);
        }
    }

    private function extractMetricValue(TelemetryReading $reading, string $metric): ?float
    {
        return match ($metric) {
            'temperature' => $reading->temperature,
            'humidity' => $reading->humidity,
            'gas_index' => $reading->gas_index !== null ? (float) $reading->gas_index : null,
            default => null,
        };
    }

    private function isConditionMet(float $value, ?string $operator, ?float $threshold): bool
    {
        if ($threshold === null) {
            return false;
        }

        return match ($operator) {
            'gt' => $value > $threshold,
            'lt' => $value < $threshold,
            default => false,
        };
    }

    private function buildTitle(AlertRule $rule): string
    {
        $direction = $rule->operator === 'lt' ? 'Low' : 'High';

        return match ($rule->metric) {
            'temperature' => "{$direction} Temperature",
            'humidity' => "{$direction} Humidity",
            'gas_index' => "{$direction} Gas Index",
            default => 'Environment Alert',
        };
    }

    private function buildMessage(AlertRule $rule, Device $device, float $value): string
    {
        $symbol = $rule->operator === 'lt' ? '<' : '>';
        $roundedVal = (int) round($value);
        $roundedThr = $rule->threshold !== null ? (int) round($rule->threshold) : 0;

        $unit = match ($rule->metric) {
            'temperature' => ' °C',
            'humidity' => '%',
            default => '',
        };

        return "{$device->name} reported {$rule->metricLabel()} of {$roundedVal}{$unit} (rule {$symbol} {$roundedThr}{$unit}).";
    }

    private function notifyUsers(Alert $alert): void
    {
        $alert->loadMissing('device');
        $users = User::query()->get();

        foreach ($users as $user) {
            try {
                $user->notify(new AlertTriggered($alert));
            } catch (Throwable $exception) {
                Log::error('Failed to deliver alert notification.', [
                    'alert_id' => $alert->id,
                    'user_id' => $user->id,
                    'error' => $exception->getMessage(),
                ]);
            }
        }
    }
}
