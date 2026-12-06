# AOF Workflow Engine Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Replace the hard-coded account opening maker → checker → region workflow with a versioned workflow engine that is configured in Settings. The engine drives both AOF editions through the route branch maker → branch checker → regional Operations desk → (optional) Compliance → desk manager → core banking. It adds observations, risk categories, reassignment and an append-only audit trail that stores who each actor was at the time.

**Architecture:** Generic engine tables and services under `App\Services\Workflow`. A subject adapter (`AccountOpeningSubject`) connects the engine to `AccountOpeningRequest`: it locks and unlocks the form, mirrors the status, registers the customer and account, and calls core banking. The existing `AccountOpeningWorkflow` class shrinks to a facade over the engine, so the controller, print, core banking client and referral code keep calling `record()` / `trackStep()`. Version 1 of the "AOF standard" workflow, the new roles and the seeded users are created by migrations, so `php artisan migrate` on the running system brings everything in.

**Tech Stack:** Laravel 13 / PHP 8.4, Blade + Alpine (follow sibling screens), Spatie permission, Spatie medialibrary, Pest 4. Databases: SQLite (tests), MariaDB/MySQL and PostgreSQL.

**Spec:** `docs/superpowers/specs/2026-12-06-aof-workflow-engine-design.md`

## Global Constraints

- Run PHP through `/tmp/claude-0/s/992180478775/scratchpad/p84` (the PHP 8.4 Docker wrapper). For example, `p84 php vendor/bin/pest --compact <file>`.
- Every migration must run on SQLite, MariaDB/MySQL and PostgreSQL. Use `App\Support\EnumColumn::change()` for enum changes. Keep explicit short index and foreign-key names under 64 characters.
- Permission names follow `"<action> <subject>"`, with a subject starting with `account opening`, so `PermissionCatalog` places them in the AOF module.
- New permissions (exact):
  - `make account openings`
  - `check account openings`
  - `work account opening desk`
  - `manage account opening desk`
  - `review account opening compliance`
  - `manage account opening workflows`
  - `manage account opening risk categories`
  - `manage designations`
- New roles (exact):
  - `aof-branch-maker`: make, view, print
  - `aof-branch-checker`: check, view, print, view dashboard
  - `aof-desk-officer`: work desk, view all, print, view dashboard, forward, comment
  - `aof-desk-manager`: manage desk, view all, print, view dashboard, forward, comment, view core banking log, push account openings to core banking
  - `aof-compliance`: review compliance, view all, print, forward, comment
- Roles removed: `aof-maker`, `aof-checker`, `aof-regional-approver`, `aof-crbd`, `aof-operations`, `aof-reviewer`.
- Permissions removed: `create/edit/submit/delete/verify/approve/unlock account openings`, `view account opening operations desk`.
- Permissions kept: `push account openings to core banking`, now held by the desk manager only.
- Seeded password: `env('AOF_DEFAULT_USER_PASSWORD', 'password@999')`.
- Mirror statuses on `account_opening_requests.status`, exactly: `draft`, `rejected`, `submitted`, `under_review`, `approved`, `declined`.
- Every user-visible screen and action is permission-gated. No permission means no menu entry and a 403 on the URL.
- Before each commit, run `p84 vendor/bin/pint --dirty --format agent`. After code changes, run `graphify update .` if graphify is installed.
- Do not change `AccountOpeningPayload` or the sandbox.

## Review Focus

1. Two desk officers pick the same case at the same moment. Exactly one wins and the other sees "already picked by X". *(Task 4 test `pick is exclusive under a race`.)*
2. A case whose assignee leaves the desk queue or loses the role. The manager still sees it and can reassign it. It must never be stuck. *(Task 4 test `a case assigned to a removed member can be reassigned`.)*
3. Publishing a version that deletes the stage a running case sits in, without mapping it. Publish is refused. *(Task 6 test `publish without mapping removed stages is refused`.)*
4. The maker edits fields during a correction round. The branch checker who sent it back must not be the maker. Every changed field shows old → new in the timeline. *(Task 5 test `maker correction records field diffs and keeps maker-checker`.)*
5. A core banking push fails, then the manager retries. The case stays in `core_banking` with the error, and a later success completes it exactly once. *(Task 5 test `failed push stays and retry completes once`.)*

---

