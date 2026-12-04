<?php

declare(strict_types=1);

namespace App\Support\PaperForm;

use Closure;

/**
 * What each text box of the old paper form may hold. A format gives the server check (regex), the browser check
 * (pattern, inputmode, maxlength, placeholder) and the mask that types the dashes of a CNIC. Formats are matched to
 * fields by name, so PaperFormSections keeps the paper's order and wording untouched.
 */
final class PaperFieldFormats
{
    /**
     * @var array<string, array{regex: string, pattern: string, inputmode: string, max: int, placeholder: string, message: string}>
     */
    public const FORMATS = [
        // Pakistani CNIC / NICOP / POC: 13 digits written 12345-1234567-1.
        'cnic' => ['regex' => '/^\d{5}-\d{7}-\d$/', 'pattern' => '\d{5}-\d{7}-\d', 'inputmode' => 'numeric', 'max' => 15, 'placeholder' => '12345-1234567-1', 'message' => 'must be a CNIC like 12345-1234567-1 (13 digits).'],
        // Mobile, landline or fax: digits, optionally a leading + and spaces or dashes; 7 to 15 digits (E.164).
        'phone' => ['regex' => '/^\+?\d[\d \-]{5,18}\d$/', 'pattern' => '\+?\d[\d \-]{5,18}\d', 'inputmode' => 'tel', 'max' => 20, 'placeholder' => '0300-1234567', 'message' => 'must be a phone number: digits, a leading + and spaces or dashes only.'],
        // FBR NTN: 7 digits and a check digit (1234567-8), or the 13-digit CNIC of an individual.
        'ntn' => ['regex' => '/^(\d{7}-?\d|\d{7}|\d{13}|\d{5}-\d{7}-\d)$/', 'pattern' => '\d{7}-?\d|\d{7}|\d{13}|\d{5}-\d{7}-\d', 'inputmode' => 'numeric', 'max' => 15, 'placeholder' => '1234567-8', 'message' => 'must be an NTN like 1234567-8, or a 13-digit CNIC.'],
        // Pakistan Post codes are five digits.
        'postcode' => ['regex' => '/^\d{5}$/', 'pattern' => '\d{5}', 'inputmode' => 'numeric', 'max' => 5, 'placeholder' => '10250', 'message' => 'must be a 5-digit post code.'],
        // Any country's post code (letters, digits, space, dash), for addresses that may be abroad.
        'postal' => ['regex' => '/^[A-Za-z0-9][A-Za-z0-9 \-]{1,9}$/', 'pattern' => '[A-Za-z0-9][A-Za-z0-9 \-]{1,9}', 'inputmode' => 'text', 'max' => 10, 'placeholder' => '', 'message' => 'must be a post code of letters, digits, spaces or dashes (up to 10).'],
        // A local number without its country code (the code has its own box).
        'local_phone' => ['regex' => '/^\d[\d \-]{4,16}\d$/', 'pattern' => '\d[\d \-]{4,16}\d', 'inputmode' => 'tel', 'max' => 18, 'placeholder' => '', 'message' => 'must be a number of digits (spaces or dashes allowed), without the country code.'],
        'digits' => ['regex' => '/^\d+$/', 'pattern' => '\d+', 'inputmode' => 'numeric', 'max' => 20, 'placeholder' => '', 'message' => 'may contain digits only.'],
        // Account, loan, card, employee and registration numbers: letters, digits, dash, slash.
        'code' => ['regex' => '/^[A-Za-z0-9][A-Za-z0-9\-\/]*$/', 'pattern' => '[A-Za-z0-9][A-Za-z0-9\-\/]*', 'inputmode' => 'text', 'max' => 40, 'placeholder' => '', 'message' => 'may contain letters, digits, - and / only.'],
        'passport' => ['regex' => '/^[A-Za-z0-9]{6,15}$/', 'pattern' => '[A-Za-z0-9]{6,15}', 'inputmode' => 'text', 'max' => 15, 'placeholder' => 'AB1234567', 'message' => 'must be a passport number of 6 to 15 letters and digits.'],
        // A person's name (English or Urdu letters), with spaces, dots, apostrophes and dashes.
        'name' => ['regex' => "/^[\\p{L}\\p{M}][\\p{L}\\p{M} .'\\-]*$/u", 'pattern' => "[\\p{L}\\p{M}][\\p{L}\\p{M} .'\\-]*", 'inputmode' => 'text', 'max' => 150, 'placeholder' => '', 'message' => 'may contain letters, spaces, dots, apostrophes and dashes only.'],
    ];

