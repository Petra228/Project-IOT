# Tasks — AeroMonitor

> Legend: `[ ]` todo · `[~]` in progress · `[x]` done · `[!]` blocked.
> Priority: **P0** critical · **P1** high · **P2** normal · **P3** nice-to-have.

## Phase 1 — Bootstrap & Environment Setup
- [x] **T1.1 (P0)** Scaffold a fresh Laravel project in `d:\Kuliah\air_monitor3` and initialize Git (`main` branch).
- [x] **T1.2 (P0)** Configure `APP_NAME=AeroMonitor`, `APP_TIMEZONE=UTC`, SQLite (`database/database.sqlite`) with `WAL` + `busy_timeout=5000` boot pragmas, `CACHE_STORE=file`, `QUEUE_CONNECTION=sync`, `.env.example` (`AEROMONITOR_PUBLIC_READ=false`, `AEROMONITOR_REGISTRATION_ENABLED=false`, `MAIL_*`, `AEROMONITOR_*`, `THINGSPEAK_BASE_URL`), and Apache `.htaccess` protection.
- [x] **T1.3 (P0)** Verify Composer (Pest, Laravel Pint) and NPM (`tailwindcss` v4, `@tailwindcss/vite`, `alpinejs`, `@alpinejs/persist`, `chart.js`) dependencies.
- [x] **T1.4 (P0)** Author `config/aeromonitor.php` (all PRD §5 defaults, thresholds, timing limits, allowed timezones/date formats, support links) and `config/services.php` with zero `env()` calls outside `config/`.
- [x] **T1.5 (P1)** Verify app boot, `npm run build`, and `php artisan config:cache && php artisan config:clear`.

## Phase 2 — Data Model, Authentication & Account
- [x] **T2.1 (P0)** Create clean migrations for `users`, `app_settings`, `devices`, `telemetry_readings` (unique `(device_id, recorded_at)`), `alert_rules`, `alerts`, `device_commands`, and Laravel standard tables (`notifications`, `password_reset_tokens`, `sessions`; no `cache` or `jobs` table).
- [x] **T2.2 (P0)** Implement models (`User`, `AppSetting::current()`, `Device` with `encrypted` casts & online/calibration helpers, `TelemetryReading`, `AlertRule`, `Alert`, `DeviceCommand`) and model factories.
- [x] **T2.3 (P1)** Create seeders (`UserSeeder`, `AlertRuleSeeder`, `DeviceSeeder`, `DatabaseSeeder`) and `php artisan aeromonitor:create-user`.
- [x] **T2.4 (P0)** Implement built-in authentication (`LoginController` with `5/min` email+IP `RateLimiter`, safe relative `redirect_to` support, and `open_login` flash on failure; `RegisterController` returning `404` when disabled; `LogoutController`; `PasswordResetController`), `EnsurePublicReadOrAuth` middleware, and auth views.
- [x] **T2.5 (P1)** Implement `AccountController` (`/account`, `/account/password`) and Pest tests (`AuthTest`, `AccountTest`).

## Phase 3 — Services, Scheduler & JSON API
- [x] **T3.1 (P1)** Implement `UnitConverter` (`°C <-> °F`, whole-number temp/humidity, Gas Index computation with `180 s` warm-up guard, PRD §5 status classifiers, timezone/date formatting) and `PreferenceResolver`.
- [x] **T3.2 (P0)** Implement `SensorDataService` (incremental `field1–field5` ThingSpeak sync, `8 s` timeout, 15 s sync-on-read freshness, `live|1d|7d|30d` overview, hourly history + daily series, clean-air median baseline calibration, `apiError` local fallback) and `TalkBackService` (`RESTART`, `INTERVAL_<n>`, supersede, confirm via `field4`/`field5`, 10-min expiry).
- [x] **T3.3 (P0)** Implement `AlertEvaluator` (dedupe active/acknowledged per `(rule, device)`, `2` consecutive in-range auto-resolve, `device_offline` evaluation, immediate resolve on rule disable/delete, null skip).
- [x] **T3.4 (P1)** Implement `AlertTriggered` notification (database + email with safe `try/catch`) and scheduled commands in `routes/console.php` (`aeromonitor:sync`, `aeromonitor:backup` via SQLite `VACUUM INTO` keeping latest 7, `aeromonitor:prune`) with `withoutOverlapping()`.
- [x] **T3.5 (P0)** Implement `/api/*` controllers on web middleware (`DeviceOverviewController`, `DeviceHistoryController`, `DeviceStatusController` with guest redaction, `NotificationController`).