### Task 1: Engine schema, models and the append-only audit trail

**Files:**
- Create migration `database/migrations/2026_12_06_000001_create_workflow_engine_tables.php` with these tables:
  - `workflow_definitions`
  - `workflow_versions`
  - `workflow_stages`
  - `workflow_transitions`
  - `workflow_queue_members`
  - `workflow_instances`
  - `workflow_participants`
  - `workflow_events`
  - `workflow_observations`
  - `workflow_observation_replies`
  - `risk_categories`
  - `designations`
  - `user_profile_changes`
- The same migration also adds:
  - `users.designation_id` and `users.seed_key` (unique, nullable)
  - `account_opening_requests.risk_category_id` and `account_opening_requests.workflow_instance_id`
  - status enum → the six mirror statuses (old `verified` / `regional_review` rows are mapped to `under_review` first)
- Create models (flat in `app/Models`): `WorkflowDefinition`, `WorkflowVersion`, `WorkflowStage`, `WorkflowTransition`, `WorkflowQueueMember`, `WorkflowInstance`, `WorkflowParticipant`, `WorkflowEvent`, `WorkflowObservation`, `WorkflowObservationReply` (HasMedia, collection `attachments` on `config('account_opening.paper_uploads_disk')`), `RiskCategory`, `Designation`, `UserProfileChange`.
- Modify `app/Services/Database/PortableImporter.php`: before emptying `workflow_events`, drop the two triggers and recreate them after the import; write a `workflow_events` row is not possible there, so log `database_restore_trigger_bypass` to the activity log with the user.
- Create `app/Exceptions/WorkflowException.php`. Modify `app/Exceptions/AccountOpeningWorkflowException.php` to extend it.
- Test: `tests/Feature/Workflow/WorkflowSchemaTest.php`

**Interfaces:**
- Produces columns as in spec §8.1, plus these:
  - `workflow_transitions`: `action` string(40), `requires_reason` bool, `requires_observations` string(20) with values `none|has_open|none_open|all_closed`, `requires_fields` json, `condition` json, `priority` int, `exclude_actors` json (list of `"stage_key:action"`).
  - `workflow_stages`: `scope` string(60) with values `own_branch|region_desk|queue:<key>|all|system`, `queue_mode` with values `creator|shared|shared_pick`, `form_editable` bool, `kind` with values `start|work|system|terminal`, `terminal_outcome` (nullable).
  - `workflow_instances`: `flags` json, `assigned_user_id`, `queue_key`, `status` with values `active|completed|declined`.
  - `workflow_observations`: `status` with values `draft|open|answered|closed`, `sent_at`, `raised_stage_key`, actor snapshot columns.
  - `workflow_events`: snapshot columns `actor_name`, `actor_email`, `actor_designation`, `actor_branch_id`, `actor_branch_code`, `actor_branch_name`, `actor_region_id`, `actor_region_name`, `actor_division_id`, `actor_division_name`, `actor_roles` (json). Plus `step`, `changes` json, `note`, `ip_address`, `user_agent`, and `created_at` with microseconds (copy `AccountOpeningHistory::$dateFormat`).
- `WorkflowEvent` throws `WorkflowException('The audit trail cannot be changed.')` on `updating` / `deleting`.
- The migration creates DB triggers `workflow_events_no_update` / `workflow_events_no_delete` on MySQL/MariaDB and PostgreSQL. SQLite gets none.
- `WorkflowInstance` relations: `subject()` (morphTo), `version`, `stage` (`current_stage_id`), `assignee`, `events`, `observations`, `participants`.
- `AccountOpeningRequest` relations: `workflowInstance()` (belongsTo), `riskCategory()`.

- [ ] Step 1: Write the failing tests:
  - `workflow events cannot be updated or deleted`: create an event, expect `update` / `delete` to throw `WorkflowException`.
  - `risk categories and designations exist`: `Schema::hasTable` for every new table.
  - `account opening status accepts declined`.
- [ ] Step 2: Run `p84 php vendor/bin/pest tests/Feature/Workflow/WorkflowSchemaTest.php`. Expected: FAIL (tables missing).
- [ ] Step 3: Write the migration and the models.
- [ ] Step 4: Run the test (PASS). Then run `docker run … mariadb`-free check: `mariadb -uroot nexus_prod` with `.env` pointed at it, `p84 php artisan migrate --pretend` for syntax, then the real migrate in Task 11.
- [ ] Step 5: Commit `feat(workflow): engine schema, models and append-only audit trail`.

