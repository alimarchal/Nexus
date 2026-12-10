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
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

class PermissionController extends Controller implements HasMiddleware
{
    public static function middleware()
    {
        return [
            new Middleware('role_or_permission:view permissions', only: ['index', 'show']),
            new Middleware('role_or_permission:create permissions', only: ['create', 'store']),
            new Middleware('role_or_permission:edit permissions', only: ['edit', 'update', 'toggleActive']),
        ];
    }

    // Show the form for creating a new permission
    public function create()
    {
        return view('permissions.create');
    }

    // Store a newly created permission in storage
    public function store(Request $request)
    {
        // Validate the request
        $request->validate([
            'name' => 'required|string|max:255|unique:permissions,name',
        ]);

        // Create the permission
        Permission::create([
            'name' => $request->name,
            'guard_name' => 'web',
        ]);

        // Redirect with success message
        return redirect()->route('permissions.index')->with('success', "The permission “{$request->name}” has been created. Add it to a role to give it to users.");
    }

    /** Sortable columns on the list. */
    public const SORTS = ['name', 'created_at', 'users_count'];

    /**
     * Permissions list: Spatie query-builder filters (search, module, role, usage, direct users, added from /
     * to and the Active / Inactive tab), sortable columns and rows-per-page (10 by default, 50, 100 or all).
     */
    public function index(Request $request)
    {
        $sort = in_array(ltrim((string) $request->query('sort', 'name'), '-'), self::SORTS, true) ? (string) $request->query('sort', 'name') : 'name';
        $perPage = ListPerPage::resolve($request);
        $filters = array_filter((array) $request->input('filter', []), fn ($value) => $value !== null && $value !== '');

        // Tab counts follow every filter except the tab itself.
        $counted = $this->listQuery(Arr::except($filters, ['status']))->getEloquentBuilder();
        $statusCounts = [
            'active' => (clone $counted)->where('permissions.is_active', true)->count(),
            'inactive' => (clone $counted)->where('permissions.is_active', false)->count(),
        ];

        $permissions = ListPerPage::paginate($this->listQuery($filters, $sort)->with('roles:id,name'), $perPage)->withQueryString();

        return view('permissions.index', [
            'permissions' => $permissions,
            'modules' => collect(PermissionCatalog::build(Permission::all()))->map(fn (array $module) => ['key' => $module['key'], 'label' => $module['label'], 'count' => $module['count']]),
            'roles' => Role::orderBy('name')->get(['id', 'name']),
            'perPage' => $perPage,
            'sort' => $sort,
            'statusCounts' => $statusCounts,
        ]);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function listQuery(array $filters, ?string $sort = null): QueryBuilder
    {
        $directGrants = config('permission.table_names.model_has_permissions');
        $roleGrants = config('permission.table_names.role_has_permissions');
        $userType = (new User)->getMorphClass();

        // Direct (per-user) grants; Spatie's users() relation cannot be used with withCount.
        $base = Permission::query()
            ->select('permissions.*')
            ->addSelect(['users_count' => DB::table($directGrants)->selectRaw('count(*)')->whereColumn('permission_id', 'permissions.id')->where('model_type', $userType)]);

        $query = QueryBuilder::for($base, new Request(array_filter(['filter' => $filters, 'sort' => $sort])))
            ->allowedFilters([
                AllowedFilter::callback('search', fn ($query, $value) => $query->whereLike('permissions.name', '%'.trim((string) $value).'%')),
                // Older filter[name] links. A dotted column would be read as a relation, so filter explicitly.
                AllowedFilter::callback('name', fn ($query, $value) => $query->whereLike('permissions.name', '%'.trim((string) $value).'%')),
                AllowedFilter::callback('status', fn ($query, $value) => match ($value) {
                    'active' => $query->where('permissions.is_active', true),
                    'inactive' => $query->where('permissions.is_active', false),
                    default => null,
                }),
                // Module = the product module the permission belongs to (see PermissionCatalog).
                AllowedFilter::callback('module', function ($query, $value): void {
                    $names = Permission::pluck('name')->filter(fn (string $name) => PermissionCatalog::moduleKey($name) === $value)->values();
                    $query->whereIn('permissions.name', $names);
                }),
                AllowedFilter::callback('role_id', fn ($query, $value) => $query->whereHas('roles', fn ($q) => $q->where('id', $value))),
                AllowedFilter::callback('usage', fn ($query, $value) => $value === 'orphan'
                    ? $query->whereNotIn('permissions.id', DB::table($roleGrants)->select('permission_id'))->whereNotIn('permissions.id', DB::table($directGrants)->select('permission_id'))
                    : null),
                AllowedFilter::callback('direct', fn ($query, $value) => match ($value) {
                    'some' => $query->whereIn('permissions.id', DB::table($directGrants)->select('permission_id')->where('model_type', $userType)),
                    'none' => $query->whereNotIn('permissions.id', DB::table($directGrants)->select('permission_id')->where('model_type', $userType)),
                    default => null,
                }),
                AllowedFilter::callback('created_at', fn ($query, $value) => self::isDate($value) ? $query->whereDate('permissions.created_at', $value) : null),
                AllowedFilter::callback('created_from', fn ($query, $value) => self::isDate($value) ? $query->whereDate('permissions.created_at', '>=', $value) : null),
                AllowedFilter::callback('created_to', fn ($query, $value) => self::isDate($value) ? $query->whereDate('permissions.created_at', '<=', $value) : null),
            ]);

        if ($sort !== null) {
            $query->allowedSorts(self::SORTS)->defaultSort('name');
            $query->getEloquentBuilder()->orderBy('permissions.name');
        }

        return $query;
    }

    private static function isDate(mixed $value): bool
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 && strtotime($value) !== false;
    }

    // Show the form for editing the specified permission
    public function edit(Permission $permission)
    {
        return view('permissions.edit', compact('permission'));
    }

    // Update the specified permission in storage
    public function update(Request $request, Permission $permission)
    {
        // Validate the request
        $request->validate([
            'name' => 'required|string|max:255|unique:permissions,name,'.$permission->id,
        ]);

        // Update the permission
        $permission->update([
            'name' => $request->name,
            'guard_name' => 'web',
        ]);

        // Redirect with success message
        return redirect()->route('permissions.index')->with('success', "The permission has been renamed to “{$permission->name}”.");
    }

    /** Permissions the user module itself depends on; they are never deactivated. */
    public const CRITICAL = ['view users', 'edit users', 'create users', 'view roles', 'edit roles', 'view permissions', 'edit permissions', 'assign permissions'];

    /**
     * Permissions are never deleted. A permission can be deactivated only while no role contains it and no
     * user holds it directly, so no one loses access; an inactive permission is no longer offered on the
     * role and user forms. Activating is always allowed.
     */
    public function toggleActive(Permission $permission)
    {
        if ($permission->is_active) {
            if (in_array($permission->name, self::CRITICAL, true)) {
                return back()->with('error', "“{$permission->name}” is required by the user module and cannot be deactivated.");
            }

            $roles = $permission->roles()->count();
            $users = DB::table(config('permission.table_names.model_has_permissions'))->where('permission_id', $permission->id)->count();

            if ($roles > 0 || $users > 0) {
                return back()->with('error', "“{$permission->name}” is in use ({$roles} role(s), {$users} user(s) directly). Remove it from them before deactivating it.");
            }
        }

        $permission->is_active = ! $permission->is_active;
        $permission->save();

        return back()->with('success', $permission->is_active
            ? "The permission “{$permission->name}” has been activated."
            : "The permission “{$permission->name}” has been deactivated. It can no longer be given to roles or users until it is activated again.");
    }
}
