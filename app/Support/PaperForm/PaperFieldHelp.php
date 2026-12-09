<?php

declare(strict_types=1);

namespace App\Support\PaperForm;

/**
 * The help behind the "?" next to each box of the old paper form: a short note on what to write, and the rules
 * of the box (mandatory, format, length, choices, when it applies) worked out from its definition, so they always
 * match what the form checks. Each box has its own help; nothing is shared between boxes.
 */
final class PaperFieldHelp
{
    /**
     * What to write, by field. Applicant 1 and 2 share one note (a1_name and a2_name read "a_name"), as do the
     * mailing and the permanent address boxes ("address_city" and so on).
     *
     * @var array<string, string>
     */
    private const NOTES = [
        'branch_code' => 'The code of the branch chosen when the request was started. It is filled in for you.',
        'branch_name' => 'The name of the branch chosen when the request was started. It is filled in for you.',
        'account_no' => 'The account number written on the paper form, if the account has already been opened. Leave it blank otherwise.',
        'relationship_id' => 'The customer\'s relationship ID, if it is written on the paper form.',
        'form_date' => 'The date written on the paper form.',
        'account_currency' => 'Whether the account is a Pak Rupee account or a Foreign Currency account. Choose it first: the Type of Account list shows only the types of this currency, and changing it clears the type, the currency and any Other text.',
        'pkr_account_types' => 'The type of Pak Rupee account. One form opens one account, so there is one account type.',
        'fcy_account_types' => 'The type of Foreign Currency account. One form opens one account, so there is one account type; the currency below is mandatory.',
        'currency' => 'The currency of the Foreign Currency account.',
        'account_nature' => 'Whether the account is for an individual or a business. The sections that follow change with this answer.',
        'individual_kind' => 'A single account or a joint account. Joint opens the boxes for the second applicant.',
        'business_kind' => 'The legal form of the business: sole proprietorship, partnership, company, government institution and so on.',
        'partnership_kind' => 'Whether the partnership is registered or unregistered.',
        'company_kind' => 'Whether the company is public or private.',
        'govt_kind' => 'Whether the institution is federal or provincial.',
        'title_of_account' => 'The account title, exactly as the name on the CNIC or the registration. For a business account it must contain the business name.',
        'son_of' => 'The father\'s name.',
        'key_word' => 'The customer\'s secret word, used to identify the customer on the phone. It is stored encrypted and never printed.',
        'address_tehsil_district' => 'The tehsil or district of the address.',
        'address_city' => 'The city, village or raqba of the address.',
        'address_post_code' => 'The post code of the address.',
        'address_telephone' => 'The telephone number at this address.',
        'email' => 'The customer\'s e-mail address. It is mandatory for Internet Banking.',
        'mobile' => 'The customer\'s mobile number. It is mandatory for Mobile Banking and SMS alerts.',
        'fax' => 'The fax number, if any.',
        'hold_mail' => 'Whether the bank\'s mail is kept at the branch instead of being posted to the customer.',
        'business_hold_mail' => 'Whether the bank\'s mail is kept at the branch instead of being posted.',
        'a_title' => 'Mr., Mrs. or Ms.',
        'a_name' => 'The applicant\'s full name, as on the CNIC.',
        'a_parent_relation' => 'Son of (S/O), daughter of (D/O) or wife of (W/O).',
        'a_parent_name' => 'The father\'s or husband\'s name, as on the CNIC.',
        'a_gender' => 'The applicant\'s gender.',
        'a_marital_status' => 'Married or unmarried.',
        'a_dob' => 'The date of birth, as on the CNIC.',
        'preferred_language' => 'The language the customer prefers to be addressed in.',
        'a_nationality' => 'The nationality, for example Pakistani.',
        'a_country_of_residence' => 'The country the applicant lives in.',
        'a_id_type' => 'The identity document: CNIC, passport or alien registration card. It decides the format of the number below.',
        'a_id_number' => 'The number of the identity document chosen above.',
        'a_ntn' => 'The National Tax Number, if the applicant has one.',
        'a_occupation' => 'The applicant\'s occupation. Choosing "Other" opens a box to write it in.',
        'a_employer' => 'The name of the organisation the applicant works for.',
        'nok_name' => 'The name of the next of kin.',
        'nok_relationship' => 'How the next of kin is related to the customer, for example wife or son.',
        'nok_cnic' => 'The CNIC number of the next of kin.',
        'nok_telephone' => 'The telephone number of the next of kin.',
        'nok_address' => 'The address of the next of kin.',
        'business_name' => 'The name of the company or business, as registered.',
        'nature_of_business' => 'What the business does.',
        'commencement_date' => 'The date the business started.',
        'business_ntn' => 'The NTN of the business.',
        'business_cnic' => 'The owner\'s CNIC number, for a sole proprietorship.',
        'contact_persons' => 'The people to contact at the business: name, designation and telephone.',
        'bajk_relationships' => 'Accounts, loans or other facilities the business already has with BAJK.',
        'other_banks' => 'Accounts the customer holds with other banks.',
        'card_type' => 'The type of ATM/Debit card. Only for individual accounts and sole proprietorships.',
        'name_on_card' => 'The name to be printed on the card.',
        'supplementary_card' => 'Whether a supplementary card is needed. If yes, the prescribed form is filled separately.',
        'zakat_deduction' => 'Whether Zakat is deducted or the customer is exempt. An exemption needs the CZ-50 declaration.',
        'other_products' => 'Other BAJK products the customer is interested in.',
        'signing_authority' => 'Who operates the account: singly, jointly, or either or survivor.',
        'special_instructions' => 'Any special instruction written on the paper form.',
        'introducer_name' => 'The introducer\'s name.',
        'introducer_cnic' => 'The introducer\'s CNIC number.',
        'introducer_telephone' => 'The introducer\'s telephone number.',
        'introducer_address' => 'The introducer\'s address.',
        'introducer_bank_branch' => 'The introducer\'s bank and branch.',
        'introducer_account_no' => 'The introducer\'s account number.',
        'introducer_signed' => 'Tick once the introducer has signed the paper form.',
        'introducer_known_years' => 'How many years the introducer has known the applicant.',
        'introducer_known_months' => 'How many months, on top of the years.',
        'introducer_verified_by' => 'The name of the officer who verified the introduction.',
        'terms_accepted' => 'The customer accepts the Terms & Conditions and the Indemnity & Undertaking.',
        'signatories' => 'The applicants who sign, and whether their signature and stamp were taken.',
        'special_category' => 'The one special category of the account, for example illiterate or blind. Only one can be chosen; untick it to clear. For bank use only.',
        'kyc_customer_type' => 'How the customer came to the bank: walk-in, marketing or referred.',
        'kyc_business_customer_type' => 'How the customer came to the bank: walk-in, marketing or referred.',
        'kyc_referred_by' => 'The name of the person who referred the customer.',
        'kyc_business_referred_by' => 'The name of the person who referred the customer.',
        'kyc_public_figure' => 'Whether the customer is a public figure (politically exposed person).',
        'kyc_source_of_funds' => 'Where the customer\'s money comes from.',
        'kyc_transaction_mode' => 'How the customer will usually transact.',
        'kyc_purpose' => 'Why the account is being opened.',
        'kyc_beneficiary' => 'The person who really benefits from the account, if not the customer.',
        'kyc_beneficiary_relationship' => 'How that beneficiary is related to the customer.',
        'kyc_parent_company' => 'The parent company or group name.',
        'kyc_group_companies' => 'The other companies of the group.',
        'kyc_geographic_area' => 'The main area where the business operates.',
        'initial_deposit' => 'The amount deposited when the account is opened, in rupees.',
        'expected_average_balance' => 'The balance the account is expected to keep on average, in rupees.',
        'recommendation' => 'The sales staff or relationship manager who recommends the account: name and employee number.',
        'authorized_by_name' => 'The name of the officer who authorizes the account.',
        'authorized_by_employee_no' => 'The employee or P.A number of the authorizing officer.',
        'authorized_by_signed' => 'Tick once the authorizing officer has signed.',
        'checker_name' => 'The name of the branch supervisor or data entry checker.',
        'checker_employee_no' => 'The employee or P.A number of the checker.',
        'checker_signed' => 'Tick once the checker has signed.',
        'docs' => 'The documents obtained from the customer. Tick each one collected, then upload its scan on the same row.',
    ];