### Task 2: Actor snapshot and user profile change log

**Files:**
- Create `app/Services/Workflow/ActorSnapshot.php` and `app/Observers/UserProfileObserver.php`. Register the observer in `AppServiceProvider`.
- Modify `app/Models/User.php`: `designation()` relation, `designation_id` fillable.
- Test: `tests/Feature/Workflow/ActorSnapshotTest.php`

**Interfaces:**
- Produces `ActorSnapshot::of(?User $user): array`, keyed exactly as the `workflow_events` snapshot columns (`actor_name` … `actor_roles`). Branch code/name, region name and division name are read at call time.
- The observer writes `user_profile_changes` (`user_id`, `field`, `old_value`, `new_value`, `changed_by_id`, `changed_by_name`) for `name`, `email`, `designation_id`, `branch_id`, `region_id`, `division_id`. Role changes are logged from `UserController` update via `UserProfileObserver::logRoles(User, array $before, array $after, ?User $by)`.

- [ ] Step 1: Write the failing tests:
  - `an event keeps the name and branch the user had at the time`: record an event, rename the user, move them to another branch, refresh the event. Expect `actor_name` and `actor_branch_code` to be unchanged.
  - `renaming a user writes a profile change`: expect a row with old and new values.
- [ ] Step 2: Run, and see it FAIL.
- [ ] Step 3: Implement.
- [ ] Step 4: Run, and see it PASS.
- [ ] Step 5: Commit.

### Task 3: Condition evaluator and actor resolver

**Files:**
- Create `app/Services/Workflow/ConditionEvaluator.php`, `app/Services/Workflow/ActorResolver.php` and `app/Services/Workflow/Contracts/WorkflowSubjectAdapter.php`.
- Create `config/workflow.php` with `'subjects' => ['account_opening' => App\Services\Workflow\Subjects\AccountOpeningSubject::class]`.
- Test: `tests/Unit/Workflow/ConditionEvaluatorTest.php` and `tests/Feature/Workflow/ActorResolverTest.php`

**Interfaces:**
- `ConditionEvaluator::passes(?array $condition, Closure $value): bool`.
  - The condition shape is `{"all"|"any": [clause|group,...]}` with clause `{field, op, value}`.
  - `op` is one of `=, !=, in, not_in, >, <, is_set, is_not_set`.
  - `null` or empty means true.
  - An unknown `op` throws `WorkflowException`.
- `WorkflowSubjectAdapter` methods:
  - `definitionKey(): string`
  - `branchId(Model $subject): ?int`
  - `conditionFields(): array<string, array{label: string, type: string, options?: array<string,string>}>`
  - `conditionValue(Model $subject, WorkflowInstance $instance, string $field): mixed`
  - `onEnterStage(Model $subject, WorkflowInstance $instance, WorkflowStage $stage, ?User $user): void`
  - `runSystemStage(Model $subject, WorkflowInstance $instance, ?User $user): ?string` (returns an action to perform next, e.g. `system_accepted`, or null to wait)
- `ActorResolver::canActInStage(WorkflowInstance $i, User $u, WorkflowStage $s): bool` combines:
  - permission `$s->actor_permission` (super admin passes)
  - scope:
    - `own_branch`: `$u->branch_id` equals the subject's branch id
    - `region_desk`: `$u` is an active member of queue `desk:region:<region of subject branch>`
    - `queue:<key>`: a member of that queue
    - `all`: anyone with the permission
- `ActorResolver::canPerform(WorkflowInstance $i, User $u, WorkflowTransition $t): bool` is `canActInStage`, plus "assigned to `$u`" when the stage is `shared_pick`, plus none of `$t->exclude_actors` matched by an earlier event on the instance with that `from_stage_key` and `action` by `$u`.
- `ActorResolver::eligibleUsers(WorkflowStage $s, ?int $branchId): Builder` (used by validator and board).

- [ ] Step 1: Write the failing tests. Unit tests for each op, nested any/all, and an unknown op. Feature tests:
  - `a branch checker of another branch cannot act`
  - `a desk officer outside the region queue cannot act`
  - `an excluded maker cannot check`
