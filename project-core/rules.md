# Project Rules — AeroMonitor

These rules apply to every contributor (human or AI). Authoritative product requirements and sensor semantics live in `prd.md` and `hardware.md`.

## 1. General
- Follow existing conventions; check sibling files before creating or editing one.
- Do **not** create new top-level folders or add/upgrade Composer or NPM dependencies without approval.
- Keep changes small and focused; one concern per commit.
- Use descriptive names (`isTalkbackConfigured`, not `tb()`).
- Do not delete tests without approval.
- Never use emojis anywhere in code, Blade views, flash messages, JavaScript strings, or markdown documentation.

## 2. Backend (PHP / Laravel)
- PHP 8.3+ features: constructor property promotion, explicit return types, typed parameters.
- Always use curly braces for control structures.
- Prefer PHPDoc (with array shapes) over inline comments.
- **Never call `env()` outside `config/`.** Read configuration via `config('aeromonitor.*')`, `config('services.*')`, and `config('mail.*')`.
- All ThingSpeak Channel access goes through `App\Services\SensorDataService` (parameterised per `Device`), and all TalkBack access goes through `App\Services\TalkBackService` (parameterised per `Device`) — never call `Http::` directly from controllers, commands, or views.
- External HTTP calls must have an `8 s` timeout and catch failures so telemetry endpoints set `apiError = true` instead of throwing.
- **SQLite Concurrency & Runtime Drivers:** Configure SQLite with `WAL` journal mode and `busy_timeout = 5000` on connection boot (skipping WAL on `:memory:`). Use `CACHE_STORE=file` and `QUEUE_CONNECTION=sync` so cache locks and mail do not stall or lock SQLite on shared hosting. Wrap notification/SMTP mail calls in `try/catch` and log errors rather than failing cron or HTTP requests.
- **Safe Backups & Pruning:** `aeromonitor:backup` must use SQLite `VACUUM INTO` (never raw file copies of a live WAL database), keep the latest `7` daily backups, and update `app_settings.last_backup_at`. `aeromonitor:prune` deletes `telemetry_readings` older than `config('aeromonitor.retention_days')` (`90` days) and `device_commands` older than `30` days.
- **Authentication & Authorization:** Default `AEROMONITOR_PUBLIC_READ=false` and `AEROMONITOR_REGISTRATION_ENABLED=false`. `/register` returns `404` when disabled. Protect all mutation routes (`alerts.acknowledge`, `alert-rules.*`, `devices.store/update/calibrate/destroy/restart`, `/settings*`, `/account*`, `/api/notifications/*`) with `auth` middleware.
- **Guest Data Redaction (when `AEROMONITOR_PUBLIC_READ=true`):** Guests may read Dashboard, History (+ CSV), Alerts, Devices, and read-only `/api/devices*`, **but** ThingSpeak channel IDs, TalkBack app IDs, API keys or `Configured` states, `device_commands`, `usage`, backups, Settings, and Account must never be exposed to unauthenticated responses (Blade or JSON). Hide mutation controls for guests rather than merely disabling them.
- **Delete Endpoints:** Provide auth-gated `DELETE /devices/{device}` (`devices.destroy`, updating active session device if deleted) and `DELETE /alert-rules/{alertRule}` (`alert-rules.destroy`, leaving alert history intact with `alert_rule_id = null`).
- **Rate Limiting:** Throttle login attempts (`RateLimiter`) at `5` attempts per minute per email + IP.
- **Secret Protection:** Encrypt `devices.thingspeak_read_api_key` and `devices.talkback_api_key` using Laravel `encrypted` model casts. Never echo stored API keys back in Blade views, JSON responses, or logs. Display a non-secret `Configured` indicator for signed-in users only.
- **Single-Row App Settings:** Always read/update `AppSetting::current()`; never insert extra rows in `app_settings`.
- **Unit & Sensor Integrity:** All temperatures in ThingSpeak, `telemetry_readings`, alerts, and rules are stored in Celsius (`°C`); convert to `°F` only at presentation and export time via `UnitConverter`. Display DHT11 temperature and humidity as whole numbers. Compute MQ-135 `gas_index = round(gas_mv / device.gas_baseline_mv * 100)` at sync time (null when uncalibrated or `uptime_seconds < 180`), and never present MQ-135 output as ppm or CO2-equivalent.
- **Scheduled Jobs:** Every command in `routes/console.php` (`aeromonitor:sync`, `aeromonitor:backup`, `aeromonitor:prune`) must be idempotent and use `->withoutOverlapping()`.
- Validate all input with `$request->validate()` (`publish_interval` bounds `20–3600`, history date span max `31` days).
- Use named routes and `route()` for links; create files via `php artisan make:* --no-interaction`.
- Run `vendor/bin/pint` after changing PHP.

## 3. API Contract (`/api/*` on Web Middleware)
- JSON endpoints under `/api` live in `routes/web.php` (`web` middleware) so session authentication, selected device session state, and CSRF tokens work seamlessly.
- Do not rename or remove `/api/*` response keys without updating JS consumers and Pest tests in the same change.
- Telemetry endpoints (`GET /api/devices/{device}/overview`, `GET /api/devices/{device}/history`) always return HTTP `200` with `apiError: true` on upstream failure.
- Dashboard `range` whitelist is fixed: `live`, `1d`, `3d`, `7d`, `30d`. Unknown values fall back safely to `live`.
- History `from`/`to` dates default to the last `7` days ending today and clamp/fallback safely to valid ranges (`<= 31` days). `metrics` defaults to all three (`temperature`, `humidity`, `gas_index`) if empty or invalid.
- CSV export (`GET /history/export`) streams RFC 4180 CSV via `fputcsv` (one row per hourly bucket) and respects `from`, `to`, selected `metrics`, temperature unit, date format, and timezone.
- ThingSpeak field mapping is fixed (`hardware.md` §6): `field1` = temperature (`°C`), `field2` = humidity (`%`), `field3` = MQ-135 voltage (`mV`, `0–5000`), `field4` = reported publish interval (`s`), `field5` = uptime since boot (`s`).
- `/api/devices` must omit `latestCommand` and `usage` (and never include channel IDs, app IDs, or API keys) when the caller is a guest.

