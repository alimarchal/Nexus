<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\DashboardService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Settings > Dashboard order: which dashboard tab comes first, second and third for everyone.
 * A user still sees only the dashboards they have access to, in this order.
 */
class DashboardOrderSettingsController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [new Middleware('permission:manage dashboard order')];
    }

    public function show(): View
    {
        return view('settings.dashboard-order', [
            'order' => DashboardService::sectionOrder(),
            'labels' => collect(DashboardService::SECTION_PAGES)->map(fn (array $page): string => str_replace(' dashboard', '', $page[1]))->all(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $keys = array_keys(DashboardService::SECTION_PERMISSIONS);
        $data = $request->validate([
            'order' => ['required', 'array', 'size:'.count($keys)],
            'order.*' => ['required', 'distinct', Rule::in($keys)],
        ]);

        DashboardService::saveSectionOrder(array_values($data['order']), $request->user());

        return to_route('settings.dashboard-order.show')->with('success', 'Dashboard order saved.');
    }
}
