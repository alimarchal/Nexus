<?php

namespace App\Http\Controllers;

use App\Services\AksicProgrammeService;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AksicProgrammeController extends Controller
{
    public function __construct(private readonly AksicProgrammeService $programme) {}

    /**
     * Programme status: overall, region, district and branch tables, limited
     * to the branches the user may see.
     */
    public function status(Request $request): View
    {
        return view('reports.aksic.programme-status', [
            'data' => $this->programme->status($request->user()),
            'generatedAt' => now(),
        ]);
    }

    /**
     * The same four tables as one CSV file (opens in Excel).
     */
    public function export(Request $request): StreamedResponse
    {
        $data = $this->programme->status($request->user());
        $columns = ['Total cases', 'Disbursed', 'Not disbursed', 'Disbursed (Rs)', '% disbursed (cases)', 'Not disbursed (Rs)', 'Total sanctioned (Rs)'];
        $line = fn (array $r): array => [$r['cases'], $r['disbursed'], $r['pending'], round($r['disbursed_amount'], 2), $r['cases'] > 0 ? round($r['disbursed'] / $r['cases'] * 100, 1) : 0, round($r['pending_amount'], 2), round($r['amount'], 2)];

        return response()->streamDownload(function () use ($data, $columns, $line): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, ['A. OVERALL']);
            fputcsv($out, ['Status', 'Cases', '% of cases', 'Amount (Rs)', '% of amount']);
            $o = $data['overall'];
            fputcsv($out, ['Disbursed', $o['disbursed'], $o['cases'] ? round($o['disbursed'] / $o['cases'] * 100, 1) : 0, round($o['disbursed_amount'], 2), $o['amount'] ? round($o['disbursed_amount'] / $o['amount'] * 100, 1) : 0]);
            fputcsv($out, ['Sanctioned - not disbursed', $o['pending'], $o['cases'] ? round($o['pending'] / $o['cases'] * 100, 1) : 0, round($o['pending_amount'], 2), $o['amount'] ? round($o['pending_amount'] / $o['amount'] * 100, 1) : 0]);
            fputcsv($out, ['All cases', $o['cases'], 100, round($o['amount'], 2), 100]);

            foreach (['regions' => 'B. REGION-WISE', 'districts' => 'C. DISTRICT-WISE', 'branches' => 'D. BRANCH-WISE'] as $key => $title) {
                fputcsv($out, []);
                fputcsv($out, [$title]);
                fputcsv($out, array_merge(['Name', 'Region'], $columns));
                foreach ($data[$key] as $r) {
                    fputcsv($out, array_merge([$r['name'], $r['region'] ?? ''], $line($r)));
                }
            }

            fclose($out);
        }, 'aksic-programme-status-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
