<?php

namespace App\Sso;

use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * "Single sign-on only": passwords and passkeys are kept for administrators alone. Remembered in the
 * `settings` table.
 */
final class SsoSettings
{
    private const string ONLY = 'sso.only';

    public static function only(): bool
    {
        try {
            return DB::table('settings')->where('key', self::ONLY)->value('value') === '1';
        } catch (Throwable) {
            // Before the migrations have run there is nothing to read: passwords work.
            return false;
        }
    }

    public static function setOnly(bool $enabled): void
    {
        DB::table('settings')->updateOrInsert(['key' => self::ONLY], ['value' => $enabled ? '1' : '0', 'updated_at' => now(), 'created_at' => now()]);
    }
}
