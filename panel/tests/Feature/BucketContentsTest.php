<?php

namespace Tests\Feature;

use App\Models\BucketMirror;
use App\Models\User;
use App\Services\GarageS3;
use Aws\Result;
use GuzzleHttp\Psr7\NoSeekStream;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

class BucketContentsTest extends TestCase
{
    use RefreshDatabase;

    private const EMPTY_URL = '/buckets/media/settings/contents';

    private const DOWNLOAD_URL = '/buckets/media/objects/archive';

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
    }

    public function test_emptying_requires_an_admin_and_the_exact_name_and_excludes_protected_buckets_and_mirrors(): void
    {
        $this->mock(GarageS3::class)->shouldNotReceive('recursivePage', 'deleteObjects', 'deleteBucket');
        $this->get('/buckets/media?tab=settings&section=danger')->assertOk()->assertSee('Empty bucket')->assertSee('Delete bucket');
        $this->get('/buckets/default?tab=settings&section=danger')->assertDontSee('Empty bucket');
        $this->deleteJson(self::EMPTY_URL, ['confirmation' => 'other'])->assertUnprocessable();
        $this->deleteJson(self::EMPTY_URL)->assertUnprocessable();
        $this->deleteJson('/buckets/default/settings/contents', ['confirmation' => 'default'])->assertForbidden();
        BucketMirror::create(['bucket' => 'media', 'mirror_bucket' => 'media-mirror', 'rules' => []]);
        $this->deleteJson('/buckets/media-mirror/settings/contents', ['confirmation' => 'media-mirror'])->assertConflict();
        $this->actingAs(User::factory()->asUser(['media'])->create());
        $this->deleteJson(self::EMPTY_URL, ['confirmation' => 'media'])->assertForbidden();
        $this->get('/buckets/other/objects/archive')->assertNotFound();
    }

    public function test_folder_download_includes_all_pages_and_preserves_relative_paths_and_empty_folders(): void
    {
        $this->actingAs(User::factory()->asUser(['media'])->create());
        $garage = $this->mock(GarageS3::class);
        $garage->shouldReceive('recursivePage')->once()->with('media', 'docs/photo')->andReturn(new Result([
            'Contents' => [['Key' => 'docs/photos/empty/'], ['Key' => 'docs/photo.txt']],
            'IsTruncated' => true, 'NextContinuationToken' => 'more',
        ]));
        $garage->shouldReceive('recursivePage')->once()->with('media', 'docs/photo', 'more')
            ->andReturn(new Result(['Contents' => [['Key' => 'docs/photos/2026/photo.txt']]]));
        $garage->shouldReceive('streamObject')->twice()->andReturnUsing(fn ($bucket, $key) => new Result([
            'Body' => new NoSeekStream(Utils::streamFor($key)), 'ContentLength' => strlen($key),
        ]));

        $response = $this->get(self::DOWNLOAD_URL.'?prefix=docs%2F&q=photo&token=ignored')
            ->assertOk()->assertDownload('media-docs.zip')->assertHeader('content-type', 'application/zip');
        $this->checkZip($response->streamedContent(), [
            'photos/empty/' => '', 'photo.txt' => 'docs/photo.txt', 'photos/2026/photo.txt' => 'docs/photos/2026/photo.txt',
        ]);
    }

    public function test_root_download_preserves_zero_byte_files_and_escapes_unsafe_names(): void
    {
        $garage = $this->mock(GarageS3::class);
        $garage->shouldReceive('recursivePage')->once()->with('media', '')
            ->andReturn(new Result(['Contents' => [['Key' => 'a/../outside'], ['Key' => 'zero']]]));
        $garage->shouldReceive('streamObject')->twice()->andReturn(
            new Result(['Body' => Utils::streamFor('data'), 'ContentLength' => 4]),
            new Result(['Body' => Utils::streamFor(''), 'ContentLength' => 0])
        );
        $response = $this->get(self::DOWNLOAD_URL)->assertDownload('media.zip');
        $this->checkZip($response->streamedContent(), ['a/%2E%2E/outside' => 'data', 'zero' => '']);
    }

    public function test_empty_folder_download_is_a_valid_empty_archive(): void
    {
        $garage = $this->mock(GarageS3::class);
        $garage->shouldReceive('recursivePage')->once()->with('media', 'empty/')->andReturn(new Result(['Contents' => [['Key' => 'empty/']]]));
        $garage->shouldNotReceive('streamObject');
        $this->checkZip($this->get(self::DOWNLOAD_URL.'?prefix=empty%2F')->streamedContent(), []);
    }

    private function checkZip(string $content, array $expected): void
    {
        $path = tempnam(sys_get_temp_dir(), 'archive');
        try {
            file_put_contents($path, $content);
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($path, ZipArchive::RDONLY));
            $this->assertSame(count($expected), $zip->numFiles);
            foreach ($expected as $name => $body) {
                $this->assertSame($body, $zip->getFromName($name));
            }
            $zip->close();
        } finally {
            unlink($path);
        }
    }
}
