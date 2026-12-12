<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\GarageS3;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\FakesJohnnyCli;
use Tests\TestCase;

/**
 * A user works in the buckets assigned to them and with the keys they made; the rest is for admins.
 */
class RolesTest extends TestCase
{
    use FakesJohnnyCli, RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fakeJohnny();
        $this->mock(GarageS3::class, function ($mock) {
            $mock->shouldReceive('listBuckets')->andReturn([
                ['name' => 'default', 'created' => '2026-10-06T22:25:00+00:00'],
                ['name' => 'media', 'created' => '2026-10-06T22:30:00+00:00'],
                ['name' => 'tenant-acme', 'created' => '2026-10-06T22:31:00+00:00'],
            ]);
            $mock->shouldReceive('getBucketStats')->andReturn(['size' => 1024, 'count' => 3]);
            $mock->shouldReceive('listObjects')->andReturn(['folders' => [], 'files' => [], 'next_token' => null]);
            $mock->shouldIgnoreMissing();
        });

        $this->user = User::factory()->asUser(['media'])->create(['email' => 'u@example.org']);
        // web-app was made by this user; analytics-etl by nobody here.
        DB::table('key_owners')->insert(['key_id' => self::WEB_APP_KEY_ID, 'user_id' => $this->user->id, 'name' => 'web-app', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_existing_accounts_are_admins_and_new_ones_default_to_user(): void
    {
        $this->assertSame('user', (new User)->getAttributes()['role'] ?? DB::table('users')->where('id', $this->user->id)->value('role'));
        $this->assertTrue(User::factory()->create()->isAdmin());
        $this->assertFalse($this->user->isAdmin());
        $this->assertSame(['media'], $this->user->bucketNames());
        $this->assertNull(User::factory()->create()->bucketNames());
    }

    public function test_a_user_sees_their_buckets_only(): void
    {
        $this->actingAs($this->user);

        $this->get('/buckets')->assertOk()->assertSee('media')->assertDontSee('tenant-acme')->assertDontSee('Create a bucket');
        $this->getJson('/buckets')->assertJson(['buckets' => ['media']]);
        $this->get('/buckets/media')->assertOk()->assertDontSee('Delete this bucket');
        $this->get('/buckets/tenant-acme')->assertNotFound();
        $this->get('/buckets/tenant-acme/objects/download?key=x')->assertNotFound();
        $this->post('/buckets/tenant-acme/objects/delete', ['keys' => ['a']])->assertNotFound();
    }

    public function test_the_dashboard_counts_their_buckets_and_keys(): void
    {
        $this->actingAs($this->user);

        $this->get('/dashboard')->assertOk()
            ->assertSee('Your buckets')
            ->assertViewHas('bucketCount', 1)
            ->assertViewHas('keyCount', 1)
            ->assertViewHas('disk', null)
            ->assertDontSee('Recent transfers');
    }

    public function test_admin_pages_are_forbidden_to_users(): void
    {
        $this->actingAs($this->user)->withSession(['auth.password_confirmed_at' => time()]);

        foreach (['/transfers', '/updates', '/audit-log', '/settings/sso', '/settings/email', '/settings/domains', '/settings/users', '/settings/notifications'] as $page) {
            $this->get($page)->assertForbidden();
        }

        $this->post('/buckets', ['name' => 'mine'])->assertForbidden();
        $this->delete('/buckets/media')->assertForbidden();
        $this->post('/buckets/media/settings/quotas', ['max_size' => '1'])->assertForbidden();
        $this->assertJohnnyDidntRun(['bucket', 'create']);
        $this->assertJohnnyDidntRun(['bucket', 'set-quotas']);

        $this->get('/settings')->assertOk()->assertDontSee('Administration')->assertSee('id="account"', false);
    }

    public function test_the_navigation_hides_what_users_cannot_open(): void
    {
        $this->actingAs($this->user);

        $page = $this->get('/dashboard')->assertOk();
        $page->assertDontSee(route('transfers.index'), false)->assertDontSee(route('updates.show'), false)->assertDontSee(route('audit.index'), false);
    }

    public function test_a_user_sees_and_manages_their_own_keys(): void
    {
        $this->actingAs($this->user);

        $this->get('/keys')->assertOk()->assertSee('web-app')->assertDontSee('analytics-etl')->assertDontSee('All buckets');
        $this->get('/keys/'.self::WEB_APP_KEY_ID)->assertOk();
        $this->get('/keys/GK0ebf959e88d80ace27a01597')->assertNotFound();

        $this->delete('/keys', ['key_id' => 'GK0ebf959e88d80ace27a01597'])->assertSessionHasErrors('key_id');
        $this->assertJohnnyDidntRun(['key', 'delete']);

        // Grants only on their buckets.
        $this->post('/keys/'.self::WEB_APP_KEY_ID.'/grant', ['bucket' => 'tenant-acme', 'scope' => 'read'])->assertSessionHasErrors('bucket');
        $this->post('/keys/'.self::WEB_APP_KEY_ID.'/all-buckets', ['scope' => 'read'])->assertForbidden();

        // Not on another person's key, even in their own bucket.
        $this->post('/buckets/media/allow', ['key_id' => 'GK0ebf959e88d80ace27a01597', 'scope' => 'read'])->assertSessionHasErrors('key_id');
        $this->assertJohnnyDidntRun(['bucket', 'allow']);
    }

    public function test_a_user_creates_keys_on_their_buckets_and_owns_them(): void
    {
        $this->actingAs($this->user);

        $this->post('/keys', ['name' => 'mobile-app', 'access' => 'all'])->assertSessionHasErrors('access');
        $this->post('/keys', ['name' => 'mobile-app', 'access' => 'buckets', 'buckets' => ['tenant-acme']])->assertSessionHasErrors('buckets');
        $this->assertJohnnyDidntRun(['key', 'create']);

        $this->post('/buckets/media/keys', ['name' => 'mobile-app', 'scope' => 'read-write'])->assertSessionHasNoErrors();
        $this->assertJohnnyRan(['key', 'create', 'mobile-app']);
        $this->assertTrue($this->user->ownsKey('GK9e3b8d1f2a4c6e8b0d2f4a6c'));
    }

    public function test_the_api_is_for_admins_only(): void
    {
        Sanctum::actingAs($this->user);

        foreach (['/api/buckets', '/api/buckets/media', '/api/keys', '/api/transfers', '/api/users', '/api/scopes'] as $url) {
            $this->getJson($url)->assertForbidden()->assertJsonPath('message', 'The API is for the tokens of admins.');
        }
        $this->postJson('/api/buckets/media/keys', ['key_id' => self::WEB_APP_KEY_ID, 'scope' => 'read'])->assertForbidden();
        $this->assertJohnnyDidntRun(['bucket', 'allow']);

        // No token for a user, from the panel or the server.
        $this->actingAs($this->user)->post('/settings/tokens', ['name' => 'ci'])->assertForbidden();
        $this->get('/settings')->assertOk()->assertDontSee('Panel API tokens');
        $this->artisan('johnny:api-token', ['email' => 'u@example.org'])->assertFailed();
    }

    public function test_an_admin_made_a_user_loses_their_tokens(): void
    {
        $admin = User::factory()->create();
        $other = User::factory()->create();
        $other->createToken('ci');
        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()]);

        $this->put('/settings/users/'.$other->id, ['name' => $other->name, 'email' => $other->email, 'role' => 'user'])->assertSessionHasNoErrors();

        $this->assertSame(0, $other->tokens()->count());
    }
}
