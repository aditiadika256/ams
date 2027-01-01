# Entitlement Runtime Implementation Plan

> **For Claude:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task.

**Goal:** Implement installment checkout and runtime entitlements while preserving full payment, existing access, and auditable administrator rescheduling.

**Architecture:** Configure installment terms on a Program and allow optional per-Batch term overrides. Checkout calculates all prices on the server and snapshots the selected payment plan into each order item; successful payment grants access and provisions immutable per-enrollment tracker snapshots. A shared access rule uses paid/bypassed terms for component and session entitlements, while certificate paths require every tracker to be paid.

**Tech Stack:** Laravel, Eloquent, Form Requests, Pest, React/TypeScript, existing API client and Program wizard.

---

### Decisions carried into implementation

- Full payment remains available alongside installment checkout.
- Program terms support fixed amounts or percentages of the selected Program/Batch price. An installment plan's total may differ from the full-payment price.
- Term due dates are calculated from the successful first-payment confirmation, not shifted by later payment delays. A Batch may override a term's amount, due-day offset, or session quota.
- Program plan edits affect future checkouts only. Enrollment tracker amounts, term labels/numbers, due dates, and quotas are snapshots.
- Each paid or bypassed term opens only its configured component/session entitlement. Bypass grants access but does not satisfy certificate payment requirements.
- Administrators can reschedule only unresolved trackers; the old/new dates, reason, and actor are recorded. Unbatched enrollment management retains its current central-admin-only scope.
- Do not alter the unrelated dirty files already present in the worktree.

### Implementation status (2027-01-01)

- [x] Program installment plans, Batch overrides, immutable enrollment tracker snapshots, server-priced full/installment checkout, and the checkout payment selector are wired.
- [x] The Program wizard configures terms and per-component unlock thresholds; Finance can reschedule unresolved tracker dates with a reason and audit history.
- [x] Component/workspace gates honor per-instance term thresholds, and certificate flows require every installment to be paid. Checkout rejects component thresholds beyond the active plan.
- [x] Focused Pest tests, frontend contract tests, web typecheck, and targeted Pint checks cover the implemented paths.
- [ ] Broader browser/production-provider and refund-transition verification, PostgreSQL validation, and applying the additive migration to a target database remain release work.

### Task 1: Persist and manage Program installment plans

**Files:**
- Create: `apps/api/database/migrations/*_add_installment_plan_fields.php`
- Create: `apps/api/app/Models/ProgramBatchInstallmentOverride.php`
- Modify: `apps/api/app/Models/Program.php`
- Modify: `apps/api/app/Models/ProgramBatch.php`
- Modify: `apps/api/app/Models/ProgramInstallment.php`
- Modify: `apps/api/app/Http/Requests/Admin/ProgramStoreRequest.php`
- Modify: `apps/api/app/Http/Requests/Admin/ProgramUpdateRequest.php`
- Modify: `apps/api/app/Http/Requests/Admin/ProgramBatchStoreRequest.php`
- Modify: `apps/api/app/Http/Requests/Admin/ProgramBatchUpdateRequest.php`
- Modify: `apps/api/app/Actions/Programs/SaveProgramBatch.php`
- Modify: `apps/api/app/Http/Resources/ProgramBatchResource.php`
- Modify: `apps/api/app/Domain/Admin/ProgramController.php`
- Test: `apps/api/tests/Feature/ProgramInstallmentPlanTest.php`
- Test: `apps/api/tests/Feature/ProgramBatchTest.php`

**Steps:**
1. Write failing feature tests for creating/updating ordered fixed and percentage terms, invalid/missing values, and a Batch override rejected when its term belongs to another Program.
2. Run the targeted Pest tests and verify they fail for the missing plan contract.
3. Add reversible schema for amount mode/percentage, snapshot columns on trackers, and per-Batch term overrides with uniqueness and indexes. Backfill existing tracker snapshots from their definitions; do not modify deployed migrations.
4. Add typed relationships and persist plan/override changes transactionally with existing audit and authorization conventions. Retain definitions referenced by historical trackers rather than deleting them.
5. Expose plans and overrides in Program/Batch resources and validate nested inputs at the request boundary.
6. Rerun the targeted Pest tests and `./vendor/bin/pint --test`.

### Task 2: Configure plans in the admin Program wizard

**Files:**
- Create: `apps/web/src/components/admin/views/Programs/ProgramInstallmentsStep.tsx`
- Modify: `apps/web/src/components/admin/views/Programs/form.tsx`
- Modify: `apps/web/src/components/admin/views/Programs/wizard-types.ts`
- Modify: `apps/web/src/components/admin/views/Programs/ProgramBatchesStep.tsx`
- Modify: `apps/web/src/components/admin/views/Programs/view.tsx`
- Modify: `apps/web/src/types/sales.ts`

**Steps:**
1. Add typed drafts and failing tests if this project has an existing wizard test harness; otherwise use the production TypeScript check as the regression check.
2. Add a Program wizard step to configure term order, title, fixed/percentage amount, due-day offset, session quota, and component unlock term.
3. Add optional per-term Batch overrides in the Batch step; blank override fields inherit the Program term.
4. Load existing settings into the editor and send them through the existing Program/Batch save flow without changing unrelated composition behavior.
5. Run the web typecheck and lint commands defined by `apps/web/package.json`.

