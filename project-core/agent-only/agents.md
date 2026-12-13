# AGENTS.md — Instructions for AI Agents

> Audience: AI coding agents only. Read this file first, then `../prd.md`, `../hardware.md`, `../techstack.md`, `../design.md`, and `../rules.md`.

## 1. Mission
Build, maintain, and evolve **AeroMonitor**, a Laravel multi-device IoT household indoor-environment monitor in `d:\Kuliah\air_monitor3` for ESP32 + DHT11 + MQ-135 units (`prd.md` & `hardware.md`). The app incrementally syncs ThingSpeak `field1–field5` feeds into SQLite `telemetry_readings`, computes a relative **Gas Index** from per-device clean-air baselines, evaluates alert rules, sends database & email notifications, exports RFC 4180 CSV reports, and controls devices via ThingSpeak TalkBack (`RESTART`, `INTERVAL_<n>`). Work sequentially against `plan.md` and keep `task.md` up to date.

## 2. Source of Truth (priority order)
1. Direct user instructions.
2. `../rules.md` (coding, security, API, and UI compliance rules).
3. `../prd.md` and `../hardware.md` (what to build, sensor semantics, contracts) -> `../techstack.md` -> `../design.md` (how it looks).
4. `plan.md` (roadmap) -> `task.md` (current work items).
5. Existing code conventions.

## 3. Project Quick Facts
| Item | Value |
|---|---|
| App root | `d:\Kuliah\air_monitor3` |
| Core services | `SensorDataService`, `TalkBackService`, `AlertEvaluator`, `PreferenceResolver`, `UnitConverter` |
| Models | `User`, `AppSetting` (`current()`), `Device`, `TelemetryReading`, `AlertRule`, `Alert`, `DeviceCommand` |
| Web controllers | `DashboardController`, `HistoryController`, `HistoryExportController`, `AlertController`, `AlertRuleController`, `DeviceController`, `DeviceCommandController`, `DeviceSelectionController`, `SettingsController`, `AccountController`, `Auth/*` |
| JSON API controllers (`/api` on web middleware) | `Api/DeviceOverviewController`, `Api/DeviceHistoryController`, `Api/DeviceStatusController`, `Api/NotificationController` |
| Scheduler (`routes/console.php`) | `aeromonitor:sync` (1m), `aeromonitor:backup` (02:00), `aeromonitor:prune` (02:30) |
| Frontend entry | `resources/js/app.js` -> `alpine/*`, `charts/*` |
| UI components | `resources/views/components/ui/*` (26 primitives) + `components/layouts/app.blade.php` |
| Tests | `tests/Feature/*Test.php`, `tests/Unit/*Test.php` |
| DB, Cache, Queue, Timezone | SQLite (`WAL` + `busy_timeout=5000`) / `file` cache / `sync` queue / UTC storage, default display `Asia/Jakarta` |

## 4. Operating Procedure
1. **Understand** — Read relevant files and `../prd.md` + `../design.md` before editing.
2. **Plan** — Find or add the item in `task.md`; mark it `[~]` (in progress).
3. **Implement** — Smallest clean change satisfying the task; follow `../rules.md` and `../design.md`.
4. **Verify**
   - `php artisan test --compact` (all green)
   - `vendor/bin/pint --test` clean after running `vendor/bin/pint`
   - `npm run build` if JS/CSS/Blade changed
   - `php artisan config:cache && php artisan config:clear`
   - UI compliance check against `../design.md` §1–2 (no emojis, teal accent `#14b8a6` / `#0f766e`, state-only badges, max 1 primary CTA per region, fluid responsive grids, native `<dialog>`, 5 flat nav items, dual Y-axis charts)
5. **Record** — Mark task `[x]` in `task.md`; update `plan.md` if phase status changed.
6. **Report** — Concise summary: what changed, files touched, test result, open questions.

## 5. Hard Constraints (Never Do)
- **Never** echo or log stored `devices.thingspeak_read_api_key` or `devices.talkback_api_key` values—always keep them encrypted and display a `Configured` state to signed-in users only.
- **Never** expose ThingSpeak channel IDs, TalkBack app IDs, API keys, `device_commands`, `usage`, backups, Settings, or Account to unauthenticated guests.
- **Never** present MQ-135 output as ppm or CO2-equivalent.
- **Never** remove `auth` middleware from mutation routes (`alerts.acknowledge`, `alert-rules.*`, `devices.*`, `settings.*`, `account.*`, `/api/notifications/*`).
- **Never** set `AEROMONITOR_PUBLIC_READ=true` or `AEROMONITOR_REGISTRATION_ENABLED=true` by default in `.env.example` or `config/aeromonitor.php`.
- **Never** queue a `RECONNECT` TalkBack command (only `RESTART` and `INTERVAL_<n>` are supported).
- **Never** call real ThingSpeak, TalkBack, or SMTP servers from tests or scripts — always `Http::fake()`, `Mail` mocks, and `Notification::fake()`.
- **Never** print, log, or commit `.env` values.
- **Never** introduce emojis, purple colors, background/text gradients, radial glows, or inline `style=""` attributes.
