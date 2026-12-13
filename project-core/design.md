# Design System — AeroMonitor

## 0. UI Visual Reference

Visual styling, surface contrast, and component hierarchy follow the Teal-accented dark flat aesthetic in `project-core/ui-reference/`, while product copy, sensor semantics (`°C`/`°F`, `%`, relative **Gas Index** / raw `mV`), auth gates, and page capabilities follow `prd.md` and `hardware.md`.

> [!IMPORTANT]
> **Layout & Sizing Policy:** Implement fluid, responsive layouts using `max-w-screen-2xl` containers, standard `16px`/`24px`/`32px` breakpoint padding, and 12-column responsive grids rather than fixed canvas widths.

---

## 1. Design Principles

1. **Teal-Accented Dark Flat** — Neutral dark slate canvas (`#111723` / `#161e2b`) paired with a crisp Teal accent (`#14b8a6` for text/icons/series, `#0f766e` for solid primary fills with `#ffffff` text for WCAG AA contrast). Zero purple hues, zero background gradients, zero radial glows, and zero gradient text.
2. **Outlined Surface Clarity** — Cards sit on `--color-surface` (`#161e2b`) with crisp `1px solid var(--color-border-strong)` (`#3d4a5e`) hairline borders instead of heavy drop shadows. Elevated shadows are reserved for floating popovers and dialogs.
3. **Tabular Precision** — Size, weight, and `tabular-nums` alignment communicate hierarchy (`40px` KPIs, `28px` page titles, `18px` card headings, `14px` body/controls, `12px` metadata).
4. **Best-Practice Refinement** — Accessible native `<dialog>` modals, explicit password visibility toggle, `role="switch"` toggles, dual Y-axes for disparate sensor scales.
5. **Functional Motion** — Transitions signal interactivity only (`150–200ms ease-out`). Live chart polling updates never animate (`animation: false`).
6. **Accessible by Default** — WCAG AA (`>= 4.5:1`) contrast across text and button fills, keyboard focus rings, sequential headings, `role="switch"` toggles, table captions/scopes, and text labels alongside every status color.

---

## 2. Design Tokens

**Single Source of Truth:** All tokens live exclusively in `resources/css/app.css` inside Tailwind CSS v4 `@theme`. Do **not** duplicate tokens in `:root` inside `app.blade.php` or write inline `style=""` attributes in Blade templates.

### Surface & Neutral Palette

| Token | Value | Usage |
|---|---|---|
| `--color-bg` | `#111723` | Page canvas background |
| `--color-surface` | `#161e2b` | Cards, sidebar, numbered settings container |
| `--color-surface-elevated` | `#1d2635` | Popovers, dialogs, dropdowns, hover states |
| `--color-surface-muted` | `#232d3d` | Input wells, segmented control track, disabled surfaces |
| `--color-border` | `#2c3748` | Internal row dividers, subtle hairlines |
| `--color-border-strong` | `#3d4a5e` | Card outer borders, input borders, secondary button outlines |

### Text Palette (WCAG AA Verified)

| Token | Value | Contrast Notes | Usage |
|---|---|---|---|
| `--color-text-primary` | `#f1f5f9` | `> 14:1` on surface | Headings, primary labels, active nav text |
| `--color-text-secondary` | `#cbd5e1` | `> 9.5:1` on surface | Body copy, descriptions, inactive nav labels |
| `--color-text-muted` | `#94a3b8` | `~5.8:1` on `#161e2b`, `~4.7:1` on `#232d3d` | Subtitles, timestamps, units, axis ticks, captions |
| `--color-text-disabled` | `#64748b` | Disabled controls only | Disabled labels and placeholders |

### Teal Brand & Interactive Accent

| Token | Value | Contrast / Usage |
|---|---|---|
| `--color-accent` | `#14b8a6` | `~6.8:1` on `#161e2b` — KPI values, accent text/icons, links, primary chart series, toggle active track, focus ring |
| `--color-accent-fill` | `#0f766e` | `~5.5:1` with `#ffffff` — Primary solid button fills, active sidebar nav item fill |
| `--color-accent-fill-hover` | `#115e59` | Primary solid button hover state |
| `--color-accent-subtle` | `rgba(20, 184, 166, 0.12)` | Subtle tint for badge counts, selected dropdown options |
| `--color-accent-border` | `rgba(20, 184, 166, 0.32)` | Outline accent buttons (`Acknowledge`), active focus borders |
| `--color-on-accent-fill` | `#ffffff` | High-contrast white text on `--color-accent-fill` |

