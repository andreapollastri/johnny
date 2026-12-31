<?php

namespace Tests\Feature\Api;

use App\Jobs\RunOperation;
use App\Models\BucketMirror;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\FakesJohnnyCli;
use Tests\TestCase;

/**
 * The API, for the tokens of admins: accounts, the buckets of users, mirrors and size limits.
 */
class AccountsAndMirrorsApiTest extends TestCase
{
    use FakesJohnnyCli, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeJohnny();
        $this->admin = User::factory()->create(['email' => 'admin@example.org']);
        Sanctum::actingAs($this->admin);
    }

    public function test_admins_create_and_manage_users(): void
    {
        $created = $this->postJson('/api/users', [
            'name' => 'Ada', 'email' => 'Ada@Example.org', 'role' => 'user', 'password' => 'a-Long-passw0rd!', 'buckets' => ['media'],
        ])->assertCreated()->assertJsonPath('data.email', 'ada@example.org')->assertJsonPath('data.buckets', ['media'])->json('data');

        $this->postJson('/api/users', ['name' => 'X', 'email' => 'x@example.org', 'role' => 'user', 'password' => 'a-Long-passw0rd!', 'buckets' => ['nope']])
            ->assertStatus(422)->assertJsonPath('errors.buckets', ['nope']);
        $this->postJson('/api/users', ['name' => 'X', 'email' => 'x@example.org', 'role' => 'boss'])->assertStatus(422)->assertJsonValidationErrors(['role', 'password']);

        $id = $created['id'];
        $this->putJson("/api/users/{$id}/buckets", ['buckets' => ['media', 'tenant-acme']])->assertOk()->assertJsonPath('data.buckets', ['media', 'tenant-acme']);
        $this->patchJson("/api/users/{$id}", ['name' => 'Ada L.'])->assertOk()->assertJsonPath('data.name', 'Ada L.')->assertJsonPath('data.buckets', ['media', 'tenant-acme']);
        $this->patchJson("/api/users/{$id}", ['role' => 'admin'])->assertOk()->assertJsonPath('data.buckets', null);
        $this->putJson("/api/users/{$id}/buckets", ['buckets' => []])->assertStatus(422);
        $this->getJson('/api/users')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson("/api/users/{$id}")->assertOk()->assertJsonPath('data.role', 'admin');

        // Never yourself.
        $this->patchJson('/api/users/'.$this->admin->id, ['role' => 'user'])->assertStatus(422)->assertJsonValidationErrors('role');
        $this->deleteJson('/api/users/'.$this->admin->id)->assertStatus(422);

        $this->deleteJson("/api/users/{$id}")->assertNoContent();
        $this->assertNull(User::query()->find($id));
        $this->assertDatabaseHas('audit_logs', ['event' => 'users.buckets-changed']);
    }

    public function test_a_bucket_taken_away_revokes_the_keys_of_the_user(): void
    {
        $user = User::factory()->asUser(['media'])->create();
        DB::table('key_owners')->insert(['key_id' => self::WEB_APP_KEY_ID, 'user_id' => $user->id, 'name' => 'web-app', 'created_at' => now(), 'updated_at' => now()]);

        $this->putJson("/api/users/{$user->id}/buckets", ['buckets' => ['tenant-acme']])->assertOk();

        $this->assertJohnnyRan(['bucket', 'deny', '--read', '--write', '--owner', 'media', '--key', self::WEB_APP_KEY_ID]);
    }

    public function test_admins_manage_mirrors(): void
    {
        $this->getJson('/api/buckets/media/mirror')->assertNotFound();

        $this->postJson('/api/buckets/media/mirror')->assertCreated()
            ->assertJsonPath('data.mirror_bucket', 'media-mirror')
            ->assertJsonPath('data.rules.0.every', 'daily')
            ->assertJsonPath('data.rules.0.keep_days', 7);
        Process::assertRan(fn (PendingProcess $p) => str_contains(implode(' ', (array) $p->command), "johnny:mirrors '--bucket=media' '--now'"));
        $this->postJson('/api/buckets/media/mirror')->assertStatus(409);
        $this->postJson('/api/buckets/nope/mirror')->assertNotFound();

        $this->putJson('/api/buckets/media/mirror', ['rules' => [['every' => 'weekly', 'at' => '05:00', 'day' => 7, 'keep_days' => 60]]])
            ->assertOk()->assertJsonPath('data.rules.0.keep_days', 60);
        $this->putJson('/api/buckets/media/mirror', ['rules' => [['every' => 'yearly', 'at' => '05:00', 'keep_days' => 0]]])
            ->assertStatus(422)->assertJsonValidationErrors(['rules.0.every', 'rules.0.keep_days']);

        BucketMirror::query()->update(['frozen_at' => now(), 'frozen_reason' => 'x']);
        $this->getJson('/api/mirrors')->assertOk()->assertJsonPath('data.0.frozen', true);
        $this->postJson('/api/buckets/media/mirror/unlock')->assertOk()->assertJsonPath('data.frozen', false);
        $this->postJson('/api/buckets/media/mirror/run')->assertStatus(202);

        // A mirror is not mirrored, nor changed.
        BucketMirror::forgetNames();
        $this->postJson('/api/buckets/media-mirror/mirror')->assertStatus(409);
        $this->putJson('/api/buckets/media-mirror/quotas', ['max_size_gb' => 1, 'max_objects' => null])->assertStatus(409);

        // It has files: emptied by a worker, and there until then.
        Queue::fake();
        $this->fakeJohnny([
            'bucket list' => $this->fixture('bucket-list')."aa11bb22cc33dd44  2026-12-12  media-mirror    \n",
            'bucket delete' => Process::result(errorOutput: 'Error: Bucket media-mirror is not empty', exitCode: 1),
        ]);
        $this->deleteJson('/api/buckets/media/mirror')->assertStatus(202)->assertJsonPath('message', 'media-mirror and its history are being deleted.');
        Queue::assertPushed(RunOperation::class, 1);
        $this->getJson('/api/buckets/media/mirror')->assertOk()->assertJsonPath('data.status', 'removing');
        $this->postJson('/api/buckets/media/mirror/run')->assertStatus(409);
    }

    public function test_size_limits_in_gb(): void
    {
        $this->putJson('/api/buckets/media/quotas', ['max_size_gb' => 1.5, 'max_objects' => 1000])->assertOk();
        $this->assertJohnnyRan(['bucket', 'set-quotas', '--max-size', (string) (int) (1.5 * 1024 ** 3), '--max-objects', '1000', 'media']);

        $this->putJson('/api/buckets/media/quotas', ['max_size_gb' => 1.3, 'max_objects' => null])->assertStatus(422);
    }
}
