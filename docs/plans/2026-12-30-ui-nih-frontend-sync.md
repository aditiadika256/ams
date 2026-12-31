# UI-nih Frontend Sync Implementation Plan

> **For Copilot:** Follow this plan in order. Keep backend work in the existing migration plan and inventory.

**Goal:** Confirm and complete the frontend alignment of `apps/web` with `ams-ui` without losing target-specific features or changing backend contracts.

**Architecture:** `apps/web` remains the runnable Next.js 16 application and source of truth for API integration. The `ams-ui` repository is the visual and interaction reference; transfer only verified source-only UI changes, never overlay its entire source tree. Keep backend gaps as handoff items in the existing migration plan and sync inventory.

**Tech Stack:** Next.js 16, React 19, TypeScript, Tailwind CSS 4, Axios, Zustand, Laravel `/api/v1` contracts.

---

## Current implementation

The latest checked reference was `ams-ui` commit `a693717` (`2026-12-30`). Its UI now differs materially from the target snapshot; the earlier no-delta conclusion was based on an older checkout. The following updated source screens/components have been ported:

- login, registration, and forgot-password pages, with shared `AuthShell`, `PasswordInput`, and safe redirect handling;
- Programs catalog/detail and card/filter/preview/enrollment-code components;
- Store catalog/detail and product card;
- Workspace landing and schedule/booking/material views;
- desktop top bar, mobile bottom navigation, and global alert feedback.

The source-only forgot-password route and auth helpers were added. The target's `api.ts`, root layout, exam-session page, service-worker registration, offline answer queue, participant/store-points admin views, and participant types were preserved. Source changes that replace admin toast notifications with blocking native `alert()` calls were not ported because they are not visual improvements and would degrade error feedback.

The forgot-password screen is explicitly UI-only in `ui-nih`; it reports that email delivery is not connected. Wire it to Laravel only after the password-reset API contract is implemented. No Express server, mock backend, API endpoint, or backend code was copied or changed.

## Implementation and verification steps

1. Compare current route/source differences against `ams-ui` and classify target-specific contracts.
2. Port changed shared UI pages/components; keep API client, service worker, offline exam code, and target-only admin screens.
3. Preserve the source's informational alert feedback; add regression coverage for info alert styling/store/provider.
4. Run in `apps/web`:

```bash
npm run test:program-contract
npm exec tsc -- --noEmit
npm run build
```

Acceptance criteria:

- migrated source pages compile against the target API client and types;
- current Laravel `/api/v1` routes remain the only application API source;
- offline exam answers and service worker remain present;
- target-only admin screens and their API methods remain available;
- contract tests, TypeScript, and production build pass.

## Backend work recorded for the main migration route

Backend implementation is not part of this frontend baseline. Continue it through [2026-12-29-frontend-laravel-migration.md](2026-12-29-frontend-laravel-migration.md) and [frontend-sync-inventory.md](../frontend-sync-inventory.md), after frontend sign-off or when an explicit contract blocker requires it.

The existing handoff includes:

- runtime migration and PostgreSQL/race-test verification for financial and Store transitions;
- route-level authorization, ownership, state-transition, and response-shape verification;
- remaining P1 permission, ownership, duplicate/race, schedule/certificate alias, and payload checks;
- admin contract verification for assessment, components, branches, mentors, users, CMS/media, schedule, monitoring, and Store participants.

Do not replace these Laravel contracts with `ui-nih` Express endpoints or fixtures.

## Current-session validation

- `npm run test:program-contract`: 14 tests passed, including the informational-alert regression.
- `npm exec tsc -- --noEmit`: passed.
- `npm run build`: passed; all 33 routes, including `/auth/forgot-password`, were generated.
- Build emitted a stale Browserslist database warning; no dependency update was made because it is outside this UI migration.
- Browser runtime verification was not run: the installed Next.js is `16.2.6`, below the required `16.3+` for this project's Next dev-loop tooling.
- `npm ci` reported 26 dependency advisories, including 5 critical; they were not assessed or changed in this task.

## Remaining work after frontend sync

Continue the existing backend migration route in [2026-12-29-frontend-laravel-migration.md](2026-12-29-frontend-laravel-migration.md) and [frontend-sync-inventory.md](../frontend-sync-inventory.md): verify active Laravel route/response shapes and permissions, runtime migrations, ownership/state transitions, PostgreSQL race tests, and remaining P0/P1 admin payloads. Only add backend work where an identified UI flow is blocked by a missing or mismatched contract.
