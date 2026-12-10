<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreManagerRequest;
use App\Http\Requests\UpdateManagerRequest;
use App\Models\Division;
use App\Models\Manager;
use App\Models\User;
use App\Support\ListPerPage;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\AllowedSort;
use Spatie\QueryBuilder\QueryBuilder;

class ManagerController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('role_or_permission:view managers', only: ['index', 'show']),
            new Middleware('role_or_permission:create managers', only: ['create', 'store']),
            new Middleware('role_or_permission:edit managers', only: ['edit', 'update']),
            new Middleware('role_or_permission:delete managers', only: ['destroy']),
        ];
    }

    /** Sortable columns: query value => column. */
    public const SORTS = ['division' => 'divisions.name', 'manager' => 'users.name', 'title' => 'managers.title', 'created_at' => 'managers.created_at'];

    /**
     * Division managers: Spatie query-builder filters (search, division, assigned by, manager status, assigned
     * from / to), sortable columns and rows-per-page (10 by default, 50, 100 or all).
     */
    public function index(Request $request)
    {
        $filters = array_filter((array) $request->input('filter', []), fn ($value) => $value !== null && $value !== '');
        $sort = array_key_exists(ltrim((string) $request->query('sort', 'division'), '-'), self::SORTS) ? (string) $request->query('sort', 'division') : 'division';
        $perPage = ListPerPage::resolve($request);

        $base = Manager::query()
            ->select('managers.*')
            ->leftJoin('divisions', 'divisions.id', '=', 'managers.division_id')
            ->leftJoin('users', 'users.id', '=', 'managers.manager_user_id')
            ->with(['createdBy', 'division', 'managerUser']);

        $query = QueryBuilder::for($base, new Request(['filter' => $filters, 'sort' => $sort]))
            ->allowedFilters([
                AllowedFilter::callback('search', fn ($query, $term) => $query->where(fn ($inner) => $inner
                    ->whereLike('users.name', "%{$term}%")
                    ->orWhereLike('users.email', "%{$term}%")
                    ->orWhereLike('managers.title', "%{$term}%")
                    ->orWhereLike('divisions.name', "%{$term}%"))),
                AllowedFilter::callback('division_id', fn ($query, $value) => $query->where('managers.division_id', $value)),
                AllowedFilter::callback('title', fn ($query, $value) => $query->whereLike('managers.title', '%'.trim((string) $value).'%')),
                AllowedFilter::callback('created_by_user_id', fn ($query, $value) => $query->where('managers.created_by_user_id', $value)),
                AllowedFilter::callback('manager_status', fn ($query, $value) => in_array($value, ['Yes', 'No'], true) ? $query->where('users.is_active', $value) : null),
                AllowedFilter::callback('created_at', fn ($query, $value) => self::isDate($value) ? $query->whereDate('managers.created_at', $value) : null),
                AllowedFilter::callback('created_from', fn ($query, $value) => self::isDate($value) ? $query->whereDate('managers.created_at', '>=', $value) : null),
                AllowedFilter::callback('created_to', fn ($query, $value) => self::isDate($value) ? $query->whereDate('managers.created_at', '<=', $value) : null),
            ])
            ->allowedSorts(collect(self::SORTS)->map(fn (string $column, string $name) => AllowedSort::field($name, $column))->values()->all())
            ->defaultSort('division');
        $query->getEloquentBuilder()->orderBy('managers.id');

        return view('managers.index', [
            'managers' => ListPerPage::paginate($query, $perPage)->withQueryString(),
            'divisions' => Division::orderBy('name')->get(['id', 'name', 'short_name']),
            'users' => User::orderBy('name')->get(['id', 'name']),
            'filters' => $filters,
            'sort' => $sort,
            'perPage' => $perPage,
        ]);
    }

    private static function isDate(mixed $value): bool
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 && strtotime($value) !== false;
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return view('managers.create', [
            'users' => User::where('is_active', 'Yes')->orderBy('name')->get(['id', 'name', 'email']),
            'divisions' => Division::orderBy('name')->get(['id', 'name', 'short_name']),
        ]);
    }

    public function edit(Manager $manager)
    {
        return view('managers.edit', [
            'manager' => $manager,
            // Keep the current manager in the list even if their account is suspended.
            'users' => User::where(fn ($q) => $q->where('is_active', 'Yes')->orWhere('id', $manager->manager_user_id))->orderBy('name')->get(['id', 'name', 'email']),
            'divisions' => Division::orderBy('name')->get(['id', 'name', 'short_name']),
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreManagerRequest $request)
    {
        $validatedData = $request->validated();
        $validatedData['created_by_user_id'] = auth()->id();
        $validatedData['updated_by'] = auth()->id();

        $manager = Manager::create($validatedData)->load(['division', 'managerUser']);

        return redirect()->route('managers.index')->with('success', "{$manager->managerUser?->name} has been assigned as manager of {$manager->division?->name}.");
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateManagerRequest $request, Manager $manager)
    {
        $validatedData = $request->validated();
        $validatedData['updated_by'] = auth()->id();

        $manager->update($validatedData);

        return redirect()->route('managers.index')->with('success', "The manager assignment for {$manager->fresh('division')->division?->name} has been updated.");
    }

    /**
     * Display the specified resource.
     */
    public function show(Manager $manager)
    {
        return redirect()->route('managers.edit', $manager);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Manager $manager)
    {
        $manager->load(['division', 'managerUser']);
        $manager->delete();

        return redirect()->route('managers.index')->with('success', "{$manager->managerUser?->name} has been removed as manager of {$manager->division?->name}.");
    }
}
