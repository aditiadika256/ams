# Workspace Booking API

Workspace booking requests are owned by the authenticated Student and a
`ProgramAccess` enrollment. All routes below are under `/api/v1` and require
Sanctum authentication.

## Endpoints

| Method | Endpoint | Purpose |
| --- | --- | --- |
| `GET` | `/workspace/schedule-quotas` | Return the caller's enrollment quotas, eligible mentors, and Student wallet balances |
| `GET` | `/workspace/available-mentor-slots` | List future available mentor slots; optional `search` query |
| `GET` | `/workspace/booking-requests` | List only the caller's booking requests |
| `POST` | `/workspace/booking-requests` | Create a booking and place its escrow hold |
| `POST` | `/workspace/booking-requests/{id}/cancel` | Cancel the caller's eligible pending booking |
| `GET` | `/mentor/booking-requests` | List requests assigned to the authenticated Mentor |
| `POST` | `/mentor/booking-requests/{id}/respond` | Accept or reject an assigned request |
| `POST` | `/mentor/booking-requests/{id}/complete` | Complete an accepted session after its scheduled end |
| `GET` | `/admin/booking-requests` | List booking requests and review summary |
| `POST` | `/admin/booking-requests/{id}/review` | Approve or reject a request |

Admin list and review require `mentor-assignment.manage`. Mentor actions are
scoped to the authenticated Mentor; Student list, create, and cancel actions
are scoped to the authenticated Student.

## Student request payload

```json
{
  "source_flow": "STUDENT_REQUEST",
  "program_access_id": 44,
  "topic": "Integral",
  "requested_date": "2027-01-03",
  "start_time": "16:00",
  "end_time": "17:30",
  "mode": "ONLINE",
  "location": "Online",
  "student_offered_fee": 125000,
  "student_note": "Pembahasan latihan",
  "pin": "123456"
}
```

`source_flow` may be `STUDENT_REQUEST` or `MENTOR_SLOT`. A `MENTOR_SLOT`
request must also provide `available_time_id`; the slot determines its Mentor,
date, time, mode, and location. `program_access_id` must be an active,
non-archived enrollment belonging to the caller, with the `meeting` schedule
component enabled. The Student must have a six-digit wallet PIN and enough
available balance for the offered fee.

The legacy request shape (`subject`, optional `mentor_id`, `notes`) remains
available when `source_flow` is omitted. New Workspace clients should use the
contract above.

## Quota response

`GET /workspace/schedule-quotas` includes `data.quotas[]`, `data.mentors[]`,
`data.wallet_balance`, and `data.wallet_pending`. Each enrollment quota
includes `total_sessions`, `unlocked_sessions`, `used_sessions`,
`reserved_sessions`, `remaining_unlocked`, and installment `trackers`.

- If installment trackers exist, total quota is the sum of their
  `session_quota_unlock` values. Only `paid` and `bypassed` trackers unlock
  their allocation.
- If no tracker exists, quota is derived from non-cancelled sessions in the
  enrollment's batch.
- Completed bookings count as used. `PENDING_ADMIN_REVIEW`,
  `PENDING_MENTOR_CONFIRMATION`, and `BOOKED` requests count as reserved.
- Bookings require an enabled `meeting` component and at least one remaining
  unlocked session.

Admins can update all or part of an enrollment's tracker allocations with
`PATCH /admin/enrollments/{programAccess}/installment-quotas`:

```json
{
  "quotas": [
    { "tracker_id": 101, "session_quota_unlock": 3 }
  ]
}
```

Every supplied tracker must belong to that enrollment. Partial updates retain
all omitted allocations when validating that unlocked quota is not reduced
below used and reserved sessions. The action requires
`installment.manage` or `enrollment.manage`.

## Lifecycle and escrow

Modern requests begin at `PENDING_ADMIN_REVIEW`. Admin approval sets the final
Student fee (never above the Student's offer), Mentor fee, and Platform margin,
then moves the request to `PENDING_MENTOR_CONFIRMATION`. The assigned Mentor
may then accept (`BOOKED`) or reject (`REJECTED_BY_MENTOR`). Admin may reject
before assignment (`REJECTED_BY_ADMIN`). The Student may cancel while awaiting
Admin review or Mentor confirmation (`CANCELLED`).

Creation holds the full offered fee in a booking escrow. A lower fee approved
by Admin immediately refunds the difference. Cancellation or rejection
releases the remaining hold. The assigned Mentor may complete a `BOOKED`
request only after its scheduled end; settlement removes the hold, credits the
Mentor fee to the Mentor wallet, and records the Platform margin in the
Platform wallet ledger (`COMPLETED`).

Booking state transitions and their wallet changes run transactionally with
row locks. Slot reservation, student/Mentor time overlap, and duplicate
decisions are guarded against concurrent requests. Domain conflicts return
HTTP `409`; invalid fees or enrollment data return `422`; records outside the
authenticated user's scope return `404`.
