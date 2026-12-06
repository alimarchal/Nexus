# Configurable workflow engine for Account Opening (new and old form)

Date: 2026-12-06 · Repository: alimarchal/Nexus (Laravel 12, PHP 8.4, Livewire, Spatie permission, MySQL/MariaDB, PostgreSQL, SQLite)

## 1. Intent and why

The Bank of AJK opens accounts through Nexus with two forms: the new form (wizard) and the old (paper) form. Both forms must follow one controlled route. The branch inputter (maker) fills the form. A branch checker confirms it. A region-wise Operations desk in the Operations Division reviews it, Compliance reviews high-risk cases, and the desk manager confirms. Only then is the account pushed to core banking (sandbox first, then live). Every step must leave an intact audit trail that never changes later, even when users are renamed or transferred.

The route has to change without code changes when the State Bank of Pakistan (SBP) or the bank changes its rules: new risk categories, a new review stage, a different routing condition. So the route is configured in Settings as a versioned workflow. The engine is generic, so File Management, AKSIC and Complaints can use it later. Only Account Opening moves onto it now.

## 2. Goals

1. One workflow engine that is configured in Settings, versioned, and drives both AOF editions.
2. A default "AOF standard" workflow, seeded, that implements the route in section 5 exactly.
3. Maker-checker at every level: the same person never makes and checks the same case.
4. A region-wise shared desk queue, with a desk manager who sees all regions and reassigns cases. Everyone who ever held a case keeps read access to it and to its full history.
5. Field-level observations raised in a modal. They flow down the same chain they came from and back up, and they block forward movement until they are dealt with.
6. Risk categories managed in Settings (default Low / Medium / High; more can be added later, e.g. for SBP changes). The desk officer sets the category. Sending a case to Compliance is always a decision of the desk officer or the desk manager: the category never routes a case by itself. A category can be marked "Compliance suggested"; the case page then warns when such a case has not been reviewed by Compliance, but it does not block.
7. An append-only audit trail. Each event stores what the acting user was at that moment: name, email, designation, branch, region, division and roles.
8. A separate log of every change to a user's name, designation, branch, region, division or roles.

## 3. Non-goals

- Moving File Management, AKSIC or Complaints onto the engine (later).
- Email or SMS notifications. In-app inbox counts only.
- SLA timers or automatic escalation.
- A drag-and-drop diagram editor. Editing is done with forms; the chart is generated.
- Bulk user import. Admins create individual logins in Settings → Users.
- Changing the core banking payload, client, sandbox or transmission log. They are reused as they are.

## 4. Anti-goals (failure even if it "works")

- A case that nobody can act on: a stage whose actor rule matches no user, a stage with no way out, or a case left in a stage that a new version deleted.
- History that changes after the fact: a renamed or transferred user rewriting old timeline entries, or any update or delete of an audit event.
- Anyone after the branch editing form data. Upper levels only comment, observe, categorise and decide.
- One person acting as both maker and checker on the same case, including through reassignment.
- A form that can be edited while it sits with the checker or above.

## 5. The default "AOF standard" route (version 1)

Same for both editions. Only the core banking system at the end differs; that is handled by existing code (`CoreBankingClient`, edition settings).

| # | Stage key | Who acts (actor rule) | Scope | Queue | Form editable |
|---|---|---|---|---|---|
| 1 | `maker` | permission `aof make` | own branch | creator | yes |
| 2 | `branch_check` | permission `aof branch check` | own branch | shared (branch) | no |
| 3 | `desk_review` | permission `aof desk officer` | members of the desk queue for the branch's region | shared per region, pick | no |
| 4 | `compliance_review` | permission `aof compliance review` | Compliance desk members | shared, pick | no |
| 5 | `manager_confirm` | permission `aof desk manager` | all regions | shared | no |
| 6 | `branch_observation` | permission `aof branch check` | own branch | shared (branch) | no |
| 7 | `maker_correction` | permission `aof make` | own branch | shared (branch makers) | yes (whole form) |
| 8 | `core_banking` | system | n/a | n/a | no |
| T1 | `completed` | terminal (core banking accepted) | | | no |
| T2 | `declined` | terminal | | | no |

Transitions (action type → target):

