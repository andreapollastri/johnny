<?php

namespace Tests\Feature;

use App\Checks\ArchiveTester;
use App\Checks\BackupChecker;
use App\Checks\PathPattern;
use App\Models\BackupCheck;
use App\Models\User;
use App\Services\GarageS3;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Mockery\MockInterface;
use Tests\Concerns\FakesJohnnyCli;
use Tests\TestCase;
use ZipArchive;

/**
 * Backup checks look in a bucket for what a backup should have left there.
 */
class BackupChecksTest extends TestCase
{
    use FakesJohnnyCli, RefreshDatabase;

    private User $admin;

    private string $scratch;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create();
        $this->scratch = sys_get_temp_dir().'/johnny-checks-'.uniqid();
        File::ensureDirectoryExists($this->scratch);
        Carbon::setTestNow('2026-12-12 08:00:00');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->scratch);
        parent::tearDown();
    }

    /**
     * @param  array<string, array{0: int, 1: string}>  $objects  key => [size, last modified]
     * @param  array<string, string>  $bodies  key => local file to "download"
     */
    private function bucket(array $objects, array $bodies = []): void
    {
        $this->mock(GarageS3::class, function (MockInterface $mock) use ($objects, $bodies) {
            $files = array_map(fn ($key, $o) => ['key' => $key, 'size' => $o[0], 'last_modified' => $o[1]], array_keys($objects), $objects);
            $mock->shouldReceive('listAll')->andReturnUsing(fn ($bucket, $prefix) => [
                'files' => array_values(array_filter($files, fn ($f) => str_starts_with($f['key'], $prefix))),
                'truncated' => false,
            ]);
            $mock->shouldReceive('headObject')->andReturnUsing(function ($bucket, $key) use ($objects) {
                if (! isset($objects[$key])) {
                    throw new \RuntimeException('404 Not Found');
                }

                return ['key' => $key, 'size' => $objects[$key][0], 'last_modified' => $objects[$key][1], 'content_type' => null, 'etag' => null];
            });
            $mock->shouldReceive('downloadTo')->andReturnUsing(fn ($bucket, $key, $path) => copy($bodies[$key], $path));
        });
    }

    private function zip(string $name, bool $broken = false): string
    {
        $path = $this->scratch.'/'.$name;
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE);
        $zip->addFromString('dump.sql', str_repeat('INSERT INTO t VALUES (1);', 2000));
        $zip->setCompressionName('dump.sql', ZipArchive::CM_STORE);
        $zip->close();

        if ($broken) {
            // Flip bytes in the middle of the stored data: the CRC no longer matches.
            $bytes = file_get_contents($path);
            $bytes = substr_replace($bytes, 'XXXXXXXX', 4000, 8);
            file_put_contents($path, $bytes);
        }

        return $path;
    }

    private function check(array $attributes): BackupCheck
    {
        return BackupCheck::query()->create($attributes + ['name' => 'Nightly', 'bucket' => 'backups', 'every' => 'daily', 'at' => '08:00', 'day' => 1, 'enabled' => true, 'day_offset' => 0]);
    }

    public function test_paths_take_the_date(): void
    {
        $date = Carbon::parse('2026-03-07 02:05');

        $this->assertSame('sites/07-03-2026/', PathPattern::resolve('sites/<dd>-<mm>-<aaaa>/', $date));
        $this->assertSame('db/2026-03-07/26/02.sql', PathPattern::resolve('db/{date}/{yy}/{hh}.sql', $date));
        $this->assertSame('x-20260307-{nope}', PathPattern::resolve('x-{ymd}-{nope}', $date));
        $this->assertSame(['nope'], PathPattern::unknown('x-{ymd}-{nope}'));

        $this->assertTrue(PathPattern::matches('db/2026-03-07*.sql.gz', 'db/2026-03-07_0200.sql.gz'));
        $this->assertFalse(PathPattern::matches('db/*.gz', 'db/old/a.gz'));
        $this->assertTrue(PathPattern::matches('db/**.gz', 'db/old/a.gz'));
        $this->assertSame('db/2026-03-07', PathPattern::prefix('db/2026-03-07*.sql.gz'));
    }

    public function test_a_dated_folder_with_enough_files_passes(): void
    {
        $this->bucket([
            'sites/11-12-2026/db.sql.gz' => [80 * 1024 ** 2, '2026-12-12T02:10:00+00:00'],
            'sites/11-12-2026/files.tar.gz' => [400 * 1024 ** 2, '2026-12-12T02:30:00+00:00'],
            'sites/10-12-2026/db.sql.gz' => [80 * 1024 ** 2, '2026-12-11T02:10:00+00:00'],
        ]);
        $check = $this->check(['path' => 'sites/{dd}-{mm}-{yyyy}/', 'day_offset' => 1, 'min_files' => 2, 'min_bytes' => 100 * 1024 ** 2, 'max_age_hours' => 12]);

        $this->assertTrue(app(BackupChecker::class)->run($check));

        $check->refresh();
        $this->assertSame('ok', $check->status);
        $this->assertSame('sites/11-12-2026/: 2 files, 480.00 MB.', $check->message);
        $this->assertSame(0, $this->admin->notifications()->count());
    }

    public function test_a_missing_or_small_backup_fails_and_notifies_once(): void
    {
        $this->bucket([
            'sites/11-12-2026/db.sql.gz' => [1024, '2026-12-11T02:10:00+00:00'],
        ]);
        $check = $this->check(['path' => 'sites/{dd}-{mm}-{yyyy}/', 'min_files' => 2, 'min_bytes' => 1024 ** 2, 'max_age_hours' => 24]);

        // Today's folder is not there.
        $this->assertFalse(app(BackupChecker::class)->run($check));
        $this->assertSame('The folder sites/12-12-2026/ is missing or empty.', $check->fresh()->message);
        $this->assertSame(1, $this->admin->notifications()->count());

        // Yesterday's is, but too small, too few and too old.
        $check->update(['day_offset' => 1]);
        app(BackupChecker::class)->run($check);
        $message = $check->fresh()->message;
        $this->assertStringContainsString('1 file, at least 2 expected.', $message);
        $this->assertStringContainsString('1.00 KB, at least 1.00 MB expected.', $message);
        $this->assertStringContainsString('The newest file (sites/11-12-2026/db.sql.gz) is 29 hours old, at most 24 expected.', $message);
        // Still failing: no second notification the same day.
        $this->assertSame(1, $this->admin->notifications()->count());
        $this->assertSame('2026-12-12 08:00:00', $check->fresh()->failing_since->format('Y-m-d H:i:s'));
    }

    public function test_the_newest_archive_must_open(): void
    {
        $good = $this->zip('good.zip');
        $broken = $this->zip('broken.zip', broken: true);
        $this->bucket([
            'db/2026-12-12_0200.zip' => [filesize($broken), '2026-12-12T02:00:00+00:00'],
            'db/2026-12-11_0200.zip' => [filesize($good), '2026-12-11T02:00:00+00:00'],
        ], ['db/2026-12-12_0200.zip' => $broken, 'db/2026-12-11_0200.zip' => $good]);

        $check = $this->check(['path' => 'db/{date}*.zip', 'test_archive' => true]);
        $this->assertFalse(app(BackupChecker::class)->run($check));
        $this->assertStringContainsString('db/2026-12-12_0200.zip does not open', $check->fresh()->message);

        $check->update(['day_offset' => 1]);
        $this->assertTrue(app(BackupChecker::class)->run($check));
        $this->assertStringContainsString('db/2026-12-11_0200.zip opens', $check->fresh()->message);
        // The temporary copies are gone; and a passing check says so once.
        $this->assertSame([], glob(storage_path('app/private/checks/*')));
        $this->assertTrue($this->admin->notifications()->get()->contains(fn ($n) => str_contains((string) $n->data['title'], 'passes again')));
    }

    public function test_archive_kinds(): void
    {
        $this->assertSame('.tar.gz', ArchiveTester::kindOf('site.TAR.GZ'));
        $this->assertSame('.gz', ArchiveTester::kindOf('db.sql.gz'));
        $this->assertNull(ArchiveTester::kindOf('db.sql'));

        $tar = $this->scratch.'/a.tar.gz';
        file_put_contents($this->scratch.'/f.txt', 'hello');
        exec('tar -czf '.escapeshellarg($tar).' -C '.escapeshellarg($this->scratch).' f.txt');
        $this->assertNull((new ArchiveTester)->test($tar, '.tar.gz'));
        file_put_contents($tar, substr(file_get_contents($tar), 0, 20));
        $this->assertNotNull((new ArchiveTester)->test($tar, '.tar.gz'));
    }

    public function test_one_missing_file(): void
    {
        $this->bucket([]);
        $check = $this->check(['path' => 'dump-{ymd}.sql.gz']);

        app(BackupChecker::class)->run($check);

        $this->assertSame('dump-20261212.sql.gz is missing.', $check->fresh()->message);
    }

    public function test_admins_manage_checks(): void
    {
        $this->fakeJohnny();
        $this->actingAs($this->admin);

        $this->get('/settings/backup-checks')->assertOk()->assertSee('No checks yet');
        $this->get('/settings/backup-checks/new')->assertOk()->assertSee('media');

        $this->post('/settings/backup-checks', ['name' => 'X', 'bucket' => 'media', 'path' => 'a/{when}/', 'day_offset' => 0, 'every' => 'daily', 'at' => '08:00'])
            ->assertSessionHasErrors('path');
        $this->post('/settings/backup-checks', ['name' => 'X', 'bucket' => 'nope', 'path' => 'a/', 'day_offset' => 0, 'every' => 'daily', 'at' => '08:00'])
            ->assertSessionHasErrors('bucket');

        $this->post('/settings/backup-checks', [
            'name' => 'Site', 'bucket' => 'media', 'path' => '/sites/<dd>-<mm>-<aaaa>/', 'day_offset' => 1,
            'min_size' => '1.5', 'min_size_unit' => 'GB', 'min_files' => 2, 'test_archive' => '1',
            'every' => 'daily', 'at' => '07:30', 'enabled' => '1',
        ])->assertRedirect('/settings/backup-checks')->assertSessionHasNoErrors();

        $check = BackupCheck::query()->sole();
        $this->assertSame('sites/<dd>-<mm>-<aaaa>/', $check->path);
        $this->assertSame((int) (1.5 * 1024 ** 3), $check->min_bytes);
        $this->assertTrue($check->test_archive);
        $this->assertDatabaseHas('audit_logs', ['event' => 'backup_checks.created']);

        $this->get('/settings/backup-checks/'.$check->id)->assertOk()->assertSee('value="1.5"', false);
        $this->get('/settings/backup-checks')->assertSee('Every day at 07:30');

        // Every hour asks for a minute, and the age has its unit.
        $save = fn (array $changes) => $this->put('/settings/backup-checks/'.$check->id, $changes + ['name' => 'Site', 'bucket' => 'media', 'path' => 'sites/', 'day_offset' => 0, 'every' => 'hourly', 'minute' => '20', 'enabled' => '1']);
        $save(['max_age' => '2', 'max_age_unit' => 'days'])->assertRedirect('/settings/backup-checks')->assertSessionHasNoErrors();
        $this->assertSame(['hourly', '00:20', 48], [$check->refresh()->every, $check->at, $check->max_age_hours]);
        $this->get('/settings/backup-checks/'.$check->id)->assertSee('name="minute" class="input-xs" value="20"', false)->assertSee('name="max_age" value="2"', false);
        $save(['max_age' => '26', 'max_age_unit' => 'hours'])->assertSessionHasNoErrors();
        $this->assertSame(26, $check->refresh()->max_age_hours);
        $save(['max_age' => ''])->assertSessionHasNoErrors();
        $this->assertNull($check->refresh()->max_age_hours);
        $save(['minute' => '60'])->assertSessionHasErrors('at');
        $save(['max_age' => '53', 'max_age_unit' => 'weeks'])->assertSessionHasErrors('max_age');

        $this->post('/settings/backup-checks/'.$check->id.'/run')->assertRedirect('/settings/backup-checks');
        Process::assertRan(fn (PendingProcess $p) => str_contains(implode(' ', (array) $p->command), 'johnny:backup-checks --check='.$check->id));

        $this->delete('/settings/backup-checks/'.$check->id)->assertRedirect('/settings/backup-checks');
        $this->assertSame(0, BackupCheck::query()->count());

        $this->actingAs(User::factory()->asUser(['media'])->create());
        $this->get('/settings/backup-checks')->assertForbidden();
    }

    public function test_the_scheduler_runs_due_checks(): void
    {
        $this->bucket(['a.zip' => [10, '2026-12-12T02:00:00+00:00']]);
        $check = $this->check(['path' => 'a.zip', 'at' => '08:00']);
        $check->forceFill(['last_due_at' => '2026-12-11 08:00:05'])->save();

        $this->artisan('johnny:backup-checks')->assertSuccessful();
        $this->assertSame('ok', $check->fresh()->status);

        Carbon::setTestNow('2026-12-12 08:01:00');
        $check->forceFill(['status' => 'pending'])->save();
        $this->artisan('johnny:backup-checks')->assertSuccessful();
        $this->assertSame('pending', $check->fresh()->status);
    }
}
