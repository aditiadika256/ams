# Shared Checkout Payments Implementation Plan

> **For Claude:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task.

**Goal:** Add shared manual bank accounts, cash-at-counter confirmation, and Duitku/Midtrans payments to Program and Store, while enforcing server-side totals and Store's points/shipping rules.

**Architecture:** Keep checkout orders as the source of product and fulfillment state, add shared payment-account and payment-attempt records, and connect each provider through a server-only adapter. Provider callbacks and cash/manual confirmation update attempts idempotently; Program success continues through `ConfirmPaidOrder`, while Store has a separate payment status and proof-submission history.

**Tech Stack:** Laravel 11/PHP 8.2, Pest 3, Next.js 16/React 19/TypeScript, Laravel HTTP client, Cloudflare private storage, Duitku and Midtrans APIs.

---

### Task 1: Confirm provider contracts and credentials

**Files:**
- Read: `apps/api/app/Domain/Sales/PaymentWebhookController.php`
- Read: `apps/api/app/Http/Requests/Access/PaymentWebhookRequest.php`
- Read: `apps/api/config/services.php`
- Read: `apps/api/composer.json`
- Read: `docs/api/auth-programs-orders.md`
- Read: official Duitku and Midtrans API/notification documentation
- Modify: `apps/api/config/services.php`
- Modify: `apps/api/.env.example`

**Step 1: Record current behavior before changing it**

Document that the existing public webhook accepts a Midtrans-shaped signature and processes Program `Order` records only. Preserve its existing valid-signature, mismatched-amount, and duplicate-callback test cases in `apps/api/tests/Feature/ProgramAcquisitionTest.php`.

**Step 2: Verify provider requirements from official documentation**

Confirm the current create-payment endpoint, request signature, notification signature, success/failure state mapping, expiry behavior, and return URL requirements for both providers. Do not implement signature formats from memory.

**Step 3: Define server-only configuration**

Add named config entries in `services.php` for Duitku and Midtrans merchant credentials, sandbox/production mode, callback/return URLs, and enable flags. Add empty placeholders—not secrets—to `.env.example`. Keep all secrets out of API responses and logs.

**Step 4: Record integration prerequisites**

List the sandbox credentials and provider dashboard callback URLs needed for live verification in the design/API documentation. If credentials are unavailable, continue with `Http::fake()` tests only and mark live verification blocked.

---

### Task 2: Add shared payment accounts

**Files:**
- Create: `apps/api/database/migrations/*_create_payment_accounts_table.php`
- Create: `apps/api/app/Models/PaymentAccount.php`
- Create: `apps/api/app/Domain/Sales/PaymentAccountController.php`
- Modify: `apps/api/app/Domain/Sales/CheckoutController.php`
- Modify: `apps/api/routes/api.php`
- Modify: `apps/api/database/seeders/RolesSeeder.php`
- Modify: `apps/api/database/seeders/MenuSeeder.php`
- Test: `apps/api/tests/Feature/CheckoutPaymentAccountsTest.php`
- Create: `apps/web/src/components/admin/views/CheckoutPayments/view.tsx`
- Modify: `apps/web/src/components/admin/layout/AdminLayout.tsx`
- Modify: `apps/web/src/lib/api.ts`

**Step 1: Write failing API tests**

Cover: public checkout config returns active accounts only; a student cannot create/update accounts; an authorized admin can create, edit, activate, and deactivate accounts; a deactivated account ID is rejected during checkout. Do not permit destructive deletion of an account referenced by orders.

**Step 2: Verify the tests fail for the missing endpoints/schema**

Run the targeted Pest file only after confirming the effective database is SQLite in-memory. The API package's `composer test` script sets SQLite in-memory, but check for a Laravel config cache before running it.

**Step 3: Add the account schema and model**

Create fields for bank name, account holder, account number, active state, ordering, and timestamps. Add an active scope and explicit fillable/casts. Account data is public only because customers need it to transfer; never expose admin-only metadata.

**Step 4: Add permission-protected account CRUD and public listing**

Expose active accounts in `/checkout/config?scope=program|store`; add admin endpoints under `/admin/payment-accounts`, gated by `payment-accounts.manage`. Register the permission and a shared Finance checkout-payment menu entry without resetting existing role matrices.

**Step 5: Make tests pass and add the admin editor**

