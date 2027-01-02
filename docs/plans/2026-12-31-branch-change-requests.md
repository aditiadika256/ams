# Branch Change Requests Implementation Plan

> **For Claude:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task.

**Goal:** Replace direct account and mentor operational branch changes with auditable requests that authorized global or related-branch admins can review.

**Architecture:** Add an operational `mentors.branch_id` and a `BranchChangeRequest` record that can independently request an account branch and/or mentor operational branch. Keep current assignments unchanged until approval updates the requested fields atomically. Use existing `manage_branches` and `manage_users_branch` permissions for branch-aware review; existing schedules/sessions stay on their recorded branches, while new ones default to the mentor operational branch.

**Tech Stack:** Laravel 11, Eloquent, Pest, Sanctum, Spatie Permission, Next.js/React, TypeScript.

---

### Task 1: Add branch-change request persistence and self-service API

**Files:**
- Create: `apps/api/database/migrations/<timestamp>_create_branch_change_requests_table.php`
- Create: `apps/api/database/migrations/<timestamp>_add_branch_id_to_mentors_table.php`
- Create: `apps/api/app/Models/BranchChangeRequest.php`
- Create: `apps/api/app/Domain/Auth/BranchChangeRequestController.php`
- Modify: `apps/api/app/Models/User.php`
- Modify: `apps/api/app/Models/Mentor.php`
- Modify: `apps/api/routes/api.php`
- Test: `apps/api/tests/Feature/BranchChangeRequestTest.php`

**Step 1: Write failing feature tests**

Cover non-mentor requests for an account branch and mentor requests with independent account/operational destinations; each destination must be active when supplied; at least one destination must actually change; required reason; current assignments remain unchanged; only one pending request per user; non-mentors cannot submit mentor destinations; users can read only their own history.

**Step 2: Run tests to confirm failure**

Run from `apps/api`:

```bash
APP_CONFIG_CACHE=/tmp/ams-no-config-cache DB_CONNECTION=sqlite DB_DATABASE=:memory: CACHE_STORE=array SESSION_DRIVER=array QUEUE_CONNECTION=sync VIEW_COMPILED_PATH=/tmp ./vendor/bin/pest tests/Feature/BranchChangeRequestTest.php
```

Expected: FAIL because the request model and endpoints do not exist.

**Step 3: Implement the minimum persistence and self-service behavior**

Add nullable `mentors.branch_id` with a branch foreign key. Create the request table with `user_id`, `from_branch_id`, `to_branch_id`, `from_mentor_branch_id`, `to_mentor_branch_id`, required `reason`, `status` (`pending`, `approved`, `rejected`), nullable reviewer/decision fields, and timestamps. Add model relations. Add authenticated list/create endpoints: non-mentors must supply `to_branch_id`; mentors may supply either or both destinations; omitted destinations mean no change, not branch removal. Serialize creation under a user-row transaction/lock before checking for another pending request.

**Step 4: Run the feature tests**

Run the command above. Expected: PASS for submission, validation, duplicate prevention, current-branch preservation, and owner-only history.

### Task 2: Add branch-scoped review and atomic decisions

**Files:**
- Create: `apps/api/app/Domain/Admin/BranchChangeRequestController.php`
- Modify: `apps/api/routes/api.php`
- Test: `apps/api/tests/Feature/BranchChangeRequestTest.php`

**Step 1: Add failing reviewer authorization tests**

Cover global reviewers with `manage_branches`; branch reviewers with `manage_users_branch` who are assigned to either the request's source or destination branch; unrelated branch users; guests; and an applicant attempting to review their own request.

**Step 2: Run the focused tests**

Expected: FAIL because review routes and branch-aware authorization do not exist.

**Step 3: Implement listing, approval, and rejection**

Allow global reviewers to see all requests. Restrict branch reviewers' list and decisions to requests where their assigned branch matches any requested source/destination (account or mentor operational). Require pending status; prevent self-review. Approve inside a transaction with locked request, user, and mentor rows; re-check each requested source and target; update only the requested account/mentor fields atomically. Reject without changing assignments and record reviewer/decision metadata.

**Step 4: Verify all review tests**

Run the focused Pest test file. Expected: PASS for allowed/denied reviewer cases, self-review denial, state transitions, and stale-request protection.

### Task 3: Close direct branch-mutation bypasses

