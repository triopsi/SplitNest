<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Tiny key-value store for system settings, backed by the settings table.
 */
final class Settings
{
    /**
     * Read a setting value, falling back to the given default.
     */
    public static function get(string $key, ?string $default = null): ?string
    {
        return DB::table('settings')->where('key', $key)->value('value') ?? $default;
    }

    /**
     * Persist a setting value.
     */
    public static function set(string $key, string $value): void
    {
        DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value, 'updated_at' => now()]);
    }

    /** Prefer the first open settlement month from today unless the household opts out. */
    public static function preferOpenSettlementMonth(): bool
    {
        return self::get('dashboard_open_month', '1') === '1';
    }

    /**
     * Whether Gravatar avatars are shown for users and participants.
     */
    public static function gravatarEnabled(): bool
    {
        return self::get('gravatar_enabled', '0') === '1';
    }

    /**
     * The Gravatar fallback style (the d parameter), e.g. initials or monsterid.
     */
    public static function gravatarStyle(): string
    {
        return self::get('gravatar_style', 'initials') ?? 'initials';
    }

    /**
     * The configurable closing e-mail body template (default: translated).
     */
    public static function mailBody(): string
    {
        return self::get('mail_body') ?? __('mail.default_body');
    }
}