Implement the minimal account form using existing UI components. Confirm account numbers are editable, activation/deactivation is available, and API errors are shown rather than silently ignored. Add a frontend contract assertion for the endpoint and permission gate.

---

### Task 3: Persist payment attempts and order snapshots

**Files:**
- Create: `apps/api/database/migrations/*_create_payment_attempts_table.php`
- Create: `apps/api/database/migrations/*_add_payment_snapshot_fields_to_orders.php`
- Create: `apps/api/database/migrations/*_add_payment_snapshot_fields_to_store_orders.php`
- Create: `apps/api/app/Models/PaymentAttempt.php`
- Modify: `apps/api/app/Models/Order.php`
- Modify: `apps/api/app/Models/StoreOrder.php`
- Modify: `apps/api/app/Http/Resources/OrderResource.php`
- Test: `apps/api/tests/Feature/PaymentAttemptTest.php`

**Step 1: Write failing persistence tests**

Assert an attempt can be linked to either Program or Store, stores amount/provider/channel/local reference/status/expiry, and rejects duplicate local references. Assert order resources return only the intended account snapshot and payment state.

**Step 2: Add reversible migrations**

Use separate migrations for payment attempts and order columns. Store an account ID plus immutable account snapshot on both order tables. Add Store `payment_status`, cash received actor/time/branch fields, and indexes for callback lookup and admin queues. Keep existing fulfillment `status` independent.

**Step 3: Add typed relations and casts**

Add model relationships, decimal/datetime/JSON casts, and a polymorphic payable relation for `Order` and `StoreOrder`. Do not store raw callback payloads, signatures, API keys, or card data.

**Step 4: Verify schema and persistence tests**

Run the targeted Pest file against a confirmed isolated test DB, then run PHP lint on all changed models/migrations. Do not run migrations against a configured application database.

---

### Task 4: Implement provider adapters and idempotent callbacks

**Files:**
- Create: `apps/api/app/Domain/Sales/Payments/PaymentGateway.php`
- Create: `apps/api/app/Domain/Sales/Payments/DuitkuGateway.php`
- Create: `apps/api/app/Domain/Sales/Payments/MidtransGateway.php`
- Create: `apps/api/app/Domain/Sales/Payments/PaymentAttemptService.php`
- Create: `apps/api/app/Domain/Sales/DuitkuWebhookController.php`
- Create: `apps/api/app/Domain/Sales/MidtransWebhookController.php`
- Create: provider-specific request validators under `apps/api/app/Http/Requests/Payments/`
- Modify: `apps/api/app/Domain/Sales/PaymentWebhookController.php`
- Modify: `apps/api/routes/api.php`
- Test: `apps/api/tests/Feature/PaymentProviderFlowTest.php`
- Test: `apps/api/tests/Feature/ProgramAcquisitionTest.php`

**Step 1: Write failing request/response tests using `Http::fake()`**

For each provider, assert the server sends the server-calculated amount and local reference, uses the required server-side authentication/signature, stores the provider reference and redirect URL, and handles provider failure explicitly. Assert no secret appears in response or logs.

**Step 2: Write failing callback tests**

Cover invalid signature, unknown reference, amount mismatch, non-success status, duplicate success notification, and callbacks for both order types. Duplicate notifications must not duplicate access grants, point refunds, stock changes, or payment records.

**Step 3: Implement provider-specific request signing**

Follow the official documentation confirmed in Task 1. Use Laravel's HTTP client with explicit timeouts. Keep provider-specific wire formats inside their adapters; return a normalized attempt result to the checkout layer.

**Step 4: Implement callback processing**

Use distinct provider routes and validators. Verify signature and reference before loading the attempt, then lock attempt and payable order in a transaction. Compare the normalized provider amount to the stored attempt amount; invoke `ConfirmPaidOrder` for successful Program payments; update Store payment state without advancing shipment automatically.

**Step 5: Preserve existing Program webhook behavior**

Keep `/payments/webhook` compatible with existing Midtrans-shaped callbacks and existing tests, or migrate it through an explicitly compatible route. Reject callbacks for an unsupported provider instead of returning success-shaped fallbacks.

**Step 6: Verify focused provider tests**

Run `PaymentProviderFlowTest.php` and `ProgramAcquisitionTest.php` only after verifying the isolated database target. Include retries to prove idempotence.

---

### Task 5: Wire Program checkout, manual transfer, and cash counter

