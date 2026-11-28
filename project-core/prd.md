# Product Requirements Document — AeroMonitor

> **Owns:** what the product does, every threshold and numeric default, sensor semantics, alert behaviour, the data model, and the JSON API contract. Other documents reference this file instead of repeating its values. Device-side behaviour lives in `hardware.md`.

## 1. Overview

**AeroMonitor** is a household indoor-environment monitor. ESP32 units with a DHT11 and an MQ-135 publish readings to **ThingSpeak**. A Laravel web app mirrors those readings into SQLite, shows live and historical data, raises alerts, emails household members, exports CSV, and sends restart/interval commands to devices through **ThingSpeak TalkBack**.

| Item | Value |
|---|---|
| Hardware | ESP32 + DHT11 + MQ-135, one ThingSpeak channel per device (`hardware.md`) |
| Measured values | Temperature (`°C`), relative humidity (`%`), MQ-135 voltage (`mV`) turned into a relative **Gas Index** |
| Data path | Device -> ThingSpeak -> `SensorDataService::syncDevice()` -> SQLite `telemetry_readings` -> every page and API |
| Device control | ThingSpeak TalkBack (`RESTART`, `INTERVAL_<n>`) with confirmation from telemetry |
| Users | 1–5 household members with equal permissions |
| Hosting | Apache shared hosting, SQLite, one cron entry |
| Context | University (Kuliah) IoT project |

## 2. Problem Statement

ThingSpeak's own charts show raw fields per channel. They do not interpret readings, compare devices, raise alerts, email anyone, or let you change a device's behaviour. AeroMonitor gives a household one place to see whether the air at home is comfortable and clean, and to be told when it isn't.

## 3. Goals & Non-Goals

### Goals
- **G1 Live view:** current temperature, humidity and Gas Index per device, with status words and a trend chart.
- **G2 History:** hourly table, daily trend chart, summary and CSV export for any window up to 31 days.
- **G3 Alerts:** configurable rules, deduplicated incidents, auto-resolution, in-app and email notification.
- **G4 Device management:** add/edit/delete devices, restart them, change their publish interval, capture the MQ-135 clean-air baseline, and see whether commands were applied.
- **G5 Honest sensing:** never present MQ-135 output as ppm or as a health index; show calibration state openly.
- **G6 Runs on shared hosting:** SQLite, file cache, sync queue, one cron line, prebuilt assets.

### Non-Goals (v1)
- Role-based access control; every signed-in user can do everything.
- A user-management UI (accounts are created with an artisan command).
- Gas concentration in ppm or CO₂-equivalent estimates.
- Native mobile apps, PDF export, scheduled digest emails, browser push notifications, OTA firmware updates.
- Guest personal preferences (guests see household defaults).

## 4. Users

| Persona | Description | Needs |
|---|---|---|
| **Household member** | Signed-in user. All members have the same permissions. | Watch readings, receive alerts, manage devices and rules, export data. |
| **Guest** | Only exists when public read mode is enabled (FR-9), e.g. for a lecturer demo. | View dashboard, history, alerts and devices without seeing credentials or changing anything. |

## 5. Sensor Semantics & Defaults (single source of truth)

All values below are defaults in `config/aeromonitor.php`. Temperatures are stored and evaluated in `°C`; `°F` is presentation only.

### 5.1 Temperature (DHT11, displayed as whole numbers)

| Range (`°C`) | Status | Tone |
|---|---|---|
| `< 18` | Cold | warn |
| `18–28` | Comfortable | ok |
| `> 28–32` | Warm | warn |
| `> 32` | Hot | danger |

### 5.2 Humidity (DHT11, whole `%`)

| Range | Status | Tone |
|---|---|---|
| `< 30` | Dry | warn |
| `30–65` | Optimal | ok |
| `> 65–75` | Humid | warn |
| `> 75` | Very Humid | danger |

### 5.3 Gas Index (MQ-135, relative)

- **Definition:** `gas_index = round(gas_mv / device.gas_baseline_mv * 100)`. `100` means "same as this device's clean-air baseline"; higher means more reducing gases or smoke. It is an approximation that rises with gas concentration, not a measured concentration.
- **Stored per reading** at sync time, so re-calibration affects only new readings.
- **Null** (no index) when the device has no baseline, or when the reading's `uptime_seconds < 180` (warm-up).

