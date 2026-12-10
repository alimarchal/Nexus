<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Designation;
use App\Models\Division;
use App\Models\HeadOffice;
use App\Models\Region;
use App\Models\User;
use App\Models\UserProfileChange;
use App\Observers\UserProfileObserver;
use App\Support\ListPerPage;
use App\Support\PermissionCatalog;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

class UserController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('role_or_permission:view users', only: ['index', 'show']),
            new Middleware('role_or_permission:create users', only: ['create', 'store']),
            new Middleware('role_or_permission:edit users', only: ['edit', 'update', 'toggleActive', 'bulkUpdate']),
            new Middleware('role_or_permission:assign permissions', only: ['store', 'update']),
        ];
    }

    public function index(Request $request)
    {
        $perPage = ListPerPage::resolve($request);

        $users = ListPerPage::paginate(
            $this->listQuery($request)->with(['branch', 'region', 'division', 'headOffice', 'roles.permissions', 'permissions']),
            $perPage,
        )->withQueryString();

        return view('users.index', [
            'users' => $users,
            'branches' => Branch::orderBy('name')->get(),
            'regions' => Region::orderBy('name')->get(['id', 'name']),
            'divisions' => Division::orderBy('name')->get(['id', 'name']),
            'headOffices' => HeadOffice::orderBy('name')->get(['id', 'name']),
            'designations' => Designation::orderBy('name')->get(['id', 'name']),
            'permissionNames' => Permission::orderBy('name')->pluck('name'),
            'roles' => Role::orderBy('name')->get(),
            'perPage' => $perPage,
            'stats' => $this->listStats($request),
        ]);
    }

    /**
     * Filters and sort for the list (the Active / Suspended tab is the is_active filter).
     */
    private function listQuery(Request $request, bool $withSort = true): QueryBuilder
    {
        $query = QueryBuilder::for(User::class, $request)
            ->allowedFilters([
                ...User::getAllowedFilters(),
                AllowedFilter::callback('search', function ($query, $value): void {
                    $term = trim((string) (is_array($value) ? implode(' ', $value) : $value));
                    $query->where(fn ($inner) => $inner->whereLike('name', "%{$term}%")->orWhereLike('email', "%{$term}%"));
                }),
                AllowedFilter::exact('is_super_admin'),
                AllowedFilter::exact('designation_id'),
                AllowedFilter::callback('access', function ($query, $value): void {
                    if ($value === 'none') {
                        $query->where('is_super_admin', '!=', 'Yes')->doesntHave('roles')->doesntHave('permissions');
                    }
                }),
                // Which kind of office the user is linked to.
                AllowedFilter::callback('office', function ($query, $value): void {
                    match ($value) {
                        'branch' => $query->whereNotNull('branch_id'),
                        'region' => $query->whereNull('branch_id')->whereNotNull('region_id'),
                        'division' => $query->whereNull('branch_id')->whereNull('region_id')->whereNotNull('division_id'),
                        'head_office' => $query->whereNull('branch_id')->whereNull('region_id')->whereNull('division_id')->whereNotNull('head_office_id'),
                        'president' => $query->where('is_president_office', true),
                        'none' => $query->whereNull('branch_id')->whereNull('region_id')->whereNull('division_id')->whereNull('head_office_id')->where(fn ($q) => $q->where('is_president_office', false)->orWhereNull('is_president_office')),
                        default => null,
                    };
                }),
                // Users who hold a permission, from a role or given directly.
                AllowedFilter::callback('permission', function ($query, $value): void {
                    $name = (string) $value;
                    $query->where(fn ($inner) => $inner
                        ->whereHas('permissions', fn ($p) => $p->where('name', $name))
                        ->orWhereHas('roles.permissions', fn ($p) => $p->where('name', $name)));
                }),
                AllowedFilter::callback('two_factor', fn ($query, $value) => $value === 'Yes'
                    ? $query->whereNotNull('two_factor_confirmed_at')
                    : $query->whereNull('two_factor_confirmed_at')),
                // Dates from the URL are ignored unless they are real YYYY-MM-DD dates.
                AllowedFilter::callback('created_from', fn ($query, $value) => self::isDate($value) ? $query->whereDate('created_at', '>=', $value) : null),
                AllowedFilter::callback('created_to', fn ($query, $value) => self::isDate($value) ? $query->whereDate('created_at', '<=', $value) : null),
            ]);

        if ($withSort) {
            $query->allowedSorts(User::getAllowedSorts())->defaultSort('-created_at');
        }

        return $query;
    }

    private static function isDate(mixed $value): bool
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 && strtotime($value) !== false;
    }

    /**
     * Counts for the All / Active / Suspended tabs. They follow the other filters (search, role, branch ...)
     * but not the Active / Suspended tab itself.
     *
     * @return array{total: int, active: int, inactive: int}
     */
    private function listStats(Request $request): array
    {
        $filters = array_filter((array) $request->input('filter', []), fn ($v) => $v !== null && $v !== '');
        unset($filters['is_active']);

        $byStatus = $this->listQuery(new Request(['filter' => $filters]), false)
            ->getEloquentBuilder()
            ->reorder()
            ->selectRaw('is_active, COUNT(*) as aggregate')
            ->groupBy('is_active')
            ->pluck('aggregate', 'is_active');

        return [
            'total' => (int) $byStatus->sum(),
            'active' => (int) ($byStatus['Yes'] ?? 0),
            'inactive' => (int) ($byStatus['No'] ?? 0),
        ];
    }

    /**
     * Read-only profile: office, roles, what the user can open (by module, with where each
     * permission comes from) and recent activity. Changes happen on Edit.
     */
    public function show(User $user)
    {
        $user->load(['branch', 'region', 'division', 'headOffice', 'designation', 'roles.permissions', 'permissions']);

        // permission id => where it comes from (extra and / or role names)
        $grants = [];
        foreach ($user->permissions as $permission) {
            $grants[(string) $permission->id]['direct'] = true;
        }
        foreach ($user->roles as $role) {
            foreach ($role->permissions as $permission) {
                $grants[(string) $permission->id]['roles'][] = $role->name;
            }
        }

        // Role permissions revoked for this user are not granted to them.
        foreach ($user->deniedPermissions()->pluck('permissions.id') as $deniedId) {
            unset($grants[(string) $deniedId]);
        }

        $activity = rescue(fn () => Activity::query()
            ->where(fn ($q) => $q->where(fn ($c) => $c->where('causer_type', $user->getMorphClass())->where('causer_id', $user->id))
                ->orWhere(fn ($s) => $s->where('subject_type', $user->getMorphClass())->where('subject_id', $user->id)))
            ->latest()
            ->limit(10)
            ->get(), collect(), false);

        return view('users.show', [
            'user' => $user,
            'modules' => PermissionCatalog::build(Permission::all()),
            'grants' => $grants,
            'activity' => $activity,
            'profileChanges' => $this->profileChanges($user),
        ]);
    }

    /**
     * The user's profile change log, newest first, with ids shown as names (designation, branch, region, division).
     *
     * @return Collection<int, array{field: string, label: string, old: ?string, new: ?string, by: ?string, at: mixed}>
     */
    private function profileChanges(User $user): Collection
    {
        $changes = UserProfileChange::query()->where('user_id', $user->id)->latest('id')->limit(100)->get();
        $lookups = [
            'designation_id' => [Designation::class, 'Designation'],
            'branch_id' => [Branch::class, 'Branch'],
            'region_id' => [Region::class, 'Region'],
            'division_id' => [Division::class, 'Division'],
        ];
        $names = [];
        foreach ($lookups as $field => [$model, $label]) {
            $ids = $changes->where('field', $field)->flatMap(fn ($change) => [$change->old_value, $change->new_value])->filter()->unique();
            $names[$field] = $ids->isEmpty() ? [] : $model::query()->whereKey($ids)->pluck('name', 'id')->all();
        }
        $labels = ['name' => 'Name', 'email' => 'Email', 'roles' => 'Roles'] + array_map(fn ($lookup) => $lookup[1], $lookups);
        $show = fn (string $field, ?string $value) => $value === null ? null : ($names[$field][$value] ?? $value);

        return $changes->map(fn (UserProfileChange $change) => [
            'field' => $change->field,
            'label' => $labels[$change->field] ?? $change->field,
            'old' => $show($change->field, $change->old_value),
            'new' => $show($change->field, $change->new_value),
            'by' => $change->changed_by_name,
            'at' => $change->created_at,
        ]);
    }

    /**
     * Activate, suspend or delete several users at once. Never touches your own account or the last super admin.
     */
    /**
     * Activate or suspend many users at once: the ticked rows, or every user matching the
     * list's filters ("Select all"). Users are never deleted. Your own account is always skipped.
     */
    public function bulkUpdate(Request $request)
    {
        $data = $request->validate([
            'action' => ['required', 'in:activate,deactivate'],
            'all_matching' => ['nullable', 'boolean'],
            'ids' => ['required_unless:all_matching,1', 'array'],
            'ids.*' => ['integer', 'exists:users,id'],
        ]);

        $query = $request->boolean('all_matching')
            ? $this->listQuery(new Request(['filter' => (array) $request->input('filter', [])]), false)->getEloquentBuilder()->reorder()
            : User::query()->whereIn('id', collect($data['ids'] ?? [])->map(fn ($id) => (int) $id));

        $updated = $query->whereKeyNot(auth()->id())
            ->where('is_active', '!=', $data['action'] === 'activate' ? 'Yes' : 'No')
            ->update(['is_active' => $data['action'] === 'activate' ? 'Yes' : 'No']);

        if ($updated === 0) {
            return back()->with('error', 'No users were updated. The selected users already have this status, or only your own account was selected.');
        }

        return redirect()->route('users.index', $request->only('filter'))->with('success', $data['action'] === 'activate'
            ? trans_choice(':count user has been reactivated and can sign in again.|:count users have been reactivated and can sign in again.', $updated)
            : trans_choice(':count user has been suspended and can no longer sign in.|:count users have been suspended and can no longer sign in.', $updated));
    }

    /**
     * Users are never deleted: they are suspended (cannot sign in) and can be activated again.
     * Their history, audit trail and assigned work always stay.
     */
    public function toggleActive(User $user)
    {
        if ($user->is(auth()->user())) {
            return back()->with('error', 'You cannot suspend your own account.');
        }

        $deactivate = $user->is_active === 'Yes';
        $user->update(['is_active' => $deactivate ? 'No' : 'Yes']);

        return back()->with('success', $deactivate
            ? "{$user->name} has been suspended and can no longer sign in. Their records are retained."
            : "{$user->name} has been reactivated and can sign in again.");
    }

    public function create()
    {
        $branches = Branch::all();
        $regions = Region::orderBy('name')->get();
        $divisions = Division::orderBy('name')->get();
        $headOffices = HeadOffice::orderBy('name')->get();
        // Inactive roles and permissions are no longer offered.
        $roles = Role::where('is_active', true)->get();
        $permissions = Permission::where('is_active', true)->get();

        return view('users.create', compact('branches', 'regions', 'divisions', 'headOffices', 'roles', 'permissions'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|string|min:8',
            'branch_id' => 'nullable|exists:branches,id',
            'region_id' => 'nullable|exists:regions,id',
            'division_id' => 'nullable|exists:divisions,id',
            'head_office_id' => 'nullable|exists:head_offices,id',
            'designation_id' => 'nullable|exists:designations,id',
            'is_president_office' => 'nullable|boolean',
            'is_super_admin' => 'required|in:Yes,No',
            'is_active' => 'required|in:Yes,No',
            'roles' => 'array',
            'roles.*' => Rule::exists('roles', 'id')->where('is_active', true),
            'permissions' => 'array',
            'permissions.*' => Rule::exists('permissions', 'id')->where('is_active', true),
            'denied_permissions' => 'array',
            'denied_permissions.*' => 'exists:permissions,id',
        ]);

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'branch_id' => $request->branch_id,
            'region_id' => $request->region_id,
            'division_id' => $request->division_id,
            'head_office_id' => $request->head_office_id,
            'designation_id' => $request->designation_id,
            'is_president_office' => $request->boolean('is_president_office'),
            'password' => Hash::make($request->password),
            'is_super_admin' => $request->is_super_admin,
            'is_active' => $request->is_active,
        ]);

        // Assign roles if provided (convert IDs to names for spatie/permission)
        if ($request->filled('roles')) {
            $roleNames = Role::whereIn('id', $request->roles)->pluck('name')->toArray();
            $user->syncRoles($roleNames);
        }

        // Assign individual permissions if provided (convert IDs to names)
        if ($request->filled('permissions')) {
            $permissionNames = Permission::whereIn('id', $request->permissions)->pluck('name')->toArray();
            $user->syncPermissions($permissionNames);
        }

        $this->syncDeniedPermissions($user, $request);

        return redirect()->route('users.index')->with('success', "The user account for {$request->name} has been created.");
    }

    public function edit(User $user)
    {
        $branches = Branch::all();
        $regions = Region::orderBy('name')->get();
        $divisions = Division::orderBy('name')->get();
        $headOffices = HeadOffice::orderBy('name')->get();
        // Inactive roles and permissions are no longer offered.
        $roles = Role::where('is_active', true)->get();
        $permissions = Permission::where('is_active', true)->get();
        $userRoles = $user->roles->pluck('id')->map(fn (int $roleId): string => (string) $roleId)->all();
        $userPermissions = $user->permissions->pluck('id')->toArray();
        $userDenied = $user->deniedPermissions()->pluck('permissions.id')->map(fn (int $id): string => (string) $id)->all();

        return view('users.edit', compact('user', 'branches', 'regions', 'divisions', 'headOffices', 'roles', 'permissions', 'userRoles', 'userPermissions', 'userDenied'));
    }

    public function update(Request $request, User $user)
    {
        // Prevent self-deletion protection
        if ($user->id === auth()->id() && $request->is_active === 'No') {
            return redirect()->back()->withErrors(['is_active' => 'You cannot deactivate your own account.']);
        }

        // A super-admin may not remove their own role or demote the final super-admin.
        if ($user->hasRole('super-admin') && ($user->is(auth()->user()) || User::role('super-admin')->count() <= 1)) {
            $submittedRoleIds = $request->input('roles', []);
            $superAdminRole = Role::where('name', 'super-admin')->first();
            if ($superAdminRole && (! in_array($superAdminRole->id, $submittedRoleIds))) {
                return redirect()->back()->withErrors(['roles' => 'You cannot remove your own super-admin role or demote the final super-admin.']);
            }
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email,'.$user->id,
            'password' => 'nullable|string|min:8',
            'branch_id' => 'nullable|exists:branches,id',
            'region_id' => 'nullable|exists:regions,id',
            'division_id' => 'nullable|exists:divisions,id',
            'head_office_id' => 'nullable|exists:head_offices,id',
            'designation_id' => 'nullable|exists:designations,id',
            'is_president_office' => 'nullable|boolean',
            'is_super_admin' => 'required|in:Yes,No',
            'is_active' => 'required|in:Yes,No',
            'roles' => 'array',
            'roles.*' => Rule::exists('roles', 'id')->where('is_active', true),
            'permissions' => 'array',
            'permissions.*' => Rule::exists('permissions', 'id')->where('is_active', true),
            'denied_permissions' => 'array',
            'denied_permissions.*' => 'exists:permissions,id',
        ]);

        $updateData = [
            'name' => $request->name,
            'email' => $request->email,
            'branch_id' => $request->branch_id,
            'region_id' => $request->region_id,
            'division_id' => $request->division_id,
            'head_office_id' => $request->head_office_id,
            'designation_id' => $request->designation_id,
            'is_president_office' => $request->boolean('is_president_office'),
            'is_super_admin' => $request->is_super_admin,
            'is_active' => $request->is_active,
        ];

        // Update password only if provided
        if ($request->filled('password')) {
            $updateData['password'] = Hash::make($request->password);
        }

        $rolesBefore = $user->getRoleNames()->all();
        $user->update($updateData);

        // Sync roles (IDs -> names) if provided, otherwise clear all roles
        if ($request->has('roles')) {
            $roleIds = $request->roles ?? [];
            $roleNames = empty($roleIds) ? [] : Role::whereIn('id', $roleIds)->pluck('name')->toArray();
            $user->syncRoles($roleNames);
        } else {
            // Explicitly clear roles if roles key omitted? Keep existing behavior (clear) by passing empty array
            $user->syncRoles([]);
        }
        UserProfileObserver::logRoles($user, $rolesBefore, $user->getRoleNames()->all(), $request->user());

        // Sync individual permissions (IDs -> names) if provided, otherwise clear all permissions
        if ($request->has('permissions')) {
            $permIds = $request->permissions ?? [];
            $permissionNames = empty($permIds) ? [] : Permission::whereIn('id', $permIds)->pluck('name')->toArray();
            $user->syncPermissions($permissionNames);
        } else {
            $user->syncPermissions([]);
        }

        $this->syncDeniedPermissions($user, $request);

        return redirect()->route('users.index')->with('success', "Changes to {$user->name} have been saved.");
    }

    /**
     * Keep only the revoked permissions that a selected role really grants: a
     * revoke means "the role gives this, but not to this user".
     */
    private function syncDeniedPermissions(User $user, Request $request): void
    {
        $roleGranted = $user->fresh()->getPermissionsViaRoles()->pluck('id');
        $denied = collect($request->input('denied_permissions', []))->map(fn ($id) => (int) $id)->intersect($roleGranted)->values()->all();

        $user->deniedPermissions()->sync($denied);
        $user->forgetDeniedPermissions();
    }
}
