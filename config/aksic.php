<?php

/*
|--------------------------------------------------------------------------
| AKSIC module switches
|--------------------------------------------------------------------------
|
| Each option is OFF unless it is turned on in .env, so a server without
| these lines shows no Excel import, no Excel export and no demo data.
|
|   AKSIC_EXCEL_IMPORT=true   Import menu: Excel template + "Import from Excel"
|   AKSIC_EXCEL_EXPORT=true   "Export to Excel (CSV)" in the Export / Print menu
|   AKSIC_DEMO_DATA=true      "Replace / remove demo cases" (still local + super admin only)
|   AKSIC_ALLOW_OVER_QUOTA=true  Cases may go past a district / gender quota and past the markup budget
|                             (import, new case, approval) so the excess is tracked in the reports
|   AKSIC_PRINCIPAL_PROGRAMME_SIZE=2685000000
|                             Lending programme size (Rs) the principal reports split by district
|   AKSIC_PROGRAMME_TARGET=2400  Number of cases the programme aims for (dashboard progress card)
|   AKSIC_COUNT_CONSENT_AWAITED=true
|                             Mark-up reports also count cases whose consent is still awaited as utilised
|   AKSIC_REQUIRE_CONSENT_AND_SUB_CATEGORY=true
|                             Approval needs consent = Yes and a business sub-category (off by default:
|                             some cases are sanctioned but not yet disbursed)
|
*/

return [
    'excel_import' => (bool) env('AKSIC_EXCEL_IMPORT', false),
    'excel_export' => (bool) env('AKSIC_EXCEL_EXPORT', false),
    'demo_data' => (bool) env('AKSIC_DEMO_DATA', false),
    'allow_over_quota' => (bool) env('AKSIC_ALLOW_OVER_QUOTA', false),
    // Lending (principal) programme size the principal reports split by district.
    'principal_programme_size' => (int) env('AKSIC_PRINCIPAL_PROGRAMME_SIZE', 2685000000),
    'programme_target' => (int) env('AKSIC_PROGRAMME_TARGET', 2400),
    'count_consent_awaited' => (bool) env('AKSIC_COUNT_CONSENT_AWAITED', false),
    'require_consent_and_sub_category' => (bool) env('AKSIC_REQUIRE_CONSENT_AND_SUB_CATEGORY', false),
];
