<?php

namespace Tests\Feature;

use App\Mail\MailSettings;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\SentMessage;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Settings → Email: the mail server, saved in the panel over panel/.env, and a test message.
 */
class EmailSettingsTest extends TestCase
{
    use RefreshDatabase;

    private const array SMTP = [
        'mailer' => 'smtp',
        'host' => 'smtp.example.org',
        'port' => 587,
        'encryption' => 'starttls',
        'username' => 'johnny@example.org',
        'password' => 's3cret-smtp-password',
        'from_address' => 'johnny@example.org',
        'from_name' => 'Johnny',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        // What panel/.env says on a server that was never told otherwise.
        config([
            'mail.default' => 'log',
            'mail.mailers.smtp' => ['transport' => 'smtp', 'scheme' => null, 'url' => null, 'host' => 'smtp.env.example', 'port' => 2525, 'username' => 'env-user', 'password' => 'env-password', 'timeout' => null],
            'mail.from' => ['address' => 'env@example.com', 'name' => 'Env'],
        ]);
        app()->forgetInstance(MailSettings::class.'.env');
    }

    private function signIn(): User
    {
        $user = User::factory()->create(['email' => 'jane@example.org']);
        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);

        return $user;
    }

    public function test_the_page_is_for_people_who_confirmed_it_is_them(): void
    {
        $this->get('/settings/email')->assertRedirect('/login');

        $this->actingAs(User::factory()->create());
        $this->get('/settings/email')->assertRedirect(route('password.confirm'));
        $this->put('/settings/email', self::SMTP)->assertRedirect(route('password.confirm'));
        $this->post('/settings/email/test', ['to' => 'x@example.org'])->assertRedirect(route('password.confirm'));

        $this->assertFalse(MailSettings::overridesEnv());
    }

    public function test_the_page_shows_what_env_says_until_something_is_saved(): void
    {
        $this->signIn();

        $this->get('/settings')->assertOk()->assertSee(route('email-settings.show'), false);
        $this->get('/settings/email')
            ->assertOk()
            ->assertSee('Now from the')
            ->assertSee('value="smtp.env.example"', false)
            ->assertSee('value="env-user"', false)
            ->assertSee('empty keeps the saved one')
            ->assertDontSee('env-password')
            ->assertSee('value="jane@example.org"', false)
            ->assertDontSee('Use panel/.env');
    }

    public function test_saved_settings_win_over_env_and_the_password_is_encrypted(): void
    {
        $this->signIn();

        $this->put('/settings/email', self::SMTP)->assertRedirect('/settings/email')->assertSessionHasNoErrors();

        $this->assertSame('smtp', config('mail.default'));
        $this->assertSame('smtp.example.org', config('mail.mailers.smtp.host'));
        $this->assertSame(587, config('mail.mailers.smtp.port'));
        $this->assertSame('smtp', config('mail.mailers.smtp.scheme'));
        $this->assertTrue(config('mail.mailers.smtp.require_tls'));
        $this->assertSame('s3cret-smtp-password', config('mail.mailers.smtp.password'));
        $this->assertSame(['address' => 'johnny@example.org', 'name' => 'Johnny'], config('mail.from'));

        $stored = DB::table('settings')->where('key', 'mail.password')->value('value');
        $this->assertNotSame('s3cret-smtp-password', $stored);
        $this->assertSame('s3cret-smtp-password', Crypt::decryptString($stored));

        // Never the password in the page, nor in the audit log.
        $this->get('/settings/email')->assertOk()->assertSee('Saved here')->assertDontSee('s3cret-smtp-password')->assertSee('Use panel/.env');
        $entry = AuditLog::query()->where('event', 'settings.email.updated')->sole();
        $this->assertSame('changed', $entry->properties['password_change']);
        $this->assertStringNotContainsString('s3cret', json_encode($entry->properties));
        $this->assertStringNotContainsString('johnny@example.org"', json_encode(array_diff_key($entry->properties, ['from_address' => 1])));
    }

    public function test_saved_settings_apply_on_every_request(): void
    {
        $this->signIn();
        $this->put('/settings/email', self::SMTP);

        // A fresh start: .env again, then what is saved over it.
        config(['mail.default' => 'log', 'mail.mailers.smtp.host' => 'smtp.env.example']);
        MailSettings::apply();

        $this->assertSame('smtp', config('mail.default'));
        $this->assertSame('smtp.example.org', config('mail.mailers.smtp.host'));
    }

    public function test_an_empty_password_keeps_the_saved_one_and_it_can_be_removed(): void
    {
        $this->signIn();
        $this->put('/settings/email', self::SMTP);

        $this->put('/settings/email', ['password' => ''] + self::SMTP)->assertSessionHasNoErrors();
        $this->assertSame('s3cret-smtp-password', config('mail.mailers.smtp.password'));

        $this->put('/settings/email', ['password' => '', 'forget_password' => '1'] + self::SMTP)->assertSessionHasNoErrors();
        $this->assertNull(config('mail.mailers.smtp.password'));
    }

    public function test_saving_without_a_password_the_first_time_keeps_the_one_of_env(): void
    {
        $this->signIn();

        $this->put('/settings/email', ['password' => null] + self::SMTP)->assertSessionHasNoErrors();

        $this->assertSame('env-password', config('mail.mailers.smtp.password'));
    }

    public function test_encryption_choices(): void
    {
        $this->signIn();

        $this->put('/settings/email', ['encryption' => 'tls', 'port' => 465] + self::SMTP);
        $this->assertSame('smtps', config('mail.mailers.smtp.scheme'));
        $this->assertFalse(config('mail.mailers.smtp.require_tls'));
        $this->assertSame('tls', MailSettings::current()['encryption']);

        $this->put('/settings/email', ['encryption' => 'none', 'port' => 25, 'username' => '', 'password' => '', 'forget_password' => '1'] + self::SMTP);
        $this->assertSame('smtp', config('mail.mailers.smtp.scheme'));
        $this->assertFalse(config('mail.mailers.smtp.auto_tls'));
        $this->assertNull(config('mail.mailers.smtp.username'));
        $this->assertSame('none', MailSettings::current()['encryption']);
    }

    public function test_what_is_not_valid_is_refused(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->signIn();

        $this->put('/settings/email', ['host' => ''] + self::SMTP)->assertSessionHasErrors('host');
        $this->put('/settings/email', ['host' => 'smtp.example.org; rm -rf /'] + self::SMTP)->assertSessionHasErrors('host');
        $this->put('/settings/email', ['port' => 70000] + self::SMTP)->assertSessionHasErrors('port');
        $this->put('/settings/email', ['encryption' => 'ssl'] + self::SMTP)->assertSessionHasErrors('encryption');
        $this->put('/settings/email', ['mailer' => 'mandrill'] + self::SMTP)->assertSessionHasErrors('mailer');
        $this->put('/settings/email', ['from_address' => 'not an address'] + self::SMTP)->assertSessionHasErrors('from_address');

        $this->assertFalse(MailSettings::overridesEnv());

        // Writing to the log needs no server.
        $this->put('/settings/email', ['mailer' => 'log', 'host' => '', 'port' => null] + self::SMTP)->assertSessionHasNoErrors();
        $this->assertSame('log', config('mail.default'));
    }

    public function test_a_test_message_is_sent_with_the_saved_settings(): void
    {
        $this->signIn();
        $this->put('/settings/email', self::SMTP);
        Mail::fake();

        $this->post('/settings/email/test', ['to' => 'ops@example.org'])
            ->assertRedirect('/settings/email')
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', fn (string $status) => str_contains($status, 'Test message sent to ops@example.org'));

        $this->assertSame(1, AuditLog::query()->where('event', 'settings.email.tested')->count());
    }

    public function test_a_test_message_that_fails_says_why(): void
    {
        $this->signIn();
        // Nothing listens on this port: the mail server's error comes back as it is.
        $this->put('/settings/email', ['host' => '127.0.0.1', 'port' => 1, 'encryption' => 'none'] + self::SMTP);

        $this->post('/settings/email/test', ['to' => 'ops@example.org'])
            ->assertRedirect('/settings/email')
            ->assertSessionHasErrors('to');
        $this->assertStringStartsWith('The test message was not sent: Connection could not be established', session('errors')->first('to'));

        $this->assertSame(1, AuditLog::query()->where('event', 'settings.email.test-failed')->count());
    }

    public function test_a_test_message_written_to_the_log_says_so(): void
    {
        $this->signIn();

        $this->post('/settings/email/test', ['to' => 'ops@example.org'])
            ->assertSessionHas('status', fn (string $status) => str_contains($status, 'written to storage/logs/laravel.log'));
    }

    public function test_back_to_env(): void
    {
        $this->signIn();
        $this->put('/settings/email', self::SMTP);

        $this->delete('/settings/email')->assertRedirect('/settings/email');

        $this->assertFalse(MailSettings::overridesEnv());
        $this->assertSame(0, DB::table('settings')->where('key', 'like', 'mail.%')->count());
        $this->assertSame('log', config('mail.default'));
        $this->assertSame('smtp.env.example', config('mail.mailers.smtp.host'));
        $this->assertSame('env-password', config('mail.mailers.smtp.password'));
    }

    public function test_the_tls_scheme_of_older_env_files_is_read_as_starttls(): void
    {
        foreach (['tls' => 'smtp', 'TLS' => 'smtp', 'starttls' => 'smtp', 'ssl' => 'smtps', 'smtp' => 'smtp', 'smtps' => 'smtps', '' => null] as $env => $scheme) {
            putenv("MAIL_SCHEME={$env}");
            $_ENV['MAIL_SCHEME'] = $_SERVER['MAIL_SCHEME'] = $env;
            $config = require config_path('mail.php');
            $this->assertSame($scheme, $config['mailers']['smtp']['scheme'], "MAIL_SCHEME={$env}");
        }

        putenv('MAIL_SCHEME');
        unset($_ENV['MAIL_SCHEME'], $_SERVER['MAIL_SCHEME']);
    }

    public function test_a_password_saved_under_another_app_key_is_dropped_not_fatal(): void
    {
        $this->signIn();
        $this->put('/settings/email', self::SMTP);
        DB::table('settings')->where('key', 'mail.password')->update(['value' => 'eyJpdiI6Im5vdC1vdXJzIn0=']);

        MailSettings::apply();

        $this->assertNull(config('mail.mailers.smtp.password'));
        $this->get('/settings/email')->assertOk();
    }

    public function test_sent_messages_use_the_saved_sender(): void
    {
        $this->signIn();
        $this->put('/settings/email', ['mailer' => 'log', 'host' => '', 'port' => null] + self::SMTP);

        $sent = Mail::raw('hello', fn ($message) => $message->to('ops@example.org')->subject('x'));

        $this->assertInstanceOf(SentMessage::class, $sent);
        $this->assertSame('johnny@example.org', $sent->getOriginalMessage()->getFrom()[0]->getAddress());
        $this->assertSame('Johnny', $sent->getOriginalMessage()->getFrom()[0]->getName());
    }

    public function test_email_apis_are_configured_and_their_secrets_kept(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->signIn();
        $base = ['encryption' => 'starttls', 'from_address' => 'johnny@example.org', 'from_name' => 'Johnny'];

        $this->put('/settings/email', ['mailer' => 'resend', 'resend_key' => 'nope'] + $base)->assertSessionHasErrors('resend_key');
        $this->put('/settings/email', ['mailer' => 'resend'] + $base)->assertSessionHasErrors('resend_key');
        $this->put('/settings/email', ['mailer' => 'resend', 'resend_key' => 're_secret_123'] + $base)->assertSessionHasNoErrors();
        $this->assertSame('resend', config('mail.default'));
        $this->assertSame(['transport' => 'resend', 'key' => 're_secret_123'], config('mail.mailers.resend'));
        $this->assertStringNotContainsString('re_secret', (string) DB::table('settings')->where('key', 'mail.api')->value('value'));
        $this->get('/settings/email')->assertOk()->assertDontSee('re_secret_123')->assertSee('empty keeps the saved one');

        // Saved again without typing it: kept.
        $this->put('/settings/email', ['mailer' => 'resend', 'resend_key' => ''] + $base)->assertSessionHasNoErrors();
        $this->assertSame('re_secret_123', config('mail.mailers.resend.key'));

        $this->put('/settings/email', ['mailer' => 'ses', 'ses_key' => 'AKIAEXAMPLE12345', 'ses_secret' => 'sek', 'ses_region' => 'eu-south-1'] + $base)->assertSessionHasNoErrors();
        $this->assertSame(['transport' => 'ses-v2', 'key' => 'AKIAEXAMPLE12345', 'secret' => 'sek', 'region' => 'eu-south-1'], config('mail.mailers.ses'));

        $this->put('/settings/email', ['mailer' => 'mailgun', 'mailgun_domain' => 'mg.example.org', 'mailgun_secret' => 'key-1', 'mailgun_region' => 'eu'] + $base)->assertSessionHasNoErrors();
        $this->assertSame('api.eu.mailgun.net', config('mail.mailers.mailgun.endpoint'));

        $this->put('/settings/email', ['mailer' => 'postmark', 'postmark_token' => 'pm-token'] + $base)->assertSessionHasNoErrors();
        $this->assertSame('pm-token', config('mail.mailers.postmark.token'));

        $this->put('/settings/email', ['mailer' => 'cloudflare', 'cloudflare_account' => str_repeat('a1', 16), 'cloudflare_token' => 'cf'] + $base)->assertSessionHasNoErrors();
        $this->assertSame('cf', config('mail.mailers.cloudflare.token'));

        $this->put('/settings/email', ['mailer' => 'sendmail'] + $base)->assertSessionHasNoErrors();
        $this->assertSame('/usr/sbin/sendmail -bs -i', config('mail.mailers.sendmail.path'));
    }

    public function test_every_driver_is_installed(): void
    {
        foreach (['resend', 'ses', 'postmark', 'mailgun', 'cloudflare', 'sendmail'] as $mailer) {
            config(['mail.mailers.'.$mailer => match ($mailer) {
                'resend' => ['transport' => 'resend', 'key' => 're_x'],
                'ses' => ['transport' => 'ses-v2', 'key' => 'AKIA', 'secret' => 's', 'region' => 'eu-west-1'],
                'postmark' => ['transport' => 'postmark', 'token' => 't'],
                'mailgun' => ['transport' => 'mailgun', 'domain' => 'mg.example.org', 'secret' => 's', 'endpoint' => 'default', 'scheme' => 'https'],
                'cloudflare' => ['transport' => 'cloudflare', 'account_id' => 'a', 'token' => 't'],
                'sendmail' => ['transport' => 'sendmail', 'path' => '/usr/sbin/sendmail -bs -i'],
            }]);

            $this->assertNotNull(app('mail.manager')->mailer($mailer)->getSymfonyTransport(), $mailer);
        }
    }
}
