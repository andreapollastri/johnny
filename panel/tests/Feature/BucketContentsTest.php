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

    public function test_emptying_deletes_nested_keys_and_markers_then_checks_the_bucket_is_empty(): void
    {
        $garage = $this->mock(GarageS3::class);
        $garage->shouldNotReceive('deleteBucket');
        $garage->shouldReceive('recursivePage')->with('media')->twice()->andReturn(
            new Result(['Contents' => [['Key' => 'file'], ['Key' => 'a/b/'], ['Key' => 'a/b/file']]]),
            new Result
        );
        $garage->shouldReceive('deleteObjects')->once()->with('media', ['file', 'a/b/', 'a/b/file'])->andReturn(3);
        $this->deleteJson(self::EMPTY_URL, ['confirmation' => 'media'])->assertExactJson(['deleted' => 3, 'empty' => true]);
    }

    public function test_emptying_does_not_chase_new_uploads_after_the_last_page(): void
    {
        $garage = $this->mock(GarageS3::class);
        $garage->shouldReceive('recursivePage')->twice()->andReturn(
            new Result(['Contents' => [['Key' => 'file']]]),
            new Result(['Contents' => [['Key' => 'new']]])
        );
        $garage->shouldReceive('deleteObjects')->once()->with('media', ['file'])->andReturn(1);
        $this->deleteJson(self::EMPTY_URL, ['confirmation' => 'media'])->assertStatus(502)->assertSee('Objects remain');
    }

    public function test_an_error_stops_emptying_without_reporting_success(): void
    {
        $garage = $this->mock(GarageS3::class);
        $garage->shouldReceive('recursivePage')->once()->andReturn(new Result(['Contents' => [['Key' => 'file']]]));
        $garage->shouldReceive('deleteObjects')->once()->andThrow(new \RuntimeException('Access denied'));
        $this->deleteJson(self::EMPTY_URL, ['confirmation' => 'media'])->assertStatus(502)->assertJsonPath('message', 'Access denied');
    }

    public function test_force_skips_the_prompt_but_keeps_protection_and_has_no_folder_deletion_limit(): void
    {
        $garage = $this->mock(GarageS3::class);
        $pages = [];
        foreach (range(1, 6) as $page) {
            $pages[] = new Result([
                'Contents' => array_map(fn ($i) => ['Key' => "folder/{$page}/{$i}"], range(1, 1000)),
                'IsTruncated' => $page < 6,
            ]);
        }
        $pages[] = new Result;
        $garage->shouldReceive('recursivePage')->with('media')->times(7)->andReturn(...$pages);
        $garage->shouldReceive('deleteObjects')->times(6)->andReturn(1000);
        $this->artisan('johnny:bucket-empty default --force')->assertFailed();
        $this->artisan('johnny:bucket-empty media')->expectsQuestion('Type media to permanently delete all its objects', 'wrong')->assertFailed();
        $this->artisan('johnny:bucket-empty media --force')->expectsOutputToContain('Deleted 6000 objects')->assertSuccessful();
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
            new Result(['Body' => Utils::streamFor('data')]),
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
