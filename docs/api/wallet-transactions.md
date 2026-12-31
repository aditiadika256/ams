# Wallet PIN, payment, and withdrawal-channel contract

These endpoints require an authenticated Sanctum user.

## Set or change the wallet PIN

`POST /api/v1/wallet/pin`

The PIN must be six digits. For the first setup, send:

```json
{
  "pin": "654321"
}
```

Changing an existing PIN also requires the current PIN:

```json
{
  "pin": "654321",
  "current_pin": "123456"
}
```

An incorrect current PIN counts toward the wallet PIN lockout. Three consecutive incorrect attempts lock wallet transactions for 30 minutes. A locked PIN cannot be changed through this endpoint.

## Pay an order from the student wallet

`POST /api/v1/wallet/pay-order`

```json
{
  "order_id": 42,
  "pin": "654321"
}
```

The order must belong to the authenticated user and still be `pending`. Its state and wallet balance are rechecked under database row locks before the debit is recorded. Repeating a payment request cannot debit the same order twice; a request that races with or follows a successful payment receives a state-conflict response.

## Finance transaction approval and rejection

When a finance transaction has `related_type` equal to `App\Models\Order`, its related order is locked and checked before it is confirmed, cancelled, or refunded. If the order is missing, the operation fails with a domain conflict. Other relation types do not cause an order with a coincidentally matching ID to be changed.

## Mentor withdrawal channel

Mentors can keep one reusable primary bank/e-wallet account:

- `GET /api/v1/wallet/withdrawal-channels` lists the authenticated Mentor's saved channel.
- `PUT /api/v1/wallet/withdrawal-channel` creates or updates it with `bank_name`, `bank_account_number`, and `bank_account_name`.
- `GET /api/v1/wallet/me` returns that owner's `primary_withdrawal_channel` (or `null`) and `withdrawal_channels` array so the wallet withdrawal form can prefill.

Channel endpoints require authentication and a Mentor role or Mentor profile. Account number and account holder name are encrypted at rest; each user has at most one channel, and deleting the user deletes the saved channel. The Laravel `APP_KEY` must remain available to decrypt these fields; key rotation requires re-encrypting them before removing the old key.

Finance users with `finance-withdrawal.view` can read the channel and recent withdrawal summary for an admin Mentor detail page through `GET /api/v1/admin/mentors/{mentor}/withdrawal-channels`. The regular learning Mentor endpoint does not expose these financial details.
