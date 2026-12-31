# Frontend-to-Laravel Sync Inventory

This inventory compares the UI-nih frontend reference with `apps/web` and the Laravel API contract.

## Summary

| Area | UI-nih | apps/web | Laravel status |
| --- | --- | --- | --- |
| Public layout/catalog | Implemented | Implemented | Existing catalog routes |
| Checkout/order | Implemented | Implemented | P0 cancel/refund/config/voucher implemented; selected batch now survives checkout redirect and order payload; target database migration pending |
| Workspace | Implemented | Implemented | Booking lifecycle, ownership, quota allocation, and PostgreSQL slot/overlap/review races covered locally; browser runtime and deployment migration remain |
| Store/wallet | Implemented | Implemented | P0 cancel/confirm/refund/detail implemented; saved Mentor withdrawal channel is encrypted and finance-admin detail is permission-gated; test database migration and refund/withdrawal race tests pass |
| Exams/assessment | Implemented | Implemented | Extensive CBT/admin routes exist |
| Missions/gamification | Implemented | Implemented partially | P0 missions/PIN routes implemented; burn/expiry/full reward flow still pending |
| Profile/settings | Implemented | Implemented | Existing auth/profile routes; verify payload parity |
| Admin | Implemented | Implemented broadly | Broad route coverage; route-specific shape verification required |

## Route inventory

| Route family | Both repositories | UI-nih only | Migratable now | Backend condition |
| --- | --- | --- | --- | --- |
| `/` | Yes | - | Shell/catalog visual sync | Verify public menu/theme |
| `/programs`, `/programs/[id]` | Yes | - | Yes | Existing |
| `/checkout`, `/checkout/program`, `/checkout/store` | Yes | - | Limited | Checkout config and voucher need Laravel contract |
| `/orders`, `/orders/[id]` | Yes | - | Limited | Add/verify cancel and refund transitions |
| `/store`, `/store/[slug]`, `/store/orders` | Yes | - | Limited | Confirm/returns/refund transitions need contract |
| `/workspace`, `/workspace/accesses/[accessId]` | Yes | - | Yes | Core Workspace contract exists |
| `/exams`, `/exams/[packageId]`, `/exams/session`, `/exams/result` | Yes | - | Limited | Verify package/attempt payload shape |
| `/profile`, `/settings`, `/notifications` | Yes | - | Yes | Existing auth/profile/menu contracts |
| `/wallet`, `/wallet/[id]` | Yes | - | Limited | Transaction detail ownership is covered; Mentor channel list/save and wallet prefill are implemented; admin detail is finance-permission gated |
| `/missions`, `/mission`, `/achievements`, `/points` | Yes | - | Deferred | Missions/gamification contract is P0 |
| `/admin/*` | Broad overlap | Some detail routes differ | Shell yes; CRUD by domain | Route and permission parity per domain |

## UI-only route/component areas

UI-nih contains areas not represented as matching route/component names in `apps/web`:

- branch public/detail routes and branch components;
- mentor/admin detail routes;
- landing layout and custom landing gadgets;
- `profil/[id]/statistik`;
- public dynamic `[slug]` page;
- additional assessment/question wizard and shared editor components;
- assessment tag/blueprint components;
- branches, forums, participants, learning topics, landing layout, and content pages admin views;
- component participants, forums, and tool shared panels;
- advanced mentor withdrawal and profile sections;
- syntax code editor.

Each area must be classified before port:

- `migrate`: route/UI is supported by an existing Laravel contract;
- `deferred-backend`: UI exists but API behavior is missing;
- `not-required`: UI-only mock or duplicate route with no monorepo requirement;
- `contract-drift`: route exists but request/response shape differs.

## Known P0 backend gaps

From `docs/api/ai-studio-ui-api-spec.md`:

- Backend P0 implementation completed in route/controller/migration scope:
  missions, points PIN, public Program tags, checkout/voucher, order cancel/refund,
  store cancel/confirm-received/refund, and wallet transaction detail.

Remaining P0 verification:
- apply migrations on the deployment target;
- verify 401/403/422/409 ownership and state transitions;
- verify behavior against the deployment database and provider integration.
- checkout/order, voucher, Store transitions, and Dashboard/Report still need the remaining database and response/error-shape checks.

Landing layout backend verification completed:

- `GET /api/v1/public/landing-layout`;
- `GET /api/v1/public/pages`;
- `GET /api/v1/public/pages/{slug}`;

The public and CMS landing routes are now implemented and covered by feature tests.
All migrations, including `passing_grade`, were applied to the isolated local `edutech_test` PostgreSQL database on 30 December 2026. The deployment target still requires its own migration run before release.

PostgreSQL concurrency verification on `edutech_test` passed 8 tests (33 assertions), covering concurrent payment callbacks, access grants, final Batch/mentor capacity, access-code quota, wallet withdrawals, and Store refunds. A stale-status regression confirms a Store refund rechecks eligibility after locking the order.

These areas must not depend on UI-nih Express/mock responses. Implement and test Laravel contracts first.

## Known P1 backend gaps

- Workspace schedule preferences, note, quotas, available slots, and booking
  lifecycle are implemented and covered by focused feature tests.
