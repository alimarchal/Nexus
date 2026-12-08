<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\AppSetting;
use App\Models\User;

/**
 * Whether the new and the old Account Opening Form may be started. Each is on unless switched off: first on the
 * Settings > Account opening forms page, otherwise by AOF_NEW_FORM_ENABLED / AOF_OLD_FORM_ENABLED in .env.
 * A switched-off form only stops new requests; a request already started on it carries on to the end.
 */
final class AccountOpeningForms
{
    /** @var list<string> */
    public const EDITIONS = ['new', 'old'];

    /** @var array<string, string> */
    public const LABELS = ['new' => 'New account opening form', 'old' => 'Old account opening form (BAJK paper form)'];

    /** The form's name inside a sentence: "the old account opening form (BAJK paper form)". */
    public static function nameInSentence(string $edition): string
    {
        return lcfirst(self::LABELS[$edition]);
    }

    public static function isEnabled(string $edition): bool
    {
        $key = self::settingKey($edition);

        return AppSetting::has($key)
            ? filter_var(AppSetting::value($key), FILTER_VALIDATE_BOOLEAN)
            : (bool) config('account_opening.forms.'.$edition, true);
    }

    /**
     * The editions that may be started, new first.
     *
     * @return list<string>
     */
    public static function enabled(): array
    {
        return array_values(array_filter(self::EDITIONS, self::isEnabled(...)));
    }

    /**
     * @param  array<string, bool>  $switches  edition => on
     */
    public static function save(array $switches, ?User $user = null): void
    {
        foreach (self::EDITIONS as $edition) {
            AppSetting::put(self::settingKey($edition), (bool) ($switches[$edition] ?? false), user: $user);
        }
    }

    /** Whether the page has saved a value, so .env no longer decides. */
    public static function isSaved(string $edition): bool
    {
        return AppSetting::has(self::settingKey($edition));
    }

    private static function settingKey(string $edition): string
    {
        return 'account_opening.forms.'.$edition;
    }
}
