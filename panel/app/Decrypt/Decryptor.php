<?php

namespace App\Decrypt;

use finfo;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Opens an encrypted file with the password the person typed: OpenSSL `enc` (Salted__),
 * GPG symmetric, age with a passphrase, a ZIP or a 7z with a password. The password goes to each
 * tool on its standard input, never on a command line, and is never written anywhere.
 */
class Decryptor
{
    public const FORMATS = [
        'auto' => 'Find out from the file',
        'openssl' => 'OpenSSL (openssl enc, .enc)',
        'gpg' => 'GPG with a passphrase (.gpg, .pgp, .asc)',
        'age' => 'age with a passphrase (.age)',
        'zip' => 'ZIP with a password',
        '7z' => '7z with a password',
    ];

    public const CIPHERS = ['aes-256-cbc', 'aes-192-cbc', 'aes-128-cbc', 'aes-256-ctr', 'aes-128-ctr', 'chacha20', 'camellia-256-cbc', 'des-ede3-cbc'];

    /** How OpenSSL turned the password into a key: PBKDF2 (1.1.1 and later, -pbkdf2) or the old EVP_BytesToKey. */
    public const DERIVATIONS = [
        'auto' => 'Try them all',
        'pbkdf2' => 'PBKDF2 (-pbkdf2)',
        'sha256' => 'Legacy, SHA-256 (OpenSSL 1.1+ without -pbkdf2)',
        'md5' => 'Legacy, MD5 (OpenSSL 1.0 and older)',
    ];

    /** Extensions that say a file is encrypted. */
    public const EXTENSIONS = ['enc', 'gpg', 'pgp', 'asc', 'age', 'zip', '7z', 'aes', 'crypt'];

    public function __construct(private AgeDecryptor $age) {}

    public static function looksEncrypted(string $key): bool
    {
        return in_array(strtolower(pathinfo($key, PATHINFO_EXTENSION)), self::EXTENSIONS, true);
    }

    /**
     * What a file is, from its first bytes; then from its name.
     */
    public static function detect(string $file, string $name): ?string
    {
        $head = (string) file_get_contents($file, false, null, 0, 64);

        return match (true) {
            str_starts_with($head, 'Salted__'), str_starts_with($head, 'U2FsdGVkX1') => 'openssl',
            str_starts_with($head, 'age-encryption.org/'), str_starts_with($head, '-----BEGIN AGE ENCRYPTED FILE-----') => 'age',
            str_starts_with($head, '-----BEGIN PGP MESSAGE-----') => 'gpg',
            $head !== '' && in_array(ord($head[0]), [0x8C, 0xC3, 0x8D], true) => 'gpg',
            str_starts_with($head, "PK\x03\x04") => 'zip',
            str_starts_with($head, "7z\xBC\xAF\x27\x1C") => '7z',
            default => match (strtolower(pathinfo($name, PATHINFO_EXTENSION))) {
                'enc', 'aes', 'crypt' => 'openssl',
                'gpg', 'pgp', 'asc' => 'gpg',
                'age' => 'age',
                'zip' => 'zip',
                '7z' => '7z',
                default => null,
            },
        };
    }

