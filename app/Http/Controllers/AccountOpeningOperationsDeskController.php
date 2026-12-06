<?php

namespace App\Http\Controllers;

use App\Exceptions\AccountOpeningWorkflowException;
use App\Models\AccountOpeningRequest;
use App\Models\Branch;
use App\Models\Region;
use App\Services\CoreBanking\CoreBankingClient;
use App\Services\CoreBanking\CoreBankingSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * Operations desk (Divisional Head Operations): approved, locked account openings waiting for the core banking
 * hand-off. New-form requests go to the new core banking system, old-form requests to the old one. Before sending,
 * Operations may refer a request to another division (Compliance, Risk ...); it then waits under "On hold".
 *
 *   ready     approved, locked, not yet sent (or never answered) and not on hold
 *   hold      with a reviewer (open referral)
 *   failed    the last hand-off failed
 *   sent      sent, waiting for the system's confirmation
 *   accepted  core banking accepted it (reference returned)
 */
class AccountOpeningOperationsDeskController extends Controller implements HasMiddleware
{
    /** @var array<string, string> */
    public const TABS = ['ready' => 'Ready to send', 'hold' => 'On hold (in review)', 'failed' => 'Failed', 'sent' => 'Awaiting confirmation', 'accepted' => 'Accepted'];

    public static function middleware(): array
    {
        return [
            new Middleware('permission:manage account opening desk|push account openings to core banking'),
            new Middleware('permission:push account openings to core banking', only: ['pushMany']),
        ];
    }

    public function index(Request $request, CoreBankingSettings $settings): View
    {
        $user = $request->user();
        $tab = array_key_exists((string) $request->query('tab'), self::TABS) ? (string) $request->query('tab') : 'ready';
        $filters = $request->validate([
            'edition' => ['nullable', 'in:new,old'],
            'region_id' => ['nullable', 'integer'],
            'branch_id' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:100'],
            'approved_from' => ['nullable', 'date'],
            'approved_to' => ['nullable', 'date'],
        ]);

        $base = fn (): Builder => $this->filtered(AccountOpeningRequest::query()->visibleTo($user)->where('status', 'approved')->whereNotNull('locked_at'), $filters);

        $requests = $this->tab($base(), $tab)
            ->with(['branch.region', 'account:id,account_number,title_of_account', 'customer:id,cif_number', 'paperForm:id,account_opening_request_id,display_name', 'approver:id,name',
                'referrals' => fn ($q) => $q->where('status', 'open')->with(['toUser:id,name', 'toDivision:id,name,short_name'])])
            ->orderBy('approved_at')
            ->paginate(25)->withQueryString();

        $visibleBranchIds = AccountOpeningRequest::branchIdsVisibleTo($user);
        $branches = Branch::query()->when($visibleBranchIds !== null, fn ($q) => $q->whereIn('id', $visibleBranchIds))->orderBy('name')->get(['id', 'code', 'name', 'region_id']);

        return view('account-openings.operations-desk', [
            'tab' => $tab,
            'tabs' => self::TABS,
            'counts' => collect(self::TABS)->map(fn ($label, $key) => $this->tab($base(), $key)->count()),
            'requests' => $requests,
            'filters' => $filters,
            'branches' => $branches,
            'regions' => Region::query()->whereIn('id', $branches->pluck('region_id')->filter()->unique())->orderBy('name')->get(['id', 'name']),
            'systems' => collect(CoreBankingSettings::EDITIONS)->mapWithKeys(fn ($e) => [$e => [
                'label' => $settings->label($e),
                'ready' => $settings->editionEnabled($e) && $settings->endpoint($e) !== null,
                'sandbox' => $settings->usesSandbox($e),
            ]]),
        ]);
    }

    /** Send the ticked requests, one by one; each is its own transaction and its own timeline entry. */
    public function pushMany(Request $request, CoreBankingClient $client): RedirectResponse
    {
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:50'], 'ids.*' => ['string', 'max:64']]);

        $requests = AccountOpeningRequest::query()->visibleTo($request->user())->whereKey($data['ids'])->get();
        $result = ['acknowledged' => 0, 'sent' => 0, 'failed' => 0, 'skipped' => 0];
        $problems = [];

        foreach ($requests as $accountOpeningRequest) {
            try {
                $result[$client->push($accountOpeningRequest, $request->user())->status]++;
            } catch (AccountOpeningWorkflowException $exception) {
                $result['skipped']++;
                $problems[] = $accountOpeningRequest->request_number.': '.$exception->getMessage();
            }
        }

        $message = "Accepted {$result['acknowledged']}, awaiting confirmation {$result['sent']}, failed {$result['failed']}, skipped {$result['skipped']}.";

        return back()->with($result['failed'] || $result['skipped'] ? 'error' : 'success', $message.($problems ? ' '.implode(' ', array_slice($problems, 0, 5)) : ''));
    }

    private function tab(Builder $query, string $tab): Builder
    {
        $onHold = fn (Builder $q) => $q->where('status', 'open');

        return match ($tab) {
            'hold' => $query->whereHas('referrals', $onHold)->where(fn ($q) => $q->whereNull('cbs_status')->orWhere('cbs_status', '!=', 'acknowledged')),
            'failed' => $query->where('cbs_status', 'failed')->whereDoesntHave('referrals', $onHold),
            'sent' => $query->where('cbs_status', 'sent'),
            'accepted' => $query->where('cbs_status', 'acknowledged'),
            default => $query->where(fn ($q) => $q->whereNull('cbs_status')->orWhere('cbs_status', 'pending'))->whereDoesntHave('referrals', $onHold),
        };
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function filtered(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['edition'] ?? null, fn ($q, $v) => $q->where('form_edition', $v))
            ->when($filters['branch_id'] ?? null, fn ($q, $v) => $q->where('branch_id', $v))
            ->when($filters['region_id'] ?? null, fn ($q, $v) => $q->whereIn('branch_id', Branch::query()->where('region_id', $v)->select('id')))
            ->when($filters['approved_from'] ?? null, fn ($q, $v) => $q->whereDate('approved_at', '>=', $v))
            ->when($filters['approved_to'] ?? null, fn ($q, $v) => $q->whereDate('approved_at', '<=', $v))
            ->when(trim((string) ($filters['search'] ?? '')), function ($q, $term): void {
                $q->where(fn ($inner) => $inner->whereLike('request_number', "%{$term}%")
                    ->orWhereHas('account', fn ($a) => $a->whereLike('account_number', "%{$term}%")->orWhereLike('title_of_account', "%{$term}%"))
                    ->orWhereHas('customer', fn ($c) => $c->whereLike('cif_number', "%{$term}%"))
                    ->orWhereHas('paperForm', fn ($p) => $p->whereLike('display_name', "%{$term}%")));
            });
    }
}
