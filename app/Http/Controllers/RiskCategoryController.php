<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\RiskCategory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Settings > Risk categories: the categories the Regional Officer sets on a case (Low, Medium, High, and any the SBP
 * adds later). "Compliance suggested" is a hint to the desk, not a route. A category in use is deactivated, not deleted.
 */
class RiskCategoryController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [new Middleware('permission:manage account opening risk categories')];
    }

    public function index(): View
    {
        return view('settings.risk-categories.index', [
            'categories' => RiskCategory::query()->withCount('accountOpeningRequests')->orderBy('level')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $category = RiskCategory::query()->create($this->data($request));

        return back()->with('success', "Risk category {$category->name} added.");
    }

    public function update(Request $request, RiskCategory $riskCategory): RedirectResponse
    {
        $riskCategory->update($this->data($request, $riskCategory));

        return back()->with('success', "Risk category {$riskCategory->name} saved.");
    }

    public function destroy(RiskCategory $riskCategory): RedirectResponse
    {
        if ($riskCategory->accountOpeningRequests()->withoutGlobalScopes()->exists()) {
            return back()->with('error', "{$riskCategory->name} is set on account openings, so it cannot be deleted. Deactivate it instead: it stays on those cases and can no longer be chosen.");
        }

        $riskCategory->delete();

        return back()->with('success', "Risk category {$riskCategory->name} deleted.");
    }

    /**
     * @return array<string, mixed>
     */
    private function data(Request $request, ?RiskCategory $category = null): array
    {
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:30', 'regex:/^[A-Z0-9_]+$/', Rule::unique('risk_categories', 'code')->ignore($category?->id)],
            'name' => ['required', 'string', 'max:120'],
            'level' => ['required', 'integer', 'min:1', 'max:99'],
            'requires_compliance' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'note' => ['nullable', 'string', 'max:500'],
        ], ['code.regex' => 'The code is capital letters, digits and underscores (e.g. HIGH, PEP).']);

        return [...$data, 'requires_compliance' => (bool) ($data['requires_compliance'] ?? false), 'is_active' => (bool) ($data['is_active'] ?? false)];
    }
}
