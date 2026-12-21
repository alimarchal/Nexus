<?php

namespace App\Support;

use App\Models\Branch;
use App\Models\BranchTarget;
use App\Models\Category;
use App\Models\Designation;
use App\Models\District;
use App\Models\FileCategory;
use App\Models\Holiday;
use App\Models\Manager;
use App\Models\Region;
use App\Models\RiskCategory;
use App\Models\Role;
use App\Models\User;
use Closure;
use Spatie\Permission\Models\Permission;

/**
 * Every settings page, grouped by task, for the Apple menu layout on /settings (<x-menu-apple>), as on /reports.
 * A page shows only when the user holds the permission its controller asks for; its count is read only then.
 */
final class SettingsMenu
{
    /**
     * The settings pages a user can open, as the categories of the Apple menu layout.
     *
     * @return list<array{key: string, name: string, blurb: string, color: string, icon: string, items: list<array{id: string, label: string, description: string, url: string, icon: string, count: int|null, search: string}>}>
     */
    public static function categoriesFor(?User $user): array
    {
        if (! $user) {
            return [];
        }

        $categories = [];
        foreach (self::definitions() as $key => $category) {
            $items = [];
            foreach ($category['items'] as $id => $item) {
                if (! $user->can($item['permission'])) {
                    continue;
                }
                $items[] = [
                    'id' => $id,
                    'label' => $item['label'],
                    'description' => $item['description'],
                    'url' => route($item['route']),
                    'icon' => $item['icon'],
                    'count' => $item['count'] instanceof Closure ? ($item['count'])() : null,
                    'search' => strtolower($item['label'].' '.$item['description'].' '.$category['name']),
                ];
            }
            if ($items !== []) {
                $categories[] = ['key' => $key, 'name' => $category['name'], 'blurb' => $category['blurb'], 'color' => $category['color'], 'icon' => $category['icon'], 'items' => $items];
            }
        }

        return $categories;
    }

    /**
     * @return array<string, array{name: string, blurb: string, color: string, icon: string, items: array<string, array{label: string, description: string, route: string, permission: string, icon: string, count: Closure|null}>}>
     */
    private static function definitions(): array
    {
        return [
            'people' => [
                'name' => 'Users & access', 'blurb' => 'Who can sign in, their roles, permissions and job titles.', 'color' => '#007aff', 'icon' => 'users',
                'items' => [
                    'users' => ['label' => 'Users', 'description' => 'Accounts, branches and roles of everyone who signs in.', 'route' => 'users.index', 'permission' => 'view users', 'icon' => 'users', 'count' => fn (): int => User::count()],
                    'roles' => ['label' => 'Roles', 'description' => 'Groups of permissions given to users.', 'route' => 'roles.index', 'permission' => 'view roles', 'icon' => 'shield', 'count' => fn (): int => Role::count()],
                    'permissions' => ['label' => 'Permissions', 'description' => 'Each action a role may be allowed.', 'route' => 'permissions.index', 'permission' => 'view permissions', 'icon' => 'key', 'count' => fn (): int => Permission::count()],
                    'managers' => ['label' => 'Managers', 'description' => 'Branch and regional managers.', 'route' => 'managers.index', 'permission' => 'view managers', 'icon' => 'users', 'count' => fn (): int => Manager::count()],
                    'designations' => ['label' => 'Designations', 'description' => 'Job titles shown on the audit trail.', 'route' => 'settings.designations.index', 'permission' => 'manage designations', 'icon' => 'tag', 'count' => fn (): int => Designation::count()],
                ],
            ],
            'network' => [
                'name' => 'Branch network', 'blurb' => 'Regions, districts, branches and their targets.', 'color' => '#34c759', 'icon' => 'building',
                'items' => [
                    'branch-overview' => ['label' => 'Network overview', 'description' => 'Regions, districts and branch counts on one page.', 'route' => 'settings.branchsetting', 'permission' => 'view branches', 'icon' => 'chart', 'count' => null],
                    'regions' => ['label' => 'Regions', 'description' => 'Regional offices.', 'route' => 'regions.index', 'permission' => 'view regions', 'icon' => 'building', 'count' => fn (): int => Region::count()],
                    'districts' => ['label' => 'Districts', 'description' => 'Districts grouped under regions.', 'route' => 'districts.index', 'permission' => 'view regions', 'icon' => 'building', 'count' => fn (): int => District::count()],
                    'branches' => ['label' => 'Branches', 'description' => 'Service outlets, codes and addresses.', 'route' => 'branches.index', 'permission' => 'view branches', 'icon' => 'store', 'count' => fn (): int => Branch::count()],
                    'branch-targets' => ['label' => 'Branch targets', 'description' => 'Yearly targets set for each branch.', 'route' => 'branch-targets.index', 'permission' => 'view branches', 'icon' => 'trend', 'count' => fn (): int => BranchTarget::count()],
                ],
            ],
            'account-opening' => [
                'name' => 'Account opening', 'blurb' => 'Forms, approval route, risk categories and the core banking link.', 'color' => '#ff9500', 'icon' => 'doc',
                'items' => [
                    'account-opening-forms' => ['label' => 'Account opening forms', 'description' => 'Turn the new and old forms on or off.', 'route' => 'settings.account-opening-forms.show', 'permission' => 'manage account opening workflows', 'icon' => 'doc', 'count' => null],
                    'workflows' => ['label' => 'Workflows', 'description' => 'Stages and steps an account opening request goes through.', 'route' => 'settings.workflows.index', 'permission' => 'manage account opening workflows', 'icon' => 'scale', 'count' => null],
                    'risk-categories' => ['label' => 'Risk categories', 'description' => 'Low, medium, high and SBP categories.', 'route' => 'settings.risk-categories.index', 'permission' => 'manage account opening risk categories', 'icon' => 'shield', 'count' => fn (): int => RiskCategory::count()],
                    'holidays' => ['label' => 'Holidays', 'description' => 'Bank holidays the turnaround (TAT) does not count.', 'route' => 'settings.holidays.index', 'permission' => 'manage holidays', 'icon' => 'calendar', 'count' => fn (): int => Holiday::query()->whereYear('date', now()->year)->count()],
                    'core-banking' => ['label' => 'Core banking', 'description' => 'API endpoints, tokens and the sandbox for the new and old systems.', 'route' => 'settings.core-banking.show', 'permission' => 'manage account opening core banking settings', 'icon' => 'bank', 'count' => null],
                ],
            ],
            'records' => [
                'name' => 'Records & system', 'blurb' => 'Categories, file categories and database backups.', 'color' => '#8e8e93', 'icon' => 'cube',
                'items' => [
                    'categories' => ['label' => 'Categories', 'description' => 'Categories used across the modules.', 'route' => 'categories.index', 'permission' => 'view categories', 'icon' => 'tag', 'count' => fn (): int => Category::count()],
                    'file-categories' => ['label' => 'File categories', 'description' => 'Categories for files in the File Management System.', 'route' => 'file-categories.index', 'permission' => 'view file categories', 'icon' => 'box', 'count' => fn (): int => FileCategory::count()],
                    'dashboard-order' => ['label' => 'Dashboard order', 'description' => 'Which dashboard tab opens first, second and third.', 'route' => 'settings.dashboard-order.show', 'permission' => 'manage dashboard order', 'icon' => 'cube', 'count' => null],
                    'database' => ['label' => 'Database', 'description' => 'Export a backup and migrate.', 'route' => 'settings.database.index', 'permission' => 'export database backups', 'icon' => 'cube', 'count' => null],
                ],
            ],
        ];
    }
}