| Gas Index | Status | Tone |
|---|---|---|
| `<= 150` | Good | ok |
| `> 150–250` | Moderate | warn |
| `> 250–400` | Poor | warn |
| `> 400` | Very Poor | danger |
| no baseline | Uncalibrated | neutral (KPI shows raw `mV` as secondary text) |
| warm-up | Warming up | neutral |

- **Calibration:** the clean-air baseline is the median `gas_mv` of the device's readings from the last `15` minutes; at least `5` readings are required, all past warm-up, and the device must be Online. `calibrated_at` is set at capture.
- **Calibration due:** `calibrated_at` older than `30` days (a convention for drift, not a datasheet value).

### 5.4 Online / Offline (one definition, used everywhere)

- `offline_after = max(3 * device.publish_interval, 120 s)`.
- A device is **Online** when `now - last_seen_at <= offline_after`, otherwise **Offline**. A device that has never reported is Offline.
- The dashboard banner, device badges, the device switcher and the Device Offline alert rule all use this definition.

### 5.5 Timing & Limits

| Setting | Default |
|---|---|
| `publish_interval` (per device) | `60 s`, allowed `20–3600 s` |
| Dashboard poll interval | `15 s`; doubles on each consecutive `apiError`, capped at `5x` |
| Sync-on-read freshness | an overview request re-syncs the device if `last_synced_at` is older than `15 s` |
| Scheduled sync | every minute, all devices |
| Command expiry | `10` minutes without confirmation |
| Upstream HTTP timeout | `8 s` |
| Telemetry retention | `90` days |
| Backup retention | latest `7` daily backups |
| History window | max `31` days, default last `7` days ending today |
| ThingSpeak message budget | `8,200` messages/day (free tier, `hardware.md` §6) |
| Notification popover | latest `20` items |

### 5.6 Preferences

- Per user: `date_format` (`DD/MM/YYYY`, `MM/DD/YYYY`, `YYYY-MM-DD`), `timezone`, `temperature_unit` (`c` or `f`), `email_alerts` (bool).
- Household defaults in `app_settings` apply to guests and to new users.
- **Allowed time zones:** `Asia/Jakarta` (WIB, +07:00, default), `Asia/Makassar` (WITA, +08:00), `Asia/Jayapura` (WIT, +09:00), `UTC`. All are whole-hour offsets without daylight saving, so hourly and daily buckets stay correct.
- Timestamps are stored in UTC and converted on read.

## 6. Functional Requirements

### FR-1 Dashboard (`/dashboard`)
- **FR-1.1 KPI cards:** Temperature, Humidity, Gas Index for the active device, each with value, unit and status word from §5. Missing value shows `N/A`.
- **FR-1.2 Trend chart:** range control `Live | 1 Day | 3 Days | 1 Week | 1 Month` (`range=live|1d|3d|7d|30d`).

  | Range | Data |
  |---|---|
  | `live` | Raw readings from the last 60 minutes |
  | `1d` | 15-minute averages, last 24 h |
  | `3d` | 30-minute averages, last 3 days |
  | `7d` | 1-hour averages, last 7 days |
  | `30d` | 4-hour averages, last 30 days |

  Dual Y-axes: left for temperature and humidity, right for Gas Index. If the device is uncalibrated, the right axis plots `mV` and its title says so.
- **FR-1.3 Polling & banner:** poll the overview endpoint at the §5.5 interval. Show a banner when the device is Offline (§5.4) or the last response had `apiError: true` (data shown is the latest local data).
- **FR-1.4 Empty states:** no devices -> empty state with a link to `/devices`; device with no readings -> chart empty state.

### FR-2 History (`/history`)
- **FR-2.1 Filters:** `from`/`to` date inputs (max 31 days, default per §5.5), metric multi-select (Temperature, Humidity, Gas Index; at least one), all synced to the query string. Invalid input falls back to defaults.
- **FR-2.2 Hourly table:** hourly averages from `telemetry_readings`, newest first, **24 rows per page** (one day per page), columns limited to selected metrics, with `Prev / Page X of Y / Next`.
- **FR-2.3 Summary:** average, minimum and maximum per selected metric for the window.
- **FR-2.4 Daily trend chart:** one point per day in the window (max 31), same dual-axis layout as FR-1.2.
- **FR-2.5 CSV export (`GET /history/export`):** RFC 4180, streamed with `fputcsv`, honouring the window, selected metrics, the user's temperature unit, date format and time zone. One row per hourly bucket.