- Assessment route permissions and exam attempt ownership are covered by
  focused authorization tests. Live proctor view/control permissions are
  separated, answer-key metadata remains hidden, and cross-user attempt access
  is denied before answer autosave or submission.
- Booking contract tests cover Student access/ownership, Mentor assignment,
  Admin review, escrow release/settlement, and installment quota allocation.
- PostgreSQL concurrency tests cover single-use slot reservations, overlapping
  requests, and competing Admin review decisions.
- Remaining: browser runtime/responsive sign-off, deployment migration, and
  verification of additional schedule/certificate aliases.

## Existing monorepo-only areas

- `StorePoints` admin view;
- `ParticipantRules` admin view;
- `participants` frontend types;
- some route/component variations introduced after UI-nih export.

These should remain unless UI-nih has a required parity enhancement with an existing Laravel contract.

## Backend gaps recorded after full UI overlay

The following UI areas must be checked against Laravel before runtime sign-off. This is a
backend backlog, not an implementation performed in the UI migration phase:

### P0

- Missions: `/missions/me`, streak check-in, and mission claim.
- Gamification/points PIN: `/points/pin`.
- Public Program tags and checkout voucher configuration.
- Order cancellation/refund actions.
- Store order cancel/confirm-received/refund actions.
- Wallet transaction detail and withdrawal-channel payload.
- Public landing layout and public pages (landing backend was already added).

Implemented P0/P1 backend work:

- Mission state, streak check-in, and mission claim contracts.
- Points PIN hashing and wallet transaction ownership.
- Checkout config/voucher validation and public Program tags.
- Program order cancel/refund.
- Store order cancel/confirm-received/refund.
- Workspace schedule preferences, note, quota, available mentor slots, and booking lifecycle.

### P1

- Workspace schedule preferences, schedule notes, quotas, and available mentor slots.
- Student/mentor/admin booking request lifecycle.
- Workspace schedule/certificate aliases when response shapes differ.
- Branch public detail and branch CRUD response shapes.
- Public user statistics route.

### Admin verification backlog

- Assessment context topics and question tags.
- Component assessment tags and blueprint wizard payloads.
- Component forums, participants, certificates, links, and scheduling.
- Branch CRUD.
- Mentors detail topics/status/withdrawal channel.
- Users detail status/verification/password reset.
- Landing layout, content pages, media library, and learning topics.
- Store point policy and participant roster/group mutations.
- Monitor proctoring/sessions/results/evaluations payloads.

Runtime backend sign-off is required only after route presence and response shape are verified
with Laravel Feature tests. UI rendering can be migrated before those backend checks.

## Verification run on 30 December 2026

- Laravel Feature suite: 234 tests passed (1313 assertions) with the Store refund race guard; focused Store/points contracts passed 12 tests (60 assertions).
- PostgreSQL concurrency suite: 8 tests passed (33 assertions) on the isolated `edutech_test` database.
- The workspace has a cached Laravel config file. For local test-database Artisan/Pest commands, set `APP_CONFIG_CACHE` to a nonexistent temporary path as well as overriding `DB_DATABASE`; otherwise Laravel may keep using the cached connection.
- No deployment database was migrated, and frontend browser runtime checks remain outstanding.

## Workspace booking follow-up — 31 December 2026

- Booking Student/Admin/Mentor lifecycle and wallet escrow are implemented;
  Admin review precedes Mentor confirmation. Reject/cancel releases escrow;
  post-session completion settles Mentor pay and Platform margin.
- Focused booking contract tests cover cross-user access, duplicate requests,
  unauthorized Mentor response, fee bounds, partial quota updates, and escrow
  settlement.
- PostgreSQL booking race test now covers competing slot bookings, overlapping
  requests, and double Admin review on the isolated `edutech_test` database.
- Booking and installment quota API details are documented in
  [Workspace Booking API](./api/workspace-bookings.md).
- Remaining: frontend runtime/responsive smoke, deployment migrations, and the
  wider route/branch ownership audit.

## Assessment authorization follow-up — 31 December 2026

- Added cross-user attempt coverage for question retrieval, autosave, submit,
  and result routes.
- Added proctor view/control route coverage for live attempts, active token
  retrieval, token generation, and attempt actions.
- Fixed exam autosave validation so `question_id` is not queried for existence
  before the authenticated attempt owner is verified.
- Focused CBT/answer-key suites passed 16 tests / 101 assertions; assessment
  authorization suite passed 4 tests / 36 assertions.

## First frontend implementation batches

1. Layout, shell, header, footer, bottom navigation, theme and loading states.
2. Public catalog and Program detail.
3. Workspace core and access detail.
4. Exams with verified existing route/response shapes.
5. Profile, settings, notifications and static public pages.
6. Checkout, Store and Wallet after P0 backend contracts.
7. Admin shell, then CRUD domain-by-domain.
8. Missions and booking screens after P0/P1 backend contracts.

## Verification for the first batch

```bash
cd apps/web
npm run test:program-contract
npm run lint
npm run build
```

UI changes must preserve:

- `/api/v1` usage;
- Sanctum ownership and permissions;
- decimal string money values;
- existing machine-readable domain errors;
- loading, empty, 401, 403, 404, 422 and 409 states;
- responsive behavior at 1440, 1024, 390 and 360 px.
