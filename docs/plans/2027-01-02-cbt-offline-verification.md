# CBT Offline Verification Implementation Plan

> **For Claude:** REQUIRED-SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task.

**Goal:** Verify browser restart, reconnect sync, and offline sync latency for CBT.

**Architecture:** Keep the existing server-authoritative revision/attempt model. Add an isolated Playwright browser spec that mocks the authenticated exam API, exercises IndexedDB resume, and records reconnect sync durations. Do not add HMAC or client-side scoring.

**Tech Stack:** Next.js, React, IndexedDB, Laravel API contract, Playwright.

---

### Task 1: Add failing browser restart coverage

**Files:**
- Create: `apps/web/tests/cbt-offline.browser.spec.ts`
- Modify: `apps/web/package.json`
- Modify: `apps/web/package-lock.json`
- Create: `apps/web/playwright.config.ts`

**Step 1: Add one Playwright test that loads an attempt online, answers offline, reloads offline, and expects the answer restored.**

Run:

```bash
cd apps/web
npm run test:cbt-browser
```

Expected: browser test fails before the test environment is complete or exposes a real resume defect.

**Step 2: Complete the Playwright fixture and route mocks only until the browser test can verify the intended behavior.**

**Step 3: Run the browser test.**

Expected: PASS for IndexedDB restore and no loss.

### Task 2: Add reconnect and latency coverage

**Files:**
- Modify: `apps/web/tests/cbt-offline.browser.spec.ts`

**Step 1: Change one mock save route to record response timing for repeated reconnect sync samples.**

**Step 2: Reconnect and verify pending answers sync once with P95/P99 reported.**

Run:

```bash
cd apps/web
npm run test:cbt-browser
```

Expected: PASS; each sync sample is reported and P95 is not used as a success claim unless measured.

### Task 3: Update backlog and close only verified items

**Files:**
- Modify: `docs/plans/TODO-ams-admin-menus.md`
- Modify: `docs/to-do-list-31des.md`

**Step 1: Mark browser restart and reconnect tests only after the Playwright run passes.**

**Step 2: Leave P95/P99 or deployment items open if no real deployed environment was tested.**
