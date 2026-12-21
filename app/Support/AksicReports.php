<?php

namespace App\Support;

use App\Models\User;

/**
 * Every AKSIC report, each with its own route (reports/aksic/{key}), its own
 * permission, and its card on the AKSIC reports hub. The route file, the hub,
 * the controllers and the permission migration all read this one list.
 */
final class AksicReports
{
    public const GROUPS = [
        'programme' => ['title' => 'Programme status', 'hint' => 'Cases sanctioned and disbursed by region, district and branch.'],
        'markup' => ['title' => 'Mark-up quota & utilisation', 'hint' => 'Budget quotas against mark-up used by disbursed and pipeline cases.'],
        'principal' => ['title' => 'Principal (lending) & consent', 'hint' => 'Lending quota against principal used, and cases awaiting consent.'],
        'cases' => ['title' => 'Cases & rules', 'hint' => 'District rules, beneficiary limits and loans.'],
        'ledger' => ['title' => 'Repayments & claims', 'hint' => 'Instalments due, overdue amounts and claim reconciliation.'],
    ];

    /**
     * key => definition. `number` is the report's place in the mark-up pack;
     * `filters` lists the mark-up filters that apply to it.
     *
     * @var array<string, array{group: string, programme?: bool, title: string, description: string, permission: string, icon: string, number?: int, partial?: int, measure?: string, filters?: array<int, string>, ledger?: string}>
     */
    public const REPORTS = [
        'programme-status' => [
            'group' => 'programme', 'programme' => true,
            'title' => 'Programme status',
            'description' => 'Sanctioned, disbursed and not yet disbursed cases and amounts, by region, district and branch.',
            'permission' => 'view aksic programme status report',
            'icon' => 'sum',
        ],
        'quota-utilisation' => [
            'group' => 'markup', 'number' => 1,
            'title' => 'Quota utilisation by region & district',
            'description' => 'Each district\'s quota, mark-up used, remaining and utilisation %.',
            'permission' => 'view aksic quota utilisation report',
            'icon' => 'map',
            'filters' => ['region', 'district', 'branch', 'category', 'nature'],
        ],
        'category-utilisation' => [
            'group' => 'markup', 'number' => 2,
            'title' => 'Quota vs utilisation by category',
            'description' => 'Male, female, disabled and transgender for every district, region and AJ&K.',
            'permission' => 'view aksic category utilisation report',
            'icon' => 'users',
            'filters' => ['region', 'district', 'branch', 'category', 'nature'],
        ],
        'fresh-existing' => [
            'group' => 'markup', 'number' => 3,
            'title' => 'Fresh vs existing business',
            'description' => 'The MOU 75 / 25 split for male and female quotas.',
            'permission' => 'view aksic fresh existing report',
            'icon' => 'split',
            'filters' => ['region', 'district', 'branch'],
        ],
        'disabled-transgender' => [
            'group' => 'markup', 'number' => 4,
            'title' => 'Disabled & transgender',
            'description' => 'The 2% + 2% quotas by district, without the 75 / 25 split.',
            'permission' => 'view aksic disabled transgender report',
            'icon' => 'heart',
            'filters' => ['region', 'district', 'branch', 'nature'],
        ],
        'grand-total' => [
            'group' => 'markup', 'number' => 5,
            'title' => 'Grand total by category',
            'description' => 'AJ&K quota, utilised and utilisation % per category.',
            'permission' => 'view aksic grand total report',
            'icon' => 'sum',
            'filters' => ['region', 'district', 'branch', 'category', 'nature'],
        ],
        'undisbursed-summary' => [
            'group' => 'markup', 'number' => 6,
            'title' => 'Undisbursed & rate of return',
            'description' => 'Sanctioned but not disbursed, principal used and average rate of return.',
            'permission' => 'view aksic undisbursed summary report',
            'icon' => 'clock',
            'filters' => ['region', 'district', 'branch', 'category', 'nature'],
        ],
        'principal-utilisation' => [
            'group' => 'principal', 'number' => 7, 'partial' => 1, 'measure' => 'principal',
            'title' => 'Principal: quota utilisation by region & district',
            'description' => 'Lending quota, principal used and utilisation % for each district.',
            'permission' => 'view aksic principal utilisation report',
            'icon' => 'map',
            'filters' => ['region', 'district', 'branch', 'category', 'nature'],
        ],
        'principal-category' => [
            'group' => 'principal', 'number' => 8, 'partial' => 2, 'measure' => 'principal',
            'title' => 'Principal: quota vs utilisation by category',
            'description' => 'Lending quota and principal used by category for every district, region and AJ&K.',
            'permission' => 'view aksic principal category report',
            'icon' => 'users',
            'filters' => ['region', 'district', 'branch', 'category', 'nature'],
        ],
        'principal-fresh-existing' => [
            'group' => 'principal', 'number' => 9, 'partial' => 3, 'measure' => 'principal',
            'title' => 'Principal: fresh vs existing business',
            'description' => 'The MOU 75 / 25 split of the lending quota for male and female.',
            'permission' => 'view aksic principal fresh existing report',
            'icon' => 'split',
            'filters' => ['region', 'district', 'branch'],
        ],
        'consent-awaited' => [
            'group' => 'principal', 'number' => 10, 'partial' => 10,
            'title' => 'Consent-awaited cases',
            'description' => 'Cases still waiting for consent that are counted in the quota utilisation.',
            'permission' => 'view aksic consent awaited report',
            'icon' => 'clock',
            'filters' => ['region', 'district', 'branch'],
        ],
        'rules-loans' => [
            'group' => 'cases',
            'title' => 'Rules & loans',
            'description' => 'District rules, beneficiary limits and loans per district.',
            'permission' => 'view aksic rules report',
            'icon' => 'rules',
        ],
        'upcoming-schedule' => [
            'group' => 'ledger', 'ledger' => 'upcoming',
            'title' => 'Upcoming schedule',
            'description' => 'Instalments falling due in a date range.',
            'permission' => 'view aksic upcoming schedule report',
            'icon' => 'calendar',
        ],
        'overdue' => [
            'group' => 'ledger', 'ledger' => 'overdue',
            'title' => 'Overdue',
            'description' => 'Principal past due and mark-up not yet claimed.',
            'permission' => 'view aksic overdue report',
            'icon' => 'alert',
        ],
        'claim-reconciliation' => [
            'group' => 'ledger', 'ledger' => 'reconciliation',
            'title' => 'Claim reconciliation',
            'description' => 'Claimed against received mark-up, per claim and per case.',
            'permission' => 'view aksic claim reconciliation report',
            'icon' => 'check',
        ],
    ];

