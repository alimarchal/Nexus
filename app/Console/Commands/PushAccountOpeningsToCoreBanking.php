<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Exceptions\AccountOpeningWorkflowException;
use App\Models\AccountOpeningRequest;
use App\Services\CoreBanking\CoreBankingClient;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Sends approved account openings to the core banking system: one request, or every one not yet accepted
 * (pending or failed). Safe to schedule: a request core banking already accepted is never sent again.
 */
class PushAccountOpeningsToCoreBanking extends Command
{
    protected $signature = 'aof:push-core-banking
        {request? : Request id or request number}
        {--pending : Send every approved request that is pending or failed}
        {--limit=100 : Most requests to send with --pending}';

    protected $description = 'Send approved account opening requests (with all records and attachments) to core banking';

    public function handle(CoreBankingClient $client): int
    {
        // Only cases waiting at the core banking stage of the workflow.
        $query = AccountOpeningRequest::query()->where('status', 'approved')->whereNotNull('locked_at')
            ->whereHas('workflowInstance', fn ($instance) => $instance->where('status', 'active')->whereHas('stage', fn ($stage) => $stage->where('key', 'core_banking')));

        if ($id = $this->argument('request')) {
            $query->where(fn ($q) => Str::isUuid($id)
                ? $q->where('request_number', $id)->orWhere('id', $id)
                : $q->where('request_number', $id));
        } elseif ($this->option('pending')) {
            $query->where(fn ($q) => $q->whereNull('cbs_status')->orWhereIn('cbs_status', ['pending', 'failed']))
                ->orderBy('approved_at')->limit((int) $this->option('limit'));
        } else {
            $this->error('Give a request id / number, or --pending.');

            return self::INVALID;
        }

        $failed = 0;
        foreach ($query->get() as $request) {
            try {
                $transmission = $client->push($request, null);
                $failed += $transmission->status === 'failed' ? 1 : 0;
                $this->line(sprintf('%-20s %-13s %s', $request->request_number, $transmission->status, $transmission->cbs_reference ?? $transmission->error ?? ''));
            } catch (AccountOpeningWorkflowException $exception) {
                $failed++;
                $this->line(sprintf('%-20s %-13s %s', $request->request_number, 'skipped', $exception->getMessage()));
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
