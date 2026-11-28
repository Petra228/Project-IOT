# Tech Stack — AeroMonitor

## 1. Summary

| Layer | Technology | Version / Notes |
|---|---|---|
| Language (backend) | PHP | ^8.3 |
| Framework | Laravel | ^13 (built-in Auth, Mail, Notifications, Scheduler) |
| Database | SQLite (`database/database.sqlite`) | WAL journal mode + `busy_timeout = 5000`; stores app state & `telemetry_readings` mirror |
| Cache & Queue | File cache (`CACHE_STORE=file`) / Sync queue (`QUEUE_CONNECTION=sync`) | Prevents SQLite write-lock contention and removes daemon requirements on shared hosting |
| Templating | Blade + UI Component Library (`components/ui/*`) | Laravel Blade |
| Frontend reactivity | Alpine.js + `@alpinejs/persist` | ^3 |
| Charts | Chart.js | ^4 (dual Y-axis line) |
| CSS | Tailwind CSS (`@tailwindcss/vite`, `@theme` tokens only) | ^4 |
| Icons | Lucide inline Blade SVGs (`<x-ui.icon />`) + custom `<x-ui.logo />` | — |
| Bundler | Vite + `laravel-vite-plugin` | Installed via Laravel scaffold |
| Testing | Pest (+ `pest-plugin-laravel`), PHPUnit | ^4.7 / ^4.1 |
| Code style | Laravel Pint | ^1.27 |
| IoT cloud | ThingSpeak (Channel feeds `field1`–`field5` + TalkBack per device) | REST |
| Mail | Laravel Mail (`MAIL_*` SMTP) | Password resets, alert emails (`log` in local dev) |
| Fonts | Google Fonts — `Inter` (UI/KPIs), `JetBrains Mono` (ticks/table times/firmware) | — |
| Hosting target | Apache shared hosting (`.htaccess` -> `public/`, cron `schedule:run`) | — |

## 2. Architecture

```mermaid
flowchart LR
    Device["ESP32 + DHT11 + MQ-135"] -- "write field1..5" --> TS["ThingSpeak Channels"]
    Device -- "poll commands" --> TB["ThingSpeak TalkBack"]
    subgraph Laravel["Laravel App"]
        SDS["SensorDataService (sync + queries)"]
        TBS["TalkBackService (RESTART / INTERVAL_n)"]
        AE["AlertEvaluator"]
        SCH["Laravel Scheduler (cron 1m)"]
        AUTH["Built-in Auth & RateLimiter"]
        PR["PreferenceResolver (User / AppSetting)"]
        DB[("SQLite WAL: users, devices, telemetry_readings, alerts, alert_rules, device_commands, app_settings, notifications")]
        MAIL["Laravel Mail (SMTP sync + try/catch)"]
        CTRL["Web & /api Controllers"]
    end
    TS -- "feeds.json" --> SDS
    SDS -- "upsert" --> DB
    TBS -- "commands.json POST" --> TB
    SCH --> AE
    SCH --> SDS
    AE --> DB
    AE --> MAIL
    CTRL --> SDS
    CTRL --> TBS
    CTRL --> PR
    CTRL --> AUTH
    CTRL --> DB
    Browser["Browser: Blade + Alpine + Chart.js"] -- "GET / POST / PUT / PATCH / DELETE" --> CTRL
```

### Request & Background Flow
1. **Authentication & Preferences** — `AEROMONITOR_PUBLIC_READ=false` and `AEROMONITOR_REGISTRATION_ENABLED=false` by default; accounts are created via `php artisan aeromonitor:create-user` or `UserSeeder`. When public read mode is enabled, guests view read-only pages with mutation controls hidden, credentials/commands/usage redacted, and household defaults resolved from `AppSetting::current()`. Signed-in users authenticate via `/login` or the native `<dialog>` modal (`Auth::attempt` + `RateLimiter`, returning to `redirect_to`) and persist preferences in `users` (`Location Name` in `app_settings`).
2. **Telemetry Sync & Live Polling** — Every minute `aeromonitor:sync` calls `SensorDataService::syncDevice()`, incrementally fetching new ThingSpeak `field1–field5` entries (`start=last_recorded_at`), computing `gas_index` when calibrated and past warm-up (`uptime_seconds >= 180`), upserting into `telemetry_readings`, and reconciling pending `device_commands`. `DashboardController` and `GET /api/devices/{device}/overview` apply 15 s sync-on-read freshness (`live|1d|7d|30d`), falling back cleanly to local `telemetry_readings` with `apiError: true` if ThingSpeak fails.
3. **Historical Explorer & CSV Export** — `HistoryController`, `GET /api/devices/{device}/history`, and `HistoryExportController` query `telemetry_readings` directly (hourly averages across `from..to`, default last 7 days ending today, max `31` days, `24` rows/page), compute `avg`/`min`/`max` summary and daily trend points, and stream RFC 4180 CSV (`fputcsv`).
4. **Alerts & Maintenance Scheduler** — Shared-hosting cron runs `php artisan schedule:run` every minute, executing `aeromonitor:sync` (every minute), `aeromonitor:backup` (daily `02:00`, SQLite `VACUUM INTO`, latest 7 kept), and `aeromonitor:prune` (daily `02:30`, `90`-day telemetry & `30`-day command pruning).
5. **Device Control** — `DeviceController` and `DeviceCommandController` persist/delete device metadata & encrypted keys, calibrate MQ-135 clean-air baselines (`median` of last 15 min, >= 5 post-warmup readings), and queue TalkBack commands (`RESTART`, `INTERVAL_<n>`).