- [ ] Step 2: Run, and see it FAIL.
- [ ] Step 3: Implement.
- [ ] Step 4: Run, and see it PASS.
- [ ] Step 5: Commit.

### Task 4: Workflow engine (start, actions, perform, pick, reassign, events)

**Files:**
- Create `app/Services/Workflow/WorkflowEngine.php`.
- Test: `tests/Feature/Workflow/WorkflowEngineTest.php`. It uses a small seeded test definition built in the test with a factory helper `tests/Support/WorkflowFixtures.php` (`WorkflowFixtures::linear(): WorkflowVersion`) on `AccountOpeningRequest` subjects.

**Interfaces:**
- `start(Model $subject, User $user): WorkflowInstance` uses the adapter's published version and the start stage. It records the `started` event and a participant.
- `instanceFor(Model $subject): ?WorkflowInstance`
- `availableActions(WorkflowInstance $i, User $u): Collection<int, WorkflowTransition>`: outgoing transitions of the current stage that the user can perform. One per action: when several share an action, the condition-matched, lowest-priority one is used.
- `perform(WorkflowInstance $i, int $transitionId, User $u, array $input = []): WorkflowInstance`. `$input` keys: `reason`, `note`.
  - Runs in a transaction with `lockForUpdate`.
  - Refuses if the subject has an open referral (message from `AccountOpeningWorkflow::assertNotOnHold`).
  - Publishes the actor's `draft` observations (→ `open`, `sent_at`).
  - Checks `requires_reason`, `requires_observations` and `requires_fields` (`risk_category` for AOF).
  - Resolves the conditional target. The case moves to the target stage. A `shared_pick` target clears the assignment and sets `queue_key`.
  - Records a `transition` event (action, from/to stage keys, reason) and adds the participant.
  - Calls `adapter->onEnterStage`. For a `system` stage, calls `runSystemStage`; if it returns an action, performs that (system user null).
  - A terminal stage sets instance `status` and `ended_at`.
- `pick(WorkflowInstance $i, User $u): void`. Only when unassigned and the user can act in the stage; otherwise `WorkflowException('Already picked by {name}.')`.
- `reassign(WorkflowInstance $i, User $by, ?User $to, string $reason): void`.
  - `$by` needs `manage account opening desk`. `$to` must be able to act in the stage, or null to return the case to the queue. A reason is required.
  - Records a `reassigned` event (from/to names). The previous assignee stays a participant.
- `record(WorkflowInstance $i, string $event, ?User $u, array $data = []): WorkflowEvent`. `$data` keys: `action`, `transition_id`, `from_stage_key`, `to_stage_key`, `reason`, `note`, `step`, `changes`, `payload`. Adds the snapshot, ip and user agent.
- `systemPerform(WorkflowInstance $i, string $action, ?User $u = null): void`. Performs the current stage's transition with that action, skipping actor checks (used by core banking acknowledge).

- [ ] Step 1: Write the failing tests:
  - `start puts the case at the start stage`
  - `perform moves the case and records the event`
  - `reason is required where configured`
  - `pick is exclusive under a race`: two picks; the second throws "Already picked by".
  - `reassign moves the case and keeps the old assignee as participant`
  - `a case assigned to a removed member can be reassigned`
  - `actions are refused while a referral is open`
  - `conditional routing takes the first matching transition`
- [ ] Step 2: Run, and see it FAIL.
- [ ] Step 3: Implement.
- [ ] Step 4: Run, and see it PASS.
- [ ] Step 5: Commit.

### Task 5: "AOF standard" v1, roles and permissions, AOF adapter, facade, core banking hookup

**Files:**
- Create migration `database/migrations/2026_12_06_000002_seed_aof_standard_workflow_and_roles.php`. It:
  - seeds risk categories Low/Medium/High (`level` 1/2/3; `requires_compliance` false/false/true, which is a **suggestion only**)
  - seeds the definition `account_opening` and published version 1, built exactly as spec §5 (stages, transitions, exclusions, `retry_push` from `core_banking` to itself for the desk manager, `system_accepted` to `completed`)
  - creates the new permissions and roles, and removes the old ones (see Global Constraints)
  - gives the office roles `branch`, `region`, `division`, `head-office` and `president-office` only view, dashboard and print
