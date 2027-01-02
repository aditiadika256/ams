# Branch Change Requests API

All endpoints use the `/api/v1` prefix. Self-service routes require authentication; review routes also require the permissions listed below.

## Submit and view requests

### `GET /auth/branch-change-requests`

Returns the authenticated user's requests, newest first, in pages of 20.

### `POST /auth/branch-change-requests`

Creates a pending request without changing either current assignment.

```json
{
  "to_branch_id": 12,
  "to_mentor_branch_id": 18,
  "reason": "Saya pindah domisili dan akan mengajar di cabang tujuan."
}
```

- `reason` is required and limited to 2,000 characters.
- Non-mentors must supply `to_branch_id`.
- Mentors may request an account branch, an operational mentor branch, or both. At least one destination must be supplied.
- Omit a destination to leave that assignment unchanged. A destination must identify an active branch and differ from its current assignment.
- Users may have only one pending request. A duplicate pending submission returns `409`; invalid destinations or an empty change return `422`.

The response contains the request and its source/destination branch objects. Operational branch changes are independent of account branch changes.

## Review requests

All review endpoints require `manage_branches` or `manage_users_branch`. Global reviewers with `manage_branches` can see all requests. A branch reviewer with `manage_users_branch` can see and decide requests involving their branch as the source or destination of either the account assignment or the mentor operational assignment. Applicants cannot review their own requests.

### `GET /admin/branch-change-requests?status=pending`

Lists visible requests. `status` may be `pending` (default), `approved`, `rejected`, or `all`.

### `POST /admin/branch-change-requests/{id}/approve`

Approves a pending request and atomically updates only its requested assignments.

```json
{
  "decision_note": "Disetujui sesuai penempatan operasional."
}
```

`decision_note` is optional and limited to 2,000 characters. Approval returns `409` if the request is no longer pending, a source assignment changed since submission, or a requested destination is no longer active.

### `POST /admin/branch-change-requests/{id}/reject`

Rejects a pending request without changing assignments. Accepts the same optional `decision_note`.

## Direct updates and schedule behavior

Direct branch changes through `PUT /auth/profile`, `PUT /admin/users/{id}`, and `PUT /learning/mentors/{id}` are rejected. Initial branch assignment remains available when creating a user or mentor.

The mentor operational branch is the default branch for newly created availability slots and class sessions. If it is unset, scheduling falls back to the mentor account's branch. Existing availability, sessions, bookings, and room assignments are not moved when a request is approved.