### Semantic Status Tokens (Text & Status Indicators Only)

| Token | Value | Meaning |
|---|---|---|
| `--color-status-ok` | `#14b8a6` | Comfortable / Optimal / Good / Online |
| `--color-status-warn` | `#fbbf24` | Cold / Warm / Dry / Humid / Moderate / Poor / Calibration due |
| `--color-status-danger` | `#f87171` | Hot / Very Humid / Very Poor / Offline / Active alert |

### Typography

- **Primary UI & KPI Font:** `Inter` (weights `400`, `500`, `600`, `700`), fallback `system-ui, -apple-system, sans-serif`.
- **Monospace Font:** `JetBrains Mono` (weights `400`, `500`), fallback `ui-monospace, monospace` (chart axis ticks, firmware versions, table timestamps).
- **Tabular Numerals:** Apply `.tabular-nums` to all live KPI readouts, table cells, counts, and timestamps.

### Standardized Corner Radius & Glass Policy

- Radii: `--radius-sm` `6px`, `--radius-md` `8px`, `--radius-lg` `12px`, `--radius-full` `9999px`.
- `backdrop-filter: blur(8px)` is applied **only** to `<dialog>::backdrop` and the mobile drawer backdrop.
- **Explicit Visual Bans:** No purple anywhere, no background gradients, no radial glows, no gradient text, and no emojis anywhere in UI, flash messages, JS strings, or docs.
- **State-Only Badges & CTA Cap:** Pill badges only for live states and counts; max `1` primary solid CTA per view region.

---

## 3. Application Shell & Page Specifications

- **Desktop (`>= 1024px`):** Fixed `240px` (`w-60`) left sidebar; flat 5 items: `Dashboard`, `Historical Data`, `Alerts`, `Devices`, `Settings` (`Settings` hidden for guests).
- **Mobile (`< 1024px`):** Sticky `56px` top bar with `menu` button opening a `240px` slide-over drawer with Escape-key dismissal.
- **Top Bar:** Device switcher (`status dot + name` or `No devices`) on left; Notification bell popover (signed-in only) + `Sign out` or `Sign in` on right.
- **Dashboard (`/dashboard`):** 3 KPI cards (`Temperature`, `Humidity`, `Gas Index` showing raw `mV` as secondary text when uncalibrated, or `Warming up` when `uptime_seconds < 180`), `Live | 1 Day | 1 Week | 1 Month` dual Y-axis chart (`y` left Temp/Humidity, `y1` right Gas Index or `mV`).
- **Historical Data (`/history`):** `from`/`to` date picker (default last 7 days ending today, max `31` days), `Select Metrics` multi-select, `Export CSV`, hourly table (`24` rows/page, `<caption>`, `scope="col"`), `Window Summary` (`avg`, `min`, `max`), and `Daily Trend` dual Y-axis chart.
- **Alerts (`/alerts`):** Search (300 ms debounce), type filter, `Active | Resolved | All` segmented control, `Acknowledge` (hidden for guests), `Alert Rules` switches + Create/Edit/Delete `<dialog>` (hidden for guests), and `Monthly Statistics` (`Triggered`, `Acknowledged`, `Resolved`).
- **Devices (`/devices`):** Search/status filter, 2-column device cards (`Online`/`Offline`, `Uncalibrated`/`Calibration due`, live readings or `Last seen`, latest command for signed-in users, `Settings` & `Restart` buttons hidden for guests), Settings + Calibration + Delete `<dialog>`, `Device Summary`, and `ThingSpeak Usage` (auth-only).
- **Settings (`/settings`, signed-in only):** 3 numbered sections (`General`, `Display`, `Notifications` with `Email Alerts`), `Save Changes` / `Cancel` + `beforeunload` dirty guard, plus `Account`, `System & Storage` (with `Download latest backup`), and `Support` side cards.
