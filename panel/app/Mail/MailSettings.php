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
        // The settings of an email API (Resend, SES, Postmark, Mailgun, Cloudflare): encrypted JSON.
        'api' => 'mail.api',
    ];

    /** How the connection is protected, and what Symfony Mailer needs for it. */
    public const array ENCRYPTIONS = [
        'starttls' => 'STARTTLS — port 587',
        'tls' => 'TLS — port 465',
        'none' => 'None — a local relay',
    ];

    /**
     * How the panel sends: an SMTP server, an email API, sendmail on this server, or the log
     * (panel/storage/logs/laravel.log) instead of sending. The drivers are installed.
     */
    public const array MAILER_LABELS = [
        'smtp' => 'SMTP server',
        'resend' => 'Resend',
        'ses' => 'Amazon SES',
        'postmark' => 'Postmark',
        'mailgun' => 'Mailgun',
        'cloudflare' => 'Cloudflare Email',
        'sendmail' => 'Sendmail on this server',
        'log' => 'Do not send: write each message to the log',
    ];

    public const array MAILERS = ['smtp', 'resend', 'ses', 'postmark', 'mailgun', 'cloudflare', 'sendmail', 'log'];

    /**
     * The fields of each email API: name => secret? Secret fields are never shown again; an empty
     * one keeps what is saved.
     *
     * @var array<string, array<string, bool>>
     */
    public const array API_FIELDS = [
        'resend' => ['resend_key' => true],
        'ses' => ['ses_key' => false, 'ses_secret' => true, 'ses_region' => false],
        'postmark' => ['postmark_token' => true, 'postmark_stream' => false],
        'mailgun' => ['mailgun_domain' => false, 'mailgun_secret' => true, 'mailgun_region' => false],
        'cloudflare' => ['cloudflare_account' => false, 'cloudflare_token' => true],
    ];

    /** Mailgun keeps EU and US accounts apart. */
    public const array MAILGUN_REGIONS = ['us' => 'United States (api.mailgun.net)', 'eu' => 'Europe (api.eu.mailgun.net)'];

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
            'api' => self::apiForForm(),
        ];
    }

    /**
     * The settings of the email APIs as the form shows them: plain values, and for secrets only
     * whether one is saved.
     *
     * @return array<string, string|bool>
     */
    private static function apiForForm(): array
    {
        $api = self::api();
        $form = [];
        foreach (self::API_FIELDS as $fields) {
            foreach ($fields as $field => $secret) {
                $form[$field] = $secret ? filled($api[$field] ?? null) : (string) ($api[$field] ?? '');
            }
        }

        return $form;
    }

    /** @return array<string, string> */
    private static function api(): array
    {
        $raw = self::saved()['api'] ?? '';
        if ($raw === '') {
            return [];
        }

        try {
            $api = json_decode(Crypt::decryptString($raw), true);
        } catch (Throwable) {
            return []; // APP_KEY changed: type them again
        }

        return is_array($api) ? array_map(strval(...), $api) : [];
    }

    /**
     * Save the settings; a null password keeps the saved one.
     *
     * @param  array{mailer: string, host: ?string, port: ?int, encryption: string, username: ?string, password: ?string, from_address: string, from_name: string, api?: array<string, ?string>}  $settings
     */
    public static function save(array $settings): void
    {
        // Secrets of the email APIs: an empty field keeps the saved one.
        $api = self::api();
        foreach ($settings['api'] ?? [] as $field => $value) {
            $secret = self::isSecret($field);
            if ($value !== null && $value !== '') {
                $api[$field] = (string) $value;
            } elseif (! $secret) {
                $api[$field] = '';
            }
        }

        $password = $settings['password'];
        $values = [
            'mailer' => $settings['mailer'],
            'host' => (string) $settings['host'],
            'port' => (string) ($settings['port'] ?? 587),
            'encryption' => $settings['encryption'],
            'username' => (string) $settings['username'],
            'from_address' => $settings['from_address'],
            'from_name' => $settings['from_name'],
            'api' => $api === [] ? '' : Crypt::encryptString(json_encode($api, JSON_THROW_ON_ERROR)),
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

    public static function isSecret(string $field): bool
    {
        foreach (self::API_FIELDS as $fields) {
            if (array_key_exists($field, $fields)) {
                return $fields[$field];
            }
        }

        return false;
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
        $api = self::api();

        // The email APIs read their own block of mail.mailers.
        config(match ($saved['mailer']) {
            'resend' => ['mail.mailers.resend' => ['transport' => 'resend', 'key' => $api['resend_key'] ?? '']],
            'ses' => ['mail.mailers.ses' => ['transport' => 'ses-v2', 'key' => $api['ses_key'] ?? '', 'secret' => $api['ses_secret'] ?? '', 'region' => ($api['ses_region'] ?? '') ?: 'us-east-1']],
            'postmark' => ['mail.mailers.postmark' => array_filter(['transport' => 'postmark', 'token' => $api['postmark_token'] ?? '', 'message_stream_id' => ($api['postmark_stream'] ?? '') ?: null])],
            'mailgun' => ['mail.mailers.mailgun' => ['transport' => 'mailgun', 'domain' => $api['mailgun_domain'] ?? '', 'secret' => $api['mailgun_secret'] ?? '', 'endpoint' => ($api['mailgun_region'] ?? 'us') === 'eu' ? 'api.eu.mailgun.net' : 'default', 'scheme' => 'https']],
            'cloudflare' => ['mail.mailers.cloudflare' => ['transport' => 'cloudflare', 'account_id' => $api['cloudflare_account'] ?? '', 'token' => $api['cloudflare_token'] ?? '']],
            // A fixed command: no admin types a command line the PHP user would run.
            'sendmail' => ['mail.mailers.sendmail' => ['transport' => 'sendmail', 'path' => '/usr/sbin/sendmail -bs -i']],
            default => [],
        });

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
