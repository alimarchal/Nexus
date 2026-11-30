<?php

namespace App\Services;

use App\Models\Aksic;
use App\Models\AksicRepayment;
use App\Support\AksicDate;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx as XlsxReader;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Bulk upload of AKSIC customer repayments (issue #238), in the same style as
 * the AKSIC case import: download a template, fill one row per payment, upload.
 * Each row is split principal first / customer share by AksicLedgerService.
 */
class AksicRepaymentExcelService
{
    private const TEMPLATE_ROWS = 5001;

    /**
     * @var array<string, string>
     */
    private const COLUMNS = [
        'application_no' => 'Application No',
        'payment_date' => 'Payment Date (D.M.Y)',
        'amount' => 'Amount',
        'mode' => 'Mode',
        'reference' => 'Reference',
        'remarks' => 'Remarks',
    ];

    public function __construct(private readonly AksicLedgerService $ledger) {}

    /**
     * @return array{path: string, filename: string}
     */
    public function createTemplate(): array
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('AKSIC Repayments');

        foreach (array_values(self::COLUMNS) as $index => $heading) {
            $column = Coordinate::stringFromColumnIndex($index + 1);
            $sheet->setCellValue($column.'1', $heading);
            $sheet->getColumnDimension($column)->setAutoSize(true);
        }

        $sheet->fromArray(['AKSIC-00001', now()->format(AksicDate::DISPLAY), 25000, 'Cash', 'Voucher 123', ''], null, 'A2');
        $sheet->getStyle('A1:F1')->getFont()->setBold(true);
        $sheet->getStyle('A1:F1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('DCFCE7');
        $sheet->getStyle('A2:A'.self::TEMPLATE_ROWS)->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
        $sheet->getStyle('B2:B'.self::TEMPLATE_ROWS)->getNumberFormat()->setFormatCode('dd.mm.yyyy');
        $sheet->freezePane('A2');

        $validation = $sheet->getCell('D2')->getDataValidation();
        $validation->setType(DataValidation::TYPE_LIST)
            ->setErrorStyle(DataValidation::STYLE_STOP)
            ->setAllowBlank(false)
            ->setShowDropDown(true)
            ->setShowErrorMessage(true)
            ->setFormula1('"'.implode(',', AksicRepayment::MODES).'"');
        $validation->setSqref('D2:D'.self::TEMPLATE_ROWS);

        $filename = 'aksic_repayment_template.xlsx';
        $path = storage_path('app/'.$filename);
        (new Xlsx($spreadsheet))->save($path);

        return ['path' => $path, 'filename' => $filename];
    }

    /**
     * @param  array<int, int>|null  $allowedBranchIds  null = any branch; otherwise the case must belong to one of these
     * @return array{imported: int, skipped: int, errors: array<int, string>}
     */
    public function import(UploadedFile $file, ?array $allowedBranchIds = null): array
    {
        $sheet = (new XlsxReader)->load($file->getRealPath())->getActiveSheet();
        $highestRow = $sheet->getHighestDataRow();
        $fields = array_keys(self::COLUMNS);
        $errors = [];
        $imported = 0;
        $skipped = 0;

        for ($row = 2; $row <= $highestRow; $row++) {
            $data = [];

            foreach ($fields as $index => $field) {
                $value = $sheet->getCell(Coordinate::stringFromColumnIndex($index + 1).$row)->getValue();
                $data[$field] = is_string($value) ? trim($value) : $value;
            }

            if (collect($data)->every(fn ($value) => $value === null || $value === '')) {
                continue;
            }

            $data['application_no'] = (string) $data['application_no'];
            $converted = AksicDate::toDatabase($data['payment_date']);
            $data['payment_date'] = $converted === null ? null : (string) $converted;

            $validator = Validator::make($data, [
                'application_no' => ['required', 'string'],
                'payment_date' => ['required', 'date_format:Y-m-d'],
                'amount' => ['required', 'numeric', 'gt:0'],
                'mode' => ['required', Rule::in(AksicRepayment::MODES)],
                'reference' => ['nullable', 'max:100'],
                'remarks' => ['nullable', 'max:2000'],
            ]);

            if ($validator->fails()) {
                $errors[] = "Row {$row}: ".$validator->errors()->first();
                $skipped++;

                continue;
            }

            $aksic = Aksic::query()->where('application_no', $data['application_no'])->first();

            if (! $aksic || ($allowedBranchIds !== null && ! in_array((int) $aksic->branch_id, $allowedBranchIds, true))) {
                $errors[] = "Row {$row}: case {$data['application_no']} not found in your office.";
                $skipped++;

                continue;
            }

            if ($aksic->status !== 'Approved') {
                $errors[] = "Row {$row}: case {$data['application_no']} is not approved, so it has no ledger yet.";
                $skipped++;

                continue;
            }

            $this->ledger->recordRepayment($aksic, [
                'payment_date' => $data['payment_date'],
                'amount' => (string) $data['amount'],
                'mode' => $data['mode'],
                'reference' => $data['reference'] === null ? null : (string) $data['reference'],
                'remarks' => $data['remarks'] === null ? null : (string) $data['remarks'],
            ]);

            $imported++;
        }

        return ['imported' => $imported, 'skipped' => $skipped, 'errors' => $errors];
    }
}