### Task 3: Price checkout server-side and snapshot the selected plan

**Files:**
- Modify: `apps/api/app/Http/Requests/Sales/OrderStoreRequest.php`
- Modify: `apps/api/app/Actions/Orders/CreateOrder.php`
- Modify: `apps/api/app/Models/OrderItem.php`
- Modify: `apps/web/src/components/checkout/StepCheckoutFlow.tsx`
- Modify: `apps/web/src/types/sales.ts`
- Test: `apps/api/tests/Feature/OrderInstallmentCheckoutTest.php`

**Steps:**
1. Write failing tests for full-price orders, installment first-term totals, mixed payment choices in one order, Batch overrides, unavailable plans, and client-supplied price/amount tampering.
2. Verify the targeted tests fail before implementation.
3. Accept only the `full`/`installment` selection from the client; calculate amounts from locked Program/Batch definitions using minor-unit arithmetic and reject invalid or zero-value schedules.
4. Snapshot the resolved plan, mode, prices, term amounts, offsets, and quotas into the order item so later plan edits cannot change an order awaiting confirmation.
5. Add a per-Program full/installment choice to checkout and display server-derived plan amounts; do not use displayed client prices as authority.
6. Run checkout Pest tests and web typecheck.

### Task 4: Provision tracker snapshots and manage installment payments

**Files:**
- Modify: `apps/api/app/Actions/Access/ConfirmPaidOrder.php`
- Modify: `apps/api/app/Models/EnrollmentInstallmentTracker.php`
- Modify: `apps/api/app/Domain/Admin/InstallmentController.php`
- Modify: `apps/api/routes/api.php`
- Create: `apps/api/app/Http/Requests/Admin/InstallmentDueDateUpdateRequest.php`
- Modify: `apps/api/app/Actions/Access/RecordAccessEvent.php` only if its existing interface cannot express the reschedule event
- Test: `apps/api/tests/Feature/InstallmentRuntimeTest.php`
- Test: `apps/api/tests/Feature/InstallmentControllerTest.php`

**Steps:**
1. Write failing tests for tracker provisioning on installment confirmation, no trackers for full payment, callback retry idempotency, exact snapshot amount validation, and rescheduling with audit data.
2. Verify those tests fail.
3. Provision one tracker per snapshotted term in the same payment transaction; mark the first term paid and base remaining due dates on the successful confirmation time.
4. Use tracker snapshot amounts for mark-paid and expose snapshot term/title/amount consistently in finance and workspace responses.
5. Add a validated, authorized reschedule endpoint for pending/overdue trackers; require a reason, lock the tracker, update only its date, and record actor plus before/after values in `AccessEvent`.
6. Run focused tracker/finance tests and verify duplicate callbacks create no duplicate trackers.

### Task 5: Enforce component, session, and certificate entitlements

**Files:**
- Modify: `apps/api/app/Support/Access/ComponentAccessGate.php`
- Modify: all callers found by `rg "componentGate->(allows|allowsRead|readableComponents)" apps/api/app`
- Modify: `apps/api/app/Domain/Workspace/WorkspaceBookingService.php`
- Modify: `apps/api/app/Actions/Access/EvaluateProgramCompletion.php`
- Modify: `apps/api/app/Domain/Certificate/CertificateController.php`
- Modify: `apps/api/app/Domain/Certificate/AdminCertificateController.php`
- Test: `apps/api/tests/Feature/InstallmentRuntimeTest.php`
- Test: `apps/api/tests/Feature/ProgramProgressTest.php`
- Test: `apps/api/tests/Feature/CertificateAndEnrollmentLifecycleTest.php`

**Steps:**
1. Write failing tests proving unpaid terms cannot access their configured component/session quota; paid and bypassed terms grant access; previously unlocked entitlements remain available after later overdue terms; and bypassed installments cannot produce/approve/restore a certificate.
2. Verify the tests fail before changing gates.
3. Apply the tracker snapshot's component unlock threshold in both write/read component gates and existing callers; leave full-payment accesses without trackers unchanged.
4. Preserve workspace booking quota semantics and ensure configuration changes do not reduce used/reserved sessions or close previously unlocked quota.
5. Require all active installment trackers to be `paid` at certificate eligibility, including automatic, claimed, manual-issue, approve, and restore paths.
6. Run the focused access, workspace, and certificate Pest tests.

### Task 6: Verify, document, and update the backlog

**Files:**
- Modify: `docs/plans/2027-01-01-program-cycle-and-admin-navigation.md`
- Modify: `docs/plans/TODO-ams-admin-menus.md`
- Modify: `docs/to-do-list-31des.md`

**Steps:**
1. Update design/backlog notes to match implemented fields, due-date anchoring, override behavior, certificate rules, and remaining limitations.
2. Run the focused API Pest tests, `./vendor/bin/pint --test`, web typecheck/lint, `php artisan route:list --path=api/v1/admin/enrollments/installments`, and `git diff --check`.
3. Review the final diff to ensure no pre-existing work was overwritten and no destructive migration or seeder execution occurred.