**Files:**
- Modify: `apps/api/app/Http/Requests/Sales/OrderStoreRequest.php`
- Modify: `apps/api/app/Actions/Orders/CreateOrder.php`
- Modify: `apps/api/app/Domain/Sales/OrderController.php`
- Modify: `apps/api/app/Http/Resources/OrderResource.php`
- Modify: `apps/web/src/components/checkout/StepCheckoutFlow.tsx`
- Modify: `apps/web/src/app/orders/[id]/page.tsx`
- Modify: `apps/web/src/types/sales.ts`
- Modify: `apps/web/src/lib/api.ts`
- Test: `apps/api/tests/Feature/ProgramAcquisitionTest.php`

**Step 1: Add failing Program order tests**

Assert manual transfer requires an active account ID and stores its snapshot; Duitku/Midtrans creates a pending attempt; cash-at-counter remains pending until an authorized cashier confirms receipt; student-supplied totals, account details, and paid status are ignored/rejected.

**Step 2: Validate only supported payment selections**

Extend the Form Request to allow a known provider/channel or active payment-account ID, with conditional rules. Continue calculating Program item totals from server-side Program/Batch prices.

**Step 3: Create attempts outside long-held DB transactions**

Create order and pending local attempt atomically; call the external provider after commit. If provider creation fails, mark the attempt/order failed and return a clear error. Do not leave the user with an order that appears paid or a redirect without a persisted attempt.

**Step 4: Record manual and cash-counter confirmation**

Use the Finance authorization boundary for Program manual/cash confirmation. Record the selected payment method and the authenticated receiver; call `ConfirmPaidOrder` exactly once to grant access.

**Step 5: Update checkout and order detail**

Show active accounts for manual transfer, the counter option, and enabled gateways. On gateway selection, follow the returned payment action; for manual/cash, show the stored instructions and pending status on the order detail page.

**Step 6: Verify Program contract and frontend types**

Run the focused Program feature tests with the isolated DB guard, `npm run test:program-contract`, and the web TypeScript check.

---

### Task 6: Implement Store tender, authoritative totals, and payment gating

**Status: Complete.** Server-calculated tender/shipping totals, payment selection, Store order details, and fulfillment gating are implemented and covered by focused API and frontend tests. Live gateway verification remains dependent on merchant sandbox credentials.

**Files:**
- Modify: `apps/api/app/Domain/Store/StoreController.php`
- Modify: `apps/api/app/Domain/Store/StoreAdminController.php`
- Modify: `apps/api/app/Models/StoreOrder.php`
- Modify: `apps/api/routes/api.php`
- Modify: `apps/web/src/components/checkout/StepCheckoutFlow.tsx`
- Modify: `apps/web/src/app/store/orders/[id]/page.tsx`
- Modify: `apps/web/src/lib/api.ts`
- Test: `apps/api/tests/Feature/StorePaymentFlowTest.php`
- Test: `apps/api/tests/Feature/FinanceOrderAndStoreAdminTest.php`

**Step 1: Write failing Store pricing/tender tests**

Cover all-products-points versus all-products-cash; reject mixed product tenders in one order; points debit equals product points only; shipping remains cash when products use points; no shipping charge for `pickup_branch`; courier shipping cannot use cash-at-counter; forged client prices/fees/discounts are ignored.

**Step 2: Calculate all Store amounts in the checkout transaction**

Lock products, validate active state/stock, use catalog point/cash prices, derive shipping from server configuration, and validate promo/voucher against server records. Save line/price/discount/shipping snapshots. Reject unsupported or expired codes; never accept a browser-supplied total.

**Step 3: Debit points and reserve stock safely**

For point-tender orders, debit only the products' point prices. Keep the cash shipping obligation in a pending attempt when positive. For cash-tender orders, include product and shipping cash in the selected method's attempt. If no cash is due, mark a points-only order paid at creation.

**Step 4: Gate fulfillment and cancellation**

Block confirmation/shipping/completion until payment is fully settled. On cancel, restore stock and refund only points actually debited, once. Never create an automatic cash refund; keep it an explicit finance action.

**Step 5: Update checkout and order detail**

Require a regular cash method for courier shipping even when products use points. Offer cash-at-counter only with self-pickup. Show points, cash due, shipping, and payment status separately.

**Step 6: Verify Store tests**

Run Store feature tests with the isolated DB guard and frontend contract/type checks. Confirm gateway callbacks only settle the stored cash amount, not the point value.

---

### Task 7: Add Store transfer proof history and payment administration

