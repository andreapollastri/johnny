<?php

namespace Tests\Feature;

use App\Models\BucketMirror;
use App\Models\PublicBucket;
use App\Models\User;
use App\Services\GarageS3;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\FakesJohnnyCli;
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

    private function rootInput(string $verb): ?array
    {
        $found = null;
        Process::assertRan(function (PendingProcess $p) use ($verb, &$found) {
            $command = (array) $p->command;
            if (array_slice($command, -2) === ['public', $verb]) {
                $found = json_decode((string) $p->input, true);

                return true;
            }

            return false;
        });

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
            'bucket' => 'media', 'domain' => 'cdn.example.com', 'cache_ttl' => 86400, 'browser_ttl' => 3600, 'max_size_mb' => 2048,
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
}
