<?php

namespace App\Http\Controllers;

use App\Models\AccountOpeningRequest;
use App\Models\AccountProduct;
use App\Models\CustomerCategory;
use App\Services\AccountOpeningAnalytics;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * Account opening analytics: two dashboards, one for the new (digital) form and one for the old (printed) form,
 * shown as tabs. The figures cover only the requests the user may see (own branch, own region or the whole bank).
 */
class AccountOpeningAnalyticsController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [new Middleware('role_or_permission:view account openings')];
    }

    public function __invoke(Request $request, AccountOpeningAnalytics $analytics, string $edition = AccountOpeningRequest::EDITION_NEW): View
    {
        $filters = collect((array) $request->input('filter', []))
            ->only(AccountOpeningAnalytics::FILTERS)
            ->filter(fn ($value) => $value !== null && $value !== '')
            ->map(fn ($value) => is_scalar($value) ? (string) $value : null)
            ->filter()
            ->all();

        validator($filters, [
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'status' => ['nullable', 'in:'.implode(',', array_keys(AccountOpeningAnalytics::STATUSES))],
            'aof_form_type' => ['nullable', 'in:'.AccountOpeningRequest::FORM_INDIVIDUAL.','.AccountOpeningRequest::FORM_ENTITY],
            'region_id' => ['nullable', 'integer', 'min:1'],
            'branch_id' => ['nullable', 'integer', 'min:1'],
            'maker_id' => ['nullable', 'integer', 'min:1'],
            'product_id' => ['nullable', 'uuid'],
            'category_id' => ['nullable', 'uuid'],
            'returned' => ['nullable', 'in:1'],
        ])->validate();

        $user = $request->user();

        return view('account-openings.analytics', [
            'edition' => $edition,
            'filters' => $filters,
            'data' => $analytics->build($user, $edition, $filters),
            'options' => $analytics->filterOptions($user) + [
                'products' => $edition === AccountOpeningRequest::EDITION_NEW ? AccountProduct::query()->orderBy('name')->get(['id', 'name']) : collect(),
                'categories' => $edition === AccountOpeningRequest::EDITION_NEW ? CustomerCategory::query()->orderBy('name')->get(['id', 'name']) : collect(),
            ],
            'counts' => [
                AccountOpeningRequest::EDITION_NEW => AccountOpeningRequest::query()->visibleTo($user)->where('form_edition', AccountOpeningRequest::EDITION_NEW)->count(),
                AccountOpeningRequest::EDITION_OLD => AccountOpeningRequest::query()->visibleTo($user)->where('form_edition', AccountOpeningRequest::EDITION_OLD)->count(),
            ],
        ]);
    }
}
