# Program Cycle & Admin Navigation

**Date:** 2027-01-01
**Status:** Agreed concept. Sidebar seed order is updated; installment entitlement implementation remains pending codebase mapping.

This note records the agreed Program composition, menu preparation order, and runtime cycles. It refines the older concept notes and the Admin Menu PRD.

## Agreed concepts

### Programs are open compositions

A Program is assembled from zero or more optional components, not selected from a fixed set of Program Types. It may contain learning materials, assessment, meetings, links, or any combination; a Program with only a Link is valid. The earlier A–D examples illustrate possible compositions, not a closed taxonomy.

### Source tools, component definitions, and enrollment instances

- **Assessment Tool** manages Context and Question source material. `Component Tool > Assessment` packages selected assessment content into a reusable assessment component.
- **Schedule Tool** manages sources such as mentor availability and physical rooms. `Component Tool > Schedule` configures how a Program uses those sources.
- **Workspace > Component** is the reusable component catalog; `Workspace > Program` assembles selected components and their optional rules.
- A component definition can be prepared before enrollment while some of its per-enrollment data is supplied later. For example, a Schedule definition can exist before enrollment while mentor/session assignment happens after enrollment. Therefore, “system-defined” and “post-enrollment/dynamic” describe provisioning stages, not necessarily permanent labels for whole menu modules.
- Enrollment creates a Program instance for the student or group. Ready components can be provisioned immediately; components requiring matching or assignment can remain pending until their trigger and owner act.

### Top-down means preparation dependencies

Top-down describes which source data must be prepared before dependent menus can use it. It does **not** require every Program's runtime to follow a single linear sequence.

For Program operations, the agreed sidebar order is:

1. Dashboard
2. Personal
3. Material Tool
4. Assessment Tool
5. Schedule Tool
6. Component Tool
7. Workspace
8. Monitor
9. Finance
10. Landing Page
11. Store
12. System
13. Database

The Program preparation path is conditional: Material provides Learning Topics; Assessment Tool is used only when an assessment is needed; Schedule Tool is used only when meetings are needed; Component Tool packages the selected capabilities; Workspace assembles the Program and manages its enrollment. Landing Page, Store, System, and Database are separate operational areas rather than prerequisites for every Program.

### Menu flow notation and runtime cycles

Descriptions such as `From Admin to System when Student Enroll, to Student` identify the source/actor, system handoff, trigger, and recipient. They describe the primary path, not necessarily the full lifecycle. Any return path must be represented by its triggering event and destination menu.

Examples:

- Schedule availability flows into the Program's Schedule component; enrollment or booking creates a pending match; attendance is monitored; cancellation or a reschedule request returns the work to Schedule.
- Assessment results flow to Monitor for review and analysis; a drop/recalculation cycle can return to assessment review before results are published.
- Finance payment events can create or update enrollment access and grant the configured next entitlement. Completed sessions can also generate Finance settlement work.

### Installment entitlement policy

- Full payment remains available alongside installments; installments are an optional checkout choice.
- The first installment is paid at checkout; it is not a separate down-payment product. Every term has an explicit due date, and installment amounts/dates may be overridden per Batch.
- Each paid term grants its configured component or session quota. For example, a 12-meeting Program may grant 4 meetings after term 1 and additional meetings after later paid terms.
- An overdue term does not revoke content or sessions already unlocked. It leaves only future, ungranted entitlements unavailable; there is no grace period that unlocks unpaid entitlements. Overdue is tracked as a Finance collection state.
- `ProgramAccess` continues to enforce the overall access period.
- A `bypassed` term may grant access but does not count as paid for certificate eligibility; certificate issuance requires every term to be `paid` plus the Program's completion criteria.

## Current code mapping and minimum entitlement design

### What exists today

- `CreateOrder` prices each item at the full Program or Batch price and snapshots the Program/Batch. `ConfirmPaidOrder` confirms that total and grants a full `ProgramAccess`; this is the current full-payment path and should remain available.
- `ProgramAccess` already relates to its Batch and installment trackers. `GrantProgramAccess` creates the access record but does not create installment trackers.
- `ProgramInstallment` stores Program, term, amount, relative `due_days_offset`, and a legacy `milestone_section_id`. `Program` has no installment relation, and no application write/provisioning flow for ProgramInstallment or trackers was found. `ProgramBatch` has price overrides but no installment overrides.
- Finance can manually mark a tracker paid or bypassed and edit its session quota. The tracker snapshots due date and amount paid, but not amount due. `WorkspaceBookingService` sums quotas from paid/bypassed trackers, so unpaid future quotas stay unavailable while already-paid quotas remain available.
- `ComponentAccessGate` checks ownership, status, access period, parent chain, and enabled/available component, but not installment state. It accepts a component code rather than an instance, so instance-level unlocks require passing the ProgramComponent instance/id through its callers.
- The Link `is_locked_by_installment` setting is stored and exposed by the admin CRUD/filter; no runtime entitlement enforcement was found for it. `milestone_section_id` likewise is not used by the current access gate.
- Certificate issuance paths (`EvaluateProgramCompletion`, student `showOrClaim`, and admin `issueManual`) do not check installment payment status. All must enforce the same rule: no unpaid/bypassed installment may qualify; normal completion criteria still apply.
- Branch operations are Batch-scoped: `ProgramAccessPolicy::manageBranch` denies unbatched access to non-superadmins, and the installment list filters by Batch branch. A no-Batch installment enrollment therefore needs an explicit owner/branch policy rather than inheriting the student's branch implicitly.

