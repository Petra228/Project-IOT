<?php

namespace App\Http\Controllers;

use App\Models\Device;
use App\Services\PreferenceResolver;
use App\Services\TalkBackService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DeviceController extends Controller
{
    public function index(Request $request, PreferenceResolver $preferenceResolver): View
    {
        $isAuthenticated = $request->user() !== null;
        $prefs = $preferenceResolver->resolve($request->user());
        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', 'all');

        if (! in_array($status, ['all', 'online', 'offline'], true)) {
            $status = 'all';
        }

        $allDevices = Device::query()
            ->with(['latestReading', 'latestCommand'])
            ->orderBy('name')
            ->get();

        $summary = [
            'total' => $allDevices->count(),
            'online' => $allDevices->filter(fn (Device $d): bool => $d->isOnline())->count(),
            'offline' => $allDevices->filter(fn (Device $d): bool => ! $d->isOnline())->count(),
            'needsCalibration' => $allDevices->filter(fn (Device $d): bool => $d->calibrationState() !== 'calibrated')->count(),
        ];

        $messagesPerDay = $allDevices->sum(fn (Device $d): int => $d->dailyMessagesEstimate());
        $budget = (int) config('aeromonitor.thingspeak_daily_budget', 8200);

        $filtered = $allDevices->filter(function (Device $device) use ($search, $status): bool {
            if ($search !== '') {
                $haystack = strtolower($device->name.' '.$device->location_label);
                if (! str_contains($haystack, strtolower($search))) {
                    return false;
                }
            }

            if ($status === 'online' && ! $device->isOnline()) {
                return false;
            }

            if ($status === 'offline' && $device->isOnline()) {
                return false;
            }

            return true;
        })->values();

        $devicesPayload = [];
        if ($isAuthenticated) {
            foreach ($allDevices as $device) {
                $devicesPayload[$device->id] = [
                    'id' => $device->id,
                    'name' => $device->name,
                    'location_label' => $device->location_label,
                    'model' => $device->model,
                    'firmware_version' => $device->firmware_version ?? '',
                    'thingspeak_channel_id' => $device->thingspeak_channel_id,
                    'thingspeak_key_configured' => $device->isThingspeakKeyConfigured(),
                    'talkback_app_id' => $device->talkback_app_id ?? '',
                    'talkback_key_configured' => $device->isTalkbackConfigured(),
                    'publish_interval' => $device->publish_interval,
                    'gas_baseline_mv' => $device->gas_baseline_mv,
                    'calibration_state' => $device->calibrationState(),
                    'online' => $device->isOnline(),
                ];
            }
        }

        return view('devices.index', [
            'devices' => $filtered,
            'summary' => $summary,
            'usage' => $isAuthenticated ? ['messagesPerDay' => $messagesPerDay, 'budget' => $budget] : null,
            'devicesPayload' => $devicesPayload,
            'search' => $search,
            'status' => $status,
            'prefs' => $prefs,
            'isAuthenticated' => $isAuthenticated,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $minInterval = (int) config('aeromonitor.min_publish_interval', 20);
        $maxInterval = (int) config('aeromonitor.max_publish_interval', 3600);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'location_label' => ['required', 'string', 'max:255'],
            'model' => ['nullable', 'string', 'max:255'],
            'firmware_version' => ['nullable', 'string', 'max:64'],
            'thingspeak_channel_id' => ['required', 'string', 'max:64'],
            'thingspeak_read_api_key' => ['nullable', 'string', 'max:255'],
            'talkback_app_id' => ['nullable', 'string', 'max:64'],
            'talkback_api_key' => ['nullable', 'string', 'max:255'],
            'publish_interval' => ['required', 'integer', "min:{$minInterval}", "max:{$maxInterval}"],
        ]);

        $device = Device::query()->create([
            'name' => $validated['name'],
            'location_label' => $validated['location_label'],
            'model' => ($validated['model'] ?? null) ?: 'ESP32 + DHT11 + MQ-135',
            'firmware_version' => ($validated['firmware_version'] ?? null) ?: null,
            'thingspeak_channel_id' => $validated['thingspeak_channel_id'],
            'thingspeak_read_api_key' => ! empty($validated['thingspeak_read_api_key']) ? $validated['thingspeak_read_api_key'] : null,
            'talkback_app_id' => ($validated['talkback_app_id'] ?? null) ?: null,
            'talkback_api_key' => ! empty($validated['talkback_api_key']) ? $validated['talkback_api_key'] : null,
            'publish_interval' => (int) $validated['publish_interval'],
        ]);

        if (! session()->has('selected_device_id')) {
            session(['selected_device_id' => $device->id]);
        }

        return redirect()->route('devices.index')->with('status', "Added device {$device->name}.");
    }

    public function update(Request $request, Device $device): RedirectResponse
    {
        $minInterval = (int) config('aeromonitor.min_publish_interval', 20);
        $maxInterval = (int) config('aeromonitor.max_publish_interval', 3600);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'location_label' => ['required', 'string', 'max:255'],
            'model' => ['nullable', 'string', 'max:255'],
            'firmware_version' => ['nullable', 'string', 'max:64'],
            'thingspeak_channel_id' => ['required', 'string', 'max:64'],
            'thingspeak_read_api_key' => ['nullable', 'string', 'max:255'],
            'talkback_app_id' => ['nullable', 'string', 'max:64'],
            'talkback_api_key' => ['nullable', 'string', 'max:255'],
            'publish_interval' => ['required', 'integer', "min:{$minInterval}", "max:{$maxInterval}"],
        ]);

        $nextInterval = (int) $validated['publish_interval'];

        $attributes = [
            'name' => $validated['name'],
            'location_label' => $validated['location_label'],
            'model' => ($validated['model'] ?? null) ?: 'ESP32 + DHT11 + MQ-135',
            'thingspeak_channel_id' => $validated['thingspeak_channel_id'],
            'talkback_app_id' => ($validated['talkback_app_id'] ?? null) ?: null,
            'publish_interval' => $nextInterval,
        ];

        if (array_key_exists('firmware_version', $validated)) {
            $attributes['firmware_version'] = ($validated['firmware_version'] ?? null) ?: null;
        }

        if (! empty($validated['thingspeak_read_api_key'])) {
            $attributes['thingspeak_read_api_key'] = $validated['thingspeak_read_api_key'];
        }

        if (! empty($validated['talkback_api_key'])) {
            $attributes['talkback_api_key'] = $validated['talkback_api_key'];
        }

        $device->update($attributes);

        return redirect()->route('devices.index')->with('status', "Updated device {$device->name}.");
    }

    public function calibrate(Request $request, Device $device, TalkBackService $talkBackService): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'baseline' => ['required', 'integer', 'between:50,2000'],
        ]);

        if (! $device->isOnline()) {
            $message = "Could not queue baseline command for {$device->name}. The device is offline.";

            return $request->expectsJson()
                ? response()->json(['ok' => false, 'message' => $message], 422)
                : redirect()->route('devices.index')->with('error', $message);
        }

        $baseline = (int) $validated['baseline'];
        $command = $talkBackService->queueCommand(
            $device,
            "BASELINE_{$baseline}",
            $request->user()
        );

        if ($command->status === 'failed') {
            $message = "Could not queue baseline command for {$device->name}. Check TalkBack credentials.";

            return $request->expectsJson()
                ? response()->json(['ok' => false, 'message' => $message], 422)
                : redirect()->route('devices.index')->with('error', $message);
        }

        $message = "MQ-135 baseline {$baseline} queued for {$device->name}.";

        return $request->expectsJson()
            ? response()->json(['ok' => true, 'message' => $message, 'baseline' => $baseline])
            : redirect()->route('devices.index')->with('status', $message);
    }

    public function destroy(Device $device): RedirectResponse
    {
        $deletedId = $device->id;
        $name = $device->name;
        $device->delete();

        if ((int) session('selected_device_id') === $deletedId) {
            $next = Device::query()->orderBy('name')->first();
            if ($next !== null) {
                session(['selected_device_id' => $next->id]);
            } else {
                session()->forget('selected_device_id');
            }
        }

        return redirect()->route('devices.index')->with('status', "Deleted device {$name}.");
    }
}