    /**
     * The help of one box.
     *
     * @param  array<string, mixed>  $field
     * @return array{title: string, note: string|null, rules: list<string>}
     */
    public static function for(array $field): array
    {
        return [
            'title' => rtrim(rtrim($field['label'], '*')),
            'note' => self::NOTES[self::key($field['name'])] ?? null,
            'rules' => self::rules($field),
        ];
    }

    /**
     * Field name => help, for every box of the form.
     *
     * @return array<string, array{title: string, note: string|null, rules: list<string>}>
     */
    public static function all(): array
    {
        $help = [];

        foreach (PaperFormSchema::sections() as $section) {
            foreach ($section['fields'] as $field) {
                if (! in_array($field['type'], ['heading', 'terms'], true)) {
                    $help[$field['name']] = self::for($field);
                }
            }
        }

        return $help;
    }

    private static function key(string $name): string
    {
        return match (true) {
            (bool) preg_match('/^a[12]_(.+)$/', $name, $m) => 'a_'.$m[1],
            (bool) preg_match('/^(mailing|permanent)_(tehsil_district|city|post_code|telephone)$/', $name, $m) => 'address_'.$m[2],
            (bool) preg_match('/^preferred_language_\d$/', $name) => 'preferred_language',
            str_starts_with($name, 'docs_') => 'docs',
            default => $name,
        };
    }

