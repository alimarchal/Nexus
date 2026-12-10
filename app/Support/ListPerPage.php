<?php

namespace App\Support;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Spatie\QueryBuilder\QueryBuilder;

/**
 * Rows-per-page for the settings lists (users, roles, permissions, managers, designations):
 * 10 by default, then 50, 100 or every row. Unknown values fall back to the default.
 */
final class ListPerPage
{
    /** @var array<int, string> */
    public const OPTIONS = ['10', '50', '100', 'all'];

    public const DEFAULT = '10';

    public static function resolve(Request $request): string
    {
        $value = (string) $request->query('per_page', self::DEFAULT);

        return in_array($value, self::OPTIONS, true) ? $value : self::DEFAULT;
    }

    public static function label(string $option): string
    {
        return $option === 'all' ? 'All' : $option;
    }

    /**
     * Paginate the list; "all" puts every matching row on one page.
     */
    public static function paginate(Builder|QueryBuilder $query, string $perPage): LengthAwarePaginator
    {
        if ($perPage !== 'all') {
            return $query->paginate((int) $perPage);
        }

        $builder = $query instanceof QueryBuilder ? $query->getEloquentBuilder() : $query;
        $total = (clone $builder)->toBase()->getCountForPagination();

        return $query->paginate(max($total, 1));
    }
}
