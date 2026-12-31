<?php

namespace Tests\Feature;

use App\Activity\ActivityMonitor;
use App\Activity\ActivitySettings;
use App\Activity\PanelDeletes;
use App\Models\Operation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\FakesJohnnyCli;
use Tests\Support\FakeGarage;
use Tests\TestCase;

/**
 * Alerts on unusual activity: buckets that lose many files, bursts of delete or write calls.
 */
class ActivityTest extends TestCase
{
    use FakesJohnnyCli, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create();
        Carbon::setTestNow('2026-12-12 10:00:00');
    }

    private function usage(int $objects, string $size): void
    {
        $info = "Bucket: x\nSize: {$size}\nObjects: {$objects}\n";
        $this->fakeJohnny(['bucket info' => $info]);
    }

    public function test_a_bucket_losing_many_files_is_an_alert(): void
    {
        foreach ([[1000, '10.0 GiB (10.7 GB)', 0], [1000, '10.0 GiB (10.7 GB)', 5], [990, '9.9 GiB (10.6 GB)', 10]] as [$objects, $size, $minutes]) {
            Carbon::setTestNow(Carbon::parse('2026-12-12 10:00:00')->addMinutes($minutes));
            $this->usage($objects, $size);
            $this->assertSame([], app(ActivityMonitor::class)->check());
        }

        // 600 files and most of the size gone in a quarter of an hour.
        Carbon::setTestNow('2026-12-12 10:15:00');
        $this->usage(400, '2.0 GiB (2.1 GB)');
        $sent = app(ActivityMonitor::class)->check();

        $this->assertSame(['Many files deleted from default', 'Many files deleted from media', 'Many files deleted from tenant-acme'], $sent);
        $notification = $this->admin->notifications()->first();
        $this->assertStringContainsString('lost 600 objects (60%)', $notification->data['body']);

        // Not again for a while.
        Carbon::setTestNow('2026-12-12 10:20:00');
        $this->usage(100, '1.0 GiB (1.1 GB)');
        app(ActivityMonitor::class)->check();
        $this->assertSame(3, $this->admin->notifications()->count());
    }

    private function emptying(string $bucket, string $started, ?string $finished): Operation
    {
        return Operation::query()->forceCreate([
            'type' => Operation::EMPTY, 'bucket' => $bucket, 'status' => $finished === null ? Operation::RUNNING : Operation::COMPLETED,
            'started_at' => $started, 'finished_at' => $finished, 'items_done' => 1000,
        ]);
    }

    public function test_a_bucket_emptied_from_the_panel_is_not_an_alert(): void
    {
        $this->usage(1000, '10.0 GiB (10.7 GB)');
        app(ActivityMonitor::class)->check();

        // Halfway through; the other buckets lose the same files, and nobody asked for that.
        $emptying = $this->emptying('media', '2026-12-12 10:03:00', null);
        Carbon::setTestNow('2026-12-12 10:05:00');
        $this->usage(400, '2.0 GiB (2.1 GB)');
        $this->assertSame(['Many files deleted from default', 'Many files deleted from tenant-acme'], app(ActivityMonitor::class)->check());

        // Done: what it held before is not missed.
        $emptying->forceFill(['status' => Operation::COMPLETED, 'finished_at' => '2026-12-12 10:06:00'])->save();
        Carbon::setTestNow('2026-12-12 10:10:00');
        $this->usage(0, '0 B');
        $this->assertNotContains('Many files deleted from media', app(ActivityMonitor::class)->check());

        // Filled again and deleted by a key: an alert as for any other bucket.
        Carbon::setTestNow('2026-12-12 10:30:00');
        $this->usage(500, '1.0 GiB (1.1 GB)');
        app(ActivityMonitor::class)->check();
        Carbon::setTestNow('2026-12-12 10:35:00');
        $this->usage(20, '0.1 GiB (0.1 GB)');
        $this->assertContains('Many files deleted from media', app(ActivityMonitor::class)->check());
    }

    public function test_the_delete_calls_of_the_panel_are_not_a_burst(): void
    {
        config(['services.garage.metrics_token' => 'tok']);
        $this->fakeJohnny(['bucket list' => "ID  Created  Global aliases  Local aliases\n"]);
        $metrics = fn (int $deletes) => "api_s3_request_counter{api_endpoint=\"DeleteObjects\"} {$deletes}\n";
        Http::fake(['127.0.0.1:3903/*' => Http::sequence()->push($metrics(100))->push($metrics(2100))->push($metrics(4200))]);
        app(ActivityMonitor::class)->check();

        // 2,000 calls, all but 10 made to empty a bucket.
        $garage = new FakeGarage;
        $deletes = new PanelDeletes($garage);
        $garage->deleteCalls = 1990;
        $deletes->record(all: true);
        Carbon::setTestNow('2026-12-12 10:05:00');
        $this->assertSame([], app(ActivityMonitor::class)->check());

        // As many again, and this time not from here.
        Carbon::setTestNow('2026-12-12 10:10:00');
        $this->assertSame(['Many delete calls on the S3 API'], app(ActivityMonitor::class)->check());
    }

    public function test_small_changes_and_mirrors_are_quiet(): void
    {
        $this->usage(10, '1.0 MiB (1.0 MB)');
        app(ActivityMonitor::class)->check();
        Carbon::setTestNow('2026-12-12 10:05:00');
        // 8 of 10 files gone, but fewer than the 50 files of the threshold.
        $this->usage(2, '0.2 MiB (0.2 MB)');
        $this->assertSame([], app(ActivityMonitor::class)->check());

        ActivitySettings::save(['enabled' => false] + ActivitySettings::DEFAULTS);
        $this->usage(0, '0 B');
        $this->assertSame([], app(ActivityMonitor::class)->check());
    }

    public function test_bursts_of_calls_from_garage_metrics(): void
    {
        config(['services.garage.metrics_token' => 'tok']);
        $this->fakeJohnny(['bucket list' => "ID  Created  Global aliases  Local aliases\n"]);
        $metrics = fn (int $deletes, int $puts) => "# HELP api_s3_request_counter\napi_s3_request_counter{api_endpoint=\"DeleteObject\"} {$deletes}\napi_s3_request_counter{api_endpoint=\"DeleteObjects\"} 10\napi_s3_request_counter{api_endpoint=\"PutObject\"} {$puts}\napi_s3_request_counter{api_endpoint=\"GetObject\"} 99999\n";

        Http::fake(['127.0.0.1:3903/*' => Http::sequence()->push($metrics(100, 50))->push($metrics(2000, 60))]);

        $this->assertSame([], app(ActivityMonitor::class)->check());
        Carbon::setTestNow('2026-12-12 10:05:00');
        $this->assertSame(['Many delete calls on the S3 API'], app(ActivityMonitor::class)->check());

        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer tok'));
        $this->assertSame(['deletes' => 2010, 'writes' => 60], ActivityMonitor::parseCounters($metrics(2000, 60)));
    }

    public function test_old_samples_are_dropped(): void
    {
        DB::table('activity_samples')->insert(['scope' => 'bucket:media', 'objects' => 1, 'bytes' => 1, 'taken_at' => now()->subDays(3)]);
        $this->usage(1, '1 B');

        app(ActivityMonitor::class)->check();

        $this->assertSame(0, DB::table('activity_samples')->where('taken_at', '<', now()->subDays(2))->count());
    }

    public function test_admins_set_the_thresholds(): void
    {
        $this->actingAs($this->admin);
        $this->get('/settings/notifications')->assertOk()->assertSee('Unusual activity');
        $this->get('/settings/notifications?tab=activity')->assertOk()->assertSee('GARAGE_METRICS_TOKEN');

        $this->put('/settings/notifications/activity', ['enabled' => '1', 'window' => 30, 'deleted_percent' => 50, 'min_objects' => 10, 'delete_calls' => 500, 'write_calls' => 900, 'mirror_percent' => 5])
            ->assertRedirect('/settings/notifications?tab=activity');

        $this->assertSame(['enabled' => true, 'window' => 30, 'deleted_percent' => 50, 'min_objects' => 10, 'delete_calls' => 500, 'write_calls' => 900, 'mirror_percent' => 5], ActivitySettings::get());
        $this->put('/settings/notifications/activity', ['window' => 1])->assertSessionHasErrors(['window', 'deleted_percent']);

        $this->actingAs(User::factory()->asUser()->create());
        $this->put('/settings/notifications/activity', [])->assertForbidden();
    }
}
