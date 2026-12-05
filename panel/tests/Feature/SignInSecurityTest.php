<?php

namespace Tests\Feature;

use App\Audit\Audit;
use App\Mail\SignInCode;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Passkeys and codes by email as second factors, and the audit log that records sign-ins and changes.
 */
class SignInSecurityTest extends TestCase
{
    use RefreshDatabase;

    private function withPasskey(User $user, string $credentialId = 'Y3JlZGVudGlhbC1qYW5l'): User
    {
        $user->passkeys()->create(['name' => 'Laptop', 'credential_id' => $credentialId, 'credential' => ['publicKey' => 'x']]);

        return $user;
    }

    public function test_a_password_is_followed_by_a_passkey_of_the_same_account(): void
    {
        $jane = $this->withPasskey(User::factory()->create());
        $this->withPasskey(User::factory()->create(), 'Y3JlZGVudGlhbC1qb2hu');

        $this->post('/login', ['email' => $jane->email, 'password' => 'password'])->assertRedirect('/two-factor-challenge');
        $this->assertGuest();

        $this->get('/two-factor-challenge')->assertOk()->assertViewHas('methods', ['passkey'])->assertSee('Use a passkey or a security key');

        $options = $this->getJson('/two-factor-challenge/passkey/options')->assertOk()->json('options');
        $this->assertSame(['Y3JlZGVudGlhbC1qYW5l'], array_column($options['allowCredentials'], 'id'));

        $this->postJson('/two-factor-challenge/passkey', ['credential' => ['id' => 'bm9wZQ', 'rawId' => 'bm9wZQ', 'type' => 'public-key', 'response' => ['clientDataJSON' => 'e30', 'authenticatorData' => 'AA', 'signature' => 'AA']]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('credential');
        $this->assertGuest();
    }

    public function test_codes_by_email_are_switched_on_with_a_code_and_then_asked_after_the_password(): void
    {
        Mail::fake();
        $jane = User::factory()->create();

        $this->actingAs($jane)->withSession(['auth.password_confirmed_at' => time()]);
        $this->post(route('settings.email-codes.send'))->assertRedirect();
        $this->put(route('settings.email-codes.enable'), ['code' => Mail::sent(SignInCode::class)->last()->code])->assertSessionHasNoErrors();
        $this->assertTrue($jane->fresh()->usesEmailCodes());
        $this->post('/logout');

        $this->post('/login', ['email' => $jane->email, 'password' => 'password'])->assertRedirect(route('email-code.show'));
        $this->post(route('email-code.store'), ['code' => Mail::sent(SignInCode::class)->last()->code])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($jane);
    }

    public function test_the_audit_log_records_sign_ins_failures_and_panel_actions(): void
    {
        $jane = User::factory()->create(['email' => 'jane@example.org']);

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->post('/login', ['email' => 'jane@example.org', 'password' => 'wrong']);
        $this->post('/login', ['email' => 'jane@example.org', 'password' => 'password']);

        $failed = AuditLog::query()->where('event', 'auth.failed')->sole();
        $this->assertSame('jane@example.org', $failed->subject_label);
        $this->assertSame('203.0.113.9', $failed->ip_address);
        $this->assertSame((string) $jane->id, AuditLog::query()->where('event', 'auth.login')->sole()->actor_id);

        $this->post(route('settings.tokens.store'), ['name' => 'Backups'])->assertRedirect();
        $this->assertSame('jane@example.org', AuditLog::query()->where('event', 'settings.tokens.store')->sole()->actor_label);

        $this->get(route('audit.index', ['event' => 'auth.failed']))->assertOk()->assertViewHas('entries', fn ($entries): bool => $entries->total() === 1);
        $this->assertStringContainsString('auth.failed', $this->get(route('audit.export'))->assertOk()->streamedContent());
    }

    public function test_a_deleted_account_keeps_its_history_but_not_who_it_was(): void
    {
        $jane = User::factory()->create(['email' => 'jane@example.org']);
        Audit::access('auth.login', $jane);

        $jane->delete();

        $this->assertSame(0, AuditLog::query()->where('actor_label', 'jane@example.org')->orWhere('subject_label', 'jane@example.org')->count());
        $this->assertStringStartsWith('Deleted account #', AuditLog::query()->where('event', 'auth.login')->sole()->actor_label);
    }

    public function test_single_sign_on_is_set_up_from_the_panel(): void
    {
        $this->actingAs(User::factory()->create())->withSession(['auth.password_confirmed_at' => time()]);

        $this->get(route('sso.providers.index'))->assertOk()->assertSee('Add a provider');

        $this->post(route('sso.providers.store'), [
            'name' => 'Checkin', 'preset' => 'checkin', 'issuer' => 'https://checkin.example.org', 'client_id' => 'johnny',
            'client_secret' => 'secret', 'scopes' => 'openid profile email roles', 'email_claim' => 'email', 'enabled' => '1',
        ])->assertSessionHasNoErrors();

        $this->get(route('sso.providers.index'))->assertOk()->assertSee('https://checkin.example.org')->assertSee('/auth/sso/checkin/callback');
        $this->assertSame('sso_providers.created', AuditLog::query()->where('event', 'sso_providers.created')->sole()->event);
        $this->assertArrayNotHasKey('client_secret', AuditLog::query()->where('event', 'sso_providers.created')->sole()->properties['attributes']);
    }

    public function test_the_code_by_email_page_shows_where_the_code_went(): void
    {
        Mail::fake();
        $jane = User::factory()->create(['email' => 'jane@example.org']);
        $jane->forceFill(['email_two_factor_at' => now()])->save();

        $this->post('/login', ['email' => 'jane@example.org', 'password' => 'password'])->assertRedirect(route('email-code.show'));
        $this->get(route('email-code.show'))->assertOk()->assertSee('j•••@example.org');
    }
}
