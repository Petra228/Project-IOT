<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use App\Services\PreferenceResolver;
use App\Services\UnitConverter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SettingsController extends Controller
{
    public function edit(Request $request, PreferenceResolver $preferenceResolver): View
    {
        $user = $request->user();
        $appSetting = AppSetting::current();
        $prefs = $preferenceResolver->resolve($user);

        $latestBackupPath = $this->latestBackupFile();

        return view('settings.edit', [
            'user' => $user,
            'appSetting' => $appSetting,
            'prefs' => $prefs,
            'lastBackupLabel' => UnitConverter::formatDate($appSetting->last_backup_at, $prefs['date_format'], $prefs['timezone']) ?? 'Never',
            'hasBackup' => $latestBackupPath !== null,
            'retentionDays' => (int) config('aeromonitor.retention_days', 90),
            'backupRetention' => (int) config('aeromonitor.backup_retention_count', 7),
            'supportDocsUrl' => (string) config('aeromonitor.support.docs_url'),
            'supportEmail' => (string) config('aeromonitor.support.email'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $allowedTimezones = config('aeromonitor.allowed_timezones', ['Asia/Jakarta', 'Asia/Makassar', 'Asia/Jayapura', 'UTC']);
        $allowedFormats = config('aeromonitor.allowed_date_formats', ['DD/MM/YYYY', 'MM/DD/YYYY', 'YYYY-MM-DD']);

        $validated = $request->validate([
            'location_name' => ['required', 'string', 'max:255'],
            'date_format' => ['required', Rule::in($allowedFormats)],
            'timezone' => ['required', Rule::in($allowedTimezones)],
            'temperature_unit' => ['required', Rule::in(['c', 'f'])],
            'email_alerts' => ['nullable', 'boolean'],
        ]);

        AppSetting::current()->update([
            'location_name' => $validated['location_name'],
            'date_format' => $validated['date_format'],
            'timezone' => $validated['timezone'],
            'temperature_unit' => $validated['temperature_unit'],
        ]);

        $request->user()->update([
            'date_format' => $validated['date_format'],
            'timezone' => $validated['timezone'],
            'temperature_unit' => $validated['temperature_unit'],
            'email_alerts' => $request->boolean('email_alerts'),
        ]);

        return redirect()->route('settings.edit')->with('status', 'Settings saved.');
    }

    public function downloadBackup(): BinaryFileResponse
    {
        $path = $this->latestBackupFile();
        abort_if($path === null, 404, 'No SQLite backup file found.');

        return response()->download($path, basename($path));
    }

    private function latestBackupFile(): ?string
    {
        $backupDir = storage_path('app/backups');
        if (! File::isDirectory($backupDir)) {
            return null;
        }

        $files = collect(File::glob($backupDir.DIRECTORY_SEPARATOR.'aeromonitor-*.sqlite'))
            ->sortDesc()
            ->values();

        return $files->first();
    }
}