- `maker` → submit → `branch_check`. The form locks.
- `branch_check` → approve → `desk_review`. Return (reason required) → `maker`; the form unlocks. Decline (reason required) → `declined`.
- `desk_review`:
  - approve → `manager_confirm`. Approve requires a risk category to be set and every observation to be closed.
  - send to Compliance (the officer's decision, any category, reason required) → `compliance_review`.
  - observation (one or more observations required) → `branch_observation`.
  - Referral to another division (the existing referral feature) is allowed only in this stage and `manager_confirm`.
- `compliance_review` → clear (recommendation text), observation, or recommend decline (reason). Each goes back to the stage that sent the case (`desk_review` or `manager_confirm`), carrying the observations or the recommendation. Compliance cannot decline. A recommend-decline counts as reviewed: the case moves on with the recommendation shown, and only the desk manager can decline it.
- `manager_confirm` → push to core banking → `core_banking`. Send to Compliance (reason) → `compliance_review`. Observation → `desk_review`. Decline (reason) → `declined`. The manager cannot approve on the officer's behalf.
- Compliance is never re-triggered automatically (not after a maker correction, not after a category change). The officer or manager decides each time whether to send it again; every Compliance round stays in the timeline.
- `branch_observation`: the checker answers each observation (reply text, optional attachments). Then:
  - send back up → `desk_review`. Requires every observation to be answered.
  - send to maker for a data change → `maker_correction`.
- `maker_correction` → resubmit → `branch_observation`. Every changed field is recorded old → new, using the existing `AccountOpeningSnapshot` diff.
- `core_banking` (system): accepted → `completed`. Failed → stays, and the manager can retry from the desk.
- Reassign (not a transition, an assignment event): the desk manager can move any case in `desk_review` or `compliance_review` from one member, or from the open queue, to another member, with a reason.
- Risk category (not a transition): can be set or changed by the desk officer at any time while the case is in `desk_review`. Every change is an event.

Maker-checker rules in v1:
- The user who acted in `maker` or `maker_correction` cannot act in `branch_check` or `branch_observation` on the same case.
- The desk officer who gave the approve in `desk_review` cannot act in `manager_confirm` (the exclusion is by stage + action, not by anyone who merely picked, categorised or observed).

Observation lifecycle: `open` → `answered` (by the branch, with reply and attachments) → `closed` (by a desk officer, or by the raiser's level). `answered` can be `reopened` with a note. Observations raised by the manager or by Compliance travel down through `desk_review`. The desk officer passes them to the branch with the transition, and closes them when they come back answered.

Desk membership: the desk manager maintains which desk officer serves which region(s), and who sits on the Compliance desk ("Desk members" screen). This is how leave is handled: reassign the cases, or remove the member for the period. Members are stored per queue, not in `users.region_id`, because desk officers sit at head office and must not get regional-office visibility.

## 6. Approaches considered

1. **Extend the current status-based `AccountOpeningWorkflow`** with new statuses and tables. Least work and least risk, but every future stage or rule change needs code.
2. **A configurable, versioned workflow engine in Settings** (chosen). Stages, transitions, actor rules and conditions live in the database, with a fixed set of action types. About two to three times the work, and the current workflow is replaced. In return, SBP-driven changes need no code.
3. **A state-machine package** (for example `spatie/laravel-model-states`). It adds a dependency and still keeps the route in code. The benefit is about the same as approach 1.

The user picked approach 2.

## 7. Decisions the user made

- Every staff member gets their own login. The shared per-branch logins in production cannot satisfy maker-checker and must be replaced before go-live (admin task, not code).
- The regional-office approval step is removed. After the branch checker, a case goes to the Operations desk for the branch's region.
- The desk uses a shared queue per region: an officer picks a case and owns it. The manager can reassign.
- Risk categories: Low / Medium / High by default, editable and extendable in Settings. Compliance only when the desk officer or desk manager sends it; no automatic routing or re-routing.
- Decline: branch checker and desk manager only. A declined case is locked for ever; only a super admin can reopen it, with a reason, back to `maker`.
- The maker may edit the whole form in correction. Every change is recorded.
- Compliance answers go back to the desk officer.
- The desk manager does not approve directly: reassign, observe, decline or push only.
- An actor snapshot is stored on every event (name, email, designation, branch, region, division, roles). A `designation` field is added to users. Changes to user profiles are logged separately.
- The existing referral feature stays, restricted to the desk stages.
- Configurable scope: stages, transitions, actor rules and conditions. Action types are a fixed list.
- Editing is done with forms and tables, plus an auto-generated flow chart and validation.
- When a new version is published, all running cases move to it (see 8.6).
- The engine is generic; only AOF uses it now.
- Go-live: AOF is deployed but not in real use (demo data only). The new engine replaces the current workflow directly in the same system; no dual running, no switch. v1 is seeded and published by the migration.
- New, separate roles. The old AOF roles and the old AOF action permissions are removed automatically by a migration (8.7).
- Only a branch maker can start a request, for their own branch. A super admin can also start one, for testing.
- Users are seeded by a migration, so `php artisan migrate` on the running system brings them in. All get password `password@999` (overridable with `AOF_DEFAULT_USER_PASSWORD`); emails are placeholders that the admin edits later.
  - Every branch (all 92) gets a maker `maker<code>@bankajk.com` ("Maker <code> <branch name>"), role `branch` + `aof-branch-maker`.
  - The existing branch login `manager<code>@bankajk.com` becomes the branch checker: role `aof-branch-checker` is added. Branches without one (0088 to 0092) get it created.
  - Operations desk: one desk officer per region (`aof.desk.muzaffarabad@bankajk.com`, `…rawalakot`, `…kotli`, `…mirpur`), role `aof-desk-officer`, each added to their region's desk queue; one desk manager (`aof.desk.manager@bankajk.com`), role `aof-desk-manager`. All in the Operations Division.
  - Compliance: one compliance officer (`aof.compliance@bankajk.com`), role `aof-compliance`, Compliance Division, member of the Compliance desk queue.
  - Seeding is idempotent: an existing email is updated (roles added), never duplicated; a user's later name or email change is not overwritten on a re-run (lookup by a stable `seed_key`).
- Anything is visible or actionable only through permissions: whoever holds a permission sees that screen; nobody else does.
- Forwarding: besides the fixed route, the desk officer, desk manager and Compliance can forward a case to any other person or division for comments (the existing referral feature: the case waits until it comes back; the recipient only comments). Recipients need `comment account openings`.
- Testing (user asked for A to Z): feature tests for every transition, reverse paths and permission denials (white box); browser walk-throughs with Playwright of the whole route on desktop and phone widths, with screenshots and a screen recording (black box); full suite on SQLite plus migrate on MariaDB with the production dump.

Calls made after the builder check (the user can overrule):
- Customer and account records keep today's timing: created (old form, `OldFormRegistrar`) or prepared (new form) on entering `core_banking`, so the payload is complete; they are activated when core banking accepts (`completed`).
- A completed case cannot be reopened (the account exists in core banking). Only a declined case can be reopened, by a super admin, with a reason, back to `maker`.
- The core banking client, step field diffs (`trackStep`), prints and referrals write to `workflow_events` with the actor snapshot. The client's status checks are adapted to the new mirror status (an acknowledge on a completed case answers "already acknowledged"; the pull API lists cases in `core_banking`). The CLI push command and the desk's bulk push stay, as the engine's system action.
- Database restore (`PortableImporter`) may drop and recreate the append-only trigger, only for a super admin, and writes an audit entry saying so.

## 8. How it works

### 8.1 Data model (new tables; names are proposals)

- `workflow_definitions`: `key` (for example `account_opening`), `subject_type`, `name`, `active_version_id`.
- `workflow_versions`: `definition_id`, `number`, `status` (draft | published | retired), `change_note`, `published_by`, `published_at`. Only one version is published per definition; there can be one draft at a time.
- `workflow_stages`: `version_id`, `key`, `name`, `kind` (start | work | system | terminal), `actor_permission`, `scope` (own_branch | branch_region_desk | all | desk:<queue key>), `queue_mode` (creator | shared | shared_pick), `form_editable` (bool), `terminal_outcome` (completed | declined | null), `sort`.
- `workflow_transitions`: `version_id`, `from_stage_id`, `to_stage_id`, `action` (fixed enum: submit, approve, return, decline, observe, answer_up, send_to_maker, resubmit, send_to_compliance, clear, recommend_decline, push_core_banking, system_accepted, reopen), `label`, `requires_reason`, `requires_observations` (none | at_least_one_new | all_answered | all_closed), `requires_fields` (JSON, for example risk category set), `condition` (JSON, 8.3), `priority` (for conditional routing among transitions with the same action), `exclude_actors_of_stages` (JSON list of stage keys, for maker-checker).
- `workflow_queues` and `workflow_queue_members`: `queue_key` (for example `desk:region:1`, `desk:compliance`), `user_id`, active flag. Maintained by the desk manager.
- `workflow_instances`: morph `subject`, `definition_id`, `version_id`, `current_stage_id`, `status` (active | completed | declined), `assigned_user_id`, `assigned_at`, `queue_key`, `started_at`, `ended_at`, flags JSON (for example `compliance_cleared`, `decline_recommended`).
- `workflow_participants`: `instance_id`, `user_id`, `first_involved_at`, `reason` (acted | assigned | reassigned_away | observed | referred). This drives "cases I was part of".
- `workflow_events` (append-only): `instance_id`, `version_id`, `event` (transition | assigned | reassigned | picked | category_set | observation_* | version_moved | system), `transition_id`, `action`, `from_stage_key`, `to_stage_key`, `reason`, `payload` JSON, `actor_user_id`, plus actor snapshot columns: `actor_name`, `actor_email`, `actor_designation`, `actor_branch_id`, `actor_branch_code`, `actor_branch_name`, `actor_region_id`, `actor_region_name`, `actor_division_id`, `actor_division_name`, `actor_roles` (JSON), and `ip_address`, `user_agent`, `created_at` (microseconds).
- `workflow_observations`: `instance_id`, `field_key`, `field_label`, `section` (null means a general observation), `body`, `raised_stage_key`, `raised_by` (+ snapshot), `status` (open | answered | closed | reopened), `closed_by`, `closed_at`.
- `workflow_observation_replies`: `observation_id`, `user_id` (+ snapshot), `body`, attachments through medialibrary (private disk, same rules as the existing paper uploads).
- `risk_categories`: `code`, `name`, `level` (order), `requires_compliance` (bool), `active`, `note` (for example the SBP circular reference).
- `designations`: managed list. `users.designation_id` (nullable FK).
- `user_profile_changes`: `user_id`, `field`, `old_value`, `new_value`, `changed_by` (+ snapshot), `created_at`. Written by a `User` model observer for name, email, designation, branch, region, division and role changes.
- `account_opening_requests`: add `risk_category_id`, `workflow_instance_id`. Keep `status` as a denormalised mirror (`draft`, `in_review`, `approved`, `declined`, `completed`) updated by the adapter, so the existing dashboard, analytics and filters keep working.

Append-only enforcement: the `WorkflowEvent` model refuses update and delete. Also add a database trigger on MySQL/MariaDB and PostgreSQL that blocks UPDATE and DELETE on `workflow_events`. SQLite (tests) relies on the model guard.

### 8.2 Engine services

- `WorkflowEngine`: `start(subject, user)`, `availableActions(instance, user)`, `perform(instance, transitionId, user, input)`, `pick`, `assign`, `reassign`, `setField` (for example the risk category). Everything runs in a DB transaction with a row lock on the instance. Every call writes events with the actor snapshot.
- `ActorResolver`: decides whether a user may act in a stage. It combines the permission, the scope (branch of the subject, the region desk queue membership, all, a named queue), the assignment (shared queue vs assigned), and maker-checker exclusions computed from past events on the instance.
- `ConditionEvaluator`: evaluates the JSON condition against fields that the subject adapter exposes.
- `WorkflowValidator`: runs when a draft is saved and before publish (8.5).
- `VersionPublisher`: publishes a draft and moves running instances (8.6).
- `WorkflowSubject` contract, implemented by `AccountOpeningWorkflowSubject`:
  - `branchId()`
  - `conditionFields()` (a whitelist with labels and types)
  - `lock()` / `unlock()` of the form, driven by `form_editable`
  - `systemAction('push_core_banking')`, which calls the existing `CoreBankingClient::push` and maps acknowledged → `system_accepted`, failed → stay
  - `onTerminal(outcome)`, which activates the customer and account on completion (the existing approve logic, and `OldFormRegistrar` for the old edition)
  - `mirrorStatus()`

### 8.3 Conditions

A JSON tree of groups (`all` / `any`) and clauses `{field, op, value}`, with `op` in `=, !=, in, not_in, >, <, is_set, is_not_set`. Fields come only from the adapter's whitelist. For AOF: `risk_category.code`, `risk_category.requires_compliance`, `form_edition`, `branch.region_id`, `flags.compliance_cleared`, `flags.decline_recommended`, `account.product_code`, `customer.is_pep` (if present). No free code or expressions. When several transitions share the same action from one stage, they are evaluated in `priority` order and the first match wins. A catch-all transition (no condition) is required.

### 8.4 Screens

- **Settings → Workflows**: definitions, then versions. A draft is edited in three tables (stages, transitions, desk queues), with a condition builder made of rows. A live flow chart, server-rendered SVG laid out by stage `sort`, sits beside the tables. Validation messages are listed above the Publish button. Publishing needs a change note. The version history is read-only. No new JS dependency.
- **Settings → Risk categories** and **Settings → Designations**: simple CRUD. A category in use cannot be deleted, only deactivated.
- **Workflow inbox** (replaces the current checker queue and the Operations desk tabs for AOF):
  - Queue: unassigned cases that I may pick.
  - Mine: cases assigned to me.
  - Observations: open observations on my cases.
  - Participated: cases I was part of, read-only, with full history.
  - Filters: edition, region, branch, stage, risk category, dates.
- **Desk manager board**: counts per region and per stage, workload per officer, reassign (with reason), and the "Desk members" screen.
- **Request page**:
  - Action buttons come from `availableActions`, with reason dialogs where required.
  - Risk category selector in `desk_review`.
  - Observation panel: each field has a "raise observation" control that opens a modal. Replies have attachments. Close and reopen.
  - Timeline from `workflow_events`, showing snapshot names and branches.
  - Print includes all of the above.
- **Settings → Users**: a designation field, and a "Profile change log" tab.

### 8.5 Validation before publish (blocking unless noted)

- Exactly one start stage, and at least one terminal stage with each outcome.
- Every stage is reachable from the start, and a terminal is reachable from every stage.
- Every non-terminal, non-system stage has at least one outgoing transition.
- Every conditional group has a catch-all.
- Every actor permission exists. At least one active user can act in every stage, and every queue of a region-scoped stage has at least one active member. (Warning only in draft, blocking at publish.)
- Condition fields are in the adapter whitelist.
- Approve-type transitions out of a stage whose actors could include the maker have a maker-checker exclusion. (Warning.)

### 8.6 Publishing and moving running cases

On publish, stages are matched by `key`. Running instances whose current stage key exists in the new version move to it. For stage keys that no longer exist, the publish screen lists them with a case count and requires a target stage for each. Publish is blocked until every one is mapped. Each moved instance gets a `version_moved` event (old version and stage → new version and stage, by whom). An assignment is kept if the assignee still passes the new stage's actor rule; otherwise the case returns to the queue. Open observations stay attached.

### 8.7 Replacing the current AOF workflow

- `AccountOpeningWorkflow` statuses, `markUnderReview`, `canVerify` / `canApprove` and the Operations desk tabs are replaced by the engine and the inbox. `trackStep` (field diffs), `recordPrint`, unlock-by-super-admin (now "reopen a declined or completed case" through the engine, with a reason), the core banking client and the referrals stay.
- Existing `account_opening_histories` rows stay readable on the request page as "history before the workflow engine". New events go to `workflow_events` only.
- Data migration: the data is demo only. Every existing request gets an instance in v1: acknowledged by core banking → `completed`, everything else → `maker` (draft). The old status columns and the regional-approval code are removed.
- New permissions: `aof make`, `aof branch check`, `aof desk officer`, `aof desk manager`, `aof compliance review`, `manage workflows`, `manage risk categories`, `manage desk members`.
- New roles: `aof-branch-maker` (aof make, view, print), `aof-branch-checker` (aof branch check, view, print), `aof-desk-officer` (aof desk officer, view all, print, forward), `aof-desk-manager` (aof desk manager, manage desk members, view all, print, forward, view core banking log), `aof-compliance` (aof compliance review, view all, print, comment). `manage workflows` and `manage risk categories`: super admin only. Nobody gets a new role automatically; admins assign them to the new individual logins.
- Removed by migration: roles `aof-maker`, `aof-checker`, `aof-regional-approver`, `aof-crbd`, `aof-operations`, `aof-reviewer`; permissions `create / edit / submit / delete / verify / approve / unlock account openings`, `push account openings to core banking`, `view account opening operations desk`. Kept: `view account openings`, `view all account openings`, `print account openings`, `view account opening dashboard`, `manage account opening references`, core banking settings and log, `comment` and `forward account openings` (referrals), `export database backups`. Office roles (branch, region, division, head-office, president-office) keep only visibility (view, dashboard, print).
- Deploy runs the pending 13 migrations first. The production dump is behind the code.

### 8.8 Tests (Pest, feature tests; also run on MySQL/MariaDB and PostgreSQL as the repo does today)

- Full happy path for both editions, with sandbox core banking.
- Return, decline and reopen.
- High-risk auto-routing, and manual send to Compliance.
- The observation down and up chain, with blocking.
- Maker-checker exclusions, including after reassignment.
- Shared queue pick races (two officers pick the same case: one wins).
- Reassign and participant visibility.
- Validator rules.
- Publishing with stage mapping.
- Append-only events (update and delete refused).
- Snapshot unchanged after a user rename or transfer.
- Profile change log.
- Risk category deactivation.

## 9. Left to the builder

- Exact table and column names, indexes, and enum vs string columns.
- Livewire vs controller-plus-Blade per screen, following sibling screens.
- The SVG layout algorithm for the generated flow chart.
- Where the action buttons and the observation modal sit on the existing request page (follow the existing comment modal).
- Splitting the work into phases (engine core → AOF adapter and migration → screens → Settings editor).
