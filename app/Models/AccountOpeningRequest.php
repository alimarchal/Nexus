<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\AccountOpeningTurnaround;
use App\Support\BankTime;
use App\Support\PaperForm\PaperUploads;
use App\Traits\UserTracking;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * Bhara hua Account Opening Form khud -- T&C acceptance, Indemnity &
 * Undertaking, aur "I/We recommend to open the Account..." wala maker-checker
 * block (AOF #26, #28, #34).
 */
class AccountOpeningRequest extends Model implements HasMedia
{
    use HasFactory, HasUuids, InteractsWithMedia, LogsActivity, SoftDeletes, UserTracking;

    protected $keyType = 'string';

    public $incrementing = false;

    public const FORM_INDIVIDUAL = 'individual_joint_sole';

    public const FORM_ENTITY = 'entity';

    /** The current Account Opening Form. */
    public const EDITION_NEW = 'new';

    /** The old BAJK paper Account Opening Form. */
    public const EDITION_OLD = 'old';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'request_date' => 'date',
            'authorized_on' => 'date',
            'checked_on' => 'date',
            'submitted_at' => 'datetime',
            'due_on' => 'date',
            'verified_at' => 'datetime',
            'last_printed_at' => 'datetime',
            'cbs_pushed_at' => 'datetime',
            'return_count' => 'integer',
            'print_count' => 'integer',
            'cbs_attempts' => 'integer',
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
            'locked_at' => 'datetime',
            'unlocked_at' => 'datetime',
            'terms_and_conditions_accepted' => 'boolean',
            'indemnity_undertaking_accepted' => 'boolean',
            'aof_copy_received_by_customer' => 'boolean',
            'shariah_compliant_investment_authorized' => 'boolean',
            'vernacular_form_attached' => 'boolean',
            'qa22_form_attached' => 'boolean',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /**
     * @return HasOne<AccountOpeningPaperForm, $this>
     */
    public function paperForm(): HasOne
    {
        return $this->hasOne(AccountOpeningPaperForm::class);
    }

    public function histories(): HasMany
    {
        return $this->hasMany(AccountOpeningHistory::class)->oldest('created_at')->orderBy('id');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function lastPrinter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'last_printed_by');
    }

    /**
     * Every hand-off of this request to the core banking system, newest first.
     *
     * @return HasMany<AccountOpeningCbsTransmission, $this>
     */
    public function cbsTransmissions(): HasMany
    {
        return $this->hasMany(AccountOpeningCbsTransmission::class)->latest('created_at');
    }

    /**
     * Review referrals (to Compliance, Risk ...), oldest first.
     *
     * @return HasMany<AccountOpeningReferral, $this>
     */
    public function referrals(): HasMany
    {
        return $this->hasMany(AccountOpeningReferral::class)->oldest('created_at')->orderBy('id');
    }

    /**
     * Field-level observations and objections.
     *
     * @return HasMany<AccountOpeningComment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(AccountOpeningComment::class)->oldest('created_at')->orderBy('id');
    }

    /** The referral the request is waiting on, if any (at most one is open at a time). */
    public function openReferral(): ?AccountOpeningReferral
    {
        if ($this->relationLoaded('referrals')) {
            return $this->referrals->firstWhere('status', AccountOpeningReferral::STATUS_OPEN);
        }

        return $this->referrals()->where('status', AccountOpeningReferral::STATUS_OPEN)->with(['toUser', 'toDivision', 'fromUser', 'fromDivision'])->first();
    }

    /** On hold: with a reviewer, so no edit, workflow step or core banking push until it comes back. */
    public function hasOpenReferral(): bool
    {
        return $this->openReferral() !== null;
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function rejecter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rejected_by');
    }

    public function unlocker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'unlocked_by');
    }

    /**
     * The form type of an old (paper) request follows its Nature of Account: a business account is an Entity request,
     * an individual account (single or joint) the Individual/Joint/Sole one.
     */
    public static function formTypeForNature(?string $accountNature): string
    {
        return $accountNature === 'business' ? self::FORM_ENTITY : self::FORM_INDIVIDUAL;
    }

    public function workflowInstance(): BelongsTo
    {
        return $this->belongsTo(WorkflowInstance::class);
    }

    /**
     * The stages where the form is with the Inputter: a new draft, a form returned by the branch checker, or one sent down
     * for a data change.
     *
     * @var list<string>
     */
    public const INPUTTER_STAGES = ['maker', 'maker_correction'];

    /**
     * The last time the form was sent back to the Inputter: who sent it, from which stage, when and why (issue #309).
     */
    public function lastReturnEvent(): HasOne
    {
        return $this->hasOne(WorkflowEvent::class, 'instance_id', 'workflow_instance_id')->ofMany(['id' => 'max'], fn (Builder $event) => $event
            ->where('event', 'transition')
            ->where(fn (Builder $action) => $action->whereNull('action')->orWhere('action', '!=', 'reopen'))
            ->whereIn('to_stage_key', self::INPUTTER_STAGES)
            ->whereNotNull('from_stage_key')
            ->whereNotIn('from_stage_key', self::INPUTTER_STAGES));
    }

    /**
     * The decline of the form: who declined it, at which stage, when and why (issue #344). The latest one, because a
     * declined form can be reopened and declined again.
     */
    public function lastDeclineEvent(): HasOne
    {
        return $this->hasOne(WorkflowEvent::class, 'instance_id', 'workflow_instance_id')->ofMany(['id' => 'max'], fn (Builder $event) => $event
            ->where('event', 'transition')
            ->where('to_stage_key', 'declined'));
    }

    /** The name of a workflow stage, e.g. "Branch checker" for branch_check. */
    private static function stageName(string $key): string
    {
        return once(fn (): array => WorkflowStage::query()->pluck('name', 'key')->all())[$key] ?? Str::headline($key);
    }

    /** "Branch Manager · Branch checker · 22-12-2026 10:15", from the decline. */
    public function declinedLine(): ?string
    {
        $event = $this->lastDeclineEvent;

        return $event === null ? null : implode(' · ', array_filter([
            $event->actor_name ?? 'System',
            $event->from_stage_key ? self::stageName($event->from_stage_key) : null,
            $event->created_at?->bank()->format('d-m-Y H:i'),
        ]));
    }

    /**
     * A form the Inputter corrected and sent again: it was sent back at least once and is now with an approver, so it is
     * told apart from a first-time form in the approval lists (issue #309). Not while it is with the Inputter.
     */
    public function isResubmitted(): bool
    {
        $instance = $this->workflowInstance;

        return $this->return_count > 0
            && $instance?->isActive() === true
            && ! in_array($instance->stage?->key, self::INPUTTER_STAGES, true);
    }

    /**
     * Forms that are resubmitted, as isResubmitted() reads one.
     */
    public function scopeResubmitted(Builder $query): Builder
    {
        return $query->where('return_count', '>', 0)
            ->whereHas('workflowInstance', fn (Builder $instance) => $instance->where('status', WorkflowInstance::STATUS_ACTIVE)
                ->whereHas('stage', fn (Builder $stage) => $stage->whereNotIn('key', self::INPUTTER_STAGES)));
    }

    /**
     * "Returned by Branch checker (Manager One) on 09-12-2026: CNIC copy missing", from the last return.
     */
    public function lastReturnSummary(): ?string
    {
        if ($this->return_count < 1) {
            return null;
        }

        $event = $this->lastReturnEvent;
        $stageKey = $event?->from_stage_key ?? $this->returned_stage;
        $stage = $stageKey ? self::stageName($stageKey) : null;
        $who = $event?->actor_name ?? $this->rejecter?->name;
        $when = $event?->created_at ?? $this->rejected_at;
        $reason = $event?->reason ?? $this->rejection_reason;

        return trim('Returned'
            .($stage ? ' by '.$stage : '')
            .($who ? ' ('.$who.')' : '')
            .($when ? ' on '.$when->bank()->format('d-m-Y') : '')
            .($reason ? ': '.$reason : ''));
    }

    public function riskCategory(): BelongsTo
    {
        return $this->belongsTo(RiskCategory::class);
    }

    public function registerMediaCollections(): void
    {
        // Signatures and documents of an old (paper) form are private: they are opened only through the request page.
        $this->addMediaCollection(PaperUploads::COLLECTION)->useDisk((string) config('account_opening.paper_uploads_disk', 'local'));
    }

    /**
     * The CNIC shown beside a business account on the list: the CNIC of the proprietor or authorised person.
     * An old request reads it from its paper form; a new one from the customer's own identification, else from the account's holders.
     */
    public function listedCnic(): ?string
    {
        if ($this->aof_form_type !== self::FORM_ENTITY) {
            return null;
        }

        if ($this->isOldEdition()) {
            $data = $this->paperForm?->data ?? [];

            return collect([$data['business_cnic'] ?? null, $data['a1_id_number'] ?? null])->first(fn ($number) => filled($number));
        }

        $customer = $this->customer;
        $own = $customer?->primaryIdentificationNumber() ?? $customer?->identifications->first()?->document_number;

        if (filled($own)) {
            return $own;
        }

        return $this->account?->holders
            ->map(fn (AccountHolder $holder) => $holder->customer?->primaryIdentificationNumber() ?? $holder->customer?->identifications->first()?->document_number)
            ->first(fn ($number) => filled($number));
    }

    public function isOldEdition(): bool
    {
        return $this->form_edition === self::EDITION_OLD;
    }

    /** "Old" or "New": which Account Opening Form the request was made with. */
    public function editionLabel(): string
    {
        return $this->isOldEdition() ? 'Old' : 'New';
    }

    /** Approved and declined requests are locked for everyone (a super admin can reopen a declined one). */
    public function isLocked(): bool
    {
        return $this->locked_at !== null || in_array($this->status, ['approved', 'declined'], true);
    }

    /** The form can be changed only in a workflow stage that allows it (the branch maker, or a maker correction). */
    public function isEditable(): bool
    {
        if ($this->isLocked()) {
            return false;
        }

        $stage = $this->workflowInstance?->stage;

        return $stage !== null
            ? (bool) $stage->form_editable && $this->workflowInstance->isActive()
            : in_array($this->status, ['draft', 'rejected'], true);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(CustomerDocument::class);
    }

    /**
     * Restrict the query to the requests the given user may see, following the bank's organogram:
     *
     *   super admin, head office, President Office, "view all account openings" (desk) -> every branch
     *   region office (region role, or a region set on a user without a branch)      -> the branches of that region
     *   branch (branch role, or any user posted at a branch)                          -> that branch only
     *   anything else                                                                 -> nothing
     *   plus every case the user took part in, and every case referred to them or their division
     *   except a draft that was never submitted, which only the Inputter who created it sees
     */
    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        $branchIds = self::branchIdsVisibleTo($user);

        // A draft that was never submitted is its Inputter's unfinished work: no one else sees it, whatever their reach.
        $query->where(function (Builder $notSomeoneElsesDraft) use ($query, $user): void {
            $notSomeoneElsesDraft->where($query->qualifyColumn('status'), '!=', 'draft')
                ->orWhereNotNull($query->qualifyColumn('submitted_at'))
                ->orWhereNull($query->qualifyColumn('created_by'));

            if ($user !== null) {
                $notSomeoneElsesDraft->orWhere($query->qualifyColumn('created_by'), $user->id);
            }
        });

        if ($branchIds === null) {
            return $query;
        }

        // A reviewer the request was referred to (by name, or through their division) sees it too, read-only.
        return $query->where(function (Builder $visible) use ($branchIds, $user): void {
            $branchIds === [] ? $visible->whereRaw('1 = 0') : $visible->whereIn('branch_id', $branchIds);

            if ($user !== null) {
                // Everyone who took part in the case (acted, held it, observed) keeps sight of it and its history.
                $visible->orWhereIn('workflow_instance_id', WorkflowParticipant::query()->where('user_id', $user->id)->select('instance_id'));
                $visible->orWhereHas('referrals', fn (Builder $referral) => $referral->where(function (Builder $to) use ($user): void {
                    $to->where('to_user_id', $user->id);
                    if ($user->division_id) {
                        $to->orWhere(fn (Builder $division) => $division->whereNull('to_user_id')->where('to_division_id', $user->division_id));
                    }
                }));
            }
        });
    }

    /**
     * The branches whose requests this user may see: null means every branch.
     *
     * @return array<int, int>|null
     */
    public static function branchIdsVisibleTo(?User $user): ?array
    {
        if (! $user) {
            return [];
        }

        if (self::seesAllBranches($user)) {
            return null;
        }

        $regionIds = self::regionIdsOf($user);
        if ($user->hasRole('region') || ($regionIds !== [] && ! $user->hasRole('branch') && ! $user->branch_id)) {
            return $regionIds === []
                ? []
                : Branch::query()->whereIn('region_id', $regionIds)->pluck('id')->map(fn ($id): int => (int) $id)->all();
        }

        if ($user->hasRole('branch') || $user->branch_id) {
            return $user->branch_id ? [(int) $user->branch_id] : [];
        }

        return [];
    }

    /**
     * The regions a user works in: the region on their profile and every region desk queue they are a member of.
     *
     * @return array<int, int>
     */
    public static function regionIdsOf(User $user): array
    {
        $queues = WorkflowQueueMember::query()->where('user_id', $user->id)->where('queue_key', 'like', 'desk:region:%')->pluck('queue_key');

        return collect([$user->region_id])
            ->merge($queues->map(fn (string $key): int => (int) substr($key, strlen('desk:region:'))))
            ->filter()
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /** Bank-wide reach: super admin, head office, President Office or the "view all account openings" permission. */
    public static function seesAllBranches(User $user): bool
    {
        return $user->is_super_admin === 'Yes'
            || (bool) $user->is_president_office
            || $user->hasRole(['super-admin', 'head-office', 'president-office'])
            || rescue(fn () => $user->hasPermissionTo('view all account openings'), false, false);
    }

    /**
     * The branches this user may start a request for (same reach as scopeVisibleTo): null means every branch.
     *
     * @return array<int, int>|null
     */
    public static function branchIdsStartableBy(?User $user): ?array
    {
        return self::branchIdsVisibleTo($user);
    }

    /**
     * Requests whose turnaround clock runs (#325): submitted, not yet decided, and not back with the inputter.
     */
    public function scopeTurnaroundRunning(Builder $query): Builder
    {
        return $query->whereNotNull($query->qualifyColumn('due_on'))
            ->whereIn($query->qualifyColumn('status'), AccountOpeningTurnaround::RUNNING_STATUSES);
    }

    /** Running requests past their due date. */
    public function scopeOverdue(Builder $query, ?CarbonInterface $today = null): Builder
    {
        return $query->turnaroundRunning()->whereDate($query->qualifyColumn('due_on'), '<', BankTime::date($today ?? now())->toDateString());
    }

    /** Running requests due today. */
    public function scopeDueToday(Builder $query, ?CarbonInterface $today = null): Builder
    {
        return $query->turnaroundRunning()->whereDate($query->qualifyColumn('due_on'), BankTime::date($today ?? now())->toDateString());
    }

    /**
     * Requests whose workflow case is active in one of these stages.
     *
     * @param  array<int, string>  $stageKeys
     */
    public function scopeInStage(Builder $query, array $stageKeys): Builder
    {
        return $query->whereHas('workflowInstance', fn (Builder $instance) => $instance->where('status', 'active')
            ->whereHas('stage', fn (Builder $stage) => $stage->whereIn('key', $stageKeys)));
    }

    public function scopeBranchId(Builder $query, string $branchId): Builder
    {
        return $query->where('branch_id', $branchId);
    }

    public function scopeRequestDateFrom(Builder $query, string $date): Builder
    {
        return $query->whereDate('request_date', '>=', $date);
    }

    public function scopeRequestDateTo(Builder $query, string $date): Builder
    {
        return $query->whereDate('request_date', '<=', $date);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logAll()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->setDescriptionForEvent(fn (string $eventName): string => "Account opening request has been {$eventName}");
    }
}