**Files:**
- Modify: `apps/api/app/Domain/Auth/AuthController.php`
- Modify: `apps/api/app/Domain/Admin/UserController.php`
- Modify: `apps/api/app/Domain/Learning/MentorController.php`
- Modify: `apps/web/src/components/admin/views/Users/form.tsx`
- Modify: `apps/web/src/components/admin/views/Mentors/form.tsx`
- Test: `apps/api/tests/Feature/BranchChangeRequestTest.php`

**Step 1: Add failing tests for legacy write paths**

Verify `PUT /auth/profile`, `PUT /admin/users/{id}`, and `PUT /learning/mentors/{id}` reject direct branch changes while unrelated fields still update. Verify initial account assignment during user creation and initial operational assignment during mentor creation remain available.

**Step 2: Run the focused tests**

Expected: FAIL because both update endpoints currently accept direct branch changes.

**Step 3: Block branch mutation in update paths**

Make the old update endpoints return validation errors when a branch field is supplied. Keep initial account/mentor assignments on creation. In Admin User and Admin Mentor edit forms, show current assignments as read-only and omit branch fields from update payloads; keep selection on creation.

**Step 4: Verify legacy-path tests**

Run the focused Pest test file. Expected: PASS, with no regressions to non-branch updates or initial assignment.

### Task 4: Use mentor operational branch for new scheduling

**Files:**
- Modify: `apps/api/app/Domain/Learning/ScheduleController.php`
- Modify: `apps/api/app/Domain/Learning/ScheduleComponentController.php`
- Test: `apps/api/tests/Feature/BranchChangeRequestTest.php`
- Test: existing schedule feature tests

**Step 1: Add failing scheduling tests**

Verify a mentor's new availability/session defaults to `mentors.branch_id` (falling back to `users.branch_id` when unset), while existing schedule/session rows retain their recorded branch after an approved request.

**Step 2: Run the focused tests**

Expected: FAIL because scheduling currently derives the default from the account branch.

**Step 3: Update only new-schedule defaults and validation**

Use the mentor operational branch as the default and branch-parity source for new availability and sessions. Do not rewrite, move, or delete existing schedules, booked sessions, or physical-room assignments on approval.

**Step 4: Verify scheduling tests**

Run the focused branch request and schedule test files. Expected: PASS with historical schedules unchanged.

### Task 5: Add request submission and status UI to user profiles

**Files:**
- Modify: `apps/web/src/types/auth.ts`
- Modify: `apps/web/src/lib/api.ts`
- Modify: `apps/web/src/components/profile/StudentProfileCard.tsx`
- Test/verify: `apps/web` build

**Step 1: Add typed API methods**

Add request/history types and client methods for the authenticated self-service endpoints.

**Step 2: Replace direct profile branch updates**

Keep current assignments visible. Add an account-branch selector for all users and a separate operational-branch selector for mentors, with a required reason and submit action. Display pending/approved/rejected state and history; pending requests disable further submissions. Omitted destinations mean keep the current assignment.

**Step 3: Verify the frontend**

Run `npm run build` from `apps/web`. Expected: successful type-check and production build.

### Task 6: Add the Admin Users review queue and documentation

**Files:**
- Create: `apps/web/src/components/admin/views/Users/BranchChangeRequestsPanel.tsx`
- Modify: `apps/web/src/components/admin/views/Users/view.tsx`
- Modify: `apps/web/src/lib/api.ts`
- Create: `docs/api/branch-change-requests.md`
- Modify: `docs/README.md`
- Modify: `docs/to-do-list-31des.md`

**Step 1: Add a review-panel component**

Show pending requests with requester, source/destination account branches, operational mentor branches when applicable, reason, and decision controls. Let reviewers add an optional decision note. Render the panel only for users with `manage_branches` or `manage_users_branch`; rely on the API for authoritative scope enforcement.

**Step 2: Wire the queue and decision actions**

Use the admin list/approve/reject API methods; refresh the queue after a decision and show explicit success/error feedback.

**Step 3: Document the endpoints and update the backlog**

Document self-service and reviewer routes, statuses, validation, permissions, both branch targets, and schedule behavior. Link the API document from `docs/README.md`; mark this branch-change workflow complete in the backlog while leaving unrelated branch-scope audits open.

**Step 4: Run final focused verification**

Run the focused Pest/request/schedule files, Pint on changed PHP files, and `npm run build` from `apps/web`. Expected: all pass. Also run `git diff --check`.
