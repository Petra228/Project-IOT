<?php

namespace App\Http\Controllers;

use App\Models\Alert;
use App\Models\AlertRule;
use App\Models\Device;
use App\Services\PreferenceResolver;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AlertController extends Controller
{
    public function index(Request $request, PreferenceResolver $preferenceResolver): View
    {
        $prefs = $preferenceResolver->resolve($request->user());
        $search = trim((string) $request->query('search', ''));
        $type = (string) $request->query('type', '');
        $status = (string) $request->query('status', 'active');
        $highlightId = $request->query('highlight') ? (int) $request->query('highlight') : null;

        if (! in_array($status, ['active', 'resolved', 'all'], true)) {
            $status = 'active';
        }

        $query = Alert::query()->with('device');

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('message', 'like', "%{$search}%")
                    ->orWhereHas('device', fn ($dq) => $dq->where('name', 'like', "%{$search}%"));
            });
        }

        if (in_array($type, ['temperature', 'humidity', 'gas_index', 'device_offline'], true)) {
            $query->where('metric', $type);
        } else {
            $type = '';
        }

        if ($status === 'active') {
            $query->whereIn('status', ['active', 'acknowledged']);
        } elseif ($status === 'resolved') {
            $query->where('status', 'resolved');
        }

        $alerts = $query
            ->orderByRaw("CASE status WHEN 'active' THEN 0 WHEN 'acknowledged' THEN 1 ELSE 2 END")
            ->orderByDesc('triggered_at')
            ->paginate((int) config('aeromonitor.alerts_per_page', 10))
            ->withQueryString();

        $activeCount = Alert::query()->whereIn('status', ['active', 'acknowledged'])->count();

        $monthStartUtc = CarbonImmutable::now($prefs['timezone'])->startOfMonth()->utc();
        $monthEndUtc = CarbonImmutable::now($prefs['timezone'])->endOfMonth()->utc();

        $monthlyStats = [
            'triggered' => Alert::query()->whereBetween('triggered_at', [$monthStartUtc, $monthEndUtc])->count(),
            'acknowledged' => Alert::query()->whereNotNull('acknowledged_at')->whereBetween('acknowledged_at', [$monthStartUtc, $monthEndUtc])->count(),
            'resolved' => Alert::query()->whereNotNull('resolved_at')->whereBetween('resolved_at', [$monthStartUtc, $monthEndUtc])->count(),
        ];

        $rules = AlertRule::query()->with('device')->orderBy('id')->get();
        $devices = Device::query()->orderBy('name')->get();

        return view('alerts.index', [
            'alerts' => $alerts,
            'activeCount' => $activeCount,
            'rules' => $rules,
            'devices' => $devices,
            'monthlyStats' => $monthlyStats,
            'search' => $search,
            'type' => $type,
            'status' => $status,
            'highlightId' => $highlightId,
            'prefs' => $prefs,
        ]);
    }

    public function acknowledge(Request $request, Alert $alert): RedirectResponse
    {
        if ($alert->status === 'active') {
            $alert->update([
                'status' => 'acknowledged',
                'acknowledged_at' => now(),
                'acknowledged_by' => $request->user()->id,
            ]);
        }

        return back()->with('status', 'Alert acknowledged.');
    }
}
