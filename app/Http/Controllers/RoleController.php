<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\ListPerPage;
use App\Support\PermissionCatalog;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

class RoleController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {

        return [
            new Middleware('role_or_permission:view roles', only: ['index', 'show']),
            new Middleware('role_or_permission:create roles', only: ['create', 'store']),
            new Middleware('role_or_permission:edit roles', only: ['edit', 'update', 'toggleActive']),
            new Middleware('role_or_permission:assign permissions', only: ['store', 'update']),
        ];
    }

    // Show the form for creating a new role
    public function create()
    {
        // Only active permissions can be given to a role.
        $permissions = Permission::where('is_active', true)->get();

        return view('roles.create', compact('permissions'));
    }

    // Store a newly created role in storage
    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255|unique:roles,name',
            'guard_name' => 'required|string|max:255',
            'permissions' => 'array',
            'permissions.*' => Rule::exists('permissions', 'id')->where('is_active', true),
        ]);

        $role = Role::create([
            'name' => $request->name,
            'guard_name' => $request->guard_name,
        ]);

        // Assign permissions to the role if provided
        if ($request->filled('permissions')) {
            $role->syncPermissions($request->permissions);
        }

        return redirect()->route('roles.index')->with('success', "The role “{$role->name}” has been created with ".count($request->permissions ?? []).' permission(s).');
    }

    /** Sortable columns on the list. */
    public const SORTS = ['name', 'created_at', 'users_count'];

    /**
     * Roles list: Spatie query-builder filters (search, users, permission, module, added from / to and the
     * Active / Inactive tab), sortable columns and rows-per-page (10 by default, 50, 100 or all).
     */
    public function index(Request $request)
    {
        $sort = in_array(ltrim((string) $request->query('sort', 'name'), '-'), self::SORTS, true) ? (string) $request->query('sort', 'name') : 'name';
        $perPage = ListPerPage::resolve($request);
        $filters = array_filter((array) $request->input('filter', []), fn ($value) => $value !== null && $value !== '');

        // Tab counts follow every filter except the tab itself.
        $counted = $this->listQuery(Arr::except($filters, ['status']))->getEloquentBuilder();
        $statusCounts = [
            'active' => (clone $counted)->where('roles.is_active', true)->count(),
            'inactive' => (clone $counted)->where('roles.is_active', false)->count(),
        ];

        $roles = ListPerPage::paginate($this->listQuery($filters, $sort)->with('permissions:id,name'), $perPage)->withQueryString();

        return view('roles.index', [
            'roles' => $roles,
            'perPage' => $perPage,
            'sort' => $sort,
            'statusCounts' => $statusCounts,
            'modules' => collect(PermissionCatalog::build(Permission::all()))->map(fn (array $module) => ['key' => $module['key'], 'label' => $module['label']]),
            'permissionNames' => Permission::orderBy('name')->pluck('name'),
        ]);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function listQuery(array $filters, ?string $sort = null): QueryBuilder
    {
        $roleUsers = config('permission.table_names.model_has_roles');
        $userType = (new User)->getMorphClass();

        // Spatie's users() relation needs a guard on the instance, so withCount('users') cannot be used here.
        $base = Role::query()
            ->select('roles.*')
            ->addSelect(['users_count' => DB::table($roleUsers)->selectRaw('count(*)')->whereColumn('role_id', 'roles.id')->where('model_type', $userType)]);

        $query = QueryBuilder::for($base, new Request(array_filter(['filter' => $filters, 'sort' => $sort])))
            ->allowedFilters([
                AllowedFilter::callback('search', fn ($query, $value) => $query->whereLike('roles.name', '%'.trim((string) $value).'%')),
                // Older filter[name] links. A dotted column would be read as a relation, so filter explicitly.
                AllowedFilter::callback('name', fn ($query, $value) => $query->whereLike('roles.name', '%'.trim((string) $value).'%')),
                AllowedFilter::callback('status', fn ($query, $value) => match ($value) {
                    'active' => $query->where('roles.is_active', true),
                    'inactive' => $query->where('roles.is_active', false),
                    default => null,
                }),
                AllowedFilter::callback('users', function ($query, $value) use ($roleUsers, $userType): void {
                    $held = DB::table($roleUsers)->select('role_id')->where('model_type', $userType);
                    match ($value) {
                        'none' => $query->whereNotIn('roles.id', $held),
                        'some' => $query->whereIn('roles.id', $held),
                        default => null,
                    };
                }),
                AllowedFilter::callback('permission', fn ($query, $value) => $query->whereHas('permissions', fn ($p) => $p->where('name', (string) $value))),
                AllowedFilter::callback('module', function ($query, $value): void {
                    $names = Permission::pluck('name')->filter(fn (string $name) => PermissionCatalog::moduleKey($name) === $value)->values();
                    $query->whereHas('permissions', fn ($p) => $p->whereIn('name', $names));
                }),
                AllowedFilter::callback('created_at', fn ($query, $value) => self::isDate($value) ? $query->whereDate('roles.created_at', $value) : null),
                AllowedFilter::callback('created_from', fn ($query, $value) => self::isDate($value) ? $query->whereDate('roles.created_at', '>=', $value) : null),
                AllowedFilter::callback('created_to', fn ($query, $value) => self::isDate($value) ? $query->whereDate('roles.created_at', '<=', $value) : null),
            ]);

        if ($sort !== null) {
            $query->allowedSorts(self::SORTS)->defaultSort('name');
            $query->getEloquentBuilder()->orderBy('roles.name');
        }

        return $query;
    }

    private static function isDate(mixed $value): bool
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 && strtotime($value) !== false;
    }

    /**
     * Read-only role page: what the role grants, by module, and who has it.
     */
    public function show(Role $role)
    {
        $role->load('permissions');

        return view('roles.show', [
            'role' => $role,
            'modules' => PermissionCatalog::build($role->permissions),
            'allCount' => Permission::count(),
            'users' => User::role($role->name)->orderBy('name')->limit(15)->get(['id', 'name', 'email', 'is_active']),
            'usersCount' => User::role($role->name)->count(),
        ]);
    }

    // Show the form for editing the specified role
    public function edit(Role $role)
    {
        $permissions = Permission::where('is_active', true)->get();
        $rolePermissions = $role->permissions->pluck('id')->toArray();

        return view('roles.edit', compact('role', 'permissions', 'rolePermissions'));
    }

    // Update the specified role in storage
    public function update(Request $request, Role $role)
    {
        $request->validate([
            'name' => 'required|string|max:255|unique:roles,name,'.$role->id,
            'guard_name' => 'required|string|max:255',
            'permissions' => 'array',
            'permissions.*' => Rule::exists('permissions', 'id')->where('is_active', true),
        ]);

        $role->update([
            'name' => $request->name,
            'guard_name' => $request->guard_name,
        ]);

        // Sync permissions - this will add/remove permissions as needed
        $role->syncPermissions($request->permissions ?? []);

        return redirect()->route('roles.index')->with('success', "Changes to the role “{$role->name}” have been saved.");
    }

    /**
     * Roles are never deleted. A role can be deactivated only while nobody holds it, so no one loses
     * access; an inactive role is no longer offered on the user form. Activating is always allowed.
     */
    public function toggleActive(Role $role)
    {
        if ($role->is_active) {
            if ($role->name === 'super-admin') {
                return back()->with('error', 'The super-admin role cannot be deactivated.');
            }

            if (($count = $role->users()->count()) > 0) {
                return back()->with('error', "The role “{$role->name}” is assigned to {$count} user(s). Remove it from them before deactivating it.");
            }
        }

        $role->is_active = ! $role->is_active;
        $role->save();

        return back()->with('success', $role->is_active
            ? "The role “{$role->name}” has been activated and can be assigned to users."
            : "The role “{$role->name}” has been deactivated. It can no longer be assigned until it is activated again.");
    }
}
