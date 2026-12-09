<?php

namespace App\Support;

use App\Models\AccountOpeningRequest;
use App\Models\Aksic;
use App\Models\AksicClaim;
use App\Models\FileManagementSystem;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\Schema;

/**
 * Every module page, grouped by task, for the Apple menu layout on /workspace (<x-menu-apple>), as on /reports and
 * /settings. A page shows only when the user holds a permission its controller accepts; its count is read only then,
 * and follows the same office rules as the module.
 */
final class WorkspaceMenu
{
    /**
     * The module pages a user can open, as the categories of the Apple menu layout.
     *
     * @return list<array{key: string, name: string, blurb: string, color: string, icon: string, items: list<array{id: string, label: string, description: string, url: string, icon: string, count: int|null, search: string}>}>
     */
    public static function categoriesFor(?User $user): array
    {
        if (! $user) {
            return [];
        }

        $categories = [];
        foreach (self::definitions($user) as $key => $category) {
            $items = [];
            foreach ($category['items'] as $id => $item) {
                if (! $user->canAny($item['permissions'])) {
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
     * Every permission that opens at least one Workspace page: the top bar shows the Workspace link to holders of any.
     *
     * @return list<string>
     */
    public static function permissions(): array
    {
        return collect(self::definitions())
            ->flatMap(fn (array $category): array => array_merge(...array_column($category['items'], 'permissions')))
            ->unique()
            ->values()
            ->all();
    }

    /**
     * The counts close over $user and run only from categoriesFor(), for a page the user may open.
     *
     * @return array<string, array{name: string, blurb: string, color: string, icon: string, items: array<string, array{label: string, description: string, route: string, permissions: list<string>, icon: string, count: Closure|null}>}>
     */
    private static function definitions(?User $user = null): array
    {
        return [
            'account-opening' => [
                'name' => 'Account opening', 'blurb' => 'Individual and entity requests, from the branch to core banking.', 'color' => '#0071e3', 'icon' => 'users',
                'items' => [
                    'account-openings.index' => ['label' => 'All requests', 'description' => 'Every request you may see, with its stage and status.', 'route' => 'account-openings.index', 'permissions' => ['view account openings'], 'icon' => 'doc', 'count' => fn (): int => AccountOpeningRequest::visibleTo($user)->count()],
                    'account-openings.create' => ['label' => 'New request', 'description' => 'Start a new or an old (paper) account opening form.', 'route' => 'account-openings.create', 'permissions' => ['make account openings'], 'icon' => 'sparkle', 'count' => null],
                    'account-openings.inbox' => ['label' => 'My work', 'description' => 'Requests waiting on you, observations and returns.', 'route' => 'account-openings.inbox', 'permissions' => ['view account openings'], 'icon' => 'clock', 'count' => null],
                    'account-openings.reviews.inbox' => ['label' => 'Review referrals', 'description' => 'Requests sent to you for review, with field comments.', 'route' => 'account-openings.reviews.inbox', 'permissions' => ['forward account openings', 'comment account openings'], 'icon' => 'shield', 'count' => null],
                    'account-openings.desk.board' => ['label' => 'Operations desk', 'description' => 'Assign requests and push approved forms to core banking.', 'route' => 'account-openings.desk.board', 'permissions' => ['manage account opening desk'], 'icon' => 'bank', 'count' => null],
                    'account-openings.analytics' => ['label' => 'Analytics', 'description' => 'Requests by branch, stage, product and turnaround.', 'route' => 'account-openings.analytics', 'permissions' => ['view account openings'], 'icon' => 'chart', 'count' => null],
                ],
            ],
            'aksic' => [
                'name' => 'AKSIC loans', 'blurb' => 'Youth loan cases, mark-up claims, budget and rules.', 'color' => '#30b0c7', 'icon' => 'cash',
                'items' => [
                    'aksic.index' => ['label' => 'Loan cases', 'description' => 'Youth loan applications and repayment schedules.', 'route' => 'aksic.index', 'permissions' => ['view aksics'], 'icon' => 'doc', 'count' => fn (): int => OfficeAccess::scope(Aksic::query(), $user)->count()],
                    'aksic-claims.index' => ['label' => 'Mark-up claims', 'description' => 'Lodge and track mark-up claims.', 'route' => 'aksic-claims.index', 'permissions' => ['view aksic claims'], 'icon' => 'cash', 'count' => fn (): ?int => self::aksicClaimCount($user)],
                    'aksic-budgets.index' => ['label' => 'Mark-up budget', 'description' => 'Allocation sheet, its versions and revisions.', 'route' => 'aksic-budgets.index', 'permissions' => ['view aksic budget'], 'icon' => 'percent', 'count' => null],
                    'aksic-rules.index' => ['label' => 'Loan rules', 'description' => 'Limits and beneficiaries by district and category.', 'route' => 'aksic-rules.index', 'permissions' => ['view aksic rules'], 'icon' => 'scale', 'count' => null],
                    'aksic.help' => ['label' => 'AKSIC guide', 'description' => 'How to work a loan case, step by step (Urdu).', 'route' => 'aksic.help', 'permissions' => ['view aksics'], 'icon' => 'help', 'count' => null],
                ],
            ],
            'files' => [
                'name' => 'File management', 'blurb' => 'Scanned documents, archive boxes and transfers.', 'color' => '#ff9500', 'icon' => 'box',
                'items' => [
                    'file-management-systems.index' => ['label' => 'Files', 'description' => 'Scanned documents with their pages, status and transfers.', 'route' => 'file-management-systems.index', 'permissions' => ['view file management systems'], 'icon' => 'doc', 'count' => fn (): int => FileManagementSystem::visibleTo($user)->count()],
                    'file-management-systems.create' => ['label' => 'New file', 'description' => 'Scan and register a new document file.', 'route' => 'file-management-systems.create', 'permissions' => ['create file management systems'], 'icon' => 'sparkle', 'count' => null],
                    'file-management-systems.boxes' => ['label' => 'Archive boxes', 'description' => 'Boxes and the files archived in them.', 'route' => 'file-management-systems.boxes', 'permissions' => ['manage boxes'], 'icon' => 'box', 'count' => null],
                ],
            ],
        ];
    }

    /**
     * Claims of the cases the user may see; null before the claims table is migrated.
     */
    private static function aksicClaimCount(User $user): ?int
    {
        if (! Schema::hasTable('aksic_claims')) {
            return null;
        }

        return OfficeAccess::seesAll($user)
            ? AksicClaim::query()->count()
            : AksicClaim::query()->whereHas('items', fn ($items) => OfficeAccess::scope($items, $user))->count();
    }
}
