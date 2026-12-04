<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * One application setting changed on a Settings page. Read with AppSetting::value('core_banking.new.endpoint'),
 * which falls back to the given default when the setting was never saved. Secrets are stored encrypted.
 *
 * @property string $key
 * @property string|null $value
 * @property bool $is_encrypted
 */
class AppSetting extends Model
{
    private const CACHE_KEY = 'app-settings:v1';

    protected $fillable = ['key', 'value', 'is_encrypted', 'updated_by'];

    protected function casts(): array
    {
        return ['is_encrypted' => 'boolean'];
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** The saved value (decrypted), or $default when it was never saved or the table does not exist yet. */
    public static function value(string $key, mixed $default = null): mixed
    {
        $all = self::allValues();

        return array_key_exists($key, $all) ? $all[$key] : $default;
    }

    /** Whether the setting has been saved (even as an empty value). */
    public static function has(string $key): bool
    {
        return array_key_exists($key, self::allValues());
    }

    /** Save a value; null removes the setting so the default applies again. */
    public static function put(string $key, mixed $value, bool $encrypted = false, ?User $user = null): void
    {
        if ($value === null) {
            self::query()->where('key', $key)->delete();
        } else {
            $stored = is_bool($value) ? ($value ? '1' : '0') : (string) $value;
            self::query()->updateOrCreate(['key' => $key], [
                'value' => $encrypted ? Crypt::encryptString($stored) : $stored,
                'is_encrypted' => $encrypted,
                'updated_by' => $user?->id,
            ]);
        }

        Cache::forget(self::CACHE_KEY);
    }

    /**
     * Every saved setting, decrypted. The cache holds the stored (still encrypted) values only.
     *
     * @return array<string, string|null>
     */
    public static function allValues(): array
    {
        return array_map(
            fn (array $row): ?string => $row[1] && $row[0] !== null ? rescue(fn () => Crypt::decryptString($row[0]), null, false) : $row[0],
            self::storedValues(),
        );
    }

    /**
     * @return array<string, array{0: string|null, 1: bool}>
     */
    private static function storedValues(): array
    {
        try {
            $cached = Cache::get(self::CACHE_KEY);
            if (is_array($cached)) {
                return $cached;
            }
            if (! Schema::hasTable('app_settings')) {
                return [];
            }

            $rows = self::query()->get(['key', 'value', 'is_encrypted'])
                ->mapWithKeys(fn (self $setting): array => [$setting->key => [$setting->value, (bool) $setting->is_encrypted]])
                ->all();
            Cache::forever(self::CACHE_KEY, $rows);

            return $rows;
        } catch (Throwable) {
            return [];
        }
    }

    public static function flushCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
