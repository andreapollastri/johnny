<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\FakesJohnnyCli;
use Tests\TestCase;

/**
 * Settings → Users: admins add, change and remove accounts, and assign buckets to users.
 */
class UsersTest extends TestCase
{
    use FakesJohnnyCli, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fakeJohnny();
        $this->admin = User::factory()->create(['email' => 'admin@example.org']);
        $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()]);
    }

    public function test_the_list_shows_roles_and_buckets(): void
    {
        User::factory()->asUser(['media'])->create(['name' => 'Ugo', 'email' => 'ugo@example.org']);

        $this->get('/settings/users')->assertOk()
            ->assertSee('admin@example.org')->assertSee('you')
            ->assertSee('ugo@example.org')->assertSee('media')
            ->assertSee('Add a user');
        $this->get('/settings')->assertSee(route('users.index'), false);
    }

    public function test_an_admin_adds_a_user_with_buckets(): void
    {
        $this->get('/settings/users/new')->assertOk()->assertSee('media')->assertSee('tenant-acme')->assertDontSee('value="default"', false);

        $this->post('/settings/users', [
            'name' => 'Ugo', 'email' => 'Ugo@Example.org', 'role' => 'user',
            'password' => 'a-long-password-1', 'password_confirmation' => 'a-long-password-1',
            'buckets' => ['media', 'default', 'not-a-bucket'],
        ])->assertSessionHasNoErrors();

        $ugo = User::query()->where('email', 'ugo@example.org')->sole();
        $this->assertFalse($ugo->isAdmin());
        $this->assertSame(['media'], $ugo->bucketNames());
        $this->assertTrue(Hash::check('a-long-password-1', $ugo->password));
        $this->assertSame(1, AuditLog::query()->where('event', 'users.created')->count());
        $this->assertSame(['added' => ['media']], AuditLog::query()->where('event', 'users.buckets-changed')->sole()->properties);

        // The bell of every admin says so.
        $this->assertSame('user.created', DatabaseNotification::query()->where('notifiable_id', $this->admin->id)->sole()->data['event']);
    }

    public function test_a_link_by_email_instead_of_a_password(): void
    {
        Notification::fake();

        $this->post('/settings/users', ['name' => 'Eva', 'email' => 'eva@example.org', 'role' => 'admin', 'send_link' => '1'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', fn ($status) => str_contains($status, 'sent a link'));

        Notification::assertSentTo(User::query()->where('email', 'eva@example.org')->sole(), ResetPassword::class);
        $this->post('/settings/users', ['name' => 'Noa', 'email' => 'noa@example.org', 'role' => 'user'])->assertSessionHasErrors('password');
    }

    public function test_taking_a_bucket_away_revokes_the_keys_they_made_there(): void
    {
        $ugo = User::factory()->asUser(['media', 'tenant-acme'])->create();
        DB::table('key_owners')->insert(['key_id' => self::WEB_APP_KEY_ID, 'user_id' => $ugo->id, 'name' => 'web-app', 'created_at' => now(), 'updated_at' => now()]);

        $this->put("/settings/users/{$ugo->id}", ['name' => $ugo->name, 'email' => $ugo->email, 'role' => 'user', 'buckets' => ['media']])
            ->assertSessionHasNoErrors();

        $this->assertSame(['media'], $ugo->fresh()->bucketNames());
        $this->assertJohnnyRan(['bucket', 'deny', '--read', '--write', '--owner', 'tenant-acme', '--key', self::WEB_APP_KEY_ID]);
        $this->assertJohnnyDidntRun(['bucket', 'deny', '--read', '--write', '--owner', 'media']);
        $this->assertSame(['removed' => ['tenant-acme']], AuditLog::query()->where('event', 'users.buckets-changed')->sole()->properties);
    }

    public function test_an_admin_cannot_change_their_own_role_or_delete_themselves(): void
    {
        $this->put("/settings/users/{$this->admin->id}", ['name' => 'Me', 'email' => 'admin@example.org', 'role' => 'user'])->assertSessionHasErrors('role');
        $this->assertTrue($this->admin->fresh()->isAdmin());

        $this->delete("/settings/users/{$this->admin->id}")->assertSessionHasErrors('user');
        $this->assertModelExists($this->admin);
        $this->get("/settings/users/{$this->admin->id}")->assertOk()->assertDontSee('Delete the user');
    }

    public function test_an_admin_deletes_another_account_and_its_keys(): void
    {
        $ugo = User::factory()->asUser(['media'])->create();
        DB::table('key_owners')->insert(['key_id' => self::WEB_APP_KEY_ID, 'user_id' => $ugo->id, 'name' => 'web-app', 'created_at' => now(), 'updated_at' => now()]);

        $this->delete("/settings/users/{$ugo->id}", ['delete_keys' => '1'])->assertRedirect('/settings/users');

        $this->assertModelMissing($ugo);
        $this->assertJohnnyRan(['key', 'delete', '--yes', self::WEB_APP_KEY_ID]);
        $this->assertSame(0, DB::table('key_owners')->count());
        $this->assertSame(0, DB::table('bucket_user')->count());
    }

    public function test_keys_stay_when_asked(): void
    {
        $ugo = User::factory()->asUser()->create();
        DB::table('key_owners')->insert(['key_id' => self::WEB_APP_KEY_ID, 'user_id' => $ugo->id, 'name' => 'web-app', 'created_at' => now(), 'updated_at' => now()]);

        $this->delete("/settings/users/{$ugo->id}")->assertRedirect('/settings/users');

        $this->assertJohnnyDidntRun(['key', 'delete']);
    }

    public function test_promoting_a_user_and_the_admin_command(): void
    {
        $ugo = User::factory()->asUser()->create();
        $this->put("/settings/users/{$ugo->id}", ['name' => $ugo->name, 'email' => $ugo->email, 'role' => 'admin'])->assertSessionHasNoErrors();
        $this->assertTrue($ugo->fresh()->isAdmin());

        $eva = User::factory()->asUser()->create(['email' => 'eva@example.org']);
        $this->artisan('johnny:admin', ['email' => 'eva@example.org', 'password' => 'new-password-1'])->assertSuccessful();
        $this->assertTrue($eva->fresh()->isAdmin());
    }
}