### Minimum implementation shape

1. Make payment choice (`full` or `installment`) explicit per checkout item. Full payment keeps the existing total and access flow. Installment checkout charges term 1 and stores the selected plan snapshot on the order item.
2. On confirmed installment checkout, create `ProgramAccess` and one tracker per term in the same transaction. Term 1 is paid from the confirmed checkout; later terms start pending. Snapshot `amount_due` and `due_date` on each tracker so later plan edits cannot rewrite existing enrollments.
3. Keep Program-level terms as defaults. Add a first-class Batch-term override keyed by Batch and ProgramInstallment for amount, exact due date, and session quota; use the Program default when no override exists. Add a default session quota to the term definition and copy it to the tracker.
4. Map each enabled `ProgramComponent` instance to the term that unlocks it, and make `ComponentAccessGate` evaluate that instance's assigned term. Meeting quotas continue to use the existing tracker quota aggregation. A bypass grants its configured access but remains unpaid.
5. Use one payment-eligibility rule across automatic, student-claimed, and admin/manual certificate issue/approval paths: no installment trackers means no installment debt; otherwise every active tracker must be `paid` (not `bypassed`), in addition to completion criteria.

### Admin-configurable installments for Programs without a Batch

Do not impose a fixed three-term schedule. The Program admin defines the number of terms (for example 2, 3, 4, or 10), each term's due rule, and its entitlement. Term 1 remains due at checkout. For Programs without a Batch, use the Program's plan; the existing `due_days_offset` can represent admin-defined deadlines relative to checkout/enrollment (for example, term 2 due 7 days after checkout). Later dates remain anchored to checkout; a late payment does not shift subsequent due dates automatically. Admins may still manually reschedule an individual unpaid/overdue term; that change does not shift other terms.

Keep full payment at the Program/Batch full-pay price. For installments, let admins enter a fixed nominal amount per term or set a percentage of the full-pay price; manual entry is the fixed-amount mode. Show the resulting total installment price separately, since it may differ from full payment. A negotiated per-enrollment amount must be captured in the order/tracker snapshot, not trusted from an editable client total. Admins assign component instances and meeting quotas to terms; do not infer unlock stages from component type. Each later term should unlock at least one new component instance or a positive meeting quota. A single indivisible component must be split into staged instances/content before it can provide progressive access.

For branch authority, the safe initial default is central (superadmin/direktur) management for unbatched installment enrollments. Do not infer branch ownership from the student's branch. Branch-level management should wait until Program or enrollment has an explicit branch owner.

### Admin-configurable term and amount fields

The current `ProgramInstallment` is close to a term row, but `amount` only represents a fixed nominal and `due_days_offset` is currently relative to enrollment. Minimum additions are an amount mode/value (fixed amount or percentage), a default meeting quota per term, and an enrollment snapshot of the resolved amount (`amount_due`, alongside the existing `due_date`). A percentage plan calculates each term from the effective full-pay price; the configured percentages determine whether the installment total matches or differs from that price. Do not silently force the two totals to match. Program plan changes apply to new enrollments; an existing tracker date changes only through an explicit admin reschedule. Record the actor, reason, and old/new due date in an immutable `AccessEvent` for audit. Confirm the remaining branch-ownership policy for unbatched enrollments.

Batch overrides remain required: store per-term amount/due-date/quota overrides in a first-class Batch-term table and snapshot resolved values into trackers. The checkout item must preserve whether the student selected full payment or installments and the plan version/terms used. Term count and amount calculation are admin configuration, not a fixed application default.

## Next implementation steps

1. Confirm central branch-ownership default for no-Batch enrollments.
2. Implement checkout choice, tracker provisioning, and snapshots while preserving full payment.
3. Enforce component-instance and meeting-quota entitlements without revoking previously granted access.
4. Add audited admin rescheduling for an individual unpaid/overdue tracker.
5. Apply the paid-only certificate rule consistently and add focused tests for checkout, overdue, bypass, rescheduling, and certificate transitions.

## Open product decisions

- Due dates after term 1 are anchored to checkout; late payment does not shift subsequent deadlines automatically. Admins may explicitly reschedule an individual unpaid/overdue tracker without shifting other terms. Batch-specific amount and due-date overrides remain required.
- Confirm whether central-only management is acceptable for unbatched installments until explicit branch ownership is modeled.
