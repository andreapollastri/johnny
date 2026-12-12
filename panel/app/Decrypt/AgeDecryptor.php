<?php

namespace App\Decrypt;

use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * age (age-encryption.org/v1) files encrypted with a passphrase, decrypted in PHP: the age tool
 * reads passphrases only from a terminal. scrypt comes from Python's hashlib (the server has
 * Python 3); ChaCha20-Poly1305 and HKDF from PHP. The passphrase goes to Python on its standard
 * input, never on a command line.
 */
class AgeDecryptor
{
    private const INTRO = "age-encryption.org/v1\n";

    private const CHUNK = 65536;

    /** scrypt work factors above 2^22 would need gigabytes of memory. */
    private const MAX_LOG_N = 22;

    public function decrypt(string $in, string $out, #[\SensitiveParameter] string $passphrase): void
    {
        $handle = fopen($in, 'rb');
        if ($handle === false) {
            throw new RuntimeException('The file cannot be read.');
        }

        try {
            $first = fread($handle, 64);
            if (str_starts_with((string) $first, '-----BEGIN AGE ENCRYPTED FILE-----')) {
                fclose($handle);
                $handle = $this->dearmor($in);
            } else {
                rewind($handle);
            }

            [$fileKey, $headerEnd] = $this->header($handle, $passphrase);
            fseek($handle, $headerEnd);
            $this->payload($handle, $out, $fileKey);
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
        }
    }

    /**
     * @param  resource  $handle
     * @return array{0: string, 1: int} the file key, and where the payload starts
     */
    private function header($handle, #[\SensitiveParameter] string $passphrase): array
    {
        if (fread($handle, strlen(self::INTRO)) !== self::INTRO) {
            throw new RuntimeException('This is not an age file.');
        }

        $header = self::INTRO;
        $stanzas = [];
        while (true) {
            $line = fgets($handle, 4096);
            if ($line === false) {
                throw new RuntimeException('The age header is cut short.');
            }
            if (str_starts_with($line, '---')) {
                $mac = $this->b64(trim(substr($line, 3)));
                $header .= '---';
                break;
            }
            $header .= $line;
            if (str_starts_with($line, '-> ')) {
                $stanzas[] = ['args' => explode(' ', trim(substr($line, 3))), 'body' => ''];
            } elseif ($stanzas !== []) {
                $stanzas[count($stanzas) - 1]['body'] .= trim($line);
            }
        }
        $headerEnd = ftell($handle);

        $scrypt = array_values(array_filter($stanzas, fn ($s) => ($s['args'][0] ?? '') === 'scrypt'));
        if ($scrypt === []) {
            throw new RuntimeException('This age file was made for a key, not a passphrase: decrypt it with its identity file.');
        }
        if (count($stanzas) !== 1) {
            throw new RuntimeException('An age file with a passphrase has one recipient only: this one is malformed.');
        }

        $salt = $this->b64($scrypt[0]['args'][1] ?? '');
        $logN = (int) ($scrypt[0]['args'][2] ?? 0);
        if (strlen($salt) !== 16 || $logN < 1 || $logN > self::MAX_LOG_N) {
            throw new RuntimeException('The scrypt settings of this age file are not supported.');
        }

        $wrapKey = $this->scrypt($passphrase, 'age-encryption.org/v1/scrypt'.$salt, $logN);
        $fileKey = sodium_crypto_aead_chacha20poly1305_ietf_decrypt($this->b64($scrypt[0]['body']), '', str_repeat("\0", 12), $wrapKey);
        if ($fileKey === false) {
            throw new WrongPassword;
        }

        $hmacKey = hash_hkdf('sha256', $fileKey, 32, 'header', '');
        if (! hash_equals(hash_hmac('sha256', $header, $hmacKey, true), $mac)) {
            throw new RuntimeException('The age header does not match its MAC: the file was changed.');
        }

        return [$fileKey, $headerEnd];
    }

    /**
     * @param  resource  $handle
     */
    private function payload($handle, string $out, string $fileKey): void
    {
        $nonce = fread($handle, 16);
        if ($nonce === false || strlen($nonce) !== 16) {
            throw new RuntimeException('The age payload is cut short.');
        }
        $key = hash_hkdf('sha256', $fileKey, 32, 'payload', $nonce);

        $target = fopen($out, 'wb');
        if ($target === false) {
            throw new RuntimeException('The decrypted file cannot be written.');
        }

        try {
            $counter = 0;
            $chunk = $this->readExactly($handle, self::CHUNK + 16);
            while (true) {
                $next = $this->readExactly($handle, self::CHUNK + 16);
                $last = $next === '';
                $plain = sodium_crypto_aead_chacha20poly1305_ietf_decrypt($chunk, '', $this->streamNonce($counter, $last), $key);
                if ($plain === false) {
                    throw new RuntimeException('The age file is damaged or cut short (chunk '.($counter + 1).').');
                }
                fwrite($target, $plain);
                if ($last) {
                    break;
                }
                $chunk = $next;
                $counter++;
            }
        } finally {
            fclose($target);
        }
    }

    private function streamNonce(int $counter, bool $last): string
    {
        // 11 bytes of big-endian counter, then 1 for the last chunk.
        return "\0\0\0".pack('J', $counter).($last ? "\x01" : "\x00");
    }

    /**
     * @param  resource  $handle
     */
    private function readExactly($handle, int $length): string
    {
        $data = '';
        while (strlen($data) < $length && ! feof($handle)) {
            $part = fread($handle, $length - strlen($data));
            if ($part === false || $part === '') {
                break;
            }
            $data .= $part;
        }

        return $data;
    }

    private function scrypt(#[\SensitiveParameter] string $passphrase, string $salt, int $logN): string
    {
        $script = 'import sys,hashlib;n=1<<int(sys.argv[2]);'
            .'sys.stdout.write(hashlib.scrypt(sys.stdin.buffer.read(),salt=bytes.fromhex(sys.argv[1]),n=n,r=8,p=1,maxmem=256*n*8+(1<<20),dklen=32).hex())';

        $result = Process::timeout(600)->input($passphrase)->run(['python3', '-c', $script, bin2hex($salt), (string) $logN]);
        if (! $result->successful() || strlen(trim($result->output())) !== 64) {
            throw new RuntimeException('scrypt could not run (python3): '.trim($result->errorOutput()));
        }

        return (string) hex2bin(trim($result->output()));
    }

    private function b64(string $value): string
    {
        $decoded = base64_decode(strtr($value, '-_', '+/').str_repeat('=', (4 - strlen($value) % 4) % 4), true);
        if ($decoded === false) {
            throw new RuntimeException('The age header is malformed.');
        }

        return $decoded;
    }

    /**
     * An armored file (ASCII): the base64 between the BEGIN and END lines, as a binary stream.
     *
     * @return resource
     */
    private function dearmor(string $in)
    {
        $text = (string) file_get_contents($in);
        if (! preg_match('/-----BEGIN AGE ENCRYPTED FILE-----(.*?)-----END AGE ENCRYPTED FILE-----/s', $text, $m)) {
            throw new RuntimeException('The armored age file has no END line.');
        }
        $binary = base64_decode(preg_replace('/\s+/', '', $m[1]), true);
        if ($binary === false) {
            throw new RuntimeException('The armored age file is malformed.');
        }

        $stream = fopen('php://temp', 'w+b');
        fwrite($stream, $binary);
        rewind($stream);

        return $stream;
    }
}
