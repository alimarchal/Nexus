<?php

namespace App\Models;

use App\Traits\UserTracking;
use Database\Factories\AksicFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Spatie\QueryBuilder\AllowedFilter;

class Aksic extends Model
{
    /** @use HasFactory<AksicFactory> */
    use HasFactory, HasUuids, SoftDeletes, UserTracking;

    protected $fillable = [
        'name',
        'father_name',
        'cnic',
        'application_no',
        'account_no',
        'cnic_issue_date',
        'dob',
        'phone',
        'business_name',
        'business_type',
        'is_startup_business',
        'approved_as_fresh',
        'quota',
        'gender',
        'business_address',
        'permanent_address',
        'business_category_id',
        'business_sub_category_id',
        'tier',
        'amount',
        'district_id',
        'tehsil_id',
        'aksic_rule_id',
        'applicant_choosed_branch_id',
        'branch_id',
        'challan_branch_id',
        'applicant_choosed_branch_code',
        'challan_branch_code',
        'challan_fee',
        'challan_image',
        'cnic_front',
        'cnic_back',
        'challan_image_url',
        'cnic_front_url',
        'cnic_back_url',
        'status',
        'aksic_import_id',
        'rejection_reason',
        'rejected_at',
        'rejected_by',
        'bank_status',
        'fee_branch_code',
        'district_name',
        'tehsil_name',
        'principal_amount',
        'tenure',
        'disbursement_date',
        'site_visit_completed',
        'site_visit_date',
        'consent_entry',
        'consent_date',
        'liquid_security',
        'personal_guarantees',
        'mortgage',
        'kibor_rate',
        'spread_rate',
        'total_rate',
        'total_interest',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'cnic_issue_date' => 'date',
            'dob' => 'date',
            'amount' => 'decimal:2',
            'challan_fee' => 'decimal:2',
            'principal_amount' => 'decimal:2',
            'tenure' => 'integer',
            'disbursement_date' => 'date',
            'site_visit_completed' => 'boolean',
            'site_visit_date' => 'date',
            'consent_date' => 'date',
            'is_startup_business' => 'boolean',
            'approved_as_fresh' => 'boolean',
            'kibor_rate' => 'decimal:2',
            'spread_rate' => 'decimal:2',
            'total_rate' => 'decimal:2',
            'total_interest' => 'decimal:6',
            'rejected_at' => 'datetime',
            'counted_region_id' => 'integer',
        ];
    }

    /** Bumped on every change so the cached list totals refresh at once. */
    public const STATS_VERSION_KEY = 'aksic-stats-version';

    protected static function booted(): void
    {
        $bump = fn () => rescue(fn () => Cache::forever(self::STATS_VERSION_KEY, (string) microtime(true)), null, false);
        static::saving(function (self $aksic): void {
            $aksic->tier = self::tierForAmount($aksic->principal_amount ?? $aksic->amount) ?? $aksic->tier;
        });
        static::saved($bump);
        static::deleted($bump);
    }

    /** Region a case is counted in; needs the case's branch joined as "b". */
    public const COUNTED_REGION_SQL = 'coalesce(aksics.counted_region_id, b.region_id)';

    /**
     * Region the case is counted in: the region of its branch, unless the Bank fixed another one for the case.
     * The quota is not affected; it always follows the borrower's district.
     */
    public function countedRegionId(): ?int
    {
        return $this->counted_region_id ?? $this->branch?->region_id;
    }

    /**
     * Limits a query on the aksics table to the cases counted in a region.
     */
    public static function whereCountedRegion(Builder|QueryBuilder $query, int $regionId): void
    {
        $query->where(fn ($q) => $q
            ->where('aksics.counted_region_id', $regionId)
            ->orWhere(fn ($q) => $q
                ->whereNull('aksics.counted_region_id')
                ->whereIn('aksics.branch_id', fn ($b) => $b->select('id')->from('branches')->where('region_id', $regionId))));
    }

    /**
     * Tier from the financing amount: 1 up to Rs 500,000, 2 up to Rs 1,000,000, 3 up to Rs 2,000,000.
     */
    public static function tierForAmount(int|float|string|null $amount): ?int
    {
        if ($amount === null || $amount === '' || (float) $amount <= 0) {
            return null;
        }

        return match (true) {
            (float) $amount <= 500000 => 1,
            (float) $amount <= 1000000 => 2,
            default => 3,
        };
    }

    /**
     * @return array<int, AllowedFilter>
     */
    public static function getAllowedFilters(): array
    {
        return [
            AllowedFilter::exact('status'),
            AllowedFilter::exact('tier'),
            AllowedFilter::exact('branch_id'),
            AllowedFilter::exact('district_id'),
            AllowedFilter::exact('quota'),
            AllowedFilter::partial('name'),
            AllowedFilter::partial('father_name'),
            AllowedFilter::partial('cnic'),
            AllowedFilter::partial('application_no'),
            AllowedFilter::partial('account_no'),
            AllowedFilter::partial('business_name'),
            AllowedFilter::partial('business_type'),
            AllowedFilter::partial('district_name'),
            AllowedFilter::partial('tehsil_name'),
            // One search box built for large tables (10k - 1M rows): every branch
            // uses an index -- exact CNIC, prefix match on application / account
            // no and applicant name. No leading-wildcard LIKE scans.
            AllowedFilter::callback('search', function ($query, $value): void {
                $value = trim((string) $value);
                if ($value === '') {
                    return;
                }
                $digits = preg_replace('/\D+/', '', $value);

                if (strlen($digits) === 13) {
                    // Full CNIC typed with or without dashes -> exact lookup on the unique index.
                    $query->where(fn ($q) => $q
                        ->whereIn('cnic', [$digits, substr($digits, 0, 5).'-'.substr($digits, 5, 7).'-'.substr($digits, 12)])
                        ->orWhere('application_no', $value)
                        ->orWhere('account_no', $value));

                    return;
                }

                $like = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value).'%';
                $query->where(function ($q) use ($like): void {
                    $q->whereLike('application_no', $like)
                        ->orWhereLike('account_no', $like)
                        ->orWhereLike('cnic', $like)
                        ->orWhereLike('name', $like);
                });
            }),
            // Pending = awaiting approval; generated = approved (schedule is created on approval);
            // rejected = turned down. Uses the indexed status column instead of an EXISTS on the schedule table.
            AllowedFilter::callback('schedule', function ($query, $value): void {
                $query->where('status', match ($value) {
                    'generated' => 'Approved',
                    'rejected' => 'Rejected',
                    default => 'Pending',
                });
            }),
            AllowedFilter::callback('date_from', function ($query, $value): void {
                // Range on the raw column (not DATE()) so the created_at index is used.
                if ($date = rescue(fn () => Carbon::parse((string) $value)->startOfDay(), null, false)) {
                    $query->where('created_at', '>=', $date);
                }
            }),
            AllowedFilter::callback('date_to', function ($query, $value): void {
                if ($date = rescue(fn () => Carbon::parse((string) $value)->addDay()->startOfDay(), null, false)) {
                    $query->where('created_at', '<', $date);
                }
            }),
            // Disbursed or not: a case can be sanctioned (approved) before its money is released.
            AllowedFilter::callback('disbursement', function ($query, $value): void {
                match ($value) {
                    'pending' => $query->whereNull('disbursement_date'),
                    'done' => $query->whereNotNull('disbursement_date'),
                    default => null,
                };
            }),
            AllowedFilter::callback('disbursed_from', function ($query, $value): void {
                if ($date = rescue(fn () => Carbon::parse((string) $value)->startOfDay(), null, false)) {
                    $query->where('disbursement_date', '>=', $date);
                }
            }),
            AllowedFilter::callback('disbursed_to', function ($query, $value): void {
                if ($date = rescue(fn () => Carbon::parse((string) $value)->startOfDay(), null, false)) {
                    $query->where('disbursement_date', '<=', $date);
                }
            }),
            AllowedFilter::callback('consent', function ($query, $value): void {
                match ($value) {
                    'yes' => $query->where('consent_entry', 'Yes'),
                    'missing' => $query->where(fn ($q) => $q->whereNull('consent_entry')->orWhere('consent_entry', '!=', 'Yes')),
                    default => null,
                };
            }),
            AllowedFilter::callback('sub_category', function ($query, $value): void {
                match ($value) {
                    'set' => $query->whereNotNull('business_sub_category_id'),
                    'missing' => $query->whereNull('business_sub_category_id'),
                    default => null,
                };
            }),
            AllowedFilter::callback('amount_min', function ($query, $value): void {
                $query->where('principal_amount', '>=', $value);
            }),
            AllowedFilter::callback('amount_max', function ($query, $value): void {
                $query->where('principal_amount', '<=', $value);
            }),
        ];
    }

    /**
     * Cases that use up a district / gender quota place: rejected cases free theirs.
     *
     * @param  Builder<Aksic>  $query
     */
    public function scopeCountsTowardQuota(Builder $query): void
    {
        $query->where('status', '!=', 'Rejected');
    }

    public function rejectedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rejected_by');
    }

    public function amortizations(): HasMany
    {
        return $this->hasMany(AksicAmortization::class);
    }

    public function claimItems(): HasMany
    {
        return $this->hasMany(AksicClaimItem::class);
    }

    public function claimInstallments(): HasMany
    {
        return $this->hasMany(AksicClaimInstallment::class);
    }

    public function repayments(): HasMany
    {
        return $this->hasMany(AksicRepayment::class);
    }

    public function businessCategory(): BelongsTo
    {
        return $this->belongsTo(AksicBusinessCategory::class, 'business_category_id');
    }

    public function businessSubCategory(): BelongsTo
    {
        return $this->belongsTo(AksicBusinessCategory::class, 'business_sub_category_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    /**
     * Scheme rules that must be met before the case can be approved (the
     * district's AKSIC rule decides which apply). Empty array = ready.
     *
     * @return array<int, string>
     */
    public function approvalBlockers(): array
    {
        $rule = $this->aksicRule
            ?? AksicRule::query()->where('district_id', $this->district_id)->where('is_active', true)->first();
        $blockers = [];

        if (! $rule) {
            $blockers[] = 'No active AKSIC rule for this district.';
        }
        if ($rule?->requires_site_visit && (! $this->site_visit_completed || ! $this->site_visit_date)) {
            $blockers[] = 'Site visit must be completed and its date entered.';
        }
        if ($rule?->requires_business_nature && ! in_array($this->business_type, ['Existing', 'New'], true)) {
            $blockers[] = 'Business nature (Existing / New) is required.';
        }
        foreach (['principal_amount' => 'Principal amount', 'tenure' => 'Tenure', 'disbursement_date' => 'Disbursement date', 'kibor_rate' => 'KIBOR rate', 'spread_rate' => 'Spread rate'] as $field => $label) {
            if ($this->{$field} === null || $this->{$field} === '') {
                $blockers[] = $label.' is required.';
            }
        }

        return $blockers;
    }

    public function aksicRule(): BelongsTo
    {
        return $this->belongsTo(AksicRule::class);
    }
}
