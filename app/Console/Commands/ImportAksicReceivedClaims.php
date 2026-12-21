<?php

namespace App\Console\Commands;

use App\Models\Aksic;
use App\Services\AksicClaimService;
use App\Support\AksicSheet;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('aksic:import-received-claims {file : Path of the claim workbook (.xlsx)} {--sheet= : Sheet name (default: first sheet)} {--period-from= : First day the claim covers, Y-m-d} {--period-to= : Quarter end, Y-m-d} {--dry-run : Match the rows and report, save nothing}')]
#[Description('Record a markup claim already received by the Bank (from a claim workbook) as a settled claim, so cases show Markup Received')]
class ImportAksicReceivedClaims extends Command
{
    public function handle(AksicClaimService $claims): int
    {
        $file = (string) $this->argument('file');
        $from = (string) $this->option('period-from');
        $to = (string) $this->option('period-to');

        if (! is_file($file) || ! strtotime($from) || ! strtotime($to)) {
            $this->error('Give an existing .xlsx file and valid --period-from and --period-to dates (Y-m-d).');

            return self::FAILURE;
        }

        $sheet = AksicSheet::open($file, (string) $this->option('sheet'));
        [$header, $columns] = $this->findColumns($sheet);

        if ($columns === null) {
            $this->error('Could not find the CNIC, Date of Disbursement and Markup columns in the first rows of the sheet.');

            return self::FAILURE;
        }

        $byDate = [];
        $byAmount = [];

        Aksic::query()->whereNotNull('disbursement_date')->where('status', 'Approved')
            ->get(['id', 'cnic', 'disbursement_date', 'principal_amount'])
            ->each(function (Aksic $aksic) use (&$byDate, &$byAmount): void {
                $cnic = preg_replace('/\D/', '', (string) $aksic->cnic);
                $byDate[$cnic.'|'.$aksic->disbursement_date->toDateString()][] = $aksic->getKey();
                $byAmount[$cnic.'|'.(int) $aksic->principal_amount][] = $aksic->getKey();
            });

        $amounts = [];
        $unmatched = 0;
        $fileTotal = 0.0;

        for ($row = $header + 1; $row <= $sheet->getHighestDataRow(); $row++) {
            $markup = $sheet->value($columns['markup'], $row);
            $cnic = preg_replace('/\D/', '', (string) $sheet->value($columns['cnic'], $row));

            if (! is_numeric($markup) || $cnic === '') {
                continue;
            }

            $fileTotal += (float) $markup;
            $disbursed = $sheet->value($columns['date'], $row);
            $date = is_numeric($disbursed) ? gmdate('Y-m-d', (int) (($disbursed - 25569) * 86400)) : '';
            $principal = $columns['amount'] ? (int) $sheet->value($columns['amount'], $row) : 0;

            $ids = $byDate[$cnic.'|'.$date] ?? $byAmount[$cnic.'|'.$principal] ?? [];

            if (count($ids) !== 1) {
                $unmatched++;

                continue;
            }

            $amounts[$ids[0]] = ($amounts[$ids[0]] ?? 0) + (float) $markup;
        }

        $this->info(sprintf('File markup %s | matched cases %d | unmatched rows %d', number_format($fileTotal, 2), count($amounts), $unmatched));

        if ($this->option('dry-run')) {
            $this->line('Dry run: nothing saved.');

            return self::SUCCESS;
        }

        $result = $claims->recordReceived($amounts, $from, $to, 'Received claim loaded from '.basename($file));

        $this->info(sprintf('Recorded %d cases as received: %s (%s).', $result['recorded'], $result['claim']?->claim_no ?? '-', number_format((float) $result['claim']?->total_markup, 2)));
        $this->line(count($result['skipped']).' matched cases skipped (no unclaimed instalment due by the period end).');

        return self::SUCCESS;
    }

    /**
     * @return array{0: int, 1: ?array{cnic: int, date: int, markup: int, amount: ?int}}
     */
    private function findColumns(AksicSheet $sheet): array
    {
        for ($row = 1; $row <= 10; $row++) {
            $found = ['cnic' => null, 'date' => null, 'markup' => null, 'amount' => null];

            for ($column = 1; $column <= 30; $column++) {
                $text = strtolower(trim(preg_replace('/\s+/', ' ', (string) $sheet->value($column, $row))));

                match (true) {
                    str_starts_with($text, 'cnic') => $found['cnic'] ??= $column,
                    str_contains($text, 'date of disbursement') => $found['date'] ??= $column,
                    str_contains($text, 'amount disbursed') => $found['amount'] ??= $column,
                    $text === 'markup' || str_starts_with($text, 'markup (') => $found['markup'] ??= $column,
                    default => null,
                };
            }

            if ($found['cnic'] && $found['date'] && $found['markup']) {
                return [$row, $found];
            }
        }

        return [0, null];
    }
}
