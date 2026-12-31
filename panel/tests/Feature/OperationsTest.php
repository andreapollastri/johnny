<?php

namespace Tests\Feature;

use App\Jobs\RunOperation;
use App\Models\AuditLog;
use App\Models\Operation;
use App\Models\PublicBucket;
use App\Models\User;
use App\Operations\OperationRunner;
use App\Operations\Operations;
use App\Operations\Workers;
use App\Operations\ZipWriter;
use App\Services\GarageS3;
use Aws\CommandInterface;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Process\PendingProcess;
use Illuminate\Queue\Events\Looping;
use Illuminate\Queue\WorkerOptions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Concerns\FakesJohnnyCli;
use Tests\Support\FakeGarage;
use Tests\TestCase;
use ZipArchive;

/**
 * The long work on buckets: emptying one, deleting folders, making and extracting ZIPs. The queue
 * runs at once here (sync); where a worker matters, it is faked and the runner is called by hand.
 */
class OperationsTest extends TestCase
{
    use FakesJohnnyCli, RefreshDatabase;

    private FakeGarage $garage;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        // Not the ZIPs of a panel running from the same folder.
        $this->app->useStoragePath(sys_get_temp_dir().'/johnny-operations-'.getmypid());
        File::ensureDirectoryExists(storage_path('app/private/uploads'));
        config(['services.johnny.operations.disk_reserve' => 0]);
        $this->fakeJohnny(['bucket info' => "Bucket: x\nSize: 1.0 KiB (1.0 KB)\nObjects: 3\n"]);
        $this->app->instance(GarageS3::class, $this->garage = new FakeGarage);
        $this->actingAs($this->admin = User::factory()->create(['name' => 'Ada']));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(storage_path());

