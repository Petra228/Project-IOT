<?php

namespace App\Notifications;

use App\Models\Alert;
use App\Services\UnitConverter;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AlertTriggered extends Notification
{
    use Queueable;

    public function __construct(
        public readonly Alert $alert,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        $channels = ['database'];

        if (! empty($notifiable->email_alerts) && ! empty($notifiable->email)) {
            $channels[] = 'mail';
        }

        return $channels;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $unit = $notifiable->temperature_unit ?? 'c';
        $timezone = $notifiable->timezone ?? 'Asia/Jakarta';
        $dateFormat = $notifiable->date_format ?? 'DD/MM/YYYY';

        $deviceName = $this->alert->device?->name ?? 'Device';
        $triggeredAt = UnitConverter::formatDate($this->alert->triggered_at, $dateFormat, $timezone) ?? '';
        $valueLine = $this->formatMetricSummary($unit);

        return (new MailMessage)
            ->subject("[AeroMonitor] {$this->alert->title} - {$deviceName}")
            ->line($this->alert->message)
            ->line("Device: {$deviceName}")
            ->when($valueLine !== null, fn (MailMessage $mail): MailMessage => $mail->line($valueLine))
            ->line("Triggered at: {$triggeredAt}")
            ->action('View Alert', url("/alerts?highlight={$this->alert->id}"));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'alert_id' => $this->alert->id,
            'device_id' => $this->alert->device_id,
            'device_name' => $this->alert->device?->name ?? 'Device',
            'metric' => $this->alert->metric,
            'title' => $this->alert->title,
            'message' => $this->alert->message,
            'triggered_at' => $this->alert->triggered_at?->toIso8601String(),
            'target_url' => "/alerts?highlight={$this->alert->id}",
        ];
    }

    private function formatMetricSummary(string $unit): ?string
    {
        if ($this->alert->value === null) {
            return null;
        }

        if ($this->alert->metric === 'temperature') {
            $val = UnitConverter::displayTemperature($this->alert->value, $unit);
            $thr = $this->alert->threshold !== null ? UnitConverter::displayTemperature($this->alert->threshold, $unit) : null;
            $suffix = $unit === 'f' ? '°F' : '°C';

            return "Reading: {$val} {$suffix}".($thr !== null ? " (threshold {$thr} {$suffix})" : '');
        }

        if ($this->alert->metric === 'humidity') {
            return 'Reading: '.(int) round($this->alert->value).'%'.($this->alert->threshold !== null ? ' (threshold '.(int) round($this->alert->threshold).'%)' : '');
        }

        if ($this->alert->metric === 'gas_index') {
            return 'Gas Index: '.(int) round($this->alert->value).($this->alert->threshold !== null ? ' (threshold '.(int) round($this->alert->threshold).')' : '');
        }

        return null;
    }
}
