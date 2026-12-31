<?php

namespace Tests\Feature;

use App\Mirror\MirrorProgress;
use App\Mirror\MirrorRunner;
use App\Mirror\Mirrors;
use App\Models\BucketMirror;
use App\Models\Operation;
use App\Models\User;
use App\Notifications\PanelAlert;
use App\Services\GarageS3;
use App\Services\JohnnyCliService;
use App\Services\Transfers\TransferPlanner;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\FakesJohnnyCli;
use Tests\TestCase;

/**
 * A mirror copies a bucket into <bucket>-mirror (current/ + history/), that no key can change.
 */
class MirrorTest extends TestCase
{
    use FakesJohnnyCli, RefreshDatabase;

    private const MIRROR_KEY = 'GK9e3b8d1f2a4c6e8b0d2f4a6c';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.johnny.transfers.rclone' => 'rclone']);
        $this->admin = User::factory()->create();
        $this->mock(GarageS3::class, function ($mock) {
            $mock->shouldReceive('listBuckets')->andReturn([['name' => 'media', 'created' => '2026-10-06T22:30:00+00:00'], ['name' => 'media-mirror', 'created' => '2026-10-06T22:30:00+00:00']]);
            $mock->shouldReceive('listObjects')->andReturn(['folders' => [], 'files' => [], 'next_token' => null]);
            $mock->shouldIgnoreMissing();
        });
    }

    /**
     * @param  array<string, string|ProcessResult>  $more
     */
    private function fakeCli(array $more = [], bool $mirrorExists = true): void
    {
        $this->fakeJohnny($more + [
            'key list' => $this->fixture('key-list')."GK9e3b8d1f2a4c6e8b0d2f4a6c  2026-12-12  johnny-mirror   never\n",
            'bucket list' => $this->fixture('bucket-list').($mirrorExists ? "aa11bb22cc33dd44  2026-12-12  media-mirror    \n" : ''),
        ]);
    }

    private function mirror(array $attributes = []): BucketMirror
    {
        DB::table('settings')->insert([
            ['key' => 'mirror.key_id', 'value' => self::MIRROR_KEY, 'created_at' => now(), 'updated_at' => now()],
            ['key' => 'mirror.key_secret', 'value' => Crypt::encryptString('mirror-secret'), 'created_at' => now(), 'updated_at' => now()],
        ]);

        return BucketMirror::query()->create($attributes + [
            'bucket' => 'media',
            'mirror_bucket' => 'media-mirror',
            'rules' => BucketMirror::DEFAULT_RULES,
            'status' => BucketMirror::IDLE,
        ]);
    }

    private static function lsjson(array $files): string
    {
        return json_encode(array_map(fn ($path, $size) => ['Path' => $path, 'Name' => basename($path), 'Size' => $size, 'ModTime' => '2026-12-01T02:00:00.000000000Z', 'IsDir' => false], array_keys($files), $files));
    }

    public function test_an_admin_turns_the_mirror_on_with_rules(): void
    {
        $this->fakeCli(mirrorExists: false);
        $this->actingAs($this->admin);

        // Before it is on: what will be created, and what happens then.
        $this->get('/buckets/media?tab=mirror')->assertOk()->assertSee('Mirror this bucket')->assertSee('Johnny creates media-mirror')
            ->assertSee('Everything is copied, now')->assertSee('every day at 04:00')->assertSee('7 days')->assertSee('Turn on the mirror');

        $this->post('/buckets/media/mirror', ['rules' => [
            ['every' => 'daily', 'at' => '04:00', 'day' => 1, 'keep_days' => 7],
            ['every' => 'weekly', 'at' => '05:30', 'day' => 7, 'keep_days' => 60],
            ['every' => '', 'at' => '04:00', 'day' => 1, 'keep_days' => ''],
        ]])->assertRedirect('/buckets/media?tab=mirror')->assertSessionHasNoErrors();

        $mirror = BucketMirror::query()->sole();
        $this->assertSame('media-mirror', $mirror->mirror_bucket);
        $this->assertCount(2, $mirror->rules);
        $this->assertSame(['every' => 'weekly', 'at' => '05:30', 'day' => 7, 'keep_days' => 60], $mirror->rules[1]);
        // The first copy starts at once, in the background.
        Process::assertRan(fn (PendingProcess $p) => str_contains(implode(' ', (array) $p->command), "johnny:mirrors '--bucket=media' '--now'"));
        $this->assertDatabaseHas('audit_logs', ['event' => 'mirrors.enabled']);

        $this->get('/buckets')->assertSee('bucket-row-mirror')->assertSee('badge-mirror');
        $this->get('/buckets/media?tab=mirror')->assertSee('first copy')->assertSee('Create media-mirror')->assertSee('every day at 04:00 and every Sunday at 05:30')
            ->assertSee('7 days to 2 months')->assertSee('data-mirror-live', false)->assertSee('Turn off the mirror')->assertSee('data-confirm-type="media-mirror"', false);
    }

    public function test_rules_are_checked_and_the_name_must_be_free(): void
    {
        $this->fakeCli();
        $this->actingAs($this->admin);

        $this->post('/buckets/media/mirror', ['rules' => [['every' => 'daily', 'at' => '04:00', 'keep_days' => 7]]])
            ->assertSessionHasErrors('mirror');
        $this->assertSame(0, BucketMirror::query()->count());

        $this->post('/buckets/media/mirror', ['rules' => [['every' => 'daily', 'at' => '25:00', 'keep_days' => 0]]])
            ->assertSessionHasErrors(['rules.0.at', 'rules.0.keep_days']);
        $this->post('/buckets/media/mirror', ['rules' => [['every' => '', 'keep_days' => '']]])->assertSessionHasErrors('rules');
    }

    public function test_a_rule_asks_what_its_frequency_needs(): void
    {
        $this->fakeCli(mirrorExists: false);
        $this->actingAs($this->admin);

        // As the form sends them: a minute for every hour, a time for the others, and a number with its unit.
        $this->post('/buckets/media/mirror', ['rules' => [
            ['every' => 'hourly', 'day' => 1, 'minute' => '5', 'keep' => '2', 'unit' => 'days'],
            ['every' => 'weekly', 'at' => '05:30', 'day' => 7, 'keep' => '3', 'unit' => 'months'],
            ['every' => '', 'at' => '04:00', 'day' => 1, 'keep' => '7', 'unit' => 'days'],
        ]])->assertSessionHasNoErrors();
        $this->assertSame([
            ['every' => 'hourly', 'at' => '00:05', 'day' => 1, 'keep_days' => 2],
            ['every' => 'weekly', 'at' => '05:30', 'day' => 7, 'keep_days' => 90],
        ], BucketMirror::query()->sole()->rules);
        $this->get('/buckets/media?tab=mirror')->assertSee('every hour at :05 and every Sunday at 05:30')->assertSee('2 days to 3 months')
            ->assertSee('<option value="months" selected>', false);

        $wrong = fn (array $rule) => $this->put('/buckets/media/mirror', ['rules' => [$rule]]);
        $wrong(['every' => 'hourly', 'minute' => '75', 'keep' => '2', 'unit' => 'days'])->assertSessionHasErrors('rules.0.at');
        $wrong(['every' => 'daily', 'at' => '04:00', 'keep' => '', 'unit' => 'days'])->assertSessionHasErrors('rules.0.keep_days');
        $wrong(['every' => 'daily', 'at' => '04:00', 'keep' => '200', 'unit' => 'months'])->assertSessionHasErrors('rules.0.keep_days');
        $this->assertCount(2, BucketMirror::query()->sole()->rules);
    }

    public function test_the_page_says_first_when_a_bucket_cannot_be_mirrored(): void
    {
        $this->fakeCli();
        $this->actingAs($this->admin);

        $this->get('/buckets/media?tab=mirror')->assertOk()->assertSee('A bucket called media-mirror already exists')->assertDontSee('Turn on the mirror');
        $this->assertStringContainsString('longer than the 63 characters', (string) app(Mirrors::class)->blocker(str_repeat('a', 57)));
    }

    public function test_the_page_follows_a_run(): void
    {
        $this->fakeCli();
        $mirror = $this->mirror();
        $this->actingAs($this->admin);
        $status = fn () => $this->getJson('/buckets/media/mirror/status')->assertOk();

        $status()->assertExactJson(['active' => false, 'step' => null, 'line' => 'Starting…', 'percent' => null]);

        // Asked for, until its process says it is there. If it never does, the page does not wait forever.
        $this->post('/buckets/media/mirror/run')->assertRedirect('/buckets/media?tab=mirror');
        $status()->assertJsonPath('active', true)->assertJsonPath('line', 'Starting…');
        $this->travel(2)->minutes();
        $status()->assertJsonPath('active', false);

        $mirror->refresh()->update(['status' => BucketMirror::RUNNING, 'heartbeat_at' => now(), 'progress' => [
            'step' => MirrorProgress::COPYING, 'files' => 250, 'files_total' => 1000, 'bytes' => 1048576, 'bytes_total' => 4194304, 'deleted' => 0,
        ]]);
        $status()->assertExactJson(['active' => true, 'step' => 'copying', 'line' => '250 of 1,000 files, 1.00 MB of 4.00 MB', 'percent' => 25]);
        $this->get('/buckets/media?tab=mirror')->assertSee('Copy every file')->assertSee('250 of 1,000 files');

        $mirror->update(['progress' => ['step' => MirrorProgress::COPYING, 'files_total' => 0, 'deleted' => 3]]);
        $status()->assertJsonPath('line', 'Moving 3 deleted files into the history…')->assertJsonPath('percent', null);

        // Its process went away: the page says so, and the next run is not kept out.
        $this->travel(BucketMirror::STALE_AFTER_SECONDS + 1)->seconds();
        $status()->assertJsonPath('active', false);
        $this->get('/buckets/media?tab=mirror')->assertSee('cut short')->assertDontSee('data-mirror-live', false);
        $this->post('/buckets/media/mirror/run');
        $this->assertFalse($mirror->refresh()->isRunning());
        $this->assertTrue($mirror->isStarting());

        $this->actingAs(User::factory()->asUser(['media'])->create());
        $this->getJson('/buckets/media/mirror/status')->assertForbidden();
    }

    public function test_only_admins_reach_mirrors(): void
    {
        $this->fakeCli();
        $this->mirror();
        $user = User::factory()->asUser(['media', 'media-mirror'])->create();
        $this->actingAs($user);

        $this->get('/buckets/media?tab=mirror')->assertOk()->assertDontSee('Turn off the mirror');
        $this->post('/buckets/media/mirror/run')->assertForbidden();
        $this->delete('/buckets/media/mirror')->assertForbidden();
        // Even assigned by mistake, a mirror is not theirs.
        $this->get('/buckets/media-mirror')->assertNotFound();
        $this->assertFalse($user->fresh()->canUseBucket('media-mirror'));
    }

    public function test_nothing_writes_to_a_mirror_bucket(): void
    {
        $this->fakeCli();
        $this->mirror();
        $this->actingAs($this->admin);

        $this->get('/buckets/media-mirror')->assertOk()->assertSee('mirror of media')->assertSee('is-readonly');
        $this->get('/buckets/media-mirror?tab=settings')->assertOk()->assertDontSee('Delete this bucket')->assertDontSee('Browser access (CORS)');
        $this->get('/buckets/media-mirror?tab=mirror')->assertOk()->assertDontSee('Mirror this bucket');

        foreach ([
            ['delete', '/buckets/media-mirror/objects', ['key' => 'current/a.txt']],
            ['post', '/buckets/media-mirror/objects/delete', ['keys' => ['current/a.txt']]],
            ['post', '/buckets/media-mirror/objects/move', ['from' => 'current/a.txt', 'to' => 'b.txt']],
            ['post', '/buckets/media-mirror/folders', ['name' => 'x']],
            ['post', '/buckets/media-mirror/settings/quotas', ['max_size' => 1]],
            ['post', '/buckets/media-mirror/settings/lifecycle', ['expire_days' => 1]],
            ['delete', '/buckets/media-mirror', []],
            ['post', '/buckets/media-mirror/mirror', ['rules' => BucketMirror::DEFAULT_RULES]],
        ] as [$method, $url, $data]) {
            $this->{$method}($url, $data)->assertRedirect('/buckets/media-mirror')->assertSessionHasErrors('mirror');
        }

        // A key on a mirror only reads.
        $this->post('/buckets/media-mirror/keys', ['name' => 'auditor', 'scope' => 'read-write'])->assertSessionHasErrors('scope');
        $this->post('/buckets/media-mirror/allow', ['key_id' => self::WEB_APP_KEY_ID, 'scope' => 'read-write'])->assertSessionHasErrors('key_id');
        $this->assertJohnnyDidntRun(['bucket', 'delete']);
        $this->assertJohnnyDidntRun(['key', 'create']);

        Sanctum::actingAs($this->admin);
        $this->deleteJson('/api/buckets/media-mirror')->assertStatus(409);
        $this->putJson('/api/buckets/media-mirror/lifecycle', ['expire_days' => 1])->assertStatus(409);
        $this->postJson('/api/buckets/media-mirror/keys', ['key_id' => self::WEB_APP_KEY_ID, 'scope' => 'read-write'])->assertStatus(422);
    }

    public function test_only_the_mirror_key_gets_write_on_a_mirror(): void
    {
        $this->fakeCli();
        $this->mirror();
        $johnny = app(JohnnyCliService::class);

        // A key for all buckets, or the panel key: read only.
        $johnny->bucketAllow('media-mirror', self::WEB_APP_KEY_ID, true, true, true);
        $this->assertJohnnyRan(['bucket', 'allow', '--read', 'media-mirror', '--key', self::WEB_APP_KEY_ID]);
        $johnny->allowKeyOnBucket('johnny-default', 'media-mirror');
        $this->assertJohnnyRan(['bucket', 'allow', '--read', 'media-mirror', '--key', 'johnny-default']);
        $johnny->bucketAllow('media-mirror', self::WEB_APP_KEY_ID, false, true, false);
        $this->assertJohnnyDidntRun(['bucket', 'allow', '--write']);

        $johnny->bucketAllow('media-mirror', self::MIRROR_KEY, true, true, true);
        $this->assertJohnnyRan(['bucket', 'allow', '--read', '--write', '--owner', 'media-mirror', '--key', self::MIRROR_KEY]);
        // Other buckets are not touched.
        $johnny->bucketAllow('media', self::WEB_APP_KEY_ID, true, true, false);
        $this->assertJohnnyRan(['bucket', 'allow', '--read', '--write', 'media', '--key', self::WEB_APP_KEY_ID]);
    }

    public function test_a_run_copies_and_expires_old_history(): void
    {
        Carbon::setTestNow('2026-12-12 04:00:30');
        $this->fakeCli([
            'rclone lsjson -R --files-only --no-mimetype --fast-list J:media' => self::lsjson(['a.zip' => 10, 'b.zip' => 20, 'c.zip' => 30, 'd.zip' => 40, 'e.zip' => 50]),
            'rclone lsjson -R --files-only --no-mimetype --fast-list J:media-mirror/current' => self::lsjson(['a.zip' => 10, 'b.zip' => 20, 'c.zip' => 30, 'd.zip' => 40]),
            'rclone lsf --dirs-only J:media-mirror/history' => "20261201T040000Z-keep7d/\n20261211T040000Z-keep7d/\n",
        ]);
        $mirror = $this->mirror();

        $this->assertTrue(app(MirrorRunner::class)->run($mirror, 7));

        Process::assertRan(fn (PendingProcess $p) => implode(' ', (array) $p->command) === 'rclone sync J:media J:media-mirror/current --backup-dir J:media-mirror/history/20261212T040030Z-keep7d --s3-no-check-bucket --fast-list --retries 3 --use-json-log --stats 2s --stats-log-level NOTICE'
            && $p->environment['RCLONE_CONFIG_J_ACCESS_KEY_ID'] === self::MIRROR_KEY
            && $p->environment['RCLONE_CONFIG_J_SECRET_ACCESS_KEY'] === 'mirror-secret');
        // 1 Dec + 7 days is past; 11 Dec + 7 days is not.
        Process::assertRan(fn (PendingProcess $p) => implode(' ', (array) $p->command) === 'rclone purge J:media-mirror/history/20261201T040000Z-keep7d');
        Process::assertDidntRun(fn (PendingProcess $p) => implode(' ', (array) $p->command) === 'rclone purge J:media-mirror/history/20261211T040000Z-keep7d');
        // The mirror key writes the mirror and reads the bucket.
        $this->assertJohnnyRan(['bucket', 'allow', '--read', '--write', '--owner', 'media-mirror', '--key', self::MIRROR_KEY]);
        $this->assertJohnnyRan(['bucket', 'allow', '--read', 'media', '--key', self::MIRROR_KEY]);

        $mirror->refresh();
        $this->assertSame(BucketMirror::OK, $mirror->status);
        $this->assertFalse($mirror->isFrozen());
        $this->assertSame('1 new file copied.', $mirror->message);
        $this->assertNull($mirror->progress);
        // The page opens the newest runs of the history, and says until when they are there.
        $this->assertContains('20261211T040000Z-keep7d', $mirror->stats['latest']);
        $this->actingAs($this->admin)->get('/buckets/media?tab=mirror')->assertSee('up to date')->assertSee('1 new file copied.')
            ->assertSee('Deleted or overwritten before yesterday at 04:00')->assertSee('Kept until 18 Dec 2026')
            ->assertSee('prefix=history%2F20261211T040000Z-keep7d%2F', false);
        $this->assertSame(['files' => 5, 'bytes' => 150, 'added' => 1, 'changed' => 0, 'deleted' => 0, 'pruned' => 1], array_intersect_key($mirror->stats, array_flip(['files', 'bytes', 'added', 'changed', 'deleted', 'pruned'])));
    }

    public function test_a_run_with_nothing_to_do_says_so(): void
    {
        $files = self::lsjson(['a.zip' => 10]);
        $this->fakeCli([
            'rclone lsjson -R --files-only --no-mimetype --fast-list J:media' => $files,
            'rclone lsjson -R --files-only --no-mimetype --fast-list J:media-mirror/current' => $files,
        ]);
        $mirror = $this->mirror();

        app(MirrorRunner::class)->run($mirror, 7);

        $this->assertSame('Nothing had changed since the run before.', $mirror->refresh()->message);
    }

    public function test_mass_deletion_freezes_the_history_and_alerts_admins(): void
    {
        Carbon::setTestNow('2026-12-12 04:00:30');
        $this->fakeCli([
            'rclone lsjson -R --files-only --no-mimetype --fast-list J:media' => self::lsjson(['a.zip' => 10]),
            'rclone lsjson -R --files-only --no-mimetype --fast-list J:media-mirror/current' => self::lsjson(['a.zip' => 10, 'b.zip' => 20, 'c.zip' => 30, 'd.zip' => 40]),
            'rclone lsf --dirs-only J:media-mirror/history' => "20261201T040000Z-keep7d/\n",
        ]);
        $mirror = $this->mirror();

        app(MirrorRunner::class)->run($mirror, 7);

        $mirror->refresh();
        $this->assertTrue($mirror->isFrozen());
        $this->assertStringContainsString('3 files deleted and 0 overwritten in media (75% of the copy)', $mirror->frozen_reason);
        // The files still go to history, and nothing expires.
        Process::assertRan(fn (PendingProcess $p) => str_starts_with(implode(' ', (array) $p->command), 'rclone sync J:media J:media-mirror/current'));
        Process::assertDidntRun(fn (PendingProcess $p) => str_starts_with(implode(' ', (array) $p->command), 'rclone purge'));
        $this->assertSame(1, $this->admin->notifications()->where('type', PanelAlert::class)->count());
        $this->assertStringContainsString('frozen', (string) $this->admin->notifications()->first()->data['title']);
        $this->assertDatabaseHas('audit_logs', ['event' => 'mirrors.frozen']);

        // An admin unlocks it after checking.
        $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()]);
        $this->get('/buckets/media?tab=mirror')->assertSee('The mirror is frozen');
        $this->post('/buckets/media/mirror/unlock')->assertRedirect('/buckets/media?tab=mirror');
        $this->assertFalse($mirror->fresh()->isFrozen());
        $this->assertDatabaseHas('audit_logs', ['event' => 'mirrors.unlocked']);
    }

    public function test_an_emptied_bucket_freezes_even_when_small(): void
    {
        $this->fakeCli([
            'rclone lsjson -R --files-only --no-mimetype --fast-list J:media' => '[]',
            'rclone lsjson -R --files-only --no-mimetype --fast-list J:media-mirror/current' => self::lsjson(['backup.zip' => 10]),
        ]);
        $mirror = $this->mirror();

        app(MirrorRunner::class)->run($mirror, 7);

        $this->assertTrue($mirror->fresh()->isFrozen());
    }

    public function test_a_bucket_emptied_from_the_panel_does_not_freeze_its_mirror(): void
    {
        Carbon::setTestNow('2026-12-12 04:00:30');
        $copy = array_fill_keys(array_map(fn ($i) => "f{$i}.zip", range(1, 200)), 10);
        $listings = fn (array $from, array $to) => [
            'rclone lsjson -R --files-only --no-mimetype --fast-list J:media' => self::lsjson($from),
            'rclone lsjson -R --files-only --no-mimetype --fast-list J:media-mirror/current' => self::lsjson($to),
        ];
        $emptied = Operation::query()->forceCreate([
            'type' => Operation::EMPTY, 'bucket' => 'media', 'status' => Operation::COMPLETED, 'items_done' => 200,
            'started_at' => '2026-12-11 18:00:00', 'finished_at' => '2026-12-11 18:01:00',
        ]);
        $mirror = $this->mirror();

        // The files go to the history as always: no freeze, no alert.
        $this->fakeCli($listings([], $copy));
        app(MirrorRunner::class)->run($mirror, 7);
        $this->assertFalse($mirror->refresh()->isFrozen());
        $this->assertSame(0, $this->admin->notifications()->count());
        Process::assertRan(fn (PendingProcess $p) => str_starts_with(implode(' ', (array) $p->command), 'rclone sync J:media J:media-mirror/current'));
        $this->assertNotNull($emptied->refresh()->mirrored_at);

        // It covers that run only: the same thing again, not asked for, is what the freeze is there for.
        $this->travel(1)->days();
        $this->fakeCli($listings([], $copy));
        app(MirrorRunner::class)->run($mirror, 7);
        $this->assertTrue($mirror->refresh()->isFrozen());
    }

    public function test_an_emptying_does_not_cover_other_deletions(): void
    {
        $copy = array_fill_keys(array_map(fn ($i) => "f{$i}.zip", range(1, 200)), 10);
        Operation::query()->forceCreate([
            'type' => Operation::EMPTY, 'bucket' => 'media', 'status' => Operation::CANCELLED, 'items_done' => 20,
            'started_at' => now()->subHour(), 'finished_at' => now()->subHour(),
        ]);
        $this->fakeCli([
            'rclone lsjson -R --files-only --no-mimetype --fast-list J:media' => self::lsjson(['f1.zip' => 10]),
            'rclone lsjson -R --files-only --no-mimetype --fast-list J:media-mirror/current' => self::lsjson($copy),
        ]);
        $mirror = $this->mirror();

        app(MirrorRunner::class)->run($mirror, 7);

        $this->assertTrue($mirror->refresh()->isFrozen());
        $this->assertStringContainsString('179 files deleted', $mirror->frozen_reason);
    }

    public function test_a_failed_run_is_reported(): void
    {
        $this->fakeCli([
            'rclone lsjson -R --files-only --no-mimetype --fast-list J:media' => '[]',
            'rclone lsjson -R --files-only --no-mimetype --fast-list J:media-mirror/current' => Process::result('', 'directory not found', 3),
            'rclone sync' => Process::result('', json_encode(['level' => 'error', 'msg' => 'Failed to copy: connection refused', 'object' => 'a.zip'])."\n", 1),
        ]);
        $mirror = $this->mirror();

        $this->assertFalse(app(MirrorRunner::class)->run($mirror, 7));

        $mirror->refresh();
        $this->assertSame(BucketMirror::FAILED, $mirror->status);
        $this->assertStringContainsString('connection refused', $mirror->message);
        $this->assertFalse($mirror->isFrozen());
        $this->assertSame(1, $this->admin->notifications()->count());
    }

    public function test_rules_say_when_a_mirror_is_due(): void
    {
        $mirror = new BucketMirror(['rules' => [
            ['every' => 'daily', 'at' => '04:00', 'day' => 1, 'keep_days' => 7],
            ['every' => 'weekly', 'at' => '04:00', 'day' => 7, 'keep_days' => 60],
        ]]);
        $mirror->last_due_at = Carbon::parse('2026-12-12 04:00:10'); // Saturday

        $this->assertSame([], $mirror->dueRules(Carbon::parse('2026-12-13 03:59:00')));
        $due = $mirror->dueRules(Carbon::parse('2026-12-13 04:00:20')); // Sunday: both
        $this->assertCount(2, $due);
        $mirror->last_due_at = Carbon::parse('2026-12-13 04:00:20');
        $this->assertCount(1, $mirror->dueRules(Carbon::parse('2026-12-14 09:00:00')));
        $this->assertSame('2026-12-13 04:00', $mirror->nextRunAt(Carbon::parse('2026-12-12 05:00:00'))->format('Y-m-d H:i'));

        $this->assertSame('15 1,7,13,19 * * *', BucketMirror::cronOf(['every' => '6h', 'at' => '07:15']));
        $this->assertSame('0 3 * * 0', BucketMirror::cronOf(['every' => 'weekly', 'at' => '03:00', 'day' => 7]));
    }

    public function test_the_scheduler_runs_due_mirrors_with_the_longest_history(): void
    {
        Carbon::setTestNow('2026-12-13 04:00:20');
        $this->fakeCli([
            'rclone lsjson' => '[]',
            'rclone lsf' => '',
        ]);
        $this->mirror([
            'rules' => [['every' => 'daily', 'at' => '04:00', 'day' => 1, 'keep_days' => 7], ['every' => 'weekly', 'at' => '04:00', 'day' => 7, 'keep_days' => 60]],
            'last_due_at' => Carbon::parse('2026-12-12 04:00:10'),
        ]);

        $this->artisan('johnny:mirrors')->assertSuccessful();

        Process::assertRan(fn (PendingProcess $p) => str_contains(implode(' ', (array) $p->command), '--backup-dir J:media-mirror/history/20261213T040020Z-keep60d'));
        $this->assertSame('2026-12-13 04:00:20', BucketMirror::query()->sole()->last_due_at->format('Y-m-d H:i:s'));

        // Nothing due a minute later: still one run.
        Carbon::setTestNow('2026-12-13 04:01:20');
        $this->artisan('johnny:mirrors')->assertSuccessful();
        Process::assertRanTimes(fn (PendingProcess $p) => str_contains(implode(' ', (array) $p->command), 'rclone sync'), 1);
    }

    public function test_imports_into_a_mirror_are_refused(): void
    {
        $this->fakeCli();
        $this->mirror();

        $this->expectException(ValidationException::class);
        app(TransferPlanner::class)->prepareLocalBucket('import', 'media-mirror');
    }

    public function test_changes_below_the_freeze_still_alert(): void
    {
        $this->fakeCli([
            'rclone lsjson -R --files-only --no-mimetype --fast-list J:media' => self::lsjson(['a' => 1, 'b' => 2, 'c' => 3, 'd' => 4, 'e' => 99]),
            'rclone lsjson -R --files-only --no-mimetype --fast-list J:media-mirror/current' => self::lsjson(['a' => 1, 'b' => 2, 'c' => 3, 'd' => 4, 'e' => 5]),
        ]);
        $mirror = $this->mirror();

        app(MirrorRunner::class)->run($mirror, 7);

        $this->assertFalse($mirror->fresh()->isFrozen());
        $this->assertSame('Many files deleted or overwritten in media', $this->admin->notifications()->sole()->data['title']);
        $this->assertSame(1, $mirror->fresh()->stats['changed']);
    }
}
