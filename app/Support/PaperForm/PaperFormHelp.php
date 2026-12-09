<?php

declare(strict_types=1);

namespace App\Support\PaperForm;

/**
 * Short help for each section of the old paper form, shown in the small "?" window next to the section title,
 * and the one-line hint under a box that has a format (CNIC, phone …).
 */
final class PaperFormHelp
{
    /** @var array<string, string> */
    public const SECTIONS = [
        'header' => 'The branch code and branch name come from the branch chosen when the request was started and cannot be changed here. Copy the account number and relationship ID from the top of the paper form. The date is today or an earlier date.',
        'currency_type' => 'One form opens one account, so choose one account type only: either a Pak Rupee account or a Foreign Currency account. For a Foreign Currency account, also choose its currency.',
        'nature' => 'Whether the account is for an individual (single or joint) or a business. The sections that follow change with this answer; boxes that no longer apply are cleared and not saved.',
        'particulars' => 'The account title as the name on the CNIC, the key word, the mailing and permanent addresses and the contact numbers. The mobile number is needed for Mobile Banking.',
        'personal' => 'The personal details of each applicant. The identification type decides the format of the number: a CNIC has 13 digits and the dashes are added for you; a passport has 6 to 15 letters and digits.',
        'next_of_kin' => 'The name, relationship, CNIC and telephone number of the next of kin.',
        'business' => 'The business name and nature, the office and registered addresses, the office e-mail and fax, the NTN, and the owner\'s CNIC for a sole proprietorship.',
        'bajk_relationships' => 'Accounts, loans or cards the business already has with BAJK: the branch code and the number.',
        'other_banks' => 'Relationships with other banks, up to two.',
        'wallet' => 'The ATM/Debit card requested with the account and the name to print on it.',
        'zakat' => 'Whether Zakat is deducted. An exemption needs the CZ-50 declaration.',
        'products' => 'Other BAJK products the customer is interested in.',
        'operating' => 'Who operates the account: singly, jointly, or either or survivor.',
        'special_instructions' => 'Any special instruction written on the paper form.',
        'introducer' => 'The introducer\'s name, CNIC, telephone, bank and branch, and account number.',
        'terms' => 'The customer reads and accepts the Terms & Conditions. This is needed before the form can be submitted.',
        'signatures' => 'The applicants who sign, and whether their signature and stamp were taken. Upload the signature images below the form.',
        'bank_use' => 'For bank use only.',
        'kyc_individual' => 'KYC: the type of customer, source of funds, usual mode of transaction, purpose and ultimate beneficiary.',
        'kyc_business' => 'KYC: the type of customer, the group companies, the area of activity and the ultimate beneficiary.',
        'recommendation' => 'The sales staff or relationship manager who recommends the account: name and employee number.',
        'authorization' => 'The names and employee or P.A numbers of the authorizing officer and the checker.',
        'documents' => 'The documents obtained from the customer. The list follows the Nature of Account in section 3. Tick each document collected and upload its scan on the same row.',
    ];

    /** @var array<string, string> */
    public const HINTS = [
        'cnic' => '13 digits; the dashes are added for you.',
        'phone' => 'Digits; a leading +, spaces and dashes are allowed.',
        'ntn' => '7 digits and a check digit (1234567-8), or a 13-digit CNIC.',
        'postcode' => '5 digits.',
        'digits' => 'Digits only.',
        'code' => 'Letters, digits, - and / only.',
        'name' => 'Letters only (English or Urdu), spaces, . \' -',
    ];
}
