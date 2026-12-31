<?php

namespace Tests\Feature;

use App\Jobs\RunOperation;
use App\Mirror\MirrorRunner;
use App\Models\AuditLog;
use App\Models\BucketMirror;
use App\Models\Operation;
use App\Models\User;
use App\Operations\OperationRunner;
use App\Services\GarageS3;
use Aws\CommandInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\FakesJohnnyCli;
use Tests\Support\FakeGarage;
use Tests\TestCase;

/**
 * A mirror goes when its bucket is deleted, or when it is turned off: at once when it is empty,
 * otherwise emptied by the queue workers first. Garage refuses to delete a bucket that has files.
 */
class MirrorDeletionTest extends TestCase
{
    use FakesJohnnyCli, RefreshDatabase;

    private const MIRROR_KEY = 'GK9e3b8d1f2a4c6e8b0d2f4a6c';

    private FakeGarage $garage;

    private User $admin;

    private BucketMirror $mirror;

    /** @var list<string> */
    private array $buckets = ['johnny-default', 'media', 'media-mirror'];

    private bool $cliAnswers = true;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.johnny.transfers.rclone' => 'rclone']);
        $this->app->instance(GarageS3::class, $this->garage = new FakeGarage);
        $this->garage->buckets = $this->buckets;
        Process::fake(function (PendingProcess $process) {
            $args = $this->johnnyArgs($process);
            if (! $this->cliAnswers) {
                return Process::result(errorOutput: 'Error: Garage is not answering', exitCode: 1);
            }

            return match (implode(' ', array_slice($args, 0, 2))) {
                'key list' => Process::result($this->fixture('key-list').self::MIRROR_KEY."  2026-12-12  johnny-mirror   never\n"),
                'bucket list' => Process::result("ID  Created  Global aliases  Local aliases\n".implode('', array_map(fn (string $name) => substr(md5($name), 0, 16)."  2026-12-12  {$name}    \n", $this->buckets))),
                'bucket info' => Process::result('Objects: '.count($this->garage->objects)."\n"),
                'bucket delete' => $this->deleteBucket($args[3]),
                default => Process::result(),
            };
        });
        DB::table('settings')->insert([
            ['key' => 'mirror.key_id', 'value' => self::MIRROR_KEY, 'created_at' => now(), 'updated_at' => now()],
            ['key' => 'mirror.key_secret', 'value' => Crypt::encryptString('mirror-secret'), 'created_at' => now(), 'updated_at' => now()],
        ]);
        $this->mirror = BucketMirror::query()->create([
            'bucket' => 'media', 'mirror_bucket' => 'media-mirror', 'rules' => BucketMirror::DEFAULT_RULES, 'status' => BucketMirror::OK,
        ]);
        $this->actingAs($this->admin = User::factory()->create(['name' => 'Ada']))->withSession(['auth.password_confirmed_at' => time()]);
    }

    /** Only the mirror has files here: the bucket was emptied before. */
    private function deleteBucket(string $name): mixed
    {
        if (! in_array($name, $this->buckets, true)) {
            return Process::result(errorOutput: "Error: Bucket not found: {$name}", exitCode: 1);
        }
        if ($name === 'media-mirror' && $this->garage->objects !== []) {
            return Process::result(errorOutput: "Error: Bucket {$name} is not empty", exitCode: 1);
        }
        $this->buckets = array_values(array_diff($this->buckets, [$name]));

        return Process::result();
    }

    private function fill(int $files = 3): void
    {
        for ($i = 1; $i <= $files; $i++) {
            $this->garage->put($i % 2 ? "current/{$i}" : "history/20261213T040020Z-keep30d/{$i}");
        }
    }

    private function removal(): Operation
    {
        return Operation::query()->where('type', Operation::MIRROR)->latest('id')->firstOrFail();
    }

    public function test_deleting_a_bucket_empties_its_mirror_in_the_background_and_deletes_it(): void
    {
        $this->fill(2500);
        $this->garage->uploads = ['u1' => ['key' => 'current/big.iso', 'started' => now()->getTimestamp()]];
        Queue::fake();

        $this->delete('/buckets/media')->assertRedirect('/buckets')
            ->assertSessionHas('status', 'Bucket "media" deleted. Its mirror, media-mirror, is being emptied and deleted in the background.');

        // The page did not wait: the files are still there, and a worker has the rest to do.
        $operation = $this->removal();
        $this->assertSame([Operation::QUEUED, 'media-mirror', $this->admin->id], [$operation->status, $operation->bucket, $operation->user_id]);
        $this->assertCount(2500, $this->garage->objects);
        $this->assertSame(BucketMirror::REMOVING, $this->mirror->fresh()->status);
        Queue::assertPushed(RunOperation::class, 1);
        $this->get('/buckets/media-mirror')->assertOk()->assertSee('media-mirror is being emptied and deleted.')->assertSee('data-operation="'.$operation->id.'"', false);
        $this->get('/operations')->assertOk()->assertSee('Delete media-mirror');

        app(OperationRunner::class)->run($operation->id);

        $operation->refresh();
        $this->assertSame([Operation::COMPLETED, '2,500 objects deleted, history included, and the bucket with them.'], [$operation->status, $operation->message]);
        $this->assertSame([], $this->garage->objects);
        $this->assertSame([], $this->garage->uploads);
        $this->assertSame(['johnny-default'], $this->buckets);
        $this->assertSame(0, BucketMirror::query()->count());
        // Only the mirror key can write there.
        $this->assertSame([self::MIRROR_KEY], $this->garage->keysUsed);
        $this->assertTrue(AuditLog::query()->where('event', 'mirrors.deleted')->exists());
        $this->assertSame(['Done: Delete media-mirror'], $this->admin->notifications()->get()->pluck('data.title')->all());
        // Its bucket is gone: the list does not link to it.
        $this->get('/operations')->assertOk()->assertSee('Delete media-mirror')->assertDontSee('/buckets/media-mirror"', false);
    }

    public function test_an_empty_mirror_goes_at_once(): void
    {
        $this->delete('/buckets/media')->assertSessionHas('status', 'Bucket "media" deleted. Its mirror, media-mirror, was deleted with it.');

        $this->assertSame(['johnny-default'], $this->buckets);
        $this->assertSame(0, BucketMirror::query()->count());
        $this->assertSame(0, Operation::query()->count());
    }

    public function test_a_mirror_whose_bucket_is_gone_already_leaves_nothing_behind(): void
    {
        $this->buckets = ['johnny-default', 'media'];

        $this->delete('/buckets/media')->assertSessionHasNoErrors();

        $this->assertSame(0, BucketMirror::query()->count());
        $this->assertSame(0, Operation::query()->count());
    }

    public function test_the_api_does_the_same(): void
    {
        $this->fill();
        Sanctum::actingAs($this->admin, ['*']);

        $this->deleteJson('/api/buckets/media')->assertNoContent();

        $this->assertSame(Operation::COMPLETED, $this->removal()->status);
        $this->assertSame(['johnny-default'], $this->buckets);
    }

    public function test_turning_the_mirror_off_keeps_the_bucket(): void
    {
        $this->fill();
        Queue::fake();

        $this->delete('/buckets/media/mirror')->assertRedirect('/buckets/media?tab=mirror')->assertSessionHas('status');
        $this->get('/buckets/media?tab=mirror')->assertOk()->assertSee('media-mirror is being emptied and deleted.')->assertDontSee('Turn off the mirror');
        $this->get('/buckets')->assertOk()->assertSee('to be deleted');

        app(OperationRunner::class)->run($this->removal()->id);
        $this->assertSame(['johnny-default', 'media'], $this->buckets);
        $this->get('/buckets/media?tab=mirror')->assertOk()->assertSee('Turn on the mirror');
    }

    public function test_a_bucket_that_is_not_empty_keeps_its_mirror(): void
    {
        Process::fake(['*' => Process::result(errorOutput: 'Error: Bucket media is not empty', exitCode: 1)]);

        $this->delete('/buckets/media')->assertSessionHasErrors();

        $this->assertSame(BucketMirror::OK, $this->mirror->fresh()->status);
        $this->assertSame(0, Operation::query()->count());
    }

    public function test_when_garage_does_not_answer_the_mirror_is_not_taken_for_gone(): void
    {
        $this->fill();
        Queue::fake();
        $this->delete('/buckets/media');
        $operation = $this->removal();

        $this->cliAnswers = false;
        app(OperationRunner::class)->run($operation->id);
        $this->assertSame(Operation::QUEUED, $operation->refresh()->status);
        $this->assertSame(1, BucketMirror::query()->count());

        $this->cliAnswers = true;
        app(OperationRunner::class)->run($operation->id);
        $this->assertSame(Operation::COMPLETED, $operation->refresh()->status);
        $this->assertSame(['johnny-default'], $this->buckets);
    }

    public function test_one_that_fails_is_told_and_can_be_tried_again(): void
    {
        $this->fill();
        $this->garage->before = fn (CommandInterface $command) => $command->getName() === 'DeleteObjects'
            ? throw FakeGarage::error($command, 'AccessDenied', 403) : null;

        $this->delete('/buckets/media');

        $operation = $this->removal();
        $this->assertSame(Operation::FAILED, $operation->status);
        $this->assertSame(['Failed: Delete media-mirror'], $this->admin->notifications()->get()->pluck('data.title')->all());
        $this->get('/buckets/media-mirror')->assertOk()->assertSee('media-mirror was not deleted.')->assertSee("/operations/{$operation->id}/retry", false);

        // The entry is the way to finish: it stays, however old.
        $this->get('/operations')->assertOk()->assertDontSee('aria-label="Remove Delete media-mirror from the list"', false);
        $this->delete("/operations/{$operation->id}")->assertSessionHasErrors();
        $operation->forceFill(['finished_at' => now()->subYear()])->save();
        $this->artisan('johnny:operations:check')->assertSuccessful();
        $this->assertSame(Operation::FAILED, $operation->refresh()->status);

        $this->garage->before = null;
        $this->post("/operations/{$operation->id}/retry")->assertSessionHasNoErrors();
        $this->assertSame(Operation::COMPLETED, $operation->refresh()->status);
        $this->assertSame(['johnny-default'], $this->buckets);
    }

    public function test_one_that_was_stopped_never_starts_again_by_itself(): void
    {
        $this->fill();
        Queue::fake();
        $this->delete('/buckets/media');
        $operation = $this->removal();
        $this->post("/operations/{$operation->id}/cancel")->assertSessionHasNoErrors();
        $this->assertSame(Operation::CANCELLED, $operation->refresh()->status);

        $this->travel(2)->days();
        $this->artisan('johnny:operations:check')->assertSuccessful();

        $this->assertSame(1, Operation::query()->count());
        $this->assertSame(Operation::CANCELLED, $operation->refresh()->status);
        $this->assertCount(3, $this->garage->objects);
    }

    public function test_a_deletion_left_halfway_by_an_older_version_is_taken_up(): void
    {
        $this->fill();
        $this->mirror->forceFill(['status' => BucketMirror::REMOVING])->save();
        $this->buckets = ['johnny-default', 'media-mirror'];
        $this->get('/buckets/media-mirror')->assertOk()->assertSee('media-mirror is being emptied and deleted.');

        $this->travel(5)->minutes();
        $this->artisan('johnny:operations:check')->assertSuccessful();

        $this->assertSame(Operation::COMPLETED, $this->removal()->status);
        $this->assertSame(['johnny-default'], $this->buckets);
        $this->assertSame(0, BucketMirror::query()->count());
    }

    public function test_a_mirror_that_somebody_else_finished_deleting_is_not_a_failure(): void
    {
        $this->fill();
        $this->garage->before = function (CommandInterface $command): void {
            $this->buckets = ['johnny-default'];
            throw FakeGarage::error($command, 'NoSuchBucket', 404);
        };

        $this->delete('/buckets/media');

        $this->assertSame(Operation::COMPLETED, $this->removal()->status);
        $this->assertSame(0, BucketMirror::query()->count());
    }

    public function test_an_old_entry_never_deletes_a_newer_mirror_of_the_same_name(): void
    {
        $this->fill();
        Queue::fake();
        $this->delete('/buckets/media/mirror');
        $operation = $this->removal();
        $operation->forceFill(['status' => Operation::FAILED, 'finished_at' => now()])->save();
        $this->mirror->fresh()->delete();
        $this->travel(1)->hours();
        BucketMirror::query()->create(['bucket' => 'media', 'mirror_bucket' => 'media-mirror', 'rules' => BucketMirror::DEFAULT_RULES, 'status' => BucketMirror::OK]);

        $this->post("/operations/{$operation->id}/retry");
        app(OperationRunner::class)->run($operation->id);

        $this->assertSame([Operation::COMPLETED, 'It was gone already.'], [$operation->refresh()->status, $operation->message]);
        $this->assertCount(3, $this->garage->objects);
        $this->assertSame(BucketMirror::OK, BucketMirror::query()->sole()->status);
    }

    public function test_a_copy_under_way_ends_before_the_mirror_is_emptied(): void
    {
        Sleep::fake();
        $this->fill();
        $this->mirror->forceFill(['status' => BucketMirror::RUNNING, 'heartbeat_at' => now()])->save();
        $lock = Cache::lock('johnny.mirror.'.$this->mirror->id, 86400);
        $lock->get();
        // The copy sees that the mirror is being deleted, and leaves.
        Sleep::whenFakingSleep(function () use ($lock): void {
            $this->assertCount(3, $this->garage->objects);
            $lock->release();
        });

        $this->delete('/buckets/media');

        Sleep::assertSleptTimes(1);
        $this->assertSame(Operation::COMPLETED, $this->removal()->status);
        $this->assertSame(['johnny-default'], $this->buckets);
    }

    public function test_a_copy_killed_with_the_server_does_not_hold_the_deletion(): void
    {
        $this->fill();
        $this->mirror->forceFill(['status' => BucketMirror::RUNNING, 'heartbeat_at' => now()->subMinutes(5)])->save();
        Cache::lock('johnny.mirror.'.$this->mirror->id, 86400)->get();

        $this->delete('/buckets/media');

        $this->assertSame(['johnny-default'], $this->buckets);
    }

    public function test_a_copy_neither_starts_nor_goes_on_while_the_mirror_is_being_deleted(): void
    {
        $removing = fn () => BucketMirror::query()->update(['status' => BucketMirror::REMOVING]);
        $copy = $this->mirror->fresh();
        Process::fake(function (PendingProcess $process) use ($removing) {
            $line = implode(' ', (array) $process->command);
            if (str_starts_with($line, 'rclone lsjson')) {
                $removing(); // while it was reading the bucket

                return Process::result('[]');
            }

            return str_contains($line, 'key list')
                ? Process::result($this->fixture('key-list').self::MIRROR_KEY."  2026-12-12  johnny-mirror   never\n")
                : Process::result();
        });

        $this->assertFalse(app(MirrorRunner::class)->run($copy, 7));
        Process::assertDidntRun(fn (PendingProcess $p) => str_starts_with(implode(' ', (array) $p->command), 'rclone sync'));
        $this->assertSame(BucketMirror::REMOVING, $this->mirror->fresh()->status);
        $this->assertSame([], $this->admin->notifications()->get()->all());

        $this->assertFalse(app(MirrorRunner::class)->run($this->mirror->fresh(), 7));
        $this->assertSame(BucketMirror::REMOVING, $this->mirror->fresh()->status);
    }

    public function test_a_mirror_whose_bucket_was_deleted_elsewhere_is_kept_until_an_admin_deletes_it(): void
    {
        $this->fill();
        $this->buckets = ['johnny-default', 'media-mirror'];

        $this->artisan('johnny:operations:check')->assertSuccessful();
        $this->assertCount(3, $this->garage->objects);
        $this->get('/buckets/media-mirror')->assertOk()->assertSee('a bucket that is not there any more')->assertSee('Delete the mirror');

        $this->delete('/buckets/media/mirror')->assertRedirect('/buckets');
        $this->assertSame(['johnny-default'], $this->buckets);
        $this->assertSame(0, BucketMirror::query()->count());
    }

    public function test_the_mirror_is_still_not_emptied_on_its_own(): void
    {
        $this->fill();

        $this->delete('/buckets/media-mirror/settings/contents', ['confirmation' => 'media-mirror'])->assertSessionHasErrors();
        $this->delete('/buckets/media-mirror')->assertSessionHasErrors();

        $this->assertCount(3, $this->garage->objects);
    }

    public function test_the_confirmation_says_what_happens_to_the_mirror(): void
    {
        $this->get('/buckets')->assertOk()->assertSee('Its mirror, media-mirror, goes with it')->assertDontSee('That mirror is frozen');

        $this->mirror->forceFill(['frozen_at' => now(), 'frozen_reason' => '9 files deleted.'])->save();
        $this->get('/buckets')->assertOk()->assertSee('That mirror is frozen');
        $this->get('/buckets/media?tab=settings&section=danger')->assertOk()->assertSee('goes with it: copy and history are deleted in the background.')->assertSee('That mirror is frozen');
    }
}