## 3. Directory Map

```text
d:\Kuliah\air_monitor3\
├── app/
│   ├── Console/Commands/
│   │   ├── SyncDevicesCommand.php             # aeromonitor:sync
│   │   ├── BackupDatabaseCommand.php          # aeromonitor:backup (VACUUM INTO)
│   │   ├── PruneTelemetryCommand.php          # aeromonitor:prune
│   │   └── CreateUserCommand.php              # aeromonitor:create-user
│   ├── Http/
│   │   ├── Middleware/EnsurePublicReadOrAuth.php
│   │   └── Controllers/
│   │       ├── Auth/{Login,Register,Logout,PasswordReset}Controller.php
│   │       ├── Api/{DeviceOverview,DeviceHistory,DeviceStatus,Notification}Controller.php
│   │       ├── DashboardController.php
│   │       ├── HistoryController.php
│   │       ├── HistoryExportController.php
│   │       ├── AlertController.php
│   │       ├── AlertRuleController.php
│   │       ├── DeviceController.php
│   │       ├── DeviceCommandController.php
│   │       ├── DeviceSelectionController.php
│   │       ├── SettingsController.php
│   │       └── AccountController.php
│   ├── Models/
│   │   ├── User.php
│   │   ├── AppSetting.php
│   │   ├── Device.php
│   │   ├── TelemetryReading.php
│   │   ├── AlertRule.php
│   │   ├── Alert.php
│   │   └── DeviceCommand.php
│   ├── Notifications/AlertTriggered.php
│   └── Services/
│       ├── SensorDataService.php
│       ├── TalkBackService.php
│       ├── AlertEvaluator.php
│       ├── PreferenceResolver.php
│       └── UnitConverter.php
├── config/{aeromonitor.php,services.php}
├── database/{migrations/,factories/,seeders/}
├── resources/
│   ├── css/app.css
│   ├── js/
│   │   ├── app.js
│   │   ├── alpine/{shell,auth-modal,notifications,dashboard,history,alerts,devices,settings}.js
│   │   └── charts/{theme,trend-chart,daily-trend-chart}.js
│   └── views/
│       ├── components/layouts/app.blade.php
│       ├── components/ui/*
│       ├── dashboard.blade.php
│       ├── history/index.blade.php
│       ├── alerts/index.blade.php
│       ├── devices/index.blade.php
│       ├── settings/edit.blade.php
│       ├── account/{edit,password}.blade.php
│       └── auth/{login,register,forgot-password,reset-password}.blade.php
├── routes/{web.php,console.php}
├── tests/{Unit/*Test.php,Feature/*Test.php}
├── public/build/
├── .env.example
└── .htaccess
```

## 4. Configuration / Environment

Application-specific config resides in `config/aeromonitor.php`:

| Env Variable | Config Key | Default / Notes |
|---|---|---|
| `CACHE_STORE` | `cache.default` | `file` |
| `QUEUE_CONNECTION` | `queue.default` | `sync` |
| `AEROMONITOR_PUBLIC_READ` | `aeromonitor.public_read` | `false` (private by default) |
| `AEROMONITOR_REGISTRATION_ENABLED` | `aeromonitor.registration_enabled` | `false` (`/register` returns `404`) |
| `AEROMONITOR_RETENTION_DAYS` | `aeromonitor.retention_days` | `90` |
| `AEROMONITOR_DOCS_URL` | `aeromonitor.support.docs_url` | Documentation URL |
| `AEROMONITOR_SUPPORT_EMAIL` | `aeromonitor.support.email` | `support@aeromonitor.local` |
| `THINGSPEAK_BASE_URL` | `services.thingspeak.base_url` | `https://api.thingspeak.com` |
| `MAIL_*` | `mail.*` | SMTP settings for password resets and alert emails |

## 5. Commands

| Task | Command |
|---|---|
| Production cron (shared hosting) | `* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1` |
| Production frontend build | `npm run build` (commit `public/build`) |
| Create household user | `php artisan aeromonitor:create-user` |
| Tests | `php artisan test --compact` |
| Format PHP | `vendor/bin/pint` |
| Config cache verify | `php artisan config:cache && php artisan config:clear` |