### FR-3 Alerts (`/alerts`)
- **FR-3.1 Feed:** paginated (10 per page), active first then newest; filters for text search (debounced 300 ms), type (`Temperature`, `Humidity`, `Gas Index`, `Device Offline`) and status (`Active | Resolved | All`, default `Active`). `?highlight={id}` scrolls to and highlights one alert.
- **FR-3.2 Actions:** `Acknowledge` on active alerts.
- **FR-3.3 Rules panel:** list of rules with enable switches; `+ New Rule` and click-to-edit open a dialog with `metric`, `operator` (`gt`/`lt`, hidden for Device Offline), `threshold` (entered in the user's temperature unit, stored in `°C`; hidden for Device Offline), device scope (`All devices` or one), `enabled`, and `Delete`.
- **FR-3.4 Default rules (seeded):** Temperature `> 32 °C` ON, Humidity `> 75 %` ON, Gas Index `> 250` ON, Device Offline ON.
- **FR-3.5 Monthly statistics:** counts of alerts triggered, acknowledged and resolved in the current calendar month.

#### Alert evaluation semantics
1. The scheduled sync evaluates each device's **new** readings (`recorded_at > device.last_evaluated_at`) in time order, then advances `last_evaluated_at`.
2. A metric rule triggers when its condition is true for a reading and no open (`active` or `acknowledged`) alert exists for the same `(rule, device)`.
3. Readings with a null value for the rule's metric are skipped (Gas Index rules therefore never fire for uncalibrated or warming-up devices).
4. For an open alert, each new in-range reading increments `in_range_count`; an out-of-range reading resets it to `0`. At `2` the alert resolves.
5. No new readings means no change: stale data neither triggers nor resolves metric alerts. The Device Offline rule covers that situation.
6. A Device Offline rule triggers when the device becomes Offline (§5.4) and resolves when it is Online again.
7. Disabling or deleting a rule resolves its open alerts immediately (`resolved_at = now()`). Deleted rules leave alert history intact (`alert_rule_id` set to null).
8. Each trigger sends an `AlertTriggered` database notification to every user, and an email to users with `email_alerts = true`. Mail failures are logged and never stop the sync.

### FR-4 Devices (`/devices`)
- **FR-4.1 Toolbar:** search by name or location, status filter (`All | Online | Offline`), `+ New Device`.
- **FR-4.2 Device cards:** name, location label, model, status badge (§5.4), calibration badge (`Uncalibrated` or `Calibration due`), live readings when Online or `Last seen <time>` when Offline, and the latest command with its state (`Restart queued 2 min ago`, `Interval 60 s confirmed`, `Restart expired`). Buttons: `Settings`, `Restart` (disabled when Offline, with the reason shown).
- **FR-4.3 Settings dialog:** `name`, `location_label`, `model` (default `ESP32 + DHT11 + MQ-135`), optional `firmware_version`, `thingspeak_channel_id`, `thingspeak_read_api_key` (write-only; shows `Configured` when set), `talkback_app_id`, `talkback_api_key` (write-only), `publish_interval` (presets `30 s`, `60 s`, `300 s` plus custom; saving a change queues `INTERVAL_<n>`), and `Delete device` behind a confirmation dialog. Deleting the active device switches the session to the next device, or none.
- **FR-4.4 Calibrate baseline:** button in the Settings dialog with instructions ("Place the unit in fresh air for 15 minutes; the sensor must have completed burn-in"). It applies §5.3 and reports why it can't run (offline, too few readings, warm-up).
- **FR-4.5 Commands:** at most one pending command per type per device; queueing a new one supersedes the older one in the app. Pending commands are confirmed or expired during each sync (`hardware.md` §7).
- **FR-4.6 Summary panel:** total devices, Online, Offline, needing calibration, and the **estimated ThingSpeak usage** (`sum(86400 / publish_interval)` against the §5.5 budget) with a warning when it exceeds the budget.

### FR-5 Settings (`/settings`, signed-in only)
- **Section 1 General:** household `Location Name` (`app_settings`), `Date Format`, `Time Zone` (§5.6 list).
- **Section 2 Display:** `Temperature Unit` (`°C | °F`).
- **Section 3 Notifications:** `Email Alerts` toggle.
- `Save Changes` / `Cancel`; warn on leaving with unsaved changes.
- **Side panels:** Account (name, email, links to `/account` and `/account/password`); System & Storage (last backup time, `Download latest backup`, retention period); Support (docs link and support email from config).

### FR-6 Authentication & Accounts
- **FR-6.1 Sign-in:** `/login` page and, in public read mode, a sign-in dialog opened from the top bar. Email + password, show/hide password, `Remember me`. Failed attempts are throttled at 5 per minute per email + IP. After sign-in, return to the intended page (`redirect()->intended()` or a validated same-origin `redirect_to`).
- **FR-6.2 Registration:** disabled by default (`AEROMONITOR_REGISTRATION_ENABLED=false`); `/register` returns `404` when disabled.
- **FR-6.3 Account creation:** `php artisan aeromonitor:create-user` prompts for name, email and password. A development seeder creates one demo user.
- **FR-6.4 Password reset:** `/forgot-password` and `/reset-password/{token}` (requires working SMTP).
- **FR-6.5 Account page:** update name/email; change password (requires the current password).

### FR-7 Notifications
- Database notifications (`AlertTriggered`) shown in a top-bar popover: latest 20, unread count, `Mark all as read`; clicking an item marks it read and opens `/alerts?highlight={id}`.
- Signed-in pages poll `GET /api/notifications` every 30 s.

### FR-8 Application Shell
- Sidebar with 5 items: Dashboard, Historical Data, Alerts, Devices, Settings (Settings hidden for guests).
- Top bar: device switcher (status dot + name, or `No devices`; selecting submits `POST /devices/{device}/select`), notification bell (signed-in), `Sign in` or `Sign out`.
- `/` redirects to `/dashboard`; `/up` is Laravel's health check.

### FR-9 Public Read Mode
- `AEROMONITOR_PUBLIC_READ=false` by default: every page except sign-in, password reset and `/up` requires authentication.
- When `true`, guests may `GET` Dashboard, History (including CSV), Alerts, Devices and the read-only API endpoints. Mutation controls are **hidden** for guests, not merely disabled.
- Never shown to guests: ThingSpeak channel IDs, TalkBack app IDs, any API key or `Configured` state, command history, backups, Settings, Account.
- Privacy note: live indoor readings can reveal when a home is occupied. Enable public read only for demos.

## 7. Non-Functional Requirements

| ID | Requirement |
|---|---|
| NFR-1 Performance | Page TTFB `< 2 s`; history queries use the `(device_id, recorded_at)` index; charts update without animation. |
| NFR-2 Resilience | ThingSpeak, TalkBack or SMTP failures never produce an HTTP 500 or abort the sync; telemetry endpoints return `200` with `apiError: true` and local data. |
| NFR-3 Security | Laravel password hashing; login throttling; CSRF on every mutation; device API keys stored with `encrypted` casts and never returned in views, JSON or logs; guest redaction per FR-9; `.htaccess` blocks dotfiles, `artisan`, `composer.*`, `database/`. |
| NFR-4 Reliability | SQLite in WAL mode with `busy_timeout = 5000`; `file` cache; `sync` queue; scheduled commands idempotent and non-overlapping; backups via `VACUUM INTO`. |
| NFR-5 Accessibility | WCAG 2.2 AA per `design.md` §8. |
| NFR-6 Responsiveness | Usable from 360 px to 1440 px+. |
| NFR-7 Quality | Pest tests for every route, guest/auth gate, API contract, service and scheduled command; external calls always faked; Pint clean. |

## 8. Data Model

| Table | Columns |
|---|---|
| `users` | Laravel defaults + `date_format`, `timezone`, `temperature_unit`, `email_alerts` |
| `app_settings` (single row, `AppSetting::current()`) | `location_name` (`Main House`), `date_format`, `timezone`, `temperature_unit`, `last_backup_at` |
| `devices` | `name`, `location_label`, `model`, `firmware_version` (nullable), `thingspeak_channel_id`, `thingspeak_read_api_key` (encrypted), `talkback_app_id`, `talkback_api_key` (encrypted), `publish_interval` (`60`), `gas_baseline_mv` (nullable), `calibrated_at` (nullable), `last_seen_at`, `last_synced_at`, `last_evaluated_at` (all nullable) |
| `telemetry_readings` | `device_id` (FK cascade), `recorded_at` (UTC), `temperature`, `humidity`, `gas_mv`, `gas_index`, `reported_interval`, `uptime_seconds` (all nullable except keys); unique `(device_id, recorded_at)` |
| `alert_rules` | `metric` (`temperature`, `humidity`, `gas_index`, `device_offline`), `operator` (`gt`, `lt`, nullable), `threshold` (nullable float), `device_id` (nullable FK), `enabled` |
| `alerts` | `alert_rule_id` (nullable FK, null on delete), `device_id`, `metric`, `value`, `threshold`, `title`, `message`, `status` (`active`, `acknowledged`, `resolved`), `triggered_at`, `acknowledged_at`, `acknowledged_by`, `resolved_at`, `in_range_count` |
| `device_commands` | `device_id` (FK cascade), `command`, `status` (`queued`, `confirmed`, `expired`, `superseded`, `failed`), `queued_by` (FK users), `queued_at`, `confirmed_at` |
| Laravel standard | `notifications`, `password_reset_tokens`, `sessions` (no `jobs`, no `cache` table) |

ThingSpeak field mapping is defined in `hardware.md` §6.

## 9. JSON API (in `routes/web.php`, `web` middleware)

| Endpoint | Access | Response keys |
|---|---|---|
| `GET /api/devices/{device}/overview?range=` | Signed-in, or guest in public read mode | `temperature, humidity, gasIndex, gasMv, status{temperature, humidity, gas}, online, lastSeenAt, apiError, series{labels, temperatures, humidities, gas, gasUnit}` (`gasUnit` is `index` or `mv`) |
| `GET /api/devices/{device}/history?from=&to=&metrics=&page=` | Same | `rows[], pagination{page, lastPage, total}, summary{<metric>{avg, min, max}}, daily{labels, temperatures, humidities, gas, gasUnit}` |
| `GET /api/devices` | Same | `devices[{id, name, locationLabel, online, lastSeenAt, calibration{state, calibratedAt}, live, latestCommand}], summary{total, online, offline, needsCalibration}, usage{messagesPerDay, budget}` (guests: no `latestCommand`, no `usage`) |
| `GET /api/notifications` | Signed-in | `unreadCount, items[]` |
| `POST /api/notifications/read-all` | Signed-in | `ok, unreadCount` |
| `POST /api/notifications/{id}/read` | Signed-in | `ok, unreadCount, targetUrl` |

- Unknown `range` falls back to `live`; invalid history parameters fall back to the §5.5 defaults.
- Overview requests apply sync-on-read (§5.5). If that sync fails, the response is `200` with local data and `apiError: true`.

## 10. Scheduled Commands (`routes/console.php`, all `withoutOverlapping()`)

| Command | Schedule | Work |
|---|---|---|
| `aeromonitor:sync` | every minute | For each device: incremental ThingSpeak sync, update `last_seen_at`, confirm or expire commands, evaluate alert rules (FR-3), send notifications. |
| `aeromonitor:backup` | daily 02:00 | `VACUUM INTO storage/app/backups/aeromonitor-YYYY-MM-DD.sqlite`, keep the latest 7, set `app_settings.last_backup_at`. |
| `aeromonitor:prune` | daily 02:30 | Delete telemetry older than the retention period and command rows older than 30 days. |

Backups stay on the same server; the `Download latest backup` button (FR-5) is the off-site path until automated off-site backup is added.

## 11. External Integrations

| Service | Purpose |
|---|---|
| ThingSpeak Channel feeds | Read `field1–field5` per device (`hardware.md` §6) |
| ThingSpeak TalkBack | Queue `RESTART` and `INTERVAL_<n>` |
| SMTP (`MAIL_*`) | Alert emails, password reset (`log` mailer in local dev) |
| Google Fonts | Inter, JetBrains Mono |

## 12. Success Metrics

- A new reading appears on an open dashboard within `publish_interval + 30 s`.
- ThingSpeak, TalkBack or SMTP outages cause zero unhandled exceptions.
- No duplicate open alerts per `(rule, device)`; alerts resolve after 2 in-range readings or immediately on rule disable/delete.
- Restart and interval commands show `confirmed` or `expired` within the expiry window.
- Guests (public read mode) receive zero credentials or command data, verified by tests.
- `php artisan test --compact` passes and Pint is clean.

## 13. Future Scope

- Estimated CO₂-equivalent from MQ-135 using `Rs/R0` with temperature/humidity compensation.
- User-management UI and role-based access (Admin vs Viewer).
- Automated off-site backups.
- Bahasa Indonesia localisation.
- PDF export; weekly/monthly digest emails.
- Background push notifications (Service Worker + VAPID).
- Telegram / WhatsApp alerts.
- OTA firmware updates.
