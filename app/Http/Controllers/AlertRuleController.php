<?php

namespace App\Http\Controllers;

use App\Models\AlertRule;
use App\Services\AlertEvaluator;
use App\Services\PreferenceResolver;
use App\Services\UnitConverter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AlertRuleController extends Controller
{
    public function store(Request $request, PreferenceResolver $preferenceResolver): RedirectResponse
    {
        $prefs = $preferenceResolver->resolve($request->user());
        $data = $this->validatedRule($request, $prefs['temperature_unit']);

        AlertRule::query()->create($data);

        return redirect()->route('alerts.index')->with('status', 'Alert rule created.');
    }

    public function update(
        Request $request,
        AlertRule $alertRule,
        PreferenceResolver $preferenceResolver,
        AlertEvaluator $alertEvaluator
    ): RedirectResponse {
        $prefs = $preferenceResolver->resolve($request->user());
        $data = $this->validatedRule($request, $prefs['temperature_unit']);

        $alertRule->update($data);

        if (! $alertRule->enabled) {
            $alertEvaluator->resolveForRule($alertRule);
        }

        return redirect()->route('alerts.index')->with('status', 'Alert rule updated.');
    }

    public function toggle(AlertRule $alertRule, AlertEvaluator $alertEvaluator): RedirectResponse
    {
        $alertRule->update([
            'enabled' => ! $alertRule->enabled,
        ]);

        if (! $alertRule->enabled) {
            $alertEvaluator->resolveForRule($alertRule);
        }

        return redirect()->route('alerts.index')->with('status', $alertRule->enabled ? 'Alert rule enabled.' : 'Alert rule disabled.');
    }

    public function destroy(AlertRule $alertRule, AlertEvaluator $alertEvaluator): RedirectResponse
    {
        $alertEvaluator->resolveForRule($alertRule);
        $alertRule->delete();

        return redirect()->route('alerts.index')->with('status', 'Alert rule deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedRule(Request $request, string $temperatureUnit): array
    {
        $validated = $request->validate([
            'metric' => ['required', Rule::in(['temperature', 'humidity', 'gas_index', 'device_offline'])],
            'operator' => ['nullable', 'required_unless:metric,device_offline', Rule::in(['gt', 'lt'])],
            'threshold' => ['nullable', 'required_unless:metric,device_offline', 'numeric'],
            'device_id' => ['nullable', 'integer', 'exists:devices,id'],
            'enabled' => ['nullable', 'boolean'],
        ]);

        $isOffline = $validated['metric'] === 'device_offline';
        $threshold = $isOffline ? null : (float) $validated['threshold'];

        if (! $isOffline && $validated['metric'] === 'temperature' && $temperatureUnit === 'f' && $threshold !== null) {
            $threshold = round((float) UnitConverter::fahrenheitToCelsius($threshold), 2);
        }

        return [
            'metric' => $validated['metric'],
            'operator' => $isOffline ? null : $validated['operator'],
            'threshold' => $threshold,
            'device_id' => ! empty($validated['device_id']) ? (int) $validated['device_id'] : null,
            'enabled' => $request->boolean('enabled', true),
        ];
    }
}
