# Plan — AeroMonitor Roadmap

> Agent-facing roadmap for building **AeroMonitor** in `d:\Kuliah\air_monitor3` against `../prd.md` and `../hardware.md`. Detailed task checklists live in `task.md`.

## Current State (2026-11-28)
Phases 1–6 have been executed end-to-end against `prd.md` and `hardware.md`:
- **Phase 1 — Bootstrap & Environment Setup** (`done`)
- **Phase 2 — Data Model, Authentication & Account** (`done`)
- **Phase 3 — Services, Scheduler & JSON API** (`done`)
- **Phase 4 — Design System & Application Shell** (`done`)
- **Phase 5 — Pages & Interactive Features** (`done`)
- **Phase 6 — QA, Accessibility Audit & Production Build** (`done`)

```mermaid
flowchart LR
    P1["Phase 1: Bootstrap & Env"] --> P2["Phase 2: Data, Auth & Account"]
    P2 --> P3["Phase 3: Services, Scheduler & API"]
    P3 --> P4["Phase 4: Design System & App Shell"]
    P4 --> P5["Phase 5: Pages & Live Features"]
    P5 --> P6["Phase 6: QA, A11y & Build"]
    P6 --> P7["Phase 7: Future Scope"]
```

## Phase 7 — Future Scope *(Requires PRD Update & Approval)*
- Estimated CO2-equivalent from MQ-135 using `Rs/R0` with temperature/humidity compensation.
- User-management UI and role-based access (Admin vs Viewer).
- Automated off-site backups.
- Bahasa Indonesia localisation.
- PDF export; weekly/monthly digest emails.
- Background push notifications (Service Worker + VAPID).
- Telegram / WhatsApp alert webhooks.
- Over-the-air (OTA) firmware updates.
