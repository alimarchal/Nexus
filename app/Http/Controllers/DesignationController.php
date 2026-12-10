<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Designation;
use App\Support\ListPerPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

/**
 * Settings > Designations: job titles shown with a person's name on every audit entry. Same list pattern as
 * the User module (Active / Inactive tabs, Spatie query-builder filters, sort, compact table). A designation held by a user is
 * deactivated, not deleted; an unused one may be deleted.
 */
class DesignationController extends Controller implements HasMiddleware
{
    /** Sortable columns on the list. */
    public const SORTS = ['name', 'users_count', 'created_at'];

    public static function middleware(): array
    {
        return [new Middleware('permission:manage designations')];
    }

    /**
     * Spatie query-builder filters (search, held by, added from / to and the Active / Inactive tab), sortable
     * columns and rows-per-page (10 by default, 50, 100 or all).
     */
    public function index(Request $request): View
    {
        $filters = array_filter((array) $request->input('filter', []), fn ($value) => $value !== null && $value !== '');
        $sort = in_array(ltrim((string) $request->query('sort', 'name'), '-'), self::SORTS, true) ? (string) $request->query('sort', 'name') : 'name';
        $perPage = ListPerPage::resolve($request);

        // Tab counts follow every filter except the tab itself.
        $counted = $this->listQuery(Arr::except($filters, ['status']))->getEloquentBuilder();
        $statusCounts = [
            'active' => (clone $counted)->where('is_active', true)->count(),
            'inactive' => (clone $counted)->where('is_active', false)->count(),
        ];

        return view('settings.designations.index', [
            'designations' => ListPerPage::paginate($this->listQuery($filters, $sort)->withCount('users'), $perPage)->withQueryString(),
            'filters' => $filters,
            'sort' => $sort,
            'perPage' => $perPage,
            'statusCounts' => $statusCounts,
        ]);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function listQuery(array $filters, ?string $sort = null): QueryBuilder
    {
        $query = QueryBuilder::for(Designation::query(), new Request(array_filter(['filter' => $filters, 'sort' => $sort])))
            ->allowedFilters([
                AllowedFilter::callback('search', fn ($query, $value) => $query->whereLike('name', '%'.trim((string) $value).'%')),
                AllowedFilter::callback('status', fn ($query, $value) => match ($value) {
                    'active' => $query->where('is_active', true),
                    'inactive' => $query->where('is_active', false),
                    default => null,
                }),
                AllowedFilter::callback('users', fn ($query, $value) => match ($value) {
                    'none' => $query->doesntHave('users'),
                    'some' => $query->has('users'),
                    default => null,
                }),
                AllowedFilter::callback('created_from', fn ($query, $value) => self::isDate($value) ? $query->whereDate('created_at', '>=', $value) : null),
                AllowedFilter::callback('created_to', fn ($query, $value) => self::isDate($value) ? $query->whereDate('created_at', '<=', $value) : null),
            ]);

        if ($sort !== null) {
            $query->allowedSorts(self::SORTS)->defaultSort('name');
            $query->getEloquentBuilder()->orderBy('id');
        }

        return $query;
    }

    private static function isDate(mixed $value): bool
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 && strtotime($value) !== false;
    }

    public function create(): View
    {
        return view('settings.designations.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $designation = Designation::query()->create($this->data($request));

        return redirect()->route('settings.designations.index')->with('success', "The designation “{$designation->name}” has been added.");
    }

    public function edit(Designation $designation): View
    {
        return view('settings.designations.edit', ['designation' => $designation->loadCount('users')]);
    }

    public function update(Request $request, Designation $designation): RedirectResponse
    {
        $designation->update($this->data($request, $designation));

        return redirect()->route('settings.designations.index')->with('success', "Changes to “{$designation->name}” have been saved.");
    }

    /**
     * Deactivated designations stay on existing users and audit entries but are no longer offered for new ones.
     */
    public function toggleActive(Designation $designation): RedirectResponse
    {
        $designation->update(['is_active' => ! $designation->is_active]);

        return back()->with('success', $designation->is_active
            ? "“{$designation->name}” has been activated and can be assigned to users."
            : "“{$designation->name}” has been deactivated. Users who hold it keep it, but it can no longer be assigned.");
    }

    public function destroy(Designation $designation): RedirectResponse
    {
        if ($designation->users()->exists()) {
            return back()->with('error', "“{$designation->name}” is assigned to users and cannot be deleted. Deactivate it instead.");
        }

        $designation->delete();

        return redirect()->route('settings.designations.index')->with('success', "The designation “{$designation->name}” has been deleted.");
    }

    /**
     * @return array{name: string, is_active: bool}
     */
    private function data(Request $request, ?Designation $designation = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('designations', 'name')->ignore($designation?->id)],
            'is_active' => ['nullable', 'boolean'],
        ]);

        return ['name' => trim($data['name']), 'is_active' => (bool) ($data['is_active'] ?? false)];
    }
}
