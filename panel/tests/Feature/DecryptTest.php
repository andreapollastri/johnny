<?php

namespace Tests\Feature;

use App\Decrypt\Decryptor;
use App\Decrypt\WrongPassword;
use App\Models\DecryptedFile;
use App\Models\User;
use App\Services\GarageS3;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Mockery\MockInterface;
use Tests\TestCase;
use ZipArchive;

/**
 * Encrypted files are opened with a password typed once and downloaded in clear.
 */
class DecryptTest extends TestCase
{
    use RefreshDatabase;

    private string $scratch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->scratch = sys_get_temp_dir().'/johnny-decrypt-'.uniqid();
        File::ensureDirectoryExists($this->scratch);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->scratch);
        File::deleteDirectory(storage_path('app/private/decrypted'));
        parent::tearDown();
    }

    private function tool(string $name): void
    {
        if (Process::run(['sh', '-c', 'command -v '.$name])->failed()) {
            $this->markTestSkipped("{$name} is not installed here.");
        }
    }

    private function file(string $name, string $content): string
    {
        file_put_contents($path = $this->scratch.'/'.$name, $content);

        return $path;
    }

    private function decrypt(string $path, string $name, string $format, string $password, array $options = []): array
    {
        $result = app(Decryptor::class)->decrypt($path, $name, $format, $password, $this->scratch.'/out-'.uniqid(), $options);

        return [$result['name'], file_get_contents($result['path'])];
    }

    public function test_openssl_with_pbkdf2_and_the_legacy_kinds(): void
    {
        $plain = $this->file('report.pdf', str_repeat('quarterly report ', 100));

        foreach ([['-pbkdf2', '-md', 'sha256'], ['-md', 'sha256'], ['-md', 'md5', '-a']] as $i => $flags) {
            Process::run(['openssl', 'enc', '-aes-256-cbc', ...$flags, '-in', $plain, '-out', $enc = $this->scratch."/report{$i}.pdf.enc", '-pass', 'pass:s3cret']);
            $this->assertSame('openssl', Decryptor::detect($enc, 'report.pdf.enc'));

            [$name, $content] = $this->decrypt($enc, 'report.pdf.enc', 'auto', 's3cret');
            $this->assertSame('report.pdf', $name);
            $this->assertSame(file_get_contents($plain), $content);
        }

        Process::run(['openssl', 'enc', '-aes-128-cbc', '-pbkdf2', '-iter', '5000', '-in', $plain, '-out', $enc = $this->scratch.'/iter.enc', '-pass', 'pass:s3cret']);
        [, $content] = $this->decrypt($enc, 'iter.enc', 'openssl', 's3cret', ['cipher' => 'aes-128-cbc', 'derivation' => 'pbkdf2', 'iterations' => 5000]);
        $this->assertSame(file_get_contents($plain), $content);

        $this->expectException(WrongPassword::class);
        $this->decrypt($this->scratch.'/report0.pdf.enc', 'report0.pdf.enc', 'openssl', 'nope');
    }

    public function test_gpg_symmetric(): void
    {
        $this->tool('gpg');
        $plain = $this->file('db.sql', 'CREATE TABLE t (id int);');
        $home = sys_get_temp_dir().'/jgt-'.uniqid();
        File::ensureDirectoryExists($home, 0700);
        Process::input("pw\n")->run(['gpg', '--batch', '--yes', '--homedir', $home, '--pinentry-mode', 'loopback', '--passphrase-fd', '0', '--symmetric', '-o', $enc = $this->scratch.'/db.sql.gpg', $plain]);
        Process::run(['gpgconf', '--homedir', $home, '--kill', 'gpg-agent']);
        File::deleteDirectory($home);

        $this->assertSame('gpg', Decryptor::detect($enc, 'db.sql.gpg'));
        $this->assertSame(['db.sql', 'CREATE TABLE t (id int);'], $this->decrypt($enc, 'db.sql.gpg', 'auto', 'pw'));

        $this->expectException(WrongPassword::class);
        $this->decrypt($enc, 'db.sql.gpg', 'gpg', 'wrong');
    }

    public function test_age_with_a_passphrase(): void
    {
        $fixtures = base_path('tests/Fixtures/decrypt');

        // Several chunks of 64 KiB, made by age itself.
        [$name, $content] = $this->decrypt($fixtures.'/multi.bin.age', 'multi.bin.age', 'auto', 'correct horse');
        $this->assertSame('multi.bin', $name);
        $this->assertSame(file_get_contents($fixtures.'/multi.bin'), $content);
        // Armored.
        $this->assertSame(['small.txt', "hello age\n"], $this->decrypt($fixtures.'/small.txt.age', 'small.txt.age', 'age', 'correct horse'));

        $this->expectException(WrongPassword::class);
        $this->decrypt($fixtures.'/small.txt.age', 'small.txt.age', 'age', 'battery staple');
    }

    public function test_zip_with_a_password(): void
    {
        $zip = new ZipArchive;
        $zip->open($path = $this->scratch.'/site.zip', ZipArchive::CREATE);
        $zip->addFromString('index.php', '<?php echo 1;');
        $zip->addFromString('../evil.txt', 'nope');
        $zip->setEncryptionName('index.php', ZipArchive::EM_AES_256, 'zpw');
        $zip->setEncryptionName('../evil.txt', ZipArchive::EM_AES_256, 'zpw');
        $zip->close();

        [$name] = $this->decrypt($path, 'site.zip', 'auto', 'zpw');
        $this->assertSame('site-decrypted.zip', $name);
        $out = glob($this->scratch.'/out-*/site-decrypted.zip')[0];
        $check = new ZipArchive;
        $check->open($out);
        $this->assertSame('<?php echo 1;', $check->getFromName('index.php'));
        // ../ in a name stays inside.
        $this->assertSame('nope', $check->getFromName('evil.txt'));
        $check->close();

        $this->expectException(WrongPassword::class);
        $this->decrypt($path, 'site.zip', 'zip', 'bad');
    }

    public function test_7z_with_a_password(): void
    {
        $this->tool('7z');
        $plain = $this->file('notes.txt', 'seven');
        Process::run(['7z', 'a', '-bso0', '-pseven', '-mhe=on', $archive = $this->scratch.'/notes.7z', $plain]);

        $this->assertSame(['notes.txt', 'seven'], $this->decrypt($archive, 'notes.7z', 'auto', 'seven'));

        $this->expectException(WrongPassword::class);
        $this->decrypt($archive, 'notes.7z', '7z', 'eight');
    }

    public function test_a_user_decrypts_and_downloads_once_without_the_password_being_kept(): void
    {
        $plain = $this->file('backup.tar', str_repeat('x', 5000));
        Process::run(['openssl', 'enc', '-aes-256-cbc', '-pbkdf2', '-in', $plain, '-out', $enc = $this->scratch.'/backup.tar.enc', '-pass', 'pass:hunter2']);
        $this->mock(GarageS3::class, function (MockInterface $mock) use ($enc) {
            $mock->shouldReceive('headObject')->andReturn(['key' => 'nightly/backup.tar.enc', 'size' => filesize($enc), 'last_modified' => null, 'content_type' => null, 'etag' => null]);
            $mock->shouldReceive('downloadTo')->andReturnUsing(fn ($bucket, $key, $path) => copy($enc, $path));
            $mock->shouldIgnoreMissing();
        });
        $user = User::factory()->asUser(['media'])->create();
        $this->actingAs($user);

        $response = $this->post('/buckets/media/objects/decrypt', ['key' => 'nightly/backup.tar.enc', 'format' => 'auto', 'password' => 'hunter2', 'cipher' => 'aes-256-cbc', 'derivation' => 'auto']);

        $file = DecryptedFile::query()->sole();
        $response->assertRedirect('/decrypted/'.$file->id);
        // The run happened after the response.
        $this->assertSame('ready', $file->fresh()->status);
        $this->get('/decrypted/'.$file->id)->assertOk()->assertSee('Download backup.tar');
        $download = $this->get('/decrypted/'.$file->id.'/download');
        $download->assertOk()->assertDownload('backup.tar');
        $this->assertSame(file_get_contents($plain), file_get_contents($download->baseResponse->getFile()->getPathname()));

        // The password is nowhere: not in the database, not in the audit log, not in the session.
        foreach (['decrypted_files', 'audit_logs', 'sessions', 'cache', 'jobs'] as $table) {
            if (DB::getSchemaBuilder()->hasTable($table)) {
                $this->assertStringNotContainsString('hunter2', json_encode(DB::table($table)->get()), $table);
            }
        }
        $this->assertDatabaseHas('audit_logs', ['event' => 'objects.decrypted']);

        // Not for someone else; and gone when deleted.
        $this->actingAs(User::factory()->create());
        $this->get('/decrypted/'.$file->id)->assertNotFound();
        $this->actingAs($user);
        $this->delete('/decrypted/'.$file->id)->assertRedirect('/buckets/media');
        $this->assertDirectoryDoesNotExist(storage_path('app/private/decrypted/'.$file->id));
    }

    public function test_a_wrong_password_says_so_and_keeps_nothing(): void
    {
        $plain = $this->file('a.txt', 'a');
        Process::run(['openssl', 'enc', '-aes-256-cbc', '-pbkdf2', '-in', $plain, '-out', $enc = $this->scratch.'/a.txt.enc', '-pass', 'pass:right']);
        $this->mock(GarageS3::class, function (MockInterface $mock) use ($enc) {
            $mock->shouldReceive('headObject')->andReturn(['key' => 'a.txt.enc', 'size' => 64, 'last_modified' => null, 'content_type' => null, 'etag' => null]);
            $mock->shouldReceive('downloadTo')->andReturnUsing(fn ($bucket, $key, $path) => copy($enc, $path));
        });
        $this->actingAs(User::factory()->create());

        $this->post('/buckets/media/objects/decrypt', ['key' => 'a.txt.enc', 'format' => 'openssl', 'password' => 'wrong']);

        $file = DecryptedFile::query()->sole();
        $this->assertSame('failed', $file->status);
        $this->get('/decrypted/'.$file->id)->assertSee('Wrong password');
        $this->get('/decrypted/'.$file->id.'/download')->assertNotFound();
        $this->assertDirectoryDoesNotExist($file->directory());
    }

    public function test_users_decrypt_only_in_their_buckets_and_old_copies_go(): void
    {
        $this->actingAs(User::factory()->asUser(['media'])->create());
        $this->post('/buckets/tenant-acme/objects/decrypt', ['key' => 'x.enc', 'format' => 'auto', 'password' => 'p'])->assertNotFound();

        $old = DecryptedFile::query()->create(['user_id' => auth()->id(), 'bucket' => 'media', 'key' => 'x.enc', 'format' => 'auto', 'status' => 'ready', 'path' => '/nowhere', 'name' => 'x', 'expires_at' => now()->subMinute()]);
        File::ensureDirectoryExists($old->directory());

        $this->artisan('johnny:decrypted:prune')->assertSuccessful();

        $this->assertSame(0, DecryptedFile::query()->count());
        $this->assertDirectoryDoesNotExist($old->directory());
    }
}
