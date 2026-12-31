<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\BucketMirror;
use App\Models\PublicBucket;
use App\Models\User;
use App\Public\ReadyPages;
use App\Services\GarageS3;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\FakesJohnnyCli;
use Tests\Support\FakeGarage;
use Tests\TestCase;

/**
 * Public buckets: admins only, Garage's website, then `johnny public apply` as root.
 */
class PublicBucketsTest extends TestCase
{
    use FakesJohnnyCli, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.garage.endpoint' => 'https://s3.example.com']);
        $this->fakeJohnny([
            'public apply' => '{"ok": true, "applied_at": 1, "buckets": ["media"], "certificates": {"cdn.example.com": "pending"}}',
            'public status' => '{"ok": true, "certificates": {"cdn.example.com": "ok"}}',
            'public purge' => '{"ok": true, "bucket": "media", "removed": 3}',
        ]);
        $this->mock(GarageS3::class, function ($mock) {
            $mock->shouldReceive('listBuckets')->andReturn([['name' => 'media', 'created' => '2026-10-06T22:30:00+00:00']]);
            $mock->shouldReceive('listObjects')->andReturn(['folders' => [], 'files' => [], 'next_token' => null]);
            $mock->shouldIgnoreMissing();
        });
        $this->admin = User::factory()->create();
    }

    /** What the last `johnny public $verb` was given. */
    private function rootInput(string $verb): ?array
    {
        $found = null;
        Process::assertDidntRun(function (PendingProcess $p) use ($verb, &$found) {
            if (array_slice((array) $p->command, -2) === ['public', $verb]) {
                $found = json_decode((string) $p->input, true);
            }

            return false; // all of them are looked at
        });
        $this->assertNotNull($found, "johnny public {$verb} did not run.");

        return $found;
    }

    public function test_an_admin_makes_a_bucket_public_with_a_domain_and_cache_rules(): void
    {
        $this->actingAs($this->admin);
        $this->get('/buckets/media?tab=public')->assertOk()->assertSee('Make this bucket public')->assertSee('https://s3.example.com/_public/media/');

        $this->put('/buckets/media/public', [
            'domain' => 'cdn.example.com',
            'index_document' => 'index.html',
            'error_document' => '404.html',
            'cache_ttl' => 86400,
            'browser_ttl' => 3600,
            'max_size_mb' => 2048,
            'rules' => [
                ['match' => 'prefix', 'value' => 'assets/', 'cache_ttl' => 31536000, 'browser_ttl' => 31536000],
                ['match' => 'extension', 'value' => '.HTML', 'cache_ttl' => 300, 'browser_ttl' => 0],
                ['match' => 'prefix', 'value' => '', 'cache_ttl' => 60, 'browser_ttl' => 60],
            ],
        ])->assertRedirect('/buckets/media?tab=public')->assertSessionHasNoErrors();

        $this->assertJohnnyRan(['bucket', 'website', '--allow', '--index-document', 'index.html', '--error-document', '404.html', 'media']);
        $config = $this->rootInput('apply');
        $this->assertSame([
            'bucket' => 'media', 'domain' => 'cdn.example.com', 'index_document' => 'index.html', 'error_document' => '404.html', 'page_theme' => 'auto', 'cache_ttl' => 86400, 'browser_ttl' => 3600, 'max_size_mb' => 2048,
            'rules' => [
                ['match' => 'prefix', 'value' => '/assets/', 'cache_ttl' => 31536000, 'browser_ttl' => 31536000],
                ['match' => 'extension', 'value' => 'html', 'cache_ttl' => 300, 'browser_ttl' => 0],
            ],
        ], $config['buckets'][0]);
        $public = PublicBucket::query()->sole();
        $this->assertSame('applied', $public->status);
        $this->assertSame('https://cdn.example.com/', $public->url());

        $this->get('/buckets/media?tab=public')->assertOk()->assertSee('certificate ok')->assertSee('Purge the cache');
        $this->get('/buckets/media?tab=connect')->assertSee('https://cdn.example.com/');
        $this->get('/buckets')->assertSee('badge-public', false);

        $this->post('/buckets/media/public/purge', ['paths' => "/index.html\n/assets/\n"])->assertSessionHas('status');
        $this->assertSame(['bucket' => 'media', 'paths' => ['/index.html', '/assets/']], $this->rootInput('purge'));

        $this->withSession(['auth.password_confirmed_at' => time()])->delete('/buckets/media/public')->assertRedirect('/buckets/media?tab=public');
        $this->assertJohnnyRan(['bucket', 'website', '--deny', 'media']);
        $this->assertSame(0, PublicBucket::query()->count());
    }

    public function test_bad_values_and_who_may(): void
    {
        $this->actingAs($this->admin);
        $base = ['index_document' => 'index.html', 'cache_ttl' => 3600, 'browser_ttl' => 300, 'max_size_mb' => 1024];
        $this->put('/buckets/media/public', ['domain' => 'Not a domain'] + $base)->assertSessionHasErrors('domain');
        $this->put('/buckets/media/public', ['domain' => 'x.localhost'] + $base)->assertSessionHasErrors('domain');
        $this->put('/buckets/media/public', ['rules' => [['match' => 'prefix', 'value' => '../etc', 'cache_ttl' => 1, 'browser_ttl' => 1]]] + $base)->assertSessionHasErrors('rules.0.value');
        $this->put('/buckets/default/public', $base)->assertSessionHasErrors('public');
        $this->assertSame(0, PublicBucket::query()->count());

        BucketMirror::query()->create(['bucket' => 'media', 'mirror_bucket' => 'media-mirror', 'rules' => BucketMirror::DEFAULT_RULES]);
        BucketMirror::forgetNames();
        $this->put('/buckets/media-mirror/public', $base)->assertSessionHasErrors('mirror');

        $user = User::factory()->asUser(['media'])->create();
        $this->actingAs($user);
        $this->put('/buckets/media/public', $base)->assertForbidden();
        $this->get('/buckets/media?tab=public')->assertOk()->assertDontSee('Make this bucket public');
    }

    public function test_the_api_makes_buckets_public(): void
    {
        Sanctum::actingAs($this->admin);

        $this->getJson('/api/buckets/media/public')->assertNotFound();
        $this->putJson('/api/buckets/media/public', ['domain' => 'cdn.example.com'])->assertCreated()
            ->assertJsonPath('data.url', 'https://cdn.example.com/')
            ->assertJsonPath('data.default_url', 'https://s3.example.com/_public/media/')
            ->assertJsonPath('data.cache_ttl', 3600);
        $this->putJson('/api/buckets/media/public', ['cache_ttl' => 600])->assertOk()->assertJsonPath('data.domain', 'cdn.example.com')->assertJsonPath('data.cache_ttl', 600);
        $this->getJson('/api/buckets/media/public')->assertOk()->assertJsonPath('data.certificate', 'ok');
        $this->getJson('/api/public-buckets')->assertOk()->assertJsonCount(1, 'data');
        $this->postJson('/api/buckets/media/public/purge', ['paths' => ['/a.png']])->assertOk()->assertJsonPath('removed', 3);
        $this->deleteJson('/api/buckets/media/public')->assertOk();
        $this->assertSame(0, PublicBucket::query()->count());
    }

    public function test_a_refused_configuration_is_shown(): void
    {
        $this->fakeJohnny(['public apply' => Process::result('{"ok": false, "error": "nginx refused the configuration: bad"}', '', 1)]);
        $this->actingAs($this->admin);

        $this->put('/buckets/media/public', ['index_document' => 'index.html', 'cache_ttl' => 0, 'browser_ttl' => 0, 'max_size_mb' => 16]);

        $this->assertSame('failed', PublicBucket::query()->sole()->status);
        $this->get('/buckets/media?tab=public')->assertSee('nginx refused the configuration: bad');
    }

    public function test_a_bucket_without_pages_of_its_own_has_the_ready_made_ones(): void
    {
        $garage = $this->storage();
        $this->actingAs($this->admin);
        $form = ['cache_ttl' => 3600, 'browser_ttl' => 300, 'max_size_mb' => 1024];
        $this->get('/buckets/media?tab=public')->assertOk()->assertSee('Ready-made pages')->assertDontSee('shown now');

        // Nothing chosen and nothing typed: they are there, under the usual names.
        $this->put('/buckets/media/public', $form + ['index_document' => 'index.html', 'error_document' => ''])->assertSessionHasNoErrors();
        $sent = $this->rootInput('apply')['buckets'][0];
        $this->assertSame(['index.html', '404.html', 'auto'], [$sent['index_document'], $sent['error_document'], $sent['page_theme']]);
        $this->assertSame([], $garage->keys(), 'Nothing is written in the bucket.');
        $this->assertSame(2, substr_count($this->get('/buckets/media?tab=public')->getContent(), 'shown now'));

        // Its own first page, under a name of its own.
        $garage->put('inizio.html', 'mine');
        $this->put('/buckets/media/public', $form + ['index_document' => 'inizio.html', 'error_document' => 'errors/lost.html', 'page_theme' => 'dark'])->assertSessionHasNoErrors();
        $sent = $this->rootInput('apply')['buckets'][0];
        $this->assertSame(['inizio.html', 'errors/lost.html', 'dark'], [$sent['index_document'], $sent['error_document'], $sent['page_theme']]);
        $this->assertJohnnyRan(['bucket', 'website', '--allow', '--index-document', 'inizio.html', '--error-document', 'errors/lost.html', 'media']);
        $this->assertSame(['bucket' => 'media', 'paths' => []], $this->rootInput('purge'), 'What the old names left in the cache goes.');
        $this->get('/buckets/media?tab=public')->assertSee('yours is shown')->assertSee('shown now')->assertSee('<option value="dark" selected', false);

        $this->put('/buckets/media/public', $form + ['index_document' => 'index.html', 'page_theme' => 'pink'])->assertSessionHasErrors('page_theme');
    }

    private function storage(): FakeGarage
    {
        $garage = new FakeGarage;
        $this->app->instance(GarageS3::class, $garage);

        return $garage;
    }

    public function test_the_ready_made_pages_stand_on_their_own(): void
    {
        foreach (['index', 'error'] as $page) {
            foreach (['auto', 'light', 'dark'] as $theme) {
                $html = app(ReadyPages::class)->html($page, $theme);
                $this->assertStringStartsWith('<!doctype html>', $html);
                $this->assertStringContainsString("<html lang=\"en\" data-theme=\"{$theme}\">", $html);
                $this->assertSame(0, preg_match('~\b(s3|johnny|garage)\b~i', $html), 'No name and no brand.');
                // Nothing loaded: the only address in it is the namespace of the icon.
                $this->assertSame(['http://www.w3.org/2000/svg'], array_values(array_unique(preg_match_all('~https?://[^\s\'")]+~', $html, $found) ? $found[0] : [])));
                $this->assertDoesNotMatchRegularExpression('~<(link|img|script)[^>]+(src|href)="(?!data:|#)~', $html);
            }
        }

        $this->actingAs($this->admin);
        $this->get('/ready-pages/error?theme=light')->assertOk()->assertSee('data-theme="light"', false)->assertHeader('Content-Security-Policy');
        $this->get('/ready-pages/error?theme=%22%3E')->assertOk()->assertSee('data-theme="auto"', false);
        $this->get('/ready-pages/other')->assertNotFound();
        $this->actingAs(User::factory()->asUser(['media'])->create())->get('/ready-pages/index')->assertForbidden();
    }

    public function test_the_api_says_which_pages_are_shown_and_keeps_what_is_not_sent(): void
    {
        $garage = $this->storage();
        Sanctum::actingAs($this->admin);

        $this->putJson('/api/buckets/media/public', ['page_theme' => 'dark'])->assertCreated()
            ->assertJsonPath('data.error_document', '404.html')->assertJsonPath('data.page_theme', 'dark')
            ->assertJsonPath('data.ready_pages', ['index' => true, 'error' => true]);
        $garage->put('lost.html', 'mine');
        $this->putJson('/api/buckets/media/public', ['error_document' => 'lost.html'])->assertOk()
            ->assertJsonPath('data.page_theme', 'dark')->assertJsonPath('data.ready_pages', ['index' => true, 'error' => false]);
        $this->putJson('/api/buckets/media/public', ['cache_ttl' => 60])->assertOk()->assertJsonPath('data.error_document', 'lost.html');
        $this->getJson('/api/buckets/media/public')->assertOk()->assertJsonPath('data.ready_pages.error', false);
        $this->putJson('/api/buckets/media/public', ['page_theme' => 'pink'])->assertStatus(422);
    }

    public function test_an_update_writes_the_public_buckets_again(): void
    {
        $this->artisan('johnny:public:apply')->assertSuccessful();
        Process::assertNothingRan();

        PublicBucket::query()->forceCreate(['bucket' => 'media', 'index_document' => 'index.html', 'error_document' => null]);
        $this->artisan('johnny:public:apply')->expectsOutputToContain('1 up to date')->assertSuccessful();
        $this->assertSame('media', $this->rootInput('apply')['buckets'][0]['bucket']);
    }

    public function test_what_happens_to_a_public_bucket_is_in_the_audit_log(): void
    {
        $this->actingAs($this->admin);
        $this->put('/buckets/media/public', ['index_document' => 'index.html', 'cache_ttl' => 1, 'browser_ttl' => 1, 'max_size_mb' => 16])->assertSessionHasNoErrors();

        $this->assertSame('media', AuditLog::query()->where('event', 'buckets.made-public')->sole()->subject_label);
    }
}