## 4. Alerts & TalkBack Commands
- **Alert Deduplication:** `AlertEvaluator` must never create a new alert for an `(alert_rule_id, device_id)` pair while an `active` or `acknowledged` alert already exists for that pair.
- **Alert Auto-Resolution:** An active or acknowledged metric alert resolves automatically after `2` consecutive in-range readings (`in_range_count >= 2`), and immediately (`resolved_at = now()`) whenever its parent `AlertRule` is disabled or deleted.
- **Device Offline Rule:** `device_offline` rules trigger when `now - last_seen_at > max(3 * publish_interval, 120 s)` (or never reported) and resolve when the device is Online again.
- **TalkBack Allowed Commands:** `RESTART` and `INTERVAL_<n>` (`20–3600 s`). (`RECONNECT` is disallowed—offline devices cannot poll TalkBack.) Pending commands in `device_commands` are confirmed via `field4`/`field5` or expired after `10` minutes.
- Log every TalkBack queue attempt (`Log::info` on success, `Log::error` on failure). Never log API keys.

## 5. Frontend & Design Compliance
- Alpine components live in `resources/js/alpine/` and are registered in `resources/js/app.js` with `Alpine.data()`.
- Chart creation/update goes exclusively through `resources/js/charts/trend-chart.js` and `daily-trend-chart.js` with defaults from `charts/theme.js`. Both charts use dual Y-axes (`y` left for Temperature/Humidity, `y1` right for Gas Index or `mV` when uncalibrated) and update in place with `animation: false`.
- Pass server state to Alpine via `Js::from(...)` — never interpolate raw PHP into JS expressions. Clean up timers and observers in `destroy()`.
- **Single Source of Truth for Tokens:** Define all design tokens in `resources/css/app.css` `@theme`. Never duplicate `:root` tokens in `layouts/app.blade.php` and never add inline `style=""` attributes in Blade views.
- **Teal Accent Discipline:** Use `#14b8a6` (`--color-accent`) for accent text/icons/series and `#0f766e` (`--color-accent-fill`) with `#ffffff` text for solid fills. Zero purple hues, zero background gradients, zero radial glows, zero gradient text.
- **State-Only Badges & CTA Cap:** Use pill badges strictly for status/counts with text labels. Allow at most `1` primary solid CTA per view region.
- **Modals & Auth Gates:** Use native `<dialog>` (`showModal()`) for the sign-in modal, delete confirmations, and management dialogs. Hide auth-gated mutation controls for guests.
- **Preference Resolution Order:** Resolve display preferences via `PreferenceResolver`: authenticated `User` -> `AppSetting::current()` defaults (guests see household defaults).
- **Sparing Glass Effects:** Apply `backdrop-filter: blur(...)` only to `<dialog>::backdrop` and the mobile drawer backdrop.
- After frontend changes, run `npm run build` and commit `public/build` (shared-hosting deploy).

## 6. Accessibility
- Interactive controls must be keyboard reachable with `:focus-visible` outline (`2px solid var(--color-accent)`).
- Live telemetry and notification unread badge counts use `aria-live="polite"`; decorative Lucide icons carry `aria-hidden="true"`.
- Toggles use `role="switch"` and `aria-checked`; historical tables use `<caption>` and `scope="col"`.
- Status indicators always pair color with explicit text (never color-only).
- Respect `prefers-reduced-motion` and `prefers-contrast`.
- Maintain WCAG AA (`>= 4.5:1`) contrast across all text and solid button pairs; primary touch targets `>= 44px` (compact `36px` secondary in-card buttons allowed with `>= 8px` gap).

## 7. Testing
- Pest feature and unit tests must cover all routes, API endpoints, auth/guest gates, guest data redaction, preferences, `telemetry_readings` sync, alerts/rules/evaluation/delete/auto-resolve, CSV exports, devices/TalkBack/commands/calibration/delete, notifications, and scheduled commands.
- Always use `Http::fake()`, `Mail::fake()`, and `Notification::fake()` — tests must never perform real network calls or send real emails.
- Explicitly test both **guest** and **authenticated** behaviour for every gated route, redaction rule, and action.
- Use `RefreshDatabase` and model factories.
- Run `php artisan test --compact` before every commit; all tests must pass.

## 8. Database
- Keep clean, reversible migrations for `users` (preference columns), `app_settings`, `devices`, `telemetry_readings`, `alert_rules`, `alerts`, `device_commands`, and Laravel standard tables (`notifications`, `password_reset_tokens`, `sessions`).
- Do not create a `cache` table or `jobs` table for v1.

## 9. Security & Git
- Secrets belong only in `.env` (git-ignored). Never commit real keys or paste them into docs.
- Keep `.htaccess` protections (dotfiles, `artisan`, `composer.json`, `database/`, `storage/`, `project-core/`, etc.).
- Keep commits clean and descriptive (`feat: …`, `fix: …`, `chore: …`, `docs: …`).
