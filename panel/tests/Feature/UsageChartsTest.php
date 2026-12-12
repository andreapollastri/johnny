<?php

namespace Tests\Feature;

use App\Metrics\BucketMetrics;
use App\Metrics\S3AccessLog;
use App\Models\User;
use App\Services\GarageS3;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\FakesJohnnyCli;
use Tests\TestCase;

/**
 * The Usage tab: the size of a bucket and the calls on it over 24 hours, 3, 7 or 30 days.
 */
class UsageChartsTest extends TestCase
{
    use FakesJohnnyCli, RefreshDatabase;

    private string $log;

    protected function setUp(): void
    {
        parent::setUp();
        $this->log = sys_get_temp_dir().'/johnny-access-'.uniqid().'.log';
        config(['services.johnny.metrics.access_log' => $this->log]);
        Carbon::setTestNow('2026-12-12 10:02:00');
        $this->fakeJohnny(['bucket info' => "Bucket: media\nSize: 510.9 MiB (535.8 MB)\nObjects: 35\n"]);
    }

    protected function tearDown(): void
    {
        @unlink($this->log);
        parent::tearDown();
    }

    private static function line(string $method, string $uri, int $status = 200, int $size = 0, bool $signed = true, ?int $ts = null, int $length = 0): string
    {
        $headers = ['User-Agent' => ['aws-sdk']];
        if ($signed) {
            $headers['Authorization'] = ['REDACTED'];
        }
        if ($length > 0) {
            $headers['Content-Length'] = [(string) $length];
        }

        return json_encode(['ts' => $ts ?? now()->timestamp, 'request' => ['method' => $method, 'uri' => $uri, 'host' => 's3.example.com', 'headers' => $headers], 'status' => $status, 'size' => $size])."\n";
    }

    public function test_calls_are_counted_from_the_access_log_by_kind(): void
    {
        file_put_contents($this->log,
            self::line('GET', '/media/photos/a.jpg', 200, 1000)
            .self::line('HEAD', '/media/photos/a.jpg')
            .self::line('GET', '/media?list-type=2&prefix=photos/')
            .self::line('PUT', '/media/photos/b.jpg', 200, 0, true, null, 5000)
            .self::line('POST', '/media?delete')
            .self::line('DELETE', '/media/photos/c.jpg', 403)
            .self::line('GET', '/media/x?X-Amz-Signature=abc', 200, 10, false)
            .self::line('GET', '/media/anonymous.jpg', 404, 0, false)
            .self::line('GET', '/not-a-bucket/x')
            .'{"broken json'."\n"
        );

        $this->assertSame(7, app(S3AccessLog::class)->collect(['media'], now()));
        $row = DB::table('bucket_metrics')->where('bucket', 'media')->sole();
        $this->assertSame([3, 1, 2, 1, 1, 5000, 1010], [(int) $row->reads, (int) $row->writes, (int) $row->deletes, (int) $row->lists, (int) $row->errors, (int) $row->bytes_in, (int) $row->bytes_out]);

        // The next run reads only what was added, a line still being written waits.
        file_put_contents($this->log, self::line('GET', '/media/a.jpg').'{"ts": 1', FILE_APPEND);
        $this->assertSame(1, app(S3AccessLog::class)->collect(['media'], now()));
        $this->assertSame(4, (int) DB::table('bucket_metrics')->value('reads'));

        // A rolled log starts again.
        file_put_contents($this->log, self::line('GET', '/media/a.jpg'));
        clearstatcache();
        $this->assertSame(1, app(S3AccessLog::class)->collect(['media'], now()));
    }

    public function test_sizes_are_kept_rolled_up_and_charted(): void
    {
        $metrics = app(BucketMetrics::class);
        foreach (range(0, 11) as $i) {
            $at = Carbon::parse('2026-12-12 08:00:00')->addMinutes($i * 10);
            $metrics->recordUsage('media', 1000 + $i * 100, 10 + $i, $at);
            $metrics->addCalls('media', $at, ['reads' => 2, 'writes' => 1]);
        }
        DB::table('bucket_metrics')->insert(['bucket' => 'media', 'resolution' => '5m', 'at' => Carbon::parse('2026-12-01 00:00:00'), 'reads' => 9]);

        $metrics->rollupAndPrune(now());

        $hourly = DB::table('bucket_metrics')->where('resolution', '1h')->orderBy('at')->get();
        $this->assertSame(['2026-12-12 08:00:00', '2026-12-12 09:00:00'], $hourly->pluck('at')->all());
        $this->assertSame([12, 12], $hourly->pluck('reads')->map(fn ($v) => (int) $v)->all());
        $this->assertSame(1500, (int) $hourly[0]->bytes);
        $this->assertSame(0, DB::table('bucket_metrics')->where('at', '<', '2026-12-05')->count());

        $day = $metrics->series('media', '24h', now());
        $this->assertSame(96, count($day['points']));
        $this->assertSame(24, $day['totals']['reads']);
        // The last size known is carried to now.
        $this->assertSame(2100, $day['points'][array_key_last(array_filter($day['points'], fn ($p) => $p['bytes'] !== null))]['bytes']);

        $month = $metrics->series('media', '30d', now());
        $this->assertSame(90, count($month['points']));
        $this->assertSame(24, $month['totals']['reads']);
    }

    public function test_the_usage_tab_is_for_everyone_with_the_bucket(): void
    {
        $this->mock(GarageS3::class)->shouldIgnoreMissing();
        app(BucketMetrics::class)->recordUsage('media', 535800000, 35, now()->subMinutes(30));
        app(BucketMetrics::class)->addCalls('media', now()->subMinutes(30), ['reads' => 40, 'writes' => 3, 'deletes' => 1]);

        $this->actingAs(User::factory()->asUser(['media'])->create());

        $this->get('/buckets/media?tab=usage')->assertOk()
            ->assertSee('Stored now')->assertSee('510.90 MB')
            ->assertSee('<svg class="chart"', false)
            ->assertSee('Reads 40');
        $this->get('/buckets/media?tab=usage&range=30d')->assertOk()->assertSee('Last 30 days');
        $this->get('/buckets/tenant-acme?tab=usage')->assertNotFound();
    }

    public function test_the_activity_check_records_sizes_for_the_charts(): void
    {
        $this->artisan('johnny:activity:check')->assertSuccessful();

        $this->assertGreaterThan(535_000_000, (int) DB::table('bucket_metrics')->where('bucket', 'media')->value('bytes'));
        $this->assertSame(35, (int) DB::table('bucket_metrics')->where('bucket', 'media')->value('objects'));
    }

    public function test_the_api_gives_the_series(): void
    {
        app(BucketMetrics::class)->addCalls('media', now()->subMinutes(20), ['reads' => 5]);
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/buckets/media/usage?range=24h')->assertOk()
            ->assertJsonPath('data.totals.reads', 5)
            ->assertJsonPath('data.step_seconds', 900)
            ->assertJsonCount(96, 'data.points');
        $this->getJson('/api/buckets/media/usage?range=1y')->assertStatus(422);
        $this->getJson('/api/buckets/nope/usage')->assertNotFound();
    }
}