    /**
     * Decrypt $in into $directory. Returns the file to download and its name.
     *
     * @param  array{cipher?: string, derivation?: string, iterations?: ?int}  $options
     * @return array{path: string, name: string}
     *
     * @throws WrongPassword|RuntimeException
     */
    public function decrypt(string $in, string $name, string $format, #[\SensitiveParameter] string $password, string $directory, array $options = []): array
    {
        if ($format === 'auto') {
            $format = self::detect($in, $name) ?? throw new RuntimeException('Johnny cannot tell how this file was encrypted: pick the format.');
        }

        File::ensureDirectoryExists($directory, 0700);
        $plainName = $this->plainName($name);
        $out = $directory.'/'.$plainName;

        match ($format) {
            'openssl' => $this->openssl($in, $out, $password, $options),
            'gpg' => $this->gpg($in, $out, $password),
            'age' => $this->age->decrypt($in, $out, $password),
            'zip' => $out = $this->zip($in, $directory, $name, $password),
            '7z' => $out = $this->sevenZip($in, $directory, $name, $password),
            default => throw new RuntimeException('Unknown format.'),
        };

        return ['path' => $out, 'name' => basename($out)];
    }

    private function openssl(string $in, string $out, #[\SensitiveParameter] string $password, array $options): void
    {
        $cipher = in_array($options['cipher'] ?? '', self::CIPHERS, true) ? $options['cipher'] : 'aes-256-cbc';
        $derivation = $options['derivation'] ?? 'auto';
        $iterations = max(1, (int) ($options['iterations'] ?? 0));
        $head = (string) file_get_contents($in, false, null, 0, 200);
        $base64 = str_starts_with($head, 'U2FsdGVkX1');
        // `-a` wraps lines at 64 characters; `-a -A` writes one line, which needs -A to read.
        $oneLine = $base64 && ! str_contains(rtrim($head), "\n");

        $attempts = match ($derivation) {
            'pbkdf2' => [['-pbkdf2', '-md', 'sha256']],
            'sha256' => [['-md', 'sha256']],
            'md5' => [['-md', 'md5']],
            default => [['-pbkdf2', '-md', 'sha256'], ['-md', 'sha256'], ['-md', 'md5']],
        };

        $noise = false;
        foreach ($attempts as $attempt) {
            if ($attempt[0] === '-pbkdf2' && ($options['iterations'] ?? null)) {
                $attempt = [...$attempt, '-iter', (string) $iterations];
            }

            $result = Process::timeout(6 * 3600)->input($password."\n")->run([
                'openssl', 'enc', '-d', '-'.$cipher, ...$attempt, ...($base64 ? ['-a'] : []), ...($oneLine ? ['-A'] : []),
                '-in', $in, '-out', $out, '-pass', 'stdin',
            ]);

            if ($result->successful()) {
                if ($this->opened($out, $cipher)) {
                    return;
                }
                $noise = true;
            }
            File::delete($out);
            if ($result->exitCode() === 127) {
                throw new RuntimeException('openssl is not installed on the server.');
            }
        }

        throw new WrongPassword('Wrong password, or the file was made with another cipher or key derivation.'
            .($noise ? ' What came out is random bytes: if that is what the file holds, open it with the openssl command.' : ''));
    }

    /**
     * Whether openssl got the file back, or only noise. The format has no checksum: with a wrong key a
     * stream cipher (CTR, ChaCha20) always succeeds, and a block cipher once in 256 times, when the
     * last byte happens to look like padding. Three bytes of padding or more are no accident.
     */
    private function opened(string $out, string $cipher): bool
    {
        $block = match (true) {
            ! str_ends_with($cipher, '-cbc') => null,
            $cipher === 'des-ede3-cbc' => 8,
            default => 16,
        };
        if ($block !== null && $block - filesize($out) % $block >= 3) {
            return true;
        }

        return ! self::looksLikeNoise((string) file_get_contents($out, false, null, 0, 65536));
    }

    /**
     * Whether the start of a file is what a wrong key leaves: not text, no signature of a known type,
     * every byte value as frequent as the others. True as well of random data without a signature.
     */
    public static function looksLikeNoise(string $head): bool
    {
        $length = strlen($head);
        if ($length === 0 || preg_match('/^[\t\n\r\x20-\x7E]{8}/', $head)
            || (mb_check_encoding($head, 'UTF-8') && ! preg_match('/[\x00-\x08\x0E-\x1A\x1C-\x1F\x7F]/', $head))) {
            return false;
        }

        // Chi-squared of the byte values: about 255 for noise of any length, over 450 once in 10,000 times.
        $squares = array_sum(array_map(fn (int $count): int => $count ** 2, count_chars($head, 1)));
        if (256 / $length * $squares - $length > 450) {
            return false;
        }

        // Compressed files are as even as noise, but say what they are. Text was looked for above, and
        // the two bytes of a DOS program turn up by chance (a real one is not even).
        $type = (string) (new finfo(FILEINFO_MIME_TYPE))->buffer($head);

        return in_array($type, ['', 'application/octet-stream', 'application/x-dosexec'], true) || str_starts_with($type, 'text/');
    }

    private function gpg(string $in, string $out, #[\SensitiveParameter] string $password): void
    {
        // A short home of its own: the agent's socket path must stay under 108 characters.
        $home = sys_get_temp_dir().'/jg-'.Str::lower(Str::random(10));
        File::ensureDirectoryExists($home, 0700);

        try {
            $result = Process::timeout(6 * 3600)->input($password."\n")->run([
                'gpg', '--batch', '--yes', '--quiet', '--no-tty', '--no-permission-warning',
                '--homedir', $home, '--pinentry-mode', 'loopback', '--passphrase-fd', '0',
                '--output', $out, '--decrypt', $in,
            ]);
        } finally {
            Process::run(['gpgconf', '--homedir', $home, '--kill', 'gpg-agent']);
            File::deleteDirectory($home);
        }

        if ($result->successful()) {
            return;
        }
        File::delete($out);

        $error = $result->errorOutput();
        throw match (true) {
            $result->exitCode() === 127 => new RuntimeException('gpg is not installed on the server.'),
            str_contains($error, 'Bad session key'), str_contains($error, 'bad passphrase'), str_contains($error, 'decryption failed') => new WrongPassword,
            str_contains($error, 'No secret key'), str_contains($error, 'public key') => new RuntimeException('This file was encrypted for a GPG key, not with a passphrase: it needs the private key.'),
            default => new RuntimeException('gpg: '.Str::limit(trim($error), 300)),
        };
    }

    /**
     * A ZIP: one file comes out as itself; several come out in a new ZIP without a password.
     */
    private function zip(string $in, string $directory, string $name, #[\SensitiveParameter] string $password): string
    {
        $zip = new ZipArchive;
        if ($zip->open($in, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('The ZIP does not open.');
        }

        try {
            $zip->setPassword($password);
            $extract = $directory.'/x';
            File::ensureDirectoryExists($extract, 0700);

            $files = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = (string) $zip->getNameIndex($i);
                if (str_ends_with($entry, '/')) {
                    continue;
                }
                // Never outside the folder: ../ in a name is refused.
                $relative = $this->safeEntry($entry);
                $target = $extract.'/'.$relative;
                File::ensureDirectoryExists(dirname($target), 0700);

                $stream = $zip->getStreamIndex($i);
                $stat = $zip->statIndex($i);
                // AES entries (AE-2) carry no CRC, they are authenticated instead: 0 means none.
                $crc = $stat === false || (int) $stat['crc'] === 0 ? null : (int) $stat['crc'];
                $written = $stream === false ? false : $this->copyStream($stream, $target, $crc);
                if ($written === false) {
                    throw new WrongPassword;
                }
                $files[] = $relative;
            }
        } finally {
            $zip->close();
        }

        return $this->package($extract, $files, $directory, $name);
    }

    private function sevenZip(string $in, string $directory, string $name, #[\SensitiveParameter] string $password): string
    {
        $extract = $directory.'/x';
        File::ensureDirectoryExists($extract, 0700);

        // 7z asks for the password and reads it from standard input.
        $result = Process::timeout(6 * 3600)->input($password."\n")->run(['7z', 'x', '-y', '-bso0', '-bsp0', '-o'.$extract, $in]);

        if (! $result->successful()) {
            File::deleteDirectory($extract);
            $error = $result->errorOutput().$result->output();
            throw match (true) {
                $result->exitCode() === 127 => new RuntimeException('7z is not installed on the server (p7zip-full).'),
                str_contains($error, 'Wrong password'), str_contains($error, 'Data Error in encrypted file') => new WrongPassword,
                default => new RuntimeException('7z: '.Str::limit(trim($error), 300)),
            };
        }

        $files = [];
        foreach (File::allFiles($extract, true) as $file) {
            $files[] = $file->getRelativePathname();
        }

        return $this->package($extract, $files, $directory, $name);
    }

    /**
     * @param  list<string>  $files  relative to $extract
     */
    private function package(string $extract, array $files, string $directory, string $name): string
    {
        if ($files === []) {
            throw new RuntimeException('The archive is empty.');
        }

        if (count($files) === 1) {
            $single = $directory.'/'.basename($files[0]);
            rename($extract.'/'.$files[0], $single);
            File::deleteDirectory($extract);

            return $single;
        }

        $out = $directory.'/'.pathinfo($name, PATHINFO_FILENAME).'-decrypted.zip';
        $zip = new ZipArchive;
        $zip->open($out, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach ($files as $file) {
            $zip->addFile($extract.'/'.$file, $file);
        }
        $zip->close();
        File::deleteDirectory($extract);

        return $out;
    }

    /**
     * Copy an entry to disk, checking its CRC: with a wrong ZipCrypto password the bytes come out
     * wrong rather than not at all.
     *
     * @param  resource  $stream
     */
    private function copyStream($stream, string $target, ?int $crc): bool
    {
        $out = fopen($target, 'wb');
        $hash = hash_init('crc32b');
        $ok = true;
        while (! feof($stream)) {
            $chunk = @fread($stream, 1 << 20);
            if ($chunk === false) {
                $ok = false;
                break;
            }
            if ($chunk === '') {
                break;
            }
            hash_update($hash, $chunk);
            fwrite($out, $chunk);
        }
        fclose($out);
        fclose($stream);

        if (! $ok || ($crc !== null && hexdec(hash_final($hash)) !== $crc)) {
            File::delete($target);

            return false;
        }

        return true;
    }

    private function safeEntry(string $entry): string
    {
        $parts = [];
        foreach (explode('/', str_replace('\\', '/', $entry)) as $part) {
            if ($part === '' || $part === '.' || $part === '..') {
                continue;
            }
            $parts[] = $part;
        }

        return $parts === [] ? 'file' : implode('/', $parts);
    }

    /** report.pdf.enc → report.pdf; data.gpg → data; x.age → x. */
    private function plainName(string $name): string
    {
        $base = basename($name);
        $stripped = preg_replace('/\.(enc|gpg|pgp|asc|age|aes|crypt)$/i', '', $base);

        return $stripped === '' || $stripped === $base ? $base.'.decrypted' : $stripped;
    }
}
