<?php

namespace App\Mail;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * How the panel sends email (password resets, codes by email), as set in Settings → Email. Kept in
 * the `settings` table — the password encrypted with APP_KEY — and laid over what panel/.env says
 * on every request: with nothing saved, .env is what counts, as before.
 */
final class MailSettings
{
    /** The rows of the `settings` table, by field. */
    private const array KEYS = [
        'mailer' => 'mail.mailer',
        'host' => 'mail.host',
        'port' => 'mail.port',
        'encryption' => 'mail.encryption',
        'username' => 'mail.username',
        'password' => 'mail.password',
        'from_address' => 'mail.from_address',
        'from_name' => 'mail.from_name',
    ];

    /** How the connection is protected, and what Symfony Mailer needs for it. */
    public const array ENCRYPTIONS = [
        'starttls' => 'STARTTLS — port 587',
        'tls' => 'TLS — port 465',
        'none' => 'None — a local relay',
    ];

    /** smtp sends; log writes each message to panel/storage/logs/laravel.log instead. */
    public const array MAILERS = ['smtp', 'log'];

    /**
     * What is saved, by field; empty when the panel follows panel/.env. The password is never
     * returned, only whether there is one.
     *
     * @return array<string, string>
     */
    public static function saved(): array
    {
        try {
            $rows = DB::table('settings')->whereIn('key', array_values(self::KEYS))->pluck('value', 'key');
        } catch (Throwable) {
            return []; // before the migrations: nothing to read
        }

        $saved = [];
        foreach (self::KEYS as $field => $key) {
            if ($rows->has($key)) {
                $saved[$field] = (string) $rows[$key];
            }
        }

        return isset($saved['mailer']) ? $saved : [];
    }

    public static function overridesEnv(): bool
    {
        return self::saved() !== [];
    }

    /**
     * What the panel sends with now, saved or from .env, as the form shows it.
     *
     * @return array{mailer: string, host: string, port: int, encryption: string, username: string, has_password: bool, from_address: string, from_name: string}
     */
    public static function current(): array
    {
        $smtp = (array) config('mail.mailers.smtp');
        $scheme = (string) ($smtp['scheme'] ?? '');
        $port = (int) ($smtp['port'] ?? 587);

        return [
            'mailer' => in_array(config('mail.default'), self::MAILERS, true) ? (string) config('mail.default') : 'smtp',
            'host' => (string) ($smtp['host'] ?? ''),
            'port' => $port,
            'encryption' => match (true) {
                ($smtp['auto_tls'] ?? true) === false => 'none',
                $scheme === 'smtps' || ($scheme === '' && $port === 465) => 'tls',
                default => 'starttls',
            },
            'username' => (string) ($smtp['username'] ?? ''),
            'has_password' => filled($smtp['password'] ?? null),
            'from_address' => (string) config('mail.from.address'),
            'from_name' => (string) config('mail.from.name'),
        ];
    }

    /**
     * Save the settings; a null password keeps the saved one.
     *
     * @param  array{mailer: string, host: ?string, port: ?int, encryption: string, username: ?string, password: ?string, from_address: string, from_name: string}  $settings
     */
    public static function save(array $settings): void
    {
        $password = $settings['password'];
        $values = [
            'mailer' => $settings['mailer'],
            'host' => (string) $settings['host'],
            'port' => (string) ($settings['port'] ?? 587),
            'encryption' => $settings['encryption'],
            'username' => (string) $settings['username'],
            'from_address' => $settings['from_address'],
            'from_name' => $settings['from_name'],
        ];

        if ($password !== null) {
            $values['password'] = $password === '' ? '' : Crypt::encryptString($password);
        } elseif (! array_key_exists('password', self::saved())) {
            // Saved for the first time without a password: keep the one .env had.
            $fromEnv = (string) config('mail.mailers.smtp.password');
            $values['password'] = $fromEnv === '' ? '' : Crypt::encryptString($fromEnv);
        }

        DB::transaction(function () use ($values): void {
            foreach ($values as $field => $value) {
                DB::table('settings')->updateOrInsert(['key' => self::KEYS[$field]], ['value' => $value, 'updated_at' => now(), 'created_at' => now()]);
            }
        });

        self::apply();
    }

    /** Back to panel/.env. */
    public static function forget(): void
    {
        DB::table('settings')->whereIn('key', array_values(self::KEYS))->delete();
        $env = self::env();
        config(['mail.default' => $env['default'], 'mail.mailers.smtp' => $env['smtp'], 'mail.from' => $env['from']]);
        self::purge();
    }

    /**
     * What .env set, before anything saved was laid over it: taken once per application.
     *
     * @return array{default: mixed, smtp: array<string, mixed>, from: mixed}
     */
    private static function env(): array
    {
        if (! app()->bound(self::class.'.env')) {
            app()->instance(self::class.'.env', [
                'default' => config('mail.default'),
                'smtp' => (array) config('mail.mailers.smtp'),
                'from' => config('mail.from'),
            ]);
        }

        return app(self::class.'.env');
    }

    /**
     * Lay what is saved over the configuration of .env. Called on every boot; again after a save.
     */
    public static function apply(): void
    {
        $env = self::env();

        $saved = self::saved();
        if ($saved === []) {
            return;
        }

        $password = '';
        if (($saved['password'] ?? '') !== '') {
            try {
                $password = Crypt::decryptString($saved['password']);
            } catch (Throwable) {
                $password = ''; // APP_KEY changed: the password has to be typed again
            }
        }

        $encryption = $saved['encryption'] ?? 'starttls';

        config([
            'mail.default' => $saved['mailer'],
            'mail.mailers.smtp' => array_merge($env['smtp'], [
                'url' => null,
                'host' => $saved['host'] ?? '',
                'port' => (int) ($saved['port'] ?? 587),
                'scheme' => $encryption === 'tls' ? 'smtps' : 'smtp',
                // STARTTLS is required, not just tried: no silent fallback to plain text.
                'require_tls' => $encryption === 'starttls',
                'auto_tls' => $encryption !== 'none',
                'username' => ($saved['username'] ?? '') !== '' ? $saved['username'] : null,
                'password' => $password !== '' ? $password : null,
            ]),
            'mail.from' => ['address' => $saved['from_address'] ?? '', 'name' => $saved['from_name'] ?? ''],
        ]);

        self::purge();
    }

    /** The mailers already built keep their old settings: build them again. */
    private static function purge(): void
    {
        if (app()->resolved('mail.manager')) {
            app('mail.manager')->forgetMailers();
        }
    }
}
