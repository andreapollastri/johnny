<?php

namespace Tests\Feature;

use App\Models\NotificationChannel;
use App\Models\Transfer;
use App\Models\User;
use App\Notify\Alert;
use App\Notify\Notifier;
use App\Services\GarageS3;
use App\Services\JohnnyCliService;
use App\Services\JohnnyUpdates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * The bell, the channels (email, webhook, Slack, Discord, Telegram) and the events that reach them.
 */
class NotificationsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['email' => 'admin@example.org']);
    }

    private function channel(string $type, array $settings, array $events = ['disk.low']): NotificationChannel
    {
        return NotificationChannel::query()->create(['type' => $type, 'name' => ucfirst($type), 'settings' => $settings, 'events' => $events, 'enabled' => true]);
    }

    public function test_the_bell_tells_admins_and_the_users_of_the_bucket(): void
    {
        $media = User::factory()->asUser(['media'])->create();
        $other = User::factory()->asUser(['tenant-acme'])->create();

        Notifier::send(new Alert('bucket.quota', 'media is at 95% of its size limit', '', null, [], 'media'));
        Notifier::send(new Alert('disk.low', 'The disk is 93% full'));

        $this->assertSame(2, $this->admin->notifications()->count());
        $this->assertSame(['media is at 95% of its size limit'], $media->notifications()->get()->pluck('data.title')->all());
        $this->assertSame(0, $other->notifications()->count());

        $this->actingAs($media)->get('/dashboard')->assertSee('1 unread notifications');
        $this->get('/notifications')->assertOk()->assertSee('media is at 95% of its size limit')->assertDontSee('The disk is');
    }

    public function test_the_bell_keeps_the_events_it_is_set_to(): void
    {
        NotificationChannel::bell()->forceFill(['events' => ['transfer.failed']])->save();

        Notifier::send(new Alert('disk.low', 'Full'));
        Notifier::send(new Alert('key.created', 'Key'));

        $this->assertSame(0, $this->admin->notifications()->count());
    }

    public function test_opening_a_notification_reads_it_and_stays_in_the_panel(): void
    {
        Notifier::send(new Alert('disk.low', 'Full', '', route('dashboard')));
        Notifier::send(new Alert('disk.low', 'Elsewhere', '', 'https://evil.example/'));
        [$elsewhere, $full] = $this->admin->notifications()->orderBy('created_at')->get()->sortBy(fn ($n) => $n->data['title'])->values()->all();

        $this->actingAs($this->admin);
        $this->get("/notifications/{$full->id}")->assertRedirect(route('dashboard'));
        $this->get("/notifications/{$elsewhere->id}")->assertRedirect(route('notifications.index'));
        $this->assertSame(0, $this->admin->unreadNotifications()->count());

        $other = User::factory()->create();
        $this->actingAs($other)->get("/notifications/{$full->id}")->assertNotFound();
    }

    public function test_a_link_inside_the_panel_opens_its_page_and_travels_whole(): void
    {
        config(['app.url' => 'https://panel.example.org']);
        URL::forceRootUrl('https://panel.example.org');
        Http::fake(['*' => Http::response('ok')]);
        $this->channel('webhook', ['url' => 'https://hooks.example.org/johnny'])->forceFill(['events' => ['bucket.emptied']])->save();
        $user = User::factory()->asUser(['media'])->create();

        Notifier::send(new Alert('bucket.emptied', 'media was emptied', '', '/buckets/media', [], 'media'));
        Notifier::send(new Alert('operation.completed', 'Ready', '', '//evil.example/', [], null, $user->id));

        Http::assertSent(fn ($request) => str_contains($request->body(), 'https:\\/\\/panel.example.org\\/buckets\\/media') || str_contains($request->body(), 'https://panel.example.org/buckets/media'));
        $bell = fn (User $who) => $who->notifications()->get()->pluck('data.title')->sort()->values()->all();
        $this->assertSame(['media was emptied'], $bell($this->admin));
        $this->assertSame(['Ready', 'media was emptied'], $bell($user));

        $this->actingAs($user);
        $open = fn (string $title) => $this->get('/notifications/'.$user->notifications()->get()->firstWhere('data.title', $title)->id);
        $open('media was emptied')->assertRedirect('/buckets/media');
        $open('Ready')->assertRedirect('/notifications');
    }

    public function test_channels_get_the_events_they_want(): void
    {
        Http::fake(['*' => Http::response('ok')]);
        Mail::fake();

        $this->channel('email', ['to' => 'ops@example.org, cto@example.org']);
        $this->channel('webhook', ['url' => 'https://hooks.example.org/johnny', 'secret' => 's3cret']);
        $this->channel('slack', ['url' => 'https://hooks.slack.com/services/T/B/x']);
        $this->channel('discord', ['url' => 'https://discord.com/api/webhooks/1/x']);
        $this->channel('telegram', ['token' => '123456789:ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'chat_id' => '-1001']);
        $this->channel('webhook', ['url' => 'https://other.example.org/'], ['transfer.failed']);

        Notifier::send(new Alert('disk.low', 'The disk is 93% full', '12 GB free', route('dashboard')));

        Http::assertSentCount(4);
        Http::assertSent(function (HttpRequest $request) {
            if ($request->url() !== 'https://hooks.example.org/johnny') {
                return false;
            }
            $expected = 'sha256='.hash_hmac('sha256', $request->header('X-Johnny-Timestamp')[0].'.'.$request->body(), 's3cret');

            return $request->header('X-Johnny-Signature')[0] === $expected
                && $request['event'] === 'disk.low' && $request['level'] === 'warning' && $request['title'] === 'The disk is 93% full';
        });
        Http::assertSent(fn (HttpRequest $r) => str_starts_with($r->url(), 'https://hooks.slack.com/') && str_contains($r['text'], 'The disk is 93% full'));
        Http::assertSent(fn (HttpRequest $r) => str_starts_with($r->url(), 'https://discord.com/') && $r['allowed_mentions'] === ['parse' => []]);
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://api.telegram.org/bot123456789:ABCDEFGHIJKLMNOPQRSTUVWXYZ/sendMessage' && $r['chat_id'] === '-1001');
        Http::assertNotSent(fn (HttpRequest $r) => str_starts_with($r->url(), 'https://other.example.org'));
        Mail::assertSentCount(0); // Mail::raw is not a mailable: check the channel state instead
        $this->assertNull(NotificationChannel::query()->where('type', 'email')->sole()->last_error);
        $this->assertNotNull(NotificationChannel::query()->where('type', 'email')->sole()->last_sent_at);
    }

    public function test_a_channel_that_fails_keeps_the_error_and_nothing_breaks(): void
    {
        Http::fake(['*' => Http::response('nope', 500)]);
        $channel = $this->channel('webhook', ['url' => 'https://hooks.example.org/johnny']);

        Notifier::send(new Alert('disk.low', 'Full'));

        $this->assertStringContainsString('answered 500', $channel->fresh()->last_error);
    }

    public function test_once_says_a_condition_once_until_it_is_over(): void
    {
        Notifier::once('disk.low', 3600, new Alert('disk.low', 'Full'));
        Notifier::once('disk.low', 3600, new Alert('disk.low', 'Full'));
        $this->assertSame(1, $this->admin->notifications()->count());

        Notifier::clear('disk.low');
        Notifier::once('disk.low', 3600, new Alert('disk.low', 'Full'));
        $this->assertSame(2, $this->admin->notifications()->count());
    }

    public function test_admins_hear_how_a_transfer_goes(): void
    {
        $user = User::factory()->asUser(['media'])->create();
        $transfer = Transfer::query()->forceCreate([
            'connection_name' => 'Hetzner', 'provider' => 's3', 'direction' => 'import', 'mode' => 'copy',
            'local_bucket' => 'media', 'remote_bucket' => 'photos', 'prefix' => '', 'status' => 'pending',
        ]);

        $transfer->forceFill(['status' => Transfer::RUNNING, 'files_total' => 40])->save();
        $transfer->forceFill(['status' => Transfer::COMPLETED, 'files_done' => 38, 'bytes_done' => 2048, 'errors' => 2])->save();

        $titles = $this->admin->notifications()->get()->map(fn ($n) => $n->data['title'])->sort()->values()->all();
        $this->assertSame(['A transfer finished with 2 errors: Hetzner: photos to Johnny: media', 'A transfer started: Hetzner: photos to Johnny: media'], $titles);
        // Admins only.
        $this->assertSame(0, $user->notifications()->count());

        // A scheduled sync runs often: only its failures are told.
        $sync = Transfer::query()->forceCreate([
            'connection_name' => 'Hetzner', 'provider' => 's3', 'direction' => 'export', 'mode' => 'sync',
            'local_bucket' => 'media', 'remote_bucket' => 'photos', 'prefix' => '', 'status' => 'pending', 'sync_id' => null,
        ]);
        $sync->forceFill(['status' => Transfer::CANCELLED])->save();
        $this->assertTrue($this->admin->notifications()->get()->contains(fn ($n) => str_starts_with($n->data['title'], 'A transfer was cancelled')));
    }

    public function test_a_failed_transfer_is_notified(): void
    {
        $transfer = Transfer::query()->forceCreate([
            'connection_name' => 'Hetzner', 'provider' => 's3', 'direction' => 'import', 'mode' => 'copy',
            'local_bucket' => 'media', 'remote_bucket' => 'photos', 'prefix' => '', 'status' => 'running',
        ]);

        $transfer->forceFill(['status' => Transfer::FAILED, 'message' => 'AccessDenied'])->save();

        $data = $this->admin->notifications()->sole()->data;
        $this->assertSame('transfer.failed', $data['event']);
        $this->assertStringContainsString('Hetzner: photos', $data['title']);
        $this->assertSame('AccessDenied', $data['body']);
    }

    public function test_settings_add_test_and_remove_a_channel(): void
    {
        Http::fake(['*' => Http::response('ok')]);
        $this->actingAs($this->admin);

        $this->get('/settings/notifications')->assertOk()->assertSee('In the panel')->assertSee('A backup check did not pass');

        $this->post('/settings/notifications', ['type' => 'slack', 'name' => 'Ops', 'url' => 'not a url', 'events' => ['disk.low']])->assertSessionHasErrors('url');
        $this->post('/settings/notifications', ['type' => 'telegram', 'name' => 'TG', 'token' => 'bad', 'chat_id' => '1', 'events' => ['disk.low']])->assertSessionHasErrors('token');
        $this->post('/settings/notifications', ['type' => 'email', 'name' => 'Mail', 'to' => 'ops@example.org, nope', 'events' => ['disk.low']])->assertSessionHasErrors('to');
        $this->post('/settings/notifications', ['type' => 'slack', 'name' => 'Ops', 'url' => 'https://hooks.slack.com/services/T/B/x'])->assertSessionHasErrors('events');

        $this->post('/settings/notifications', ['type' => 'slack', 'name' => 'Ops', 'url' => 'https://hooks.slack.com/services/T/B/x', 'events' => ['disk.low', 'backup.failed']])
            ->assertSessionHasNoErrors();
        $channel = NotificationChannel::query()->where('name', 'Ops')->sole();
        $this->assertSame(['disk.low', 'backup.failed'], $channel->events);

        // The URL is a secret: never on the page, and an empty field keeps it.
        $this->get('/settings/notifications')->assertDontSee('services/T/B/x');
        $this->put("/settings/notifications/{$channel->id}", ['name' => 'Ops team', 'url' => '', 'events' => ['disk.low'], 'enabled' => '1'])->assertSessionHasNoErrors();
        $this->assertSame('https://hooks.slack.com/services/T/B/x', $channel->fresh()->settings['url']);

        $this->post("/settings/notifications/{$channel->id}/test")->assertSessionHas('status', 'Test sent to Ops team.');
        Http::assertSent(fn (HttpRequest $r) => str_contains($r['text'], 'Test notification'));

        $this->delete("/settings/notifications/{$channel->id}")->assertRedirect();
        $this->assertModelMissing($channel);

        $bell = NotificationChannel::bell();
        $this->delete("/settings/notifications/{$bell->id}")->assertNotFound();
        $this->put("/settings/notifications/{$bell->id}", ['events' => ['backup.failed']])->assertSessionHasNoErrors();
        $this->assertSame(['backup.failed'], $bell->fresh()->events);
    }

    public function test_a_users_cannot_configure_notifications(): void
    {
        $this->actingAs(User::factory()->asUser()->create());

        $this->get('/settings/notifications')->assertForbidden();
        $this->get('/notifications')->assertOk();
    }

    public function test_the_check_command_notices_buckets_near_their_limit_once(): void
    {
        $garage = $this->mock(GarageS3::class);
        $garage->shouldReceive('listBuckets')->andReturn([['name' => 'media', 'created' => null]]);
        $johnny = $this->mock(JohnnyCliService::class);
        $johnny->shouldReceive('bucketUsage')->andReturn(['known' => true, 'size' => 95, 'objects' => 1, 'max_size' => 100, 'max_objects' => null]);
        $this->mock(JohnnyUpdates::class)->shouldIgnoreMissing()->shouldReceive('available')->andReturn(null)
            ->getMock()->shouldReceive('state')->andReturn([])->getMock()->shouldReceive('systemState')->andReturn([]);

        $this->artisan('johnny:notifications:check')->assertSuccessful();
        $this->artisan('johnny:notifications:check')->assertSuccessful();

        $this->assertSame(['bucket.quota'], DatabaseNotification::query()->pluck('data')->pluck('event')->unique()->values()->all());
        $this->assertSame(1, $this->admin->notifications()->where('data->event', 'bucket.quota')->count());
    }
}