    /**
     * Fields whose format follows another answer: the identification number follows the identification type.
     *
     * @var array<string, array{field: string, map: array<string, string>}>
     */
    private const BY_ANSWER = [
        'a1_id_number' => ['field' => 'a1_id_type', 'map' => ['cnic' => 'cnic', 'passport' => 'passport', 'alien_card' => 'code']],
        'a2_id_number' => ['field' => 'a2_id_type', 'map' => ['cnic' => 'cnic', 'passport' => 'passport', 'alien_card' => 'code']],
    ];

    /** The format of a top-level text field, or null for free text. */
    public static function forField(string $name): ?string
    {
        return match (true) {
            (bool) preg_match('/_cnic$/', $name) => 'cnic',
            (bool) preg_match('/(^|_)(mobile|fax|telephone)$/', $name) => 'phone',
            (bool) preg_match('/(^|_)ntn$/', $name) => 'ntn',
            (bool) preg_match('/_post_code$/', $name) => 'postcode',
            $name === 'branch_code' => 'digits',
            in_array($name, ['account_no', 'relationship_id', 'introducer_account_no'], true), (bool) preg_match('/_employee_no$/', $name) => 'code',
            (bool) preg_match('/^a\d_(name|parent_name|nationality|country_of_residence)$/', $name),
            in_array($name, ['son_of', 'nok_name', 'nok_relationship', 'introducer_name', 'introducer_verified_by', 'authorized_by_name', 'checker_name', 'name_on_card'], true),
            (bool) preg_match('/^preferred_language_\d$/', $name) => 'name',
            default => null,
        };
    }

    /** NADRA documents carry the 13-digit CNIC number; a passport its own; anything else letters, digits, - and /. */
    public static function forDocumentCode(?string $code): string
    {
        return match ($code) {
            'CNIC', 'SNIC', 'NICOP', 'POC', 'CRC_B_FORM' => 'cnic',
            'PASSPORT' => 'passport',
            default => 'code',
        };
    }

    /** A CNIC typed as 13 digits (or with spaces) gets its dashes. */
    public static function dashCnic(mixed $value): mixed
    {
        if (! is_string($value) || ! preg_match('/^\d{13}$/', $digits = (string) preg_replace('/[\s\-]/', '', $value))) {
            return is_string($value) ? trim($value) : $value;
        }

        return substr($digits, 0, 5).'-'.substr($digits, 5, 7).'-'.substr($digits, 12);
    }

    /** The format of a repeater cell. */
    public static function forColumn(string $column): ?string
    {
        return match ($column) {
            'telephone' => 'phone',
            'branch_code' => 'digits',
            'account_no', 'employee_no' => 'code',
            'name' => 'name',
            default => null,
        };
    }

    /**
     * For an identification number: the answer that picks its format and the format per answer.
     *
     * @return array{field: string, map: array<string, string>}|null
     */
    public static function byAnswer(string $name): ?array
    {
        return self::BY_ANSWER[$name] ?? null;
    }

    /**
     * The format that applies to a field for these answers.
     *
     * @param  array<string, mixed>  $values
     */
    public static function resolve(string $name, array $values): ?string
    {
        if ($dynamic = self::byAnswer($name)) {
            return $dynamic['map'][(string) ($values[$dynamic['field']] ?? '')] ?? 'code';
        }

        return self::forField($name);
    }

    /**
     * Tidy what was typed before it is checked: surrounding spaces go, and a CNIC typed as 13 digits (or with spaces)
     * gets its dashes, so 8210111111111 is kept as 82101-1111111-1.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public static function normalize(array $values): array
    {
        foreach ($values as $name => $value) {
            if (! is_string($value) || ! is_string($name)) {
                continue;
            }
            $value = trim($value);
            if (self::resolve($name, $values) === 'cnic' && preg_match('/^\d{13}$/', $digits = preg_replace('/[\s\-]/', '', $value))) {
                $value = substr($digits, 0, 5).'-'.substr($digits, 5, 7).'-'.substr($digits, 12);
            }
            $values[$name] = $value;
        }

        return $values;
    }

    /** The server check of a format, with a message that says what is expected. */
    public static function rule(string $format): Closure
    {
        $definition = self::FORMATS[$format];

        return function (string $attribute, mixed $value, Closure $fail) use ($definition): void {
            if ($value !== null && $value !== '' && (! is_string($value) || ! preg_match($definition['regex'], $value))) {
                $fail(':attribute '.$definition['message']);
            }
        };
    }
}