**Files:**
- Create: `apps/api/database/migrations/*_create_store_payment_submissions_table.php`
- Create: `apps/api/app/Models/StorePaymentSubmission.php`
- Create: `apps/api/app/Domain/Store/StorePaymentController.php`
- Modify: `apps/api/routes/api.php`
- Modify: `apps/api/database/seeders/RolesSeeder.php`
- Modify: `apps/api/database/seeders/MenuSeeder.php`
- Modify: `apps/web/src/components/admin/views/StoreShipments/view.tsx`
- Modify: `apps/web/src/components/admin/layout/AdminLayout.tsx`
- Modify: `apps/web/src/app/store/orders/[id]/page.tsx`
- Modify: `apps/web/src/lib/api.ts`
- Test: `apps/api/tests/Feature/StorePaymentProofTest.php`

**Step 1: Write failing authorization and upload tests**

Assert only the order owner can submit a proof; unrelated users receive 404/403; only a reviewer with `store-payments.verify` can access/review; public storage URLs are never returned; invalid MIME/oversized files fail validation.

**Step 2: Add append-only submission records**

Store private disk, object key, original name, verified MIME, size, checksum, status, uploader, reviewer, review timestamp, and reason. Lock the order when enforcing one pending submission; rejected submissions remain in history.

**Step 3: Implement private upload and authorized streaming**

Use `CloudflareMediaService::uploadPrivate()` and `createStreamResponse()`. Add owner/admin authorization on every fetch. Do not expose object keys as public URLs or log proof contents.

**Step 4: Add review and manual settlement actions**

Accept/reject proof with a required rejection reason. Provide a separate bank-reconciliation/cash-received confirmation action that records actor/time/branch, updates payment status atomically, and cannot settle a cancelled order or a mismatched amount.

**Step 5: Add focused admin/user UI**

Show payment status and upload/review state on order detail. Add review controls and proof access to the Store admin view, gated by payment permissions separately from shipment permissions.

**Step 6: Confirm retention policy before production**

Use the established transaction-document retention policy. If none exists, do not enable production proof uploads until the retention duration and deletion path are approved.

---

### Task 8: Documentation and final verification

**Files:**
- Create: `docs/api/checkout-payments.md`
- Modify: `docs/api/auth-programs-orders.md`
- Modify: `docs/api/cms-finance-store-admin.md`
- Modify: `docs/user-guide/cms-finance-store-guide.md`
- Modify: `docs/to-do-list-31des.md`

**Step 1: Document request and callback contracts**

Include request/response examples for shared checkout config, Program/Store payment creation, counter settlement, proof submission/review, and both provider callbacks. Document exact permissions and state transitions.

**Step 2: Document operations**

List required environment keys, provider dashboard callback URLs, sandbox/live mode, secret rotation expectations, private storage configuration, and recovery steps for failed/expired attempts. Never include real credentials.

**Step 3: Run validation only against safe targets**

Before any Pest or migration command, verify the effective database connection and ensure no cached config redirects to a shared/production database. Run:

```bash
cd apps/api
test ! -e /tmp/ams-payments-test-config-cache.php
APP_CONFIG_CACHE=/tmp/ams-payments-test-config-cache.php \
APP_ENV=testing APP_KEY=base64:MDEyMzQ1Njc4OWFiY2RlZjAxMjM0NTY3ODlhYmNkZWY= \
DB_CONNECTION=sqlite DB_DATABASE=:memory: CACHE_STORE=array SESSION_DRIVER=array \
QUEUE_CONNECTION=sync VIEW_COMPILED_PATH=/tmp composer test -- \
tests/Feature/CheckoutPaymentAccountsTest.php \
tests/Feature/PaymentAttemptTest.php \
tests/Feature/PaymentProviderFlowTest.php \
tests/Feature/ProgramAcquisitionTest.php \
tests/Feature/StorePaymentFlowTest.php \
tests/Feature/StorePaymentProofTest.php \
tests/Feature/FinanceOrderAndStoreAdminTest.php
```

Then run `cd apps/web && npm run test:program-contract` and `npx tsc --noEmit`. Use provider fakes for all automated tests; do not send real payment requests.

**Step 4: Verify patch quality**

Run PHP lint/Pint on changed PHP files, `git diff --check`, inspect the final diff, and confirm `.env` or credentials are not staged. Do not claim live gateway verification unless sandbox transactions were actually completed.