- Create `app/Services/Workflow/Subjects/AccountOpeningSubject.php`.
- Rewrite `app/Services/AccountOpeningWorkflow.php` as a facade. Delete the regional logic and the `regional_approval` / `maker_checker` config keys from `config/account_opening.php`.
- Modify:
  - `app/Services/CoreBanking/CoreBankingClient.php`: after acknowledge, call `WorkflowEngine::systemPerform($instance, 'system_accepted')` once
  - `app/Console/Commands/PushAccountOpeningsToCoreBanking.php`: push only cases in stage `core_banking`
  - `app/Services/AccountOpeningReview.php`: `canRefer` only in stages `desk_review`, `compliance_review`, `manager_confirm`, for users who can act there
  - `app/Models/AccountOpeningRequest.php`:
    - `isEditable()` comes from the stage's `form_editable`
    - `isLocked()` means status `approved` or `declined`
    - `scopeVisibleTo` also lets participants see the case
- Test: `tests/Feature/Workflow/AccountOpeningRouteTest.php`, plus a `tests/Support/AofActors.php` helper that creates a branch maker, a branch checker, a desk officer for the branch's region, a desk manager and a compliance officer with the new roles and queue memberships.

**Interfaces:**
- `AccountOpeningSubject::onEnterStage` sets the mirror status by stage key:
  - `maker`: `draft`, or `rejected` after a return
  - `maker_correction`: `rejected`
  - `branch_check`: `submitted`
  - `branch_observation`, `desk_review`, `compliance_review`, `manager_confirm`: `under_review`
  - `core_banking`: `approved`, with `locked_at`, `approved_by`/`approved_at` (the manager), `cbs_status` = `pending`; it also runs `OldFormRegistrar::register` for the old edition (today's approve logic, moved)
  - `completed`: activates the customer and account; `status` stays `approved`
  - `declined`: `declined`, with `locked_at`
- Return transitions increment `return_count` and set `rejection_reason`.
- `AccountOpeningSubject::runSystemStage` calls `CoreBankingClient::push`. It returns `system_accepted` when acknowledged, otherwise null.
- `AccountOpeningSubject::conditionFields()` exposes:
  - `risk_category.code` (options from the table)
  - `risk_category.level`
  - `form_edition` (`new`, `old`)
  - `branch.region_id`
  - `flags.compliance_reviewed`
  - `flags.decline_recommended`
- The facade `AccountOpeningWorkflow` keeps these methods:
  - `record(...)`: same signature as today; writes a `WorkflowEvent` via `engine->record`, mapping `$event` → `event`, `$step`, `$changes`, `$note`
  - `trackStep`
  - `recordPrint`
  - `isSuperAdmin`
  - `assertEditable`
  - `assertNotOnHold`
  - `reviewStage`: returns the current stage key
  - `statusLabel`: labels for the six statuses
  - `reopen(AccountOpeningRequest, User $superAdmin, string $reason)`: only `declined` → `maker`, recorded
- `AccountOpeningSubject::setRiskCategory(AccountOpeningRequest $r, User $u, RiskCategory $c, ?string $note): void`. Allowed only in `desk_review` for the assignee; records a `category_set` event with old → new.
- Compliance sets `flags.compliance_reviewed = true`. `recommend_decline` also sets `flags.decline_recommended = true`. Both clear when the case leaves `manager_confirm`, whether by observation or by sending it to Compliance again.

- [ ] Step 1: Write the failing tests, both editions where marked:
  - `new and old forms run the full route to completed with the sandbox` (dataset `new`, `old`)
  - `branch checker returns to maker and the form unlocks`
  - `branch checker declines and the case is locked; only a super admin reopens it`
  - `desk approve needs a risk category and all observations closed`
  - `officer sends any category to compliance; compliance answers back to the sender stage`
  - `compliance recommend decline reaches the manager who declines`
  - `high category is not sent to compliance automatically`
  - `manager cannot approve for the officer`
  - `the officer who approved cannot confirm as manager`
  - `maker correction records field diffs and keeps maker-checker`
  - `failed push stays and retry completes once`
  - `referral only from desk, compliance or manager stages`
  - `old roles and permissions are removed by the migration`
- [ ] Step 2: Run, and see it FAIL.
- [ ] Step 3: Implement the migration, the adapter and the facade. Update the callers that the compiler or tests reveal.
- [ ] Step 4: Run the new test file and the whole `tests/Feature/AccountOpening*` / `OldAccountOpeningFormTest` / `Core*` group. Fix or rewrite assertions that encoded the removed regional route: `AccountOpeningRegionalApprovalTest` becomes `AccountOpeningRouteTest` coverage. Keep every non-regional assertion.
- [ ] Step 5: Commit.

### Task 6: Workflow validator and version publisher

**Files:**
- Create `app/Services/Workflow/WorkflowValidator.php` and `app/Services/Workflow/VersionPublisher.php`.
- Test: `tests/Feature/Workflow/VersionPublishTest.php`

**Interfaces:**
- `WorkflowValidator::validate(WorkflowVersion $v, bool $forPublish): array{errors: list<string>, warnings: list<string>}`. The rules are in spec §8.5; "nobody can act" and "empty region queue" are errors only when `$forPublish`.
- `VersionPublisher::draftFrom(WorkflowVersion $published, User $by): WorkflowVersion` (deep copy).
- `VersionPublisher::removedStagesInUse(WorkflowVersion $draft): array<string, int>` (stage key → active case count).
- `VersionPublisher::publish(WorkflowVersion $draft, User $by, string $note, array $stageMap): void`.
  - Refuses on validation errors or unmapped removed stages.
  - Retires the old version and moves active instances by key or map.
  - Records a `version_moved` event per instance. Keeps the assignee only if `ActorResolver` still allows them.

- [ ] Step 1: Write the failing tests:
  - `a stage with no way out is an error`
  - `an unreachable stage is an error`
  - `a conditional group without a catch-all is an error`
  - `publish without mapping removed stages is refused`
  - `publish moves running cases and records version_moved`
  - `draftFrom copies stages and transitions`
- [ ] Step 2: Run, and see it FAIL.
- [ ] Step 3: Implement.
- [ ] Step 4: Run, and see it PASS.
- [ ] Step 5: Commit.

### Task 7: Observations

**Files:**
- Create `app/Services/Workflow/ObservationService.php` and `app/Http/Controllers/AccountOpeningObservationController.php`.
- Add routes under `account-openings.observations.*`: store, update, destroy (draft), reply (with files), close, reopen, and attachment show.
- Test: `tests/Feature/Workflow/ObservationTest.php`

**Interfaces:**
- `raise(WorkflowInstance $i, User $u, array{field_key: ?string, field_label: ?string, section: ?string, body: string}): WorkflowObservation`. Status is `draft`. Allowed for whoever can act in the current stage, for stages `desk_review`, `compliance_review` and `manager_confirm`.
- `updateDraft`, `deleteDraft`: author only.
- `reply(WorkflowObservation $o, User $u, string $body, array<UploadedFile> $files): WorkflowObservationReply`. Only branch stages `branch_observation` and `maker_correction`. Sets the observation to `answered`. Files: pdf/jpg/png, 5 MB each, at most 5.
- `close(WorkflowObservation $o, User $u, ?string $note)`: only in `desk_review`, by the assignee, or in `manager_confirm` for observations the manager raised.
- `reopen(WorkflowObservation $o, User $u, string $note)`: `closed` or `answered` → `open`, same actors as close.
- Every call records an event (`observation_raised|answered|closed|reopened`).

- [ ] Step 1: Write the failing tests:
  - `observations go down and come back up`: desk raises two and sends to branch; branch cannot send up until both are answered; desk closes both; approve allowed.
  - `manager observation travels through the desk to the branch`
  - `drafts are visible only to their author`
  - `reply attachments are private`
  - `reopen blocks approve again`
- [ ] Step 2: Run, and see it FAIL.
- [ ] Step 3: Implement.
- [ ] Step 4: Run, and see it PASS.
- [ ] Step 5: Commit.

### Task 8: Request page: actions, risk category, observations, timeline, print

**Files:**
- Create `app/Http/Controllers/AccountOpeningWorkflowActionController.php` with these routes:
  - `POST {r}/workflow/{transition}` (perform)
  - `POST {r}/workflow/pick`
  - `POST {r}/workflow/reassign`
  - `POST {r}/workflow/risk-category`
  - `POST {r}/reopen`
- Remove the routes and actions `submit`, `verify`, `approve`, `reject` and `unlock` from `AccountOpeningController`. Remove their middleware lines.
- Rewrite `resources/views/account-openings/partials/workflow.blade.php`:
  - a stage tracker generated from the version's ordered work stages, with the current stage highlighted and done stages showing who/when from the events
  - action buttons from `availableActions`
  - a reason modal for `requires_reason`
  - a Pick button
  - a reassign form for the desk manager
  - the risk category selector, with a "Compliance suggested" hint
  - the decline recommendation banner
- Create `resources/views/account-openings/partials/observations.blade.php`: a per-field "Raise observation" control. It reuses the existing comment-modal pattern (`data-no-comment` / field keys). The list shows status, replies and attachments, and close/reopen.
- Rewrite `partials/history.blade.php`: workflow events with snapshot name, designation and branch, plus "Earlier history" from `account_opening_histories` when present.
- Update `print-audit.blade.php` the same way.
- Use the same partials in `paper/show.blade.php`.
- Test: `tests/Feature/Workflow/AccountOpeningScreensTest.php`

- [ ] Step 1: Write the failing tests:
  - `the maker sees Submit and nothing else`
  - `the checker sees Approve, Return, Decline`
  - `a desk officer sees Pick before acting`
  - `the timeline shows the name the actor had then`
  - `print includes observations and events`
  - `a user without any aof permission gets 403 on the page`
- [ ] Step 2: Run, and see it FAIL.
- [ ] Step 3: Implement.
- [ ] Step 4: Run, and see it PASS.
- [ ] Step 5: Commit.

### Task 9: Workflow inbox, desk manager board, desk members

**Files:**
- Create `app/Http/Controllers/AccountOpeningInboxController.php` (route `account-openings.inbox`, tabs `queue|mine|observations|participated`, filters edition/region/branch/stage/risk/dates) and `app/Http/Controllers/AccountOpeningDeskBoardController.php`:
  - `account-openings.desk.board`: counts per region × stage, workload per officer, bulk reassign
  - `account-openings.desk.members`: add or remove members of `desk:region:{id}` and `desk:compliance`
  - `account-openings.desk.push`: bulk push or retry for `core_banking` cases
- Replace `AccountOpeningOperationsDeskController` and its view, and update the navigation and dashboard links.
- Create `resources/views/account-openings/inbox.blade.php`, `desk-board.blade.php` and `desk-members.blade.php`.
- Test: `tests/Feature/Workflow/InboxAndBoardTest.php`

**Interfaces:**
- Queue tab: active instances in stages the user can act in, unassigned (`shared_pick`) or shared, scoped by ActorResolver.
- Mine: `assigned_user_id = me`.
- Participated: through `workflow_participants`, read-only.

- [ ] Step 1: Write the failing tests:
  - `a Muzaffarabad officer sees only Muzaffarabad cases in the queue`
  - `the manager board shows all regions`
  - `after reassign the first officer finds the case under participated with its history`
  - `desk members screen is forbidden without manage account opening desk`
- [ ] Step 2: Run, and see it FAIL.
- [ ] Step 3: Implement.
- [ ] Step 4: Run, and see it PASS.
- [ ] Step 5: Commit.

### Task 10: Settings: workflow editor, risk categories, designations, user designation and change log

**Files:**
- Create `app/Http/Controllers/Settings/WorkflowSettingsController.php`, with routes `settings.workflows.*`:
  - index
  - show version
  - create draft
  - stage store/update/destroy
  - transition store/update/destroy
  - validate
  - publish (with the stage-map form)
- Create `app/Services/Workflow/WorkflowChart.php` (`svg(WorkflowVersion $v): string`): server-rendered SVG, stages in `sort` order as boxes in rows, transitions as labelled arrows, terminal stages rounded, return paths dashed.
- Create `RiskCategoryController` and `DesignationController` (resource, under `/settings/...`). Delete is refused when in use; deactivate instead.
- Modify the `UserController` edit/update and view: add a designation select and a "Profile change log" tab. `UserProfileObserver::logRoles` is called on update.
- Add `designations` to the `PermissionCatalog` access-module subjects.
- Add links on the settings index.
- Views go in `resources/views/settings/workflows/*`, `settings/risk-categories/*` and `settings/designations/*`.
- The condition builder is rows of field (from `conditionFields()`), op and value, plus all/any, with Alpine. No new JS dependency.
- Test: `tests/Feature/Workflow/WorkflowSettingsTest.php`

- [ ] Step 1: Write the failing tests:
  - `only manage account opening workflows can open the editor`
  - `editing creates a draft and leaves the published version running`
  - `adding a stage and a transition then publishing applies to new cases`
  - `the chart lists every stage`
  - `a risk category in use cannot be deleted`
  - `designation saved on user and logged`
- [ ] Step 2: Run, and see it FAIL.
- [ ] Step 3: Implement.
- [ ] Step 4: Run, and see it PASS.
- [ ] Step 5: Commit.

### Task 11: Seeded users and existing data, migrated on the production dump

**Files:**
- Create migration `database/migrations/2026_12_06_000003_seed_aof_users_and_desks.php`.
  - For every branch: maker `maker{code}@bankajk.com`, name "Maker {code} {branch name}", roles `branch` + `aof-branch-maker`, seed_key `aof-maker:{code}`.
  - The checker is the existing `manager{code}@bankajk.com`, matched by email or by role `branch` + `branch_id`. It gets `aof-branch-checker` and seed_key `aof-checker:{code}`. Missing ones are created as "Branch Manager {code} {branch name}".
  - Desk officers: one per region, `aof.desk.{region slug}@bankajk.com`, "Operations Desk Officer {Region}", Operations Division, role `aof-desk-officer`, member of `desk:region:{id}`.
  - Desk manager: `aof.desk.manager@bankajk.com`.
  - Compliance: `aof.compliance@bankajk.com`, Compliance Division, member of `desk:compliance`.
  - Seeds designations: Branch Manager, Operations Manager, Officer (Inputter), Credit Officer, Operations Desk Officer, Operations Desk Manager, Compliance Officer.
  - Everything is matched by `seed_key` first, so it is idempotent and never overwrites a later rename.
- Create migration `2026_12_06_000004_start_workflow_for_existing_account_openings.php`: `cbs_status = acknowledged` → `completed`, everything else → `maker` (`draft`).
- Test: `tests/Feature/Workflow/SeededUsersTest.php`

- [ ] Step 1: Write the failing tests:
  - `every branch has one maker and one checker after migrate`
  - `running the seeding twice creates no duplicates and keeps a renamed user's name`
  - `each region desk has one officer`
- [ ] Step 2: Run, and see it FAIL.
- [ ] Step 3: Implement.
- [ ] Step 4: Run, and see it PASS.
- [ ] Step 5: Migrate the production dump. Set `.env` to `DB_CONNECTION=mysql DB_DATABASE=nexus_prod` (root, localhost) and run `p84 php artisan migrate --force`. Expected: all pending migrations run. A SQL count shows 92 makers and 92 checkers, 4 desk officers, 1 manager, 1 compliance user, and the published v1. Restore `.env` to the defaults afterwards.
- [ ] Step 6: Commit.

### Task 12: Help, docs, full verification, browser walk-through

**Files:**
- Modify the help topics in `resources/views/help/topics/*` and `app/Support/HelpGuides.php` / `HelpFlows.php`: Urdu guides for maker, checker, desk officer, desk manager, Compliance, observations, risk categories and the workflow editor. Follow the existing RTL style.
- Create `tests/Browser/aof-walkthrough.cjs` (Playwright, outside the Pest suite). It logs in as each seeded role on the migrated MariaDB copy served by `p84 php artisan serve`. It runs a new-form and an old-form case through return, correction, observation round trip, Compliance, reassign, decline (second case), and push in the sandbox to completion. At 1366×900 and 390×844 it takes screenshots of every screen and records a video (`recordVideo`).

- [ ] Step 1: Run the full suite with `p84 php vendor/bin/pest --compact`. Expected: all pass.
- [ ] Step 2: Run `p84 vendor/bin/pint --dirty --format agent` and `npm run build`.
- [ ] Step 3: Run the walk-through script. Expected: it ends with "completed" for case 1 and "declined" for case 2, with no console errors and no horizontal overflow at 390px (check the script's `scrollWidth <= clientWidth` assertion).
- [ ] Step 4: Publish the detailed flow chart and document artifact (the swimlane chart from the published v1, the screens and the test evidence). Commit and push the branch.