## Phase 4 — Design System & Application Shell
- [x] **T4.1 (P0)** Author `resources/css/app.css` Tailwind v4 `@theme` Teal dark flat tokens, `Inter` + `JetBrains Mono`, `<dialog>` scroll/backdrop rules, and `prefers-reduced-motion` / `prefers-contrast`.
- [x] **T4.2 (P1)** Build `<x-ui.icon>` (inline Lucide SVGs with `aria-hidden="true"`) and `<x-ui.logo>` (monochrome `A` mark).
- [x] **T4.3 (P1)** Build 26 Blade UI components in `resources/views/components/ui/*`.
- [x] **T4.4 (P0)** Build `components/layouts/app.blade.php` (`240px` desktop sidebar, `56px` mobile drawer, top-bar device switcher, notifications popover, native sign-in `<dialog>`).
- [x] **T4.5 (P1)** Bootstrap `resources/js/app.js`, `alpine/*`, and `charts/*`.

## Phase 5 — Pages & Interactive Features
- [x] **T5.1 (P0)** Build **Dashboard** (`/dashboard`) with 3 KPI cards (`mV` secondary text when uncalibrated), `Live | 1 Day | 1 Week | 1 Month` dual Y-axis trend chart, zero-device empty state, and 15 s polling with `5x` backoff.
- [x] **T5.2 (P0)** Build **Historical Data** (`/history` + `/history/export`) with `<= 31`-day date picker, metric multi-select, `24`/page hourly table, `Window Summary`, dual Y-axis `Daily Trend` chart, and RFC 4180 CSV export.
- [x] **T5.3 (P0)** Build **Alerts** (`/alerts`) with debounced search, type/status filters, `Acknowledge`, rule switches + Create/Edit/Delete `<dialog>`, and monthly statistics.
- [x] **T5.4 (P0)** Build **Devices** (`/devices`) with search/status filter, device cards, Settings/Calibration/Restart/Delete `<dialog>`s, guest redaction, `Device Summary`, and auth-only `ThingSpeak Usage`.
- [x] **T5.5 (P0)** Build **Settings** (`/settings`, signed-in only) with 3 numbered sections, `beforeunload` dirty guard, Account links, System & Storage (`Download latest backup`), and Support links.
- [x] **T5.6 (P1)** Write comprehensive Pest Unit and Feature tests covering all routes, API contracts, guest/auth gates, redaction, commands, calibration, CSV export, and scheduled commands.

## Phase 6 — QA, Accessibility Audit & Production Build
- [x] **T6.1 (P1)** Audit WCAG AA contrast, `aria-live="polite"`, `role="switch"`, table `<caption>`/`scope="col"`, and explicit status text.
- [x] **T6.2 (P1)** Verify keyboard navigation, native `<dialog>` focus & `Esc` handling, `:focus-visible`, and `prefers-reduced-motion`.
- [x] **T6.3 (P1)** Verify responsive fluid layouts and zero visual rule violations (zero purple, zero gradients, zero glows, zero emojis, zero inline `style=""`).
- [x] **T6.4 (P0)** Run `php artisan test --compact`, `vendor/bin/pint`, and `php artisan config:cache && php artisan config:clear`.
- [x] **T6.5 (P0)** Run `npm run build` and verify `public/build` and `.htaccess`.

## Phase 7 — Future Scope *(Requires PRD Update & Approval)*
- [ ] **T7.1 (P3)** Estimated CO2-equivalent from MQ-135 using `Rs/R0` with temperature/humidity compensation.
- [ ] **T7.2 (P3)** User-management UI and role-based access control (Admin vs Viewer).
- [ ] **T7.3 (P3)** Automated off-site backups.
- [ ] **T7.4 (P3)** Bahasa Indonesia localisation.
- [ ] **T7.5 (P3)** PDF report export; weekly/monthly digest emails.
- [ ] **T7.6 (P3)** Background push notifications (Service Worker + VAPID keys).
- [ ] **T7.7 (P3)** Telegram / WhatsApp alert webhooks.
- [ ] **T7.8 (P3)** Over-the-air (OTA) firmware updates.
