<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Settings → Account: the name, the email you sign in with, and the password.
 */
class AccountTest extends TestCase
{
    use RefreshDatabase;

    private function signIn(): User
    {
        $user = User::factory()->create(['name' => 'Jane', 'email' => 'jane@example.org', 'password' => Hash::make('old-password-123')]);
        $this->actingAs($user);

        return $user;
    }

    public function test_settings_shows_the_account(): void
    {
        $this->signIn();

        $this->get('/settings')
            ->assertOk()
            ->assertSee('id="account"', false)
            ->assertSee('value="Jane"', false)
            ->assertSee('value="jane@example.org"', false)
            ->assertSee('you sign in with it')
            ->assertSee('name="current_password"', false)
            ->assertSee('name="password_confirmation"', false)
            ->assertSee(route('user-profile-information.update'), false)
            ->assertSee(route('user-password.update'), false);
    }

    public function test_the_name_changes_without_the_password(): void
    {
        $jane = $this->signIn();

        $this->from('/settings')->put('/user/profile-information', ['name' => 'Jane Doe', 'email' => 'jane@example.org'])
            ->assertRedirect('/settings')
            ->assertSessionHasNoErrors();

        $this->assertSame('Jane Doe', $jane->fresh()->name);
        $this->get('/settings')->assertSee('Account saved.');
    }

    public function test_the_email_you_sign_in_with_changes_with_the_password(): void
    {
        $jane = $this->signIn();

        $this->from('/settings')->put('/user/profile-information', ['name' => 'Jane', 'email' => 'new@example.org'])
            ->assertSessionHasErrorsIn('updateProfileInformation', 'current_password');
        $this->assertSame('jane@example.org', $jane->fresh()->email);

        // A wrong password: the page shows the error by its field, with the password field open.
        $this->from('/settings')->put('/user/profile-information', ['name' => 'Jane', 'email' => 'new@example.org', 'current_password' => 'wrong']);
        $this->get('/settings')->assertSee('to change the email')->assertSee('The provided password does not match your current password.');
        $this->assertSame('jane@example.org', $jane->fresh()->email);

        $this->from('/settings')->put('/user/profile-information', ['name' => 'Jane', 'email' => ' New@Example.org ', 'current_password' => 'old-password-123'])
            ->assertSessionHasNoErrors();
        $this->assertSame('new@example.org', $jane->fresh()->email);

        // And it is the new email that signs in.
        auth()->logout();
        $this->post('/login', ['email' => 'new@example.org', 'password' => 'old-password-123'])->assertRedirect(route('dashboard'));
    }

    public function test_an_email_another_account_has_is_refused(): void
    {
        User::factory()->create(['email' => 'taken@example.org']);
        $jane = $this->signIn();

        $this->from('/settings')->put('/user/profile-information', ['name' => 'Jane', 'email' => 'taken@example.org', 'current_password' => 'old-password-123'])
            ->assertSessionHasErrorsIn('updateProfileInformation', 'email');

        $this->assertSame('jane@example.org', $jane->fresh()->email);
    }

    public function test_the_password_changes_with_the_current_one(): void
    {
        $jane = $this->signIn();

        $this->from('/settings')->put('/user/password', ['current_password' => 'wrong', 'password' => 'a-new-password-456', 'password_confirmation' => 'a-new-password-456'])
            ->assertSessionHasErrorsIn('updatePassword', 'current_password');
        $this->from('/settings')->put('/user/password', ['current_password' => 'old-password-123', 'password' => 'a-new-password-456', 'password_confirmation' => 'another'])
            ->assertSessionHasErrorsIn('updatePassword', 'password');
        $this->assertTrue(Hash::check('old-password-123', $jane->fresh()->password));

        $this->from('/settings')->put('/user/password', ['current_password' => 'old-password-123', 'password' => 'a-new-password-456', 'password_confirmation' => 'a-new-password-456'])
            ->assertRedirect('/settings')
            ->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('a-new-password-456', $jane->fresh()->password));
        $this->get('/settings')->assertSee('Password changed.');

        $entry = AuditLog::query()->where('event', 'account.password-changed')->sole();
        $this->assertStringNotContainsString('a-new-password', json_encode($entry->properties));
    }
}
