<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Designation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Settings > Designations: job titles shown with a person's name on every audit entry. A designation held by a user
 * is deactivated, not deleted.
 */
class DesignationController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [new Middleware('permission:manage designations')];
    }

    public function index(): View
    {
        return view('settings.designations.index', [
            'designations' => Designation::query()->withCount('users')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $designation = Designation::query()->create($this->data($request));

        return back()->with('success', "Designation {$designation->name} added.");
    }

    public function update(Request $request, Designation $designation): RedirectResponse
    {
        $designation->update($this->data($request, $designation));

        return back()->with('success', "Designation {$designation->name} saved.");
    }

    public function destroy(Designation $designation): RedirectResponse
    {
        if ($designation->users()->exists()) {
            return back()->with('error', "{$designation->name} is held by users, so it cannot be deleted. Deactivate it instead.");
        }

        $designation->delete();

        return back()->with('success', "Designation {$designation->name} deleted.");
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
