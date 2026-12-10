<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Jetstream\HasProfilePhoto;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\CausesActivity;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Permission\Contracts\Permission as PermissionContract;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Traits\HasRoles;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\AllowedInclude;
use Spatie\QueryBuilder\AllowedSort;

class User extends Authenticatable
{
    use CausesActivity;
    use HasApiTokens;
    use HasFactory;
    use HasProfilePhoto;
    use HasRoles {
        hasPermissionTo as protected hasPermissionThroughSpatie;
    }
    use LogsActivity;
    use Notifiable;
    use SoftDeletes;
    use TwoFactorAuthenticatable;

    /** @var array<int, string>|null */
    protected ?array $deniedPermissionNames = null;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'branch_id',
        'region_id',
        'division_id',
        'designation_id',
        'head_office_id',
        'is_president_office',
        'name',
        'email',
        'password',
        'is_super_admin',
        'is_active',
        'profile_photo_path',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_recovery_codes',
        'two_factor_secret',
    ];

    /**
     * The accessors to append to the model's array form.
     *
     * @var array<int, string>
     */
    protected $appends = [
        'profile_photo_url',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
        'is_president_office' => 'boolean',
    ];

    /**
     * Get activity log options.
     */
    /**
     * The avatar of a user without a photo: their initials (at most two) drawn as an inline SVG. Jetstream's default
     * fetches it from an outside service, which a bank network blocks and which would send the user's name out.
     */
    protected function defaultProfilePhotoUrl(): string
    {
        $words = preg_split('/\s+/u', trim((string) $this->name), -1, PREG_SPLIT_NO_EMPTY) ?: ['?'];
        $initials = mb_strtoupper(mb_substr($words[0], 0, 1).(count($words) > 1 ? mb_substr($words[1], 0, 1) : ''));
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect width="64" height="64" fill="#1e3a8a"/>'
            .'<text x="32" y="32" dy=".35em" text-anchor="middle" font-family="Arial, sans-serif" font-size="26" font-weight="700" fill="#ffffff">'
            .htmlspecialchars($initials, ENT_QUOTES | ENT_XML1).'</text></svg>';

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logAll()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->setDescriptionForEvent(fn (string $eventName) => "User has been {$eventName}");
    }

    /**
     * Define the relationship with the Branch model.
     *
     * @return BelongsTo
     */
    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Define the relationship with the Region model.
     *
     * @return BelongsTo
     */
    public function region()
    {
        return $this->belongsTo(Region::class);
    }

    /**
     * Define the relationship with the Division model.
     *
     * @return BelongsTo
     */
    public function division()
    {
        return $this->belongsTo(Division::class);
    }

    /**
     * The user's job title, shown with their name on every workflow audit entry.
     */
    public function designation(): BelongsTo
    {
        return $this->belongsTo(Designation::class);
    }

    /**
     * A shared branch login (named like "Branch 0001-1-1") stands for its branch, not for one person.
     */
    public function isBranchLogin(): bool
    {
        return $this->branch_id !== null && preg_match('/^Branch \d{4}\b/', (string) $this->name) === 1;
    }

    /**
     * Who acted, in words a reader knows: the person's name, or the branch for a shared branch login.
     */
    public function actorName(): string
    {
        return $this->isBranchLogin() && $this->branch ? $this->branch->name : (string) $this->name;
    }

    /**
     * The line under the name: designation and branch, e.g. "Branch Manager · 0001 Main Branch Muzaffarabad".
     */
    public function actorDetails(): string
    {
        if ($this->isBranchLogin()) {
            return 'Shared branch login · '.$this->name;
        }

        $office = $this->branch ? trim($this->branch->code.' '.$this->branch->name) : null;

        return implode(' · ', array_filter([$this->designation?->name, $office]));
    }

    /**
     * Define the relationship with the HeadOffice model.
     *
     * @return BelongsTo
     */
    public function headOffice()
    {
        return $this->belongsTo(HeadOffice::class);
    }

    /**
     * Define a scope for filtering active users.
     *
     * @param  Builder  $query
     * @return Builder
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', 'Yes');
    }

    /**
     * Define a scope for filtering super admins.
     *
     * @param  Builder  $query
     * @return Builder
     */
    public function scopeSuperAdmin($query)
    {
        return $query->where('is_super_admin', 'Yes');
    }

    // Spatie Query Builder support
    public static function getAllowedFilters(): array
    {
        return [
            AllowedFilter::partial('name'),
            AllowedFilter::partial('email'),
            AllowedFilter::exact('is_active'),
            AllowedFilter::exact('branch_id'),
            AllowedFilter::exact('region_id'),
            AllowedFilter::exact('division_id'),
            AllowedFilter::exact('head_office_id'),
            AllowedFilter::callback('role', function ($query, $value) {
                return $query->whereHas('roles', function ($q) use ($value) {
                    $q->where('name', $value);
                });
            }),
        ];
    }

    public static function getAllowedSorts(): array
    {
        return [
            AllowedSort::field('name'),
            AllowedSort::field('email'),
            AllowedSort::field('created_at'),
            AllowedSort::field('updated_at'),
            AllowedSort::field('is_active'),
        ];
    }

    /**
     * Role permissions switched off for this user only.
     *
     * @return BelongsToMany<Permission, $this>
     */
    public function deniedPermissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'user_denied_permissions', 'user_id', 'permission_id')->withTimestamps();
    }

    /**
     * Names of the permissions revoked for this user (empty until the table is migrated).
     *
     * @return array<int, string>
     */
    public function deniedPermissionNames(): array
    {
        return $this->deniedPermissionNames ??= rescue(
            fn () => $this->deniedPermissions()->pluck('name')->all(),
            [],
            false
        );
    }

    /**
     * A permission revoked for this user is denied even when a role grants it. This is
     * also what Gate / @can / middleware ask, so one override covers every check.
     *
     * @param  string|int|PermissionContract|\BackedEnum  $permission
     */
    public function hasPermissionTo($permission, $guardName = null): bool
    {
        $name = $permission instanceof PermissionContract ? $permission->name : (is_string($permission) ? $permission : null);

        if ($name !== null && in_array($name, $this->deniedPermissionNames(), true)) {
            return false;
        }

        return $this->hasPermissionThroughSpatie($permission, $guardName);
    }

    public function forgetDeniedPermissions(): void
    {
        $this->deniedPermissionNames = null;
    }

    public static function getAllowedIncludes(): array
    {
        return [
            AllowedInclude::relationship('branch'),
            AllowedInclude::relationship('region'),
            AllowedInclude::relationship('division'),
            AllowedInclude::relationship('headOffice'),
            AllowedInclude::relationship('roles'),
            AllowedInclude::relationship('permissions'),
        ];
    }
}