    /**
     * @return array<string, mixed>|null
     */
    public static function find(string $key): ?array
    {
        return self::REPORTS[$key] ?? null;
    }

    /**
     * Route name of a report.
     */
    public static function route(string $key): string
    {
        return 'reports.aksic.'.$key;
    }

    /**
     * Report key for a mark-up pack number (1-6).
     */
    public static function keyForNumber(int $number): ?string
    {
        foreach (self::REPORTS as $key => $report) {
            if (($report['number'] ?? null) === $number) {
                return $key;
            }
        }

        return null;
    }

    /**
     * Report key for a ledger report (upcoming / overdue / reconciliation).
     */
    public static function keyForLedger(string $ledger): ?string
    {
        foreach (self::REPORTS as $key => $report) {
            if (($report['ledger'] ?? null) === $ledger) {
                return $key;
            }
        }

        return null;
    }

    /**
     * @return array<int, string>
     */
    public static function permissions(): array
    {
        return array_values(array_column(self::REPORTS, 'permission'));
    }

    /**
     * Reports the user may open, keyed like REPORTS.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function visibleTo(?User $user): array
    {
        if (! $user) {
            return [];
        }

        return array_filter(self::REPORTS, fn (array $report): bool => $user->can($report['permission']));
    }

    /**
     * The reports a user can open, as the categories of the Apple menu layout (<x-menu-apple>).
     *
     * @return list<array{key: string, name: string, blurb: string, color: string, icon: string, items: list<array<string, mixed>>}>
     */
    public static function menuCategoriesFor(?User $user): array
    {
        $visible = self::visibleTo($user);
        $colors = ['programme' => '#34c759', 'markup' => '#5856d6', 'cases' => '#30b0c7', 'ledger' => '#ff9500'];
        $categoryIcons = ['programme' => 'chart', 'markup' => 'chart', 'cases' => 'doc', 'ledger' => 'cash'];
        $icons = ['map' => 'building', 'users' => 'users', 'split' => 'scale', 'heart' => 'sparkle', 'sum' => 'cash', 'clock' => 'clock', 'rules' => 'doc', 'calendar' => 'calendar', 'alert' => 'shield', 'check' => 'shield'];

        $categories = [];
        foreach (self::GROUPS as $groupKey => $group) {
            $items = [];
            foreach ($visible as $reportKey => $report) {
                if ($report['group'] !== $groupKey) {
                    continue;
                }
                $items[] = [
                    'id' => $reportKey,
                    'label' => $report['title'],
                    'description' => $report['description'],
                    'url' => route(self::route($reportKey)),
                    'icon' => $icons[$report['icon']] ?? 'doc',
                    'count' => null,
                    'search' => strtolower($report['title'].' '.$report['description'].' '.$group['title']),
                ];
            }
            if ($items !== []) {
                $categories[] = ['key' => $groupKey, 'name' => $group['title'], 'blurb' => $group['hint'], 'color' => $colors[$groupKey] ?? '#8e8e93', 'icon' => $categoryIcons[$groupKey] ?? 'doc', 'items' => $items];
            }
        }

        return $categories;
    }
}
