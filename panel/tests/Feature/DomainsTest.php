<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\SsoProvider;
use App\Models\User;
use App\Services\JohnnyDomains;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Process\PendingProcess;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

/**
 * Settings → Domains: the domains of the S3 API and of the panel, moved by `johnny domains` as root.
 */
class DomainsTest extends TestCase
{
    use RefreshDatabase;

    private string $statePath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->statePath = sys_get_temp_dir().'/johnny-domains-test-'.uniqid().'.json';

        config([
            'app.url' => 'https://panel.example.com',
            'services.garage.endpoint' => 'https://s3.example.com',
            'services.johnny.binary' => '/usr/local/bin/johnny',
            'services.johnny.domains.state' => $this->statePath,
            'services.johnny.domains.sudo' => true,
        ]);
    }

    protected function tearDown(): void
    {
        @unlink($this->statePath);

        parent::tearDown();
    }

    /**
     * `sudo -n johnny domains status` answers $status over a standard install, and
     * `sudo -n johnny domains start` answers $start (it starts the change by default).
     *
     * @param  array<string, mixed>  $status
     */
    private function fakeDomains(array $status = [], ?ProcessResult $start = null): void
    {
        $status += [
            's3' => ['domain' => 's3.example.com', 'managed' => true, 'reason' => ''],
            'panel' => ['domain' => 'panel.example.com', 'managed' => true, 'reason' => ''],
        ];

        Process::fake(fn (PendingProcess $process) => match (last((array) $process->command)) {
            'status' => Process::result(json_encode($status)),
            'start' => $start ?? Process::result('{"ok":true,"unit":"johnny-domains-1"}'),
            default => Process::result(),
        });
    }

    /** The command lines the sudoers file allows, and what was written on standard input. */
    private function assertStarted(string $request): void
    {
        Process::assertRan(fn (PendingProcess $process) => $process->command === ['sudo', '-n', '/usr/local/bin/johnny', 'domains', 'start']
            && $process->input === $request);
    }

    private function assertNotStarted(): void
    {
        Process::assertDidntRun(fn (PendingProcess $process) => last((array) $process->command) === 'start');
    }

    private function signIn(): User
    {
        $user = User::factory()->create(['email' => 'jane@example.org']);
        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);

        return $user;
    }

    public function test_the_page_is_for_people_who_signed_in_and_confirmed_it_is_them(): void
    {
        $this->fakeDomains();

        $this->get('/settings/domains')->assertRedirect('/login');
        $this->put('/settings/domains', ['s3_domain' => 'storage.example.org'])->assertRedirect('/login');
        $this->get('/settings/domains/status')->assertRedirect('/login');

        $this->actingAs(User::factory()->create());
        $this->get('/settings/domains')->assertRedirect(route('password.confirm'));
        $this->put('/settings/domains', ['s3_domain' => 'storage.example.org'])->assertRedirect(route('password.confirm'));

        Process::assertNothingRan();
    }

    public function test_the_page_shows_where_the_s3_api_and_the_panel_answer(): void
    {
        $this->fakeDomains();
        $this->signIn();

        $this->get('/settings/domains')
            ->assertOk()
            ->assertSee('https://s3.example.com')
            ->assertSee('https://panel.example.com')
            ->assertSee('name="s3_domain"', false)
            ->assertSee('name="panel_domain"', false)
            ->assertSee('sudo johnny domains set')
            ->assertDontSee('Last change')
            ->assertDontSee('window.location.reload()', false);

        Process::assertRan(fn (PendingProcess $process) => $process->command === ['sudo', '-n', '/usr/local/bin/johnny', 'domains', 'status']);
        $this->assertNotStarted();

        $this->get('/settings')->assertOk()->assertSee(route('domains.show'), false);
    }

    public function test_without_the_root_tool_the_page_says_where_the_domains_are_set(): void
    {
        Process::fake(fn () => Process::result('', 'sudo: a password is required', 1));
        $this->signIn();

        $this->get('/settings/domains')
            ->assertOk()
            ->assertSee('The domains are set on the server')
            ->assertSee('s3.example.com')
            ->assertSee('panel.example.com')
            ->assertDontSee('name="s3_domain"', false);

        $this->put('/settings/domains', ['s3_domain' => 'storage.example.org'])
            ->assertRedirect('/settings/domains')
            ->assertSessionHasErrors('domains');
        $this->assertNotStarted();
    }

    public function test_a_caddy_file_changed_by_hand_is_left_to_its_owner(): void
    {
        $this->fakeDomains([
            's3' => ['domain' => 's3.example.com', 'managed' => false, 'reason' => 'custom'],
            'panel' => ['domain' => '', 'managed' => false, 'reason' => 'missing'],
        ]);
        $this->signIn();

        $this->get('/settings/domains')
            ->assertOk()
            ->assertSee('/etc/caddy/johnny.caddy) was changed by hand')
            ->assertSee('/etc/caddy/johnny-panel.caddy is not there')
            // The panel still names its own address.
            ->assertSee('https://panel.example.com')
            ->assertDontSee('name="s3_domain"', false)
            ->assertDontSee('name="panel_domain"', false);

        $this->put('/settings/domains', ['s3_domain' => 'storage.example.org'])->assertSessionHasErrors('s3_domain');
        $this->assertNotStarted();
    }

    public function test_moving_the_s3_api_starts_the_root_tool_with_the_domain_on_standard_input(): void
    {
        $this->fakeDomains();
        $jane = $this->signIn();

        $this->put('/settings/domains', ['s3_domain' => 'storage.example.org'])
            ->assertRedirect('/settings/domains')
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status');

        $this->assertStarted('{"s3":"storage.example.org"}');

        // Who asked for it and what, once: the outcome is on the page and in the server's log.
        $entry = AuditLog::query()->where('event', 'like', 'domains.%')->sole();
        $this->assertSame('domains.change-started', $entry->event);
        $this->assertSame((string) $jane->id, $entry->actor_id);
        $this->assertSame(['s3' => ['from' => 's3.example.com', 'to' => 'storage.example.org']], $entry->properties);
    }

    public function test_moving_the_panel_and_what_people_paste(): void
    {
        $this->fakeDomains();
        $this->signIn();

        $this->put('/settings/domains', ['panel_domain' => ' https://Admin.Example.org/ '])->assertSessionHasNoErrors();
        $this->assertStarted('{"panel":"admin.example.org"}');

        // Both at once, as `johnny domains set --s3 … --panel …` does; a domain it already has is left out.
        $this->put('/settings/domains', ['s3_domain' => 'storage.example.org.', 'panel_domain' => 'admin.example.org'])->assertSessionHasNoErrors();
        $this->assertStarted('{"s3":"storage.example.org","panel":"admin.example.org"}');

        $this->put('/settings/domains', ['s3_domain' => 'S3.example.com', 'panel_domain' => 'console.example.org'])->assertSessionHasNoErrors();
        $this->assertStarted('{"panel":"console.example.org"}');
    }

    public function test_what_cannot_be_a_domain_never_reaches_the_root_tool(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->fakeDomains();
        $this->signIn();

        foreach (['localhost', '203.0.113.10', 'exa mple.com', '-bad.example.com', 'example.com; reboot', '$(reboot).example.com', "example.com\nimport /etc/passwd", '*.example.com', str_repeat('a', 64).'.example.com'] as $name) {
            $this->put('/settings/domains', ['s3_domain' => $name])->assertSessionHasErrors('s3_domain');
            $this->put('/settings/domains', ['panel_domain' => $name])->assertSessionHasErrors('panel_domain');
        }

        $this->put('/settings/domains', ['s3_domain' => 's3.example.com'])->assertSessionHasErrors(['s3_domain' => 'Nothing to change: it answers on that domain already.']);
        $this->put('/settings/domains', [])->assertSessionHasErrors('s3_domain');
        $this->put('/settings/domains', ['s3_domain' => 'panel.example.com'])->assertSessionHasErrors(['s3_domain' => 'The S3 API and the panel need a domain each.']);
        $this->put('/settings/domains', ['panel_domain' => 's3.example.com'])->assertSessionHasErrors('panel_domain');
        $this->put('/settings/domains', ['s3_domain' => 'one.example.org', 'panel_domain' => 'one.example.org'])->assertSessionHasErrors('s3_domain');

        $this->assertNotStarted();
        $this->assertSame(0, AuditLog::query()->where('event', 'like', 'domains.%')->count());
    }

    public function test_what_the_root_tool_refuses_is_said_in_its_words(): void
    {
        $this->fakeDomains(start: Process::result('', 'nowhere.example.org does not resolve: point its DNS record (A or AAAA) to this server first, then try again', 2));
        $this->signIn();

        $this->put('/settings/domains', ['s3_domain' => 'nowhere.example.org'])
            ->assertRedirect('/settings/domains')
            ->assertSessionHasErrors(['domains' => 'The domains were not changed: nowhere.example.org does not resolve: point its DNS record (A or AAAA) to this server first, then try again.']);

        $this->assertSame(0, AuditLog::query()->where('event', 'like', 'domains.%')->count());
        // What was typed is still in the field.
        $this->get('/settings/domains')->assertSee('value="nowhere.example.org"', false);
    }

    public function test_a_change_under_way_is_followed(): void
    {
        $state = [
            'status' => 'running',
            'message' => 'Getting the certificate of admin.example.org (up to 120 seconds)',
            'log' => ['[2026-12-12 10:00:00] Moving the panel to admin.example.org'],
            'change' => ['panel' => ['from' => 'panel.example.com', 'to' => 'admin.example.org']],
        ];
        $this->fakeDomains($state);
        file_put_contents($this->statePath, json_encode($state));
        $this->signIn();

        // Every few seconds the page asks the file the root tool writes, not root.
        $this->getJson('/settings/domains/status')
            ->assertOk()
            ->assertExactJson([
                'running' => true,
                'status' => 'running',
                'message' => 'Getting the certificate of admin.example.org (up to 120 seconds)',
                'log' => ['[2026-12-12 10:00:00] Moving the panel to admin.example.org'],
                'panel_url' => 'https://admin.example.org/settings/domains',
            ]);
        Process::assertNothingRan();

        $this->get('/settings/domains')
            ->assertOk()
            ->assertSee('Getting the certificate of admin.example.org')
            ->assertSee('Moving the panel to admin.example.org')
            ->assertSee('data-panel-url="https://admin.example.org/settings/domains"', false)
            ->assertSee('window.location.reload()', false)
            ->assertSee('disabled', false);

        // A second change waits for the first: the root tool says so.
        $this->fakeDomains($state, Process::result('', 'an update or another change of domains is running: try again when it is done', 2));
        $this->put('/settings/domains', ['s3_domain' => 'storage.example.org'])->assertSessionHasErrors('domains');
    }

    public function test_the_status_without_a_state_file_is_quiet(): void
    {
        $this->signIn();

        $this->getJson('/settings/domains/status')->assertOk()->assertExactJson(['running' => false, 'status' => null, 'message' => null, 'log' => [], 'panel_url' => null]);

        // A file that names something that is not a domain sends nobody anywhere.
        file_put_contents($this->statePath, json_encode(['status' => 'running', 'change' => ['panel' => ['to' => 'evil.example.org/x?']]]));
        $this->getJson('/settings/domains/status')->assertOk()->assertJson(['running' => true, 'panel_url' => null]);

        file_put_contents($this->statePath, 'not json');
        $this->getJson('/settings/domains/status')->assertOk()->assertJson(['running' => false]);
    }

    public function test_the_last_change_and_what_is_left_to_do_after_it(): void
    {
        SsoProvider::factory()->create(['slug' => 'acme', 'name' => 'Acme ID']);
        $this->fakeDomains([
            's3' => ['domain' => 'storage.example.org', 'managed' => true, 'reason' => ''],
            'panel' => ['domain' => 'admin.example.org', 'managed' => true, 'reason' => ''],
            'status' => 'ok',
            'message' => 'The S3 API answers on storage.example.org (it was s3.example.com). The panel answers on admin.example.org (it was panel.example.com).',
            'finished_at' => now()->subMinutes(3)->toIso8601String(),
            'change' => ['s3' => ['from' => 's3.example.com', 'to' => 'storage.example.org'], 'panel' => ['from' => 'panel.example.com', 'to' => 'admin.example.org']],
            'log' => ['[2026-12-12 10:00:40] The certificate is there: switching'],
        ]);
        $this->signIn();

        $this->get('/settings/domains')
            ->assertOk()
            ->assertSee('Last change')
            ->assertSee('The S3 API answers on storage.example.org (it was s3.example.com).')
            ->assertSee('3 minutes ago')
            ->assertSee('to every app that used')
            ->assertSee('were removed: add yours again')
            ->assertSee('/auth/sso/{name}/callback')
            ->assertSee('The certificate is there: switching')
            ->assertDontSee('window.location.reload()', false);
    }

    public function test_a_change_that_failed_shows_why(): void
    {
        $this->fakeDomains([
            'status' => 'failed',
            'message' => 'No certificate for storage.example.org after 120 seconds: the DNS must point to this server, with ports 80 and 443 open. The domains are as they were.',
            'change' => ['s3' => ['from' => 's3.example.com', 'to' => 'storage.example.org']],
            'log' => ['[2026-12-12 10:02:00] FAILED: No certificate for storage.example.org after 120 seconds'],
        ]);
        $this->signIn();

        $response = $this->get('/settings/domains')
            ->assertOk()
            ->assertSee('No certificate for storage.example.org after 120 seconds')
            ->assertSee('FAILED: No certificate for storage.example.org')
            ->assertSee('https://s3.example.com')
            ->assertDontSee('to every app that used');

        // The log of a change that failed is open.
        $this->assertMatchesRegularExpression('/<details class="log"\s+open\s*>/', (string) $response->getContent());
    }

    public function test_passkeys_are_forgotten_when_the_panel_has_moved(): void
    {
        $jane = User::factory()->create();
        $jane->passkeys()->create(['name' => 'Laptop', 'credential_id' => 'Y3JlZGVudGlhbC1qYW5l', 'credential' => ['publicKey' => 'x']]);
        $jane->passkeys()->create(['name' => 'YubiKey', 'credential_id' => 'Y3JlZGVudGlhbC1rZXk', 'credential' => ['publicKey' => 'y']]);

        $this->artisan('johnny:passkeys:forget')->expectsOutputToContain('2 passkeys removed')->assertSuccessful();

        $this->assertSame(0, $jane->passkeys()->count());
        // No passkey left to ask for at the second step: the password signs in again.
        $this->post('/login', ['email' => $jane->email, 'password' => 'password'])->assertRedirect(route('dashboard'));
        $this->assertSame(['removed' => 2, 'reason' => 'panel-domain-changed'], AuditLog::query()->where('event', 'passkeys.forgotten')->sole()->properties);

        $this->artisan('johnny:passkeys:forget')->expectsOutputToContain('No passkeys to remove')->assertSuccessful();
        $this->assertSame(1, AuditLog::query()->where('event', 'passkeys.forgotten')->count());
    }

    public function test_domain_names(): void
    {
        $this->assertSame('storage.example.org', JohnnyDomains::clean(' HTTPS://Storage.Example.org/ '));
        $this->assertSame('storage.example.org', JohnnyDomains::clean('storage.example.org.'));
        $this->assertSame('', JohnnyDomains::clean(null));

        foreach (['storage.example.org', 'a.b.c.example.co.uk', 's3-eu.example.com', 'xn--caf-dma.example', 'example.xn--p1ai'] as $domain) {
            $this->assertTrue(JohnnyDomains::valid($domain), $domain);
        }
        foreach (['', 'localhost', 'example', '203.0.113.10', 'a..example.com', '.example.com', 'exa_mple.com', 'example.com/path', 'example.com:8443', "example.com\n", str_repeat('a.', 127).'com'] as $name) {
            $this->assertFalse(JohnnyDomains::valid($name), $name);
        }
    }

    public function test_the_command_lines_are_the_ones_of_the_sudoers_file(): void
    {
        $domains = app(JohnnyDomains::class);
        $sudoers = (string) file_get_contents(base_path('../config/johnny-panel.sudoers.example'));

        foreach ([['status'], ['start']] as $args) {
            $command = $domains->command($args);
            $this->assertSame(['sudo', '-n'], array_slice($command, 0, 2));
            $this->assertStringContainsString(implode(' ', array_slice($command, 2)), $sudoers);
        }

        config(['services.johnny.domains.sudo' => false]);
        $this->assertSame(['/usr/local/bin/johnny', 'domains', 'status'], $domains->command(['status']));
    }
}
