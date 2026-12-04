<?php

namespace App\Services\CoreBanking;

use App\Models\AppSetting;
use App\Models\User;
use InvalidArgumentException;

/**
 * The core banking settings in force: what was saved on Settings > Core banking, otherwise config/core_banking.php
 * (.env). New (digital) form requests go to the NEW core banking system and old (printed) form requests to the OLD
 * one, each with its own endpoint, token, timeout and attachment mode.
 */
class CoreBankingSettings
{
    /** @var array<int, string> */
    public const EDITIONS = ['new', 'old'];

    /** @var array<int, string> */
    public const ATTACHMENT_MODES = ['inline', 'reference'];

    private const PREFIX = 'core_banking.';

    /** Master switch: no push to either system when off. */
    public function enabled(): bool
    {
        return $this->bool('enabled', (bool) config('core_banking.enabled', true));
    }

    public function label(string $edition): string
    {
        return (string) ($this->string($this->editionKey($edition, 'label')) ?: config("core_banking.editions.{$edition}.label", ucfirst($edition).' core banking system'));
    }

    public function editionEnabled(string $edition): bool
    {
        return $this->enabled() && $this->bool($this->editionKey($edition, 'enabled'), (bool) config("core_banking.editions.{$edition}.enabled", true));
    }

    /** The real endpoint saved for this edition, without the sandbox fallback. */
    public function configuredEndpoint(string $edition): ?string
    {
        $value = $this->string($this->editionKey($edition, 'endpoint'), config("core_banking.editions.{$edition}.endpoint"));

        return filled($value) ? $value : null;
    }

    /** Where pushes of this edition go: the configured endpoint, otherwise this edition's sandbox when it is on. */
    public function endpoint(string $edition): ?string
    {
        return $this->configuredEndpoint($edition)
            ?? ($this->sandboxEnabled() ? route('api.core-banking.sandbox.receive', ['edition' => $edition]) : null);
    }

    public function usesSandbox(string $edition): bool
    {
        return $this->configuredEndpoint($edition) === null && $this->sandboxEnabled();
    }

    public function token(string $edition): ?string
    {
        $token = $this->string($this->editionKey($edition, 'token'), config("core_banking.editions.{$edition}.token"));

        if (blank($token) && $this->usesSandbox($edition)) {
            $token = $this->sandboxToken();
        }

        return filled($token) ? $token : null;
    }

    public function hasToken(string $edition): bool
    {
        return filled($this->string($this->editionKey($edition, 'token'), config("core_banking.editions.{$edition}.token")));
    }

    public function timeout(string $edition): int
    {
        return max(1, min(300, (int) $this->string($this->editionKey($edition, 'timeout'), (string) config("core_banking.editions.{$edition}.timeout", 30))));
    }

    public function attachments(string $edition): string
    {
        $mode = $this->string($this->editionKey($edition, 'attachments'), config("core_banking.editions.{$edition}.attachments", 'inline'));

        return in_array($mode, self::ATTACHMENT_MODES, true) ? $mode : 'inline';
    }

    public function attachmentMaxKb(): int
    {
        return max(1, (int) $this->string('attachment_max_kb', (string) config('core_banking.attachment_max_kb', 10240)));
    }

    public function sandboxEnabled(): bool
    {
        return $this->bool('sandbox.enabled', (bool) config('core_banking.sandbox.enabled'));
    }

    public function sandboxToken(): ?string
    {
        $token = $this->string('sandbox.token', config('core_banking.sandbox.token'));

        return filled($token) ? $token : null;
    }

    /**
     * Save the settings of the form on Settings > Core banking. A blank token field keeps the saved token;
     * "clear" removes it.
     *
     * @param  array<string, mixed>  $data
     */
    public function save(array $data, ?User $user): void
    {
        AppSetting::put(self::PREFIX.'enabled', (bool) ($data['enabled'] ?? false), user: $user);
        AppSetting::put(self::PREFIX.'attachment_max_kb', (int) ($data['attachment_max_kb'] ?? 10240), user: $user);
        AppSetting::put(self::PREFIX.'sandbox.enabled', (bool) ($data['sandbox_enabled'] ?? false), user: $user);

        if (! empty($data['sandbox_token_clear'])) {
            AppSetting::put(self::PREFIX.'sandbox.token', '', user: $user);
        } elseif (filled($data['sandbox_token'] ?? null)) {
            AppSetting::put(self::PREFIX.'sandbox.token', (string) $data['sandbox_token'], encrypted: true, user: $user);
        }

        foreach (self::EDITIONS as $edition) {
            $values = $data[$edition] ?? [];
            AppSetting::put(self::PREFIX.$this->editionKey($edition, 'label'), trim((string) ($values['label'] ?? '')) ?: null, user: $user);
            AppSetting::put(self::PREFIX.$this->editionKey($edition, 'enabled'), (bool) ($values['enabled'] ?? false), user: $user);
            AppSetting::put(self::PREFIX.$this->editionKey($edition, 'endpoint'), trim((string) ($values['endpoint'] ?? '')), user: $user);
            AppSetting::put(self::PREFIX.$this->editionKey($edition, 'timeout'), (int) ($values['timeout'] ?? 30), user: $user);
            AppSetting::put(self::PREFIX.$this->editionKey($edition, 'attachments'), (string) ($values['attachments'] ?? 'inline'), user: $user);

            if (! empty($values['token_clear'])) {
                AppSetting::put(self::PREFIX.$this->editionKey($edition, 'token'), '', user: $user);
            } elseif (filled($values['token'] ?? null)) {
                AppSetting::put(self::PREFIX.$this->editionKey($edition, 'token'), (string) $values['token'], encrypted: true, user: $user);
            }
        }
    }

    /**
     * What the settings page shows: everything but the secrets themselves.
     *
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        $editions = [];
        foreach (self::EDITIONS as $edition) {
            $editions[$edition] = [
                'label' => $this->label($edition),
                'enabled' => $this->bool($this->editionKey($edition, 'enabled'), (bool) config("core_banking.editions.{$edition}.enabled", true)),
                'endpoint' => $this->configuredEndpoint($edition),
                'effective_endpoint' => $this->endpoint($edition),
                'uses_sandbox' => $this->usesSandbox($edition),
                'has_token' => $this->hasToken($edition),
                'timeout' => $this->timeout($edition),
                'attachments' => $this->attachments($edition),
            ];
        }

        return [
            'enabled' => $this->enabled(),
            'attachment_max_kb' => $this->attachmentMaxKb(),
            'sandbox_enabled' => $this->sandboxEnabled(),
            'has_sandbox_token' => $this->sandboxToken() !== null,
            'editions' => $editions,
        ];
    }

    public static function assertEdition(string $edition): void
    {
        if (! in_array($edition, self::EDITIONS, true)) {
            throw new InvalidArgumentException("Unknown form edition [{$edition}].");
        }
    }

    private function editionKey(string $edition, string $name): string
    {
        self::assertEdition($edition);

        return "editions.{$edition}.{$name}";
    }

    private function string(string $key, ?string $default = null): ?string
    {
        $value = AppSetting::value(self::PREFIX.$key);

        return $value === null ? $default : (string) $value;
    }

    private function bool(string $key, bool $default): bool
    {
        $value = AppSetting::value(self::PREFIX.$key);

        return $value === null ? $default : $value === '1';
    }
}
