<?php

namespace App\Services;

use App\Models\Aksic;
use App\Models\AksicBusinessCategory;
use App\Models\AksicRule;
use App\Models\Branch;
use App\Models\District;
use App\Support\AksicDate;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx as XlsxReader;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class AksicExcelService
{
    /** Rows prepared with dropdowns / date formats in the template (header is row 1). */
    private const TEMPLATE_ROWS = 5001;

    /**
     * @var array<string, string>
     */
    private const COLUMNS = [
        'application_no' => 'Application No',
        'cnic' => 'CNIC',
        'name' => 'Applicant Name',
        'father_name' => 'Father Name',
        'phone' => 'Phone',
        'business_name' => 'Business Name',
        'business_type' => 'Business Type',
        'quota' => 'Quota',
        'gender' => 'Gender',
        'business_category_id' => 'Business Category',
        'district_id' => 'District',
        'branch_id' => 'Branch',
        'principal_amount' => 'Principal Amount',
        'tenure' => 'Tenure',
        'disbursement_date' => 'Disbursement Date (D.M.Y)',
        'kibor_rate' => 'KIBOR Rate',
        'spread_rate' => 'Spread Rate',
        'total_rate' => 'Total Rate',
        'consent_entry' => 'Consent Entry',
        'consent_date' => 'Consent Date (D.M.Y)',
        'liquid_security' => 'Liquid Security',
        'personal_guarantees' => 'Personal Guarantees',
        // Portal Change #11 / #9 -- appended so existing column letters (and the
        // dropdown lists bound to them) stay where they were.
        'account_no' => 'Account No',
        'mortgage' => 'Mortgage',
        // Scheme rule: site visit must be completed (with its date) before approval.
        'site_visit_completed' => 'Site Visit Completed',
        'site_visit_date' => 'Site Visit Date (D.M.Y)',
    ];

    /**
     * @return array{path: string, filename: string}
     */
    public function createTemplate(): array
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('AKSIC Import');

        foreach (array_values(self::COLUMNS) as $index => $heading) {
            $column = Coordinate::stringFromColumnIndex($index + 1);
            $sheet->setCellValue($column.'1', $heading);
            $sheet->getColumnDimension($column)->setAutoSize(true);
        }

        $sheet->fromArray($this->sampleRow(), null, 'A2');
        $lastColumn = Coordinate::stringFromColumnIndex(count(self::COLUMNS));
        $sheet->getStyle("A1:{$lastColumn}1")->getFont()->setBold(true);
        $sheet->getStyle("A1:{$lastColumn}1")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('DCFCE7');

        // Portal Change #7: dates are entered and shown as D.M.Y.
        foreach (['disbursement_date', 'consent_date', 'site_visit_date'] as $dateField) {
            $dateColumn = $this->columnLetter($dateField);
            $sheet->getStyle("{$dateColumn}2:{$dateColumn}".self::TEMPLATE_ROWS)->getNumberFormat()->setFormatCode('dd.mm.yyyy');
        }
        $sheet->getStyle($this->columnLetter('account_no').'2:'.$this->columnLetter('account_no').self::TEMPLATE_ROWS)
            ->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
        $sheet->freezePane('A2');

        $dataSheet = $spreadsheet->createSheet();
        $dataSheet->setTitle('Lists');

        $lists = [
            'A' => ['Yes', 'No'],
            'B' => ['Existing', 'New'],
            'C' => ['Male', 'Female', 'Disabled', 'Special Person', 'Transgender'],
            'D' => ['Male', 'Female'],
            'E' => $this->categoryOptions(),
            'F' => $this->districtOptions(),
            'G' => $this->branchOptions(),
        ];

        foreach ($lists as $column => $values) {
            foreach (array_values($values) as $row => $value) {
                $dataSheet->setCellValue($column.($row + 1), $value);
            }
        }

        $dataSheet->setSheetState(Worksheet::SHEETSTATE_HIDDEN);

        $this->addListValidation($sheet, 'G2:G'.self::TEMPLATE_ROWS, 'Lists!$B$1:$B$2');
        $this->addListValidation($sheet, 'H2:H'.self::TEMPLATE_ROWS, 'Lists!$C$1:$C$5');
        $this->addListValidation($sheet, 'I2:I'.self::TEMPLATE_ROWS, 'Lists!$D$1:$D$2');
        $this->addListValidation($sheet, 'J2:J'.self::TEMPLATE_ROWS, 'Lists!$E$1:$E$'.max(1, count($lists['E'])));
        $this->addListValidation($sheet, 'K2:K'.self::TEMPLATE_ROWS, 'Lists!$F$1:$F$'.max(1, count($lists['F'])));
        $this->addListValidation($sheet, 'L2:L'.self::TEMPLATE_ROWS, 'Lists!$G$1:$G$'.max(1, count($lists['G'])));
        $this->addListValidation($sheet, 'S2:S'.self::TEMPLATE_ROWS, 'Lists!$A$1:$A$2');
        $siteVisit = $this->columnLetter('site_visit_completed');
        $this->addListValidation($sheet, $siteVisit.'2:'.$siteVisit.self::TEMPLATE_ROWS, 'Lists!$A$1:$A$2');

        $filename = 'aksic_import_template.xlsx';
        $path = storage_path('app/'.$filename);
        (new Xlsx($spreadsheet))->save($path);

        return ['path' => $path, 'filename' => $filename];
    }

    /**
     * @param  array<int, int>|null  $allowedBranchIds  null = any branch; otherwise rows must belong to one of these (branch / region users)
     * @return array{imported: int, skipped: int, errors: array<int, string>}
     */
    public function import(UploadedFile $file, ?array $allowedBranchIds = null): array
    {
        // The template pre-formats 5,000 rows; reading values only (no styles,
        // no empty cells, no hidden Lists sheet) keeps a large file within memory.
        $reader = new XlsxReader;
        $reader->setReadDataOnly(true);
        $reader->setReadEmptyCells(false);
        $sheetNames = $reader->listWorksheetNames($file->getRealPath());
        $reader->setLoadSheetsOnly([in_array('AKSIC Import', $sheetNames, true) ? 'AKSIC Import' : $sheetNames[0]]);
        $spreadsheet = $reader->load($file->getRealPath());
        $sheet = $spreadsheet->getSheet(0);
        $highestRow = $sheet->getHighestDataRow();
        $errors = [];
        $imported = 0;
        $skipped = 0;
        $seenApplicationNumbers = [];
        $seenCnics = [];

        for ($row = 2; $row <= $highestRow; $row++) {
            $data = $this->rowData($sheet, $row);

            if ($this->isEmptyRow($data)) {
                continue;
            }

            $applicationNo = trim((string) ($data['application_no'] ?? ''));
            $cnic = trim((string) ($data['cnic'] ?? ''));

            if (isset($seenApplicationNumbers[$applicationNo]) || isset($seenCnics[$cnic])) {
                $errors[] = "Row {$row}: duplicate application no or CNIC inside import file.";
                $skipped++;

                continue;
            }

            $seenApplicationNumbers[$applicationNo] = true;
            $seenCnics[$cnic] = true;

            if (Aksic::query()->where('application_no', $applicationNo)->orWhere('cnic', $cnic)->exists()) {
                $errors[] = "Row {$row}: skipped because application no or CNIC already exists.";
                $skipped++;

                continue;
            }

            $payload = $this->normalizeRow($data);
            $validator = Validator::make($payload, $this->rules());

            if ($validator->fails()) {
                $errors[] = "Row {$row}: ".$validator->errors()->first();
                $skipped++;

                continue;
            }

            if ($allowedBranchIds !== null && ! in_array((int) ($payload['branch_id'] ?? 0), $allowedBranchIds, true)) {
                $errors[] = "Row {$row}: branch is outside your office, so the row was not imported.";
                $skipped++;

                continue;
            }

            $rule = AksicRule::query()
                ->where('district_id', $payload['district_id'])
                ->where('is_active', true)
                ->first();
            $ruleId = $rule?->id;

            if (! $rule) {
                $errors[] = "Row {$row}: no active AKSIC rule exists for selected district.";
                $skipped++;

                continue;
            }

            // Same scheme caps as the case form: district beneficiaries and gender quota.
            if ($limitError = $this->capError($rule, $payload['quota'])) {
                $errors[] = "Row {$row}: {$limitError}";
                $skipped++;

                continue;
            }

            DB::transaction(function () use ($payload, $ruleId): void {
                $payload['aksic_rule_id'] = $ruleId;
                $payload['status'] = 'Pending';
                $payload['total_interest'] = null;
                $payload['gender'] = $this->resolveGender($payload);
                $payload['total_rate'] = bcadd((string) $payload['kibor_rate'], (string) $payload['spread_rate'], 2);

                Aksic::create($payload);
            });

            $imported++;
        }

        return ['imported' => $imported, 'skipped' => $skipped, 'errors' => $errors];
    }

    /**
     * District beneficiary limit and scheme-wide gender quota limit, counted
     * live so rows earlier in the same file are included.
     */
    private function capError(AksicRule $rule, string $quota): ?string
    {
        if (config('aksic.allow_over_quota')) {
            return null;
        }

        if (Aksic::query()->countsTowardQuota()->where('district_id', $rule->district_id)->count() + 1 > $rule->proposed_beneficiaries) {
            return "{$rule->district_name} quota is full (limit {$rule->proposed_beneficiaries} beneficiaries).";
        }

        $aliases = in_array($quota, ['Disabled', 'Special Person'], true) ? ['Disabled', 'Special Person'] : [$quota];
        $total = (int) AksicRule::query()->where('is_active', true)->sum('proposed_beneficiaries');
        $limit = (int) floor($total * ((float) $rule->quotaPercentageFor($quota) / 100));

        if ($limit > 0 && Aksic::query()->countsTowardQuota()->whereIn('quota', $aliases)->count() + 1 > $limit) {
            return "{$quota} quota is full (limit {$limit} beneficiaries).";
        }

        return null;
    }

    /**
     * @return array<int, string|int|float>
     */
    private function sampleRow(): array
    {
        return [
            'AKSIC-SAMPLE-001',
            '12345-1234567-1',
            'Sample Applicant',
            'Sample Father',
            '03001234567',
            'Sample Business',
            'Existing',
            'Male',
            '',
            $this->categoryOptions()[0] ?? '',
            $this->districtOptions()[0] ?? '',
            $this->branchOptions()[0] ?? '',
            1000000,
            60,
            now()->format(AksicDate::DISPLAY),
            12,
            2.04,
            14.04,
            'No',
            '',
            '',
            '',
            '',
            '',
            'Yes',
            now()->subDays(7)->format(AksicDate::DISPLAY),
        ];
    }

    /**
     * One dropdown rule for the whole range (not one per cell), so a 5,000-row
     * template stays small and quick to generate.
     */
    private function addListValidation($sheet, string $range, string $formula): void
    {
        $validation = new DataValidation;
        $validation->setType(DataValidation::TYPE_LIST);
        $validation->setErrorStyle(DataValidation::STYLE_STOP);
        $validation->setAllowBlank(true);
        $validation->setShowDropDown(true);
        $validation->setFormula1($formula);
        $validation->setSqref($range);

        $sheet->setDataValidation($range, $validation);
    }

    /**
     * @return array<int, string>
     */
    private function categoryOptions(): array
    {
        return AksicBusinessCategory::query()
            ->where('parent_id', 0)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (AksicBusinessCategory $category): string => $category->name)
            ->values()
            ->all();
    }

    /**
     * @return array<int, string>
     */
    private function districtOptions(): array
    {
        return District::query()
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (District $district): string => $district->name)
            ->values()
            ->all();
    }

    /**
     * @return array<int, string>
     */
    private function branchOptions(): array
    {
        return Branch::query()
            ->orderBy('name')
            ->get(['id', 'code', 'name'])
            ->map(fn (Branch $branch): string => $branch->code)
            ->filter(fn (string $code): bool => $code !== '')
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function rowData($sheet, int $row): array
    {
        $data = [];

        // cellExists() first: getCell() would create (and keep) a cell for every
        // blank template cell, which runs a 5,000-row file out of memory.
        foreach (array_keys(self::COLUMNS) as $index => $key) {
            $coordinate = Coordinate::stringFromColumnIndex($index + 1).$row;
            $data[$key] = $sheet->cellExists($coordinate) ? $sheet->getCell($coordinate)->getValue() : null;
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function isEmptyRow(array $data): bool
    {
        return collect($data)->filter(fn ($value): bool => trim((string) $value) !== '')->isEmpty();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalizeRow(array $data): array
    {
        $consentDate = $this->dateValue($data['consent_date']);
        $siteVisitCompleted = in_array(strtolower(trim((string) ($data['site_visit_completed'] ?? ''))), ['yes', 'y', '1', 'true'], true);
        $siteVisitDate = $this->dateValue($data['site_visit_date'] ?? null);

        // Issue #240 (approved approach): when both site visit columns are blank,
        // the visit is taken as done on the consent date. A filled-in column
        // (including an explicit "No") is always kept as entered.
        $siteVisitColumnsBlank = trim((string) ($data['site_visit_completed'] ?? '')) === ''
            && trim((string) ($data['site_visit_date'] ?? '')) === '';

        if ($siteVisitColumnsBlank && $consentDate !== null) {
            $siteVisitCompleted = true;
            $siteVisitDate = $consentDate;
        }

        return [
            'application_no' => trim((string) $data['application_no']),
            'cnic' => trim((string) $data['cnic']),
            'name' => trim((string) $data['name']),
            'father_name' => trim((string) $data['father_name']) ?: null,
            'phone' => $this->nullableString($data['phone']),
            'business_name' => $this->nullableString($data['business_name']),
            'business_type' => trim((string) $data['business_type']),
            'is_startup_business' => trim((string) $data['business_type']) === 'New',
            'quota' => trim((string) $data['quota']),
            'gender' => $this->nullableString($data['gender']),
            'business_category_id' => $this->categoryId($data['business_category_id']),
            'business_sub_category_id' => null,
            'district_id' => $this->districtId($data['district_id']),
            'district_name' => $this->nullableString($data['district_id']),
            'branch_id' => $this->branchId($data['branch_id']),
            'principal_amount' => $data['principal_amount'],
            'tenure' => $data['tenure'],
            'disbursement_date' => $this->dateValue($data['disbursement_date']),
            'site_visit_completed' => $siteVisitCompleted,
            'site_visit_date' => $siteVisitDate,
            'kibor_rate' => $data['kibor_rate'],
            'spread_rate' => $data['spread_rate'],
            'total_rate' => $data['total_rate'],
            'consent_entry' => $this->nullableString($data['consent_entry']),
            'consent_date' => $consentDate,
            'liquid_security' => $this->nullableString($data['liquid_security']),
            'personal_guarantees' => $this->nullableString($data['personal_guarantees']),
            'account_no' => $this->nullableString($data['account_no'] ?? null),
            'mortgage' => $this->nullableString($data['mortgage'] ?? null),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(): array
    {
        return [
            'application_no' => ['required', 'string', 'max:255', 'unique:aksics,application_no'],
            'cnic' => ['required', 'string', 'max:255', 'unique:aksics,cnic'],
            'name' => ['required', 'string', 'max:255'],
            'father_name' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:255'],
            'business_name' => ['nullable', 'string', 'max:255'],
            'business_type' => ['required', Rule::in(['Existing', 'New'])],
            'is_startup_business' => ['required', 'boolean'],
            'quota' => ['required', Rule::in(['Male', 'Female', 'Disabled', 'Special Person', 'Transgender'])],
            'gender' => ['nullable', 'required_if:quota,Disabled,Special Person', Rule::in(['Male', 'Female'])],
            'business_category_id' => ['nullable', 'integer', 'exists:aksic_business_categories,id'],
            'business_sub_category_id' => ['nullable', 'integer', 'exists:aksic_business_categories,id'],
            'district_id' => ['required', 'integer', 'exists:districts,id'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'principal_amount' => ['required', 'numeric', 'gt:0'],
            'tenure' => ['required', 'integer', 'min:1', 'max:600'],
            'disbursement_date' => ['nullable', 'date'],
            'kibor_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'spread_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'total_rate' => ['required', 'numeric', 'min:0', 'max:200'],
            'consent_entry' => ['nullable', Rule::in(['Yes', 'No'])],
            'consent_date' => ['nullable', 'date'],
            'liquid_security' => ['nullable', 'string'],
            'personal_guarantees' => ['nullable', 'string'],
            'account_no' => ['nullable', 'string', 'max:50'],
            'mortgage' => ['nullable', 'string', 'max:5000'],
            'site_visit_completed' => ['boolean'],
            'site_visit_date' => ['nullable', 'date'],
        ];
    }

    private function nullableString(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function categoryId(mixed $value): ?int
    {
        $name = trim((string) $value);

        if ($name === '') {
            return null;
        }

        return AksicBusinessCategory::query()
            ->where('parent_id', 0)
            ->where('name', $name)
            ->value('id');
    }

    private function districtId(mixed $value): ?int
    {
        $name = trim((string) $value);

        if ($name === '') {
            return null;
        }

        return District::query()
            ->where('name', $name)
            ->value('id');
    }

    private function branchId(mixed $value): ?int
    {
        $code = trim((string) $value);

        if ($code === '') {
            return null;
        }

        return Branch::query()
            ->where('code', $code)
            ->value('id');
    }

    /**
     * Portal Change #7: read Excel dates as D.M.Y (typed or pasted text) or as
     * real Excel dates, and hand the database Y-m-d. Unreadable values are
     * passed through so the row fails validation instead of saving a wrong date.
     */
    private function dateValue(mixed $value): ?string
    {
        $converted = AksicDate::toDatabase($value);

        return $converted === null ? null : (string) $converted;
    }

    private function columnLetter(string $field): string
    {
        return Coordinate::stringFromColumnIndex(array_search($field, array_keys(self::COLUMNS), true) + 1);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolveGender(array $data): ?string
    {
        if (($data['quota'] ?? null) === 'Disabled' || ($data['quota'] ?? null) === 'Special Person') {
            return $data['gender'] ? (string) $data['gender'] : null;
        }

        return (string) $data['quota'];
    }
}