        parent::tearDown();
    }

    private function empty(string $bucket = 'media'): Operation
    {
        $this->delete("/buckets/{$bucket}/settings/contents", ['confirmation' => $bucket])->assertSessionHasNoErrors()->assertRedirect();

        return Operation::query()->latest('id')->firstOrFail();
    }

    /** @param array<string, string> $entries */
    private function upload(array $entries, string $prefix = 'docs'): Operation
    {
        $path = tempnam(sys_get_temp_dir(), 'zip');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        foreach ($entries as $name => $body) {
            $zip->addFromString((string) $name, $body);
        }
        $zip->close();
        $data = file_get_contents($path);
        unlink($path);

        $this->post('/buckets/media/objects/chunks', [
            'upload_id' => (string) Str::uuid(), 'index' => 0, 'total' => 1, 'offset' => 0, 'size' => strlen($data),
            'name' => 'site.zip', 'prefix' => $prefix, 'extract_zip' => '1', 'chunk' => UploadedFile::fake()->createWithContent('chunk', $data),
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('done', true)->assertJsonPath('operation.type', 'extract');

        return Operation::query()->latest('id')->firstOrFail();
    }

    /** @return array<string, string> */
    private function unzip(string $path): array
    {
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path, ZipArchive::RDONLY | ZipArchive::CHECKCONS));
        $files = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            // An empty entry marked as compressed is damaged for every other program.
            if ($zip->statIndex($i)['size'] === 0) {
                $this->assertSame(ZipArchive::CM_STORE, $zip->statIndex($i)['comp_method']);
            }
            $files[$zip->getNameIndex($i)] = $zip->getFromIndex($i);
        }
        $zip->close();

        return $files;
    }

    /** @return list<array{0: string, 1: string}> event, title */
    private function bell(User $user): array
    {
        return $user->notifications()->orderBy('created_at')->orderBy('id')->get()->map(fn ($n) => [$n->data['event'], $n->data['title']])->sort()->values()->all();
    }

    public function test_emptying_a_bucket_deletes_everything_and_says_when_it_starts_and_ends(): void
    {
        foreach (range(1, 2300) as $i) {
            $this->garage->put("logs/{$i}.log");
        }
        $this->garage->put('a/b/')->put("odd\x01name.txt");
        $this->garage->uploads = ['u1' => ['key' => 'big.iso', 'started' => now()->getTimestamp() - 3600]];
        $user = User::factory()->asUser(['media'])->create();

        $operation = $this->empty();

        $this->assertSame(Operation::COMPLETED, $operation->status);
        $this->assertSame([], $this->garage->objects);
        $this->assertSame([], $this->garage->uploads);
        $this->assertSame(2302, $operation->items_done);
        $this->assertSame('2,302 objects deleted. 1 unfinished upload removed.', $operation->message);
        $this->assertSame(100.0, $operation->percent());

        // Whoever follows the bucket hears it twice, and nothing about an attack.
        $expected = [['bucket.emptied', 'media was emptied'], ['bucket.emptying', 'Emptying media']];
        $this->assertSame($expected, $this->bell($this->admin));
        $this->assertSame($expected, $this->bell($user));
        $this->assertStringContainsString('as asked by Ada', $this->admin->notifications()->get()->firstWhere('data.event', 'bucket.emptying')->data['body']);

        $this->assertSame(['operations.empty', 'operations.empty.completed'], AuditLog::query()->where('log', AuditLog::ACTIONS)->where('event', 'like', '%empty%')->orderBy('id')->pluck('event')->all());
        $this->assertSame((string) $this->admin->id, AuditLog::query()->where('event', 'operations.empty.completed')->value('actor_id'));
    }

    public function test_the_cache_of_a_public_bucket_is_emptied_with_it(): void
    {
        $purge = fn (PendingProcess $p) => array_slice((array) $p->command, -2) === ['public', 'purge'] && $p->input === '{"bucket":"media","paths":[]}';
        $this->garage->put('a.txt');
        $this->empty();
        Process::assertDidntRun($purge);

        PublicBucket::query()->create(['bucket' => 'media', 'index_document' => 'index.html', 'error_document' => '404.html']);
        $this->garage->put('a.txt');
        $this->empty();
        Process::assertRan($purge);
    }

    public function test_what_is_uploaded_while_a_bucket_is_emptied_stays(): void
    {
        $this->garage->put('old')->put('new', modified: now()->getTimestamp() + 30);

        $operation = $this->empty();

        $this->assertSame(['new'], $this->garage->keys());
        $this->assertSame('1 object deleted. 1 uploaded in the meantime was kept.', $operation->message);
    }

    public function test_an_empty_bucket_and_a_second_click(): void
    {
        $this->assertSame('There was nothing to delete.', $this->empty()->message);

        Queue::fake();
        $first = $this->empty();
        $second = $this->empty();
        $this->assertTrue($first->is($second));
        Queue::assertPushed(RunOperation::class, 1);
        $this->get('/buckets/media?tab=settings&section=danger')->assertOk()->assertSee('is being emptied');
    }

    public function test_garage_restarting_is_tried_again_and_a_refusal_is_final(): void
    {
        $this->garage->put('a')->put('b');
        $failures = 3;
        $this->garage->before = function (CommandInterface $command) use (&$failures): void {
            if ($command->getName() === 'DeleteObjects' && $failures-- > 0) {
                throw FakeGarage::error($command, 'ServiceUnavailable', 503);
            }
        };
        $this->assertSame(Operation::COMPLETED, $this->empty()->status);

        $this->garage->put('a');
        $this->garage->before = fn (CommandInterface $command) => $command->getName() === 'DeleteObjects' ? throw FakeGarage::error($command, 'AccessDenied', 403) : null;
        $operation = $this->empty();
        $this->assertSame(Operation::FAILED, $operation->status);
        $this->assertStringContainsString('AccessDenied', $operation->message);
        $this->assertContains(['operation.failed', 'Failed: Empty media'], $this->bell($this->admin));

        // Garage is down for good: a few tries, then the error.
        $this->garage->before = fn (CommandInterface $command) => throw FakeGarage::error($command, 'ServiceUnavailable', 503);
        $this->assertSame(Operation::FAILED, $this->empty()->status);

        // And "Try again" does it, once Garage answers.
        $this->garage->before = null;
        $this->post("/operations/{$operation->id}/retry")->assertRedirect();
        $this->assertSame(Operation::COMPLETED, $operation->refresh()->status);
        $this->assertSame([], $this->garage->objects);
    }

    public function test_a_worker_that_stops_leaves_the_rest_to_the_next_one(): void
    {
        Queue::fake();
        foreach (range(1, 3000) as $i) {
            $this->garage->put("{$i}");
        }
        $operation = $this->empty();

        // An update restarts the workers after the first page.
        $runner = app(OperationRunner::class);
        $this->garage->before = function (CommandInterface $command) use ($runner): void {
            if ($command->getName() === 'DeleteObjects') {
                $runner->interrupt();
            }
        };
        $runner->run($operation->id);

        $operation->refresh();
        $this->assertSame(Operation::QUEUED, $operation->status);
        $this->assertSame('resuming', $operation->statusLabel());
        $this->assertSame(1000, $operation->items_done);
        Queue::assertPushed(RunOperation::class, 2);

        $this->garage->before = null;
        app(OperationRunner::class)->run($operation->id);
        $this->assertSame(3000, $operation->refresh()->items_done);
        $this->assertSame(Operation::COMPLETED, $operation->status);
        // The start is said once.
        $this->assertCount(2, $this->bell($this->admin));

        // The same job delivered again does nothing.
        $this->garage->put('later');
        app(OperationRunner::class)->run($operation->id);
        $this->assertSame(['later'], $this->garage->keys());
    }

    public function test_an_operation_whose_worker_died_goes_back_to_the_queue(): void
    {
        Queue::fake();
        $operation = $this->empty();
        $operation->forceFill(['status' => Operation::RUNNING, 'lease' => 'gone', 'started_at' => now()->subHour(), 'heartbeat_at' => now()->subMinutes(2)])->save();

        $this->artisan('johnny:operations:check')->assertSuccessful();
        $this->assertSame(Operation::RUNNING, $operation->refresh()->status);

        $operation->forceFill(['heartbeat_at' => now()->subMinutes(10)])->save();
        $this->artisan('johnny:operations:check')->assertSuccessful();
        $this->assertSame(Operation::QUEUED, $operation->refresh()->status);
        Queue::assertPushed(RunOperation::class, 2);

        // One that kills its worker every time is given up.
        $operation->forceFill(['attempts' => 5])->save();
        app(OperationRunner::class)->run($operation->id);
        $this->assertSame(Operation::FAILED, $operation->refresh()->status);
        $this->assertStringContainsString('johnny-worker.log', $operation->message);
    }

    public function test_an_operation_can_be_stopped(): void
    {
        Queue::fake();
        $this->garage->put('a');

        $waiting = $this->empty();
        $this->postJson("/operations/{$waiting->id}/cancel")->assertOk()->assertJsonPath('operation.status', 'cancelled');
        app(OperationRunner::class)->run($waiting->id);
        $this->assertSame(['a'], $this->garage->keys());

        foreach (range(1, 1500) as $i) {
            $this->garage->put("n{$i}");
        }
        $running = $this->empty();
        $runner = app(OperationRunner::class);
        $this->garage->before = function (CommandInterface $command) use ($running, $runner): void {
            if ($command->getName() === 'DeleteObjects') {
                app(Operations::class)->cancel($running->fresh());
                $runner->interrupt(); // report now, without waiting the two seconds
            }
        };
        $runner->run($running->id);

        $this->assertSame(Operation::CANCELLED, $running->refresh()->status);
        $this->assertSame('Stopped: 1,000 objects already deleted.', $running->message);
        $this->assertCount(501, $this->garage->objects);
        $this->assertContains(['bucket.emptied', 'Emptying media was stopped'], $this->bell($this->admin));
    }

    public function test_deleting_folders_runs_in_the_background_and_files_alone_go_at_once(): void
    {
        foreach (['docs/a.txt', 'docs/b.txt', 'docs/old/1', 'docs/old/sub/2', 'docs/old-not/3', 'keep'] as $key) {
            $this->garage->put($key);
        }

        $this->post('/buckets/media/objects/delete', ['prefix' => 'docs/', 'keys' => ['docs/a.txt']])
            ->assertRedirect('/buckets/media?tab=objects&prefix=docs%2F')->assertSessionHas('status', 'Deleted 1 object.');
        $this->assertSame(0, Operation::query()->count());

        $this->post('/buckets/media/objects/delete', ['prefix' => 'docs/', 'keys' => ['docs/b.txt'], 'folders' => ['docs/old/']])
            ->assertRedirect('/buckets/media?tab=objects&prefix=docs%2F');

        $operation = Operation::query()->sole();
        $this->assertSame(['docs/old-not/3', 'keep'], $this->garage->keys());
        $this->assertSame('Delete 2 items from media/docs/', $operation->title());
        $this->assertSame('3 objects deleted.', $operation->message);
        // Only who asked hears about it.
        $this->assertSame([['operation.completed', 'Done: Delete 2 items from media/docs/']], $this->bell($this->admin));
        $this->assertSame([], $this->bell(User::factory()->create()));
    }

    public function test_deleting_needs_a_selection_and_never_takes_the_whole_bucket(): void
    {
        $this->garage->put('/abs')->put('a//b')->put('a/c');

        foreach ([[], ['folders' => ['/']], ['folders' => ['//']]] as $selection) {
            $this->post('/buckets/media/objects/delete', $selection)->assertSessionHasErrors('error');
        }
        $this->assertCount(3, $this->garage->objects);

        // A folder with an empty name is not the folder it is in.
        $this->post('/buckets/media/objects/delete', ['folders' => ['a//']]);
        $this->assertSame(['/abs', 'a/c'], $this->garage->keys());
    }

    public function test_a_folder_becomes_a_zip_to_download(): void
    {
        $large = random_bytes(5 * 1024 * 1024);
        $this->garage->put('docs/')->put('docs/a.txt', 'hello', 1_700_000_000)->put('docs/empty/')->put('docs/sub/zero', '')
            ->put('docs/sub/large.bin', $large)->put('docs/../up', 'escape')->put('docsish', 'no');
        foreach (range(1, 40) as $i) {
            $this->garage->put(sprintf('docs/many/%02d.jpg', $i), "image {$i}");
        }

        $this->postJson('/buckets/media/objects/zip', ['prefix' => 'docs/'])->assertStatus(202)->assertJsonPath('operation.type', 'zip');

        $operation = Operation::query()->sole();
        $this->assertSame(Operation::COMPLETED, $operation->status, (string) $operation->message);
        $this->assertSame(44, $operation->items_done);
        $this->assertSame($operation->bytes_total, $operation->bytes_done);
        $this->assertSame('ready', $operation->statusLabel());
        $files = $this->unzip($operation->zipPath());
        $this->assertCount(45, $files);
        $this->assertSame('hello', $files['a.txt']);
        $this->assertSame('escape', $files['%2E%2E/up']);
        $this->assertSame('', $files['sub/zero']);
        $this->assertSame('image 17', $files['many/17.jpg']);
        $this->assertTrue($files['sub/large.bin'] === $large);
        $this->assertArrayHasKey('empty/', $files);
        $this->assertSame([['operation.completed', 'Ready: ZIP of media/docs/']], $this->bell($this->admin));

        $this->get("/operations/{$operation->id}/download")->assertOk()->assertDownload('media-docs.zip');
        $this->get("/operations/{$operation->id}/download", ['Range' => 'bytes=0-9'])->assertStatus(206)->assertHeader('Content-Length', '10');

        // Nobody else's, and not for ever.
        $this->actingAs(User::factory()->asUser(['media'])->create())->get("/operations/{$operation->id}/download")->assertNotFound();
        $this->actingAs($this->admin);
        $this->travel(25)->hours();
        $this->artisan('johnny:operations:check')->assertSuccessful();
        $this->get("/operations/{$operation->id}/download")->assertNotFound();
        $this->assertDirectoryDoesNotExist($operation->directory());
        $this->assertSame('expired', $operation->refresh()->statusLabel());
    }

    public function test_a_file_cut_short_is_not_put_in_a_zip(): void
    {
        $output = fopen('php://temp', 'w+b');
        $zip = new ZipWriter($output);
        $zip->file('whole.txt', Utils::streamFor('hello'), 5, 0);

        $this->expectExceptionMessage('The connection with Garage was cut.');
        $zip->file('cut.txt', Utils::streamFor('hel'), 5, 0);
    }

    public function test_a_selection_becomes_a_zip_and_vanished_files_are_left_out(): void
    {
        $this->garage->put('docs/a.txt', 'A')->put('docs/b.txt', 'B')->put('docs/sub/c', 'C')->put('docs/other', 'no');
        $this->garage->before = function (CommandInterface $command): void {
            if ($command->getName() === 'GetObject' && $command['Key'] === 'docs/b.txt') {
                throw FakeGarage::error($command, 'NoSuchKey', 404);
            }
        };

        $this->post('/buckets/media/objects/zip', ['prefix' => 'docs/', 'keys' => ['docs/a.txt', 'docs/b.txt', 'docs/never'], 'folders' => ['docs/sub/']])
            ->assertRedirect('/buckets/media?tab=objects&prefix=docs%2F');

        $operation = Operation::query()->sole();
        $this->assertSame(['a.txt' => 'A', 'sub/c' => 'C'], $this->unzip($operation->zipPath()));
        $this->assertStringContainsString('1 was deleted in the meantime', $operation->message);

        $this->postJson('/buckets/media/objects/zip', ['prefix' => 'docs/', 'keys' => ['elsewhere']])->assertUnprocessable();
    }

    public function test_a_zip_larger_than_the_free_disk_is_offered_as_a_direct_download(): void
    {
        config(['services.johnny.operations.disk_reserve' => PHP_INT_MAX]);
        $this->garage->put('docs/a.txt', 'A');

        $this->post('/buckets/media/objects/zip', ['prefix' => 'docs/', 'q' => 'a']);

        $operation = Operation::query()->sole();
        $this->assertSame(Operation::FAILED, $operation->status);
        $this->assertSame(route('objects.archive', ['bucket' => 'media', 'prefix' => 'docs/', 'q' => 'a']), $operation->toStatus()['stream']);
        $this->assertDirectoryDoesNotExist($operation->directory());

        $this->post('/buckets/media/objects/zip', ['prefix' => 'docs/', 'keys' => ['docs/a.txt']]);
        $this->assertNull(Operation::query()->latest('id')->first()->toStatus()['stream']);
    }

    public function test_an_uploaded_zip_is_extracted_in_the_background(): void
    {
        $large = random_bytes(5 * 1024 * 1024);
        $entries = ['index.html' => '<h1>', 'empty/' => '', 'css/' => '', '404' => 'numeric name', 'big.bin' => $large];
        foreach (range(1, 30) as $i) {
            $entries["css/{$i}.css"] = "body{$i}";
        }
        $this->garage->put('docs/index.html', 'old')->put('index.html', 'keep');

        $operation = $this->upload($entries);

        $this->assertSame(Operation::COMPLETED, $operation->status, (string) $operation->message);
        $this->assertSame(35, $operation->items_done);
        $this->assertSame($operation->bytes_total, $operation->bytes_done);
        $this->assertSame('<h1>', $this->garage->objects['docs/index.html']['body']);
        $this->assertSame('text/html', $this->garage->objects['docs/index.html']['type']);
        $this->assertSame('keep', $this->garage->objects['index.html']['body']);
        $this->assertSame('numeric name', $this->garage->objects['docs/404']['body']);
        $this->assertSame('body30', $this->garage->objects['docs/css/30.css']['body']);
        $this->assertTrue($this->garage->objects['docs/big.bin']['body'] === $large);
        $this->assertArrayHasKey('docs/empty/', $this->garage->objects);
        $this->assertDirectoryDoesNotExist($operation->directory());
        $this->assertSame([], File::glob(storage_path('app/private/uploads/*.part')));
    }

    public function test_an_extraction_that_fails_keeps_the_zip_and_goes_on_from_there(): void
    {
        $entries = [];
        foreach (range(10, 39) as $i) {
            $entries["f{$i}"] = "body {$i}";
        }
        $this->garage->before = fn (CommandInterface $command) => $command->getName() === 'PutObject' && $command['Key'] === 'docs/f30'
            ? throw FakeGarage::error($command, 'QuotaExceeded', 403) : null;

        $operation = $this->upload($entries);
        $this->assertSame(Operation::FAILED, $operation->status);
        $this->assertSame(16, $operation->items_done);
        $this->assertTrue($operation->canRetry());

        $this->garage->before = null;
        $this->garage->sent = [];
        $this->postJson("/operations/{$operation->id}/retry")->assertOk();
        $this->assertSame(Operation::COMPLETED, $operation->refresh()->status);
        $this->assertCount(30, $this->garage->objects);
        $this->assertCount(14, $this->garage->commands('PutObject'));
        $this->assertFalse($operation->canRetry());
    }

    public function test_a_zip_over_the_limits_is_refused_before_anything_is_written(): void
    {
        config(['services.johnny.operations.zip_max_entries' => 2]);
        $path = tempnam(sys_get_temp_dir(), 'zip');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        foreach (['a', 'b', 'c'] as $name) {
            $zip->addFromString($name, $name);
        }
        $zip->close();

        $this->post('/buckets/media/objects/chunks', [
            'upload_id' => (string) Str::uuid(), 'index' => 0, 'total' => 1, 'offset' => 0, 'size' => filesize($path),
            'name' => 'site.zip', 'extract_zip' => '1', 'chunk' => UploadedFile::fake()->createWithContent('chunk', file_get_contents($path)),
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonPath('message', 'A ZIP can contain at most 2 entries.');
        unlink($path);
        $this->assertSame([], $this->garage->objects);
        $this->assertSame(0, Operation::query()->count());
    }

    public function test_people_see_their_own_operations_and_admins_all(): void
    {
        $user = User::factory()->asUser(['media'])->create();
        $this->garage->put('docs/a', 'A');
        $this->actingAs($user)->post('/buckets/media/objects/zip', ['prefix' => 'docs/'])->assertRedirect();
        $this->post('/buckets/other/objects/zip')->assertNotFound();
        $theirs = Operation::query()->sole();
        $this->get('/operations')->assertOk()->assertSee('ZIP of media/docs/')->assertDontSee('Started by');
        $this->getJson('/operations/status')->assertJsonCount(1, 'operations')->assertJsonPath('operations.0.label', 'ready');
        $this->postJson("/operations/{$theirs->id}/dismiss")->assertOk();
        $this->getJson('/operations/status')->assertJsonCount(0, 'operations');

        $this->actingAs($this->admin);
        $mine = $this->empty();
        $this->get('/operations')->assertOk()->assertSee('ZIP of media/docs/')->assertSee('Empty media');
        $this->getJson("/operations/status?ids={$theirs->id},{$mine->id}")->assertJsonCount(2, 'listed')->assertJsonCount(1, 'operations')->assertJsonPath('active', 0);

        $this->actingAs($user);
        $this->get('/operations')->assertDontSee('Empty media');
        $this->getJson("/operations/status?ids={$mine->id}")->assertJsonCount(0, 'listed');
        foreach (['cancel', 'retry', 'dismiss'] as $verb) {
            $this->post("/operations/{$mine->id}/{$verb}")->assertNotFound();
        }
        $this->delete("/operations/{$mine->id}")->assertNotFound();

        // Without the bucket, not even what they made.
        $user->setBuckets([]);
        $this->actingAs($user->fresh())->get("/operations/{$theirs->id}/download")->assertNotFound();

        $this->actingAs($this->admin)->delete("/operations/{$theirs->id}")->assertRedirect('/operations');
        $this->assertDirectoryDoesNotExist($theirs->directory());
    }

    public function test_the_page_warns_when_no_worker_is_there(): void
    {
        Cache::flush();
        $this->get('/operations')->assertOk()->assertSee('queue workers are not running');

        Workers::looping(new Looping('operations', 'operations', new WorkerOptions('scheduler')));
        $this->assertFalse(Workers::alive());
        Workers::looping(new Looping('operations', 'operations', new WorkerOptions(Workers::NAME)));
        $this->assertTrue(Workers::alive());
        $this->get('/operations')->assertDontSee('queue workers are not running');
    }

    public function test_the_command_empties_a_bucket_itself(): void
    {
        Queue::fake();
        foreach (range(1, 6000) as $i) {
            $this->garage->put("folder/{$i}");
        }
        $this->artisan('johnny:bucket-empty default --force')->assertFailed();
        $this->artisan('johnny:bucket-empty media')->expectsQuestion('Type media to permanently delete all its objects', 'wrong')->assertFailed();
        $this->assertCount(6000, $this->garage->objects);
        $this->artisan('johnny:bucket-empty media --force')->expectsOutputToContain('6,000 objects deleted')->assertSuccessful();
        $this->assertSame([], $this->garage->objects);
        Queue::assertNothingPushed();
    }
}