    /**
     * The rules of the box, in plain English, from its definition.
     *
     * @param  array<string, mixed>  $field
     * @return list<string>
     */
    private static function rules(array $field): array
    {
        $rules = [($field['required'] ?? false)
            ? 'Mandatory: the form cannot be submitted while it is empty.'
            : 'Optional.'];

        if ($field['readonly'] ?? false) {
            $rules[] = 'Filled in for you and cannot be changed.';
        }

        $byAnswer = $field['type'] === 'text' ? PaperFieldFormats::byAnswer($field['name']) : null;
        $format = $field['type'] === 'text' && $byAnswer === null ? PaperFieldFormats::forField($field['name']) : null;
        if ($format !== null && isset(PaperFormHelp::HINTS[$format])) {
            $rules[] = 'Format: '.PaperFormHelp::HINTS[$format];
        }

        // The identification number follows the identification type chosen above it.
        if ($byAnswer !== null) {
            $rules[] = 'Format: CNIC, 13 digits (the dashes are added for you); passport, 6 to 15 letters and digits; alien registration card, letters, digits, - and /.';
        }

        $rules[] = match ($field['type']) {
            'text', 'email' => 'Up to '.($field['max'] ?? 150).' characters.'.($field['type'] === 'email' ? ' Must be a valid e-mail address.' : ''),
            'secret' => 'Between '.($field['min'] ?? 6).' and '.($field['max'] ?? 150).' characters.',
            'textarea' => 'Up to '.($field['max'] ?? 2000).' characters.',
            'date' => ($field['past'] ?? false) ? 'A date before today.' : 'Today or an earlier date; never a future date.',
            'number' => 'A number, 0 or more'.(isset($field['max']) ? ', up to '.$field['max'] : '').'.',
            'radio', 'select' => 'Choose one: '.implode(', ', $field['options']).'.',
            'checks' => (isset($field['single']) ? 'Choose one only: ' : 'Choose all that apply: ').implode(', ', $field['options']).'.',
            'checkbox' => 'Tick when it is done.',
            'repeater' => 'Up to '.$field['rows'].' rows: '.implode(', ', array_column($field['columns'], 'label')).'.',
            default => '',
        };

        if (isset($field['other'])) {
            $rules[] = 'Choosing "Other" opens a box to write it in.';
        }

        if (($field['show'] ?? []) !== []) {
            $rules[] = 'Shown only when an earlier answer calls for it.';
        }

        return array_values(array_filter($rules));
    }
}
