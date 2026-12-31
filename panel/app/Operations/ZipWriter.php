<?php

namespace App\Operations;

use Closure;
use GuzzleHttp\Psr7\FnStream;
use Psr\Http\Message\StreamInterface;
use RuntimeException;
use ZipStream\CompressionMethod;
use ZipStream\ZipStream;

/**
 * Objects written to a ZIP: to a file on the server, or to the browser.
 */
final class ZipWriter
{
    private ZipStream $zip;

    /** @param resource|null $output null writes the answer to the browser */
    public function __construct($output = null)
    {
        $this->zip = new ZipStream(outputStream: $output, defaultDeflateLevel: 1, sendHttpHeaders: false);
    }

    /** @param string $key relative to the folder in the ZIP */
    public function folder(string $key, int $modified): void
    {
        $this->zip->addDirectory(ZipNames::path($key), lastModificationDateTime: ZipNames::date($modified));
    }

    /**
     * @param  string  $key  relative to the folder in the ZIP
     * @param  Closure(int): void|null  $read  told the bytes, as they are read
     *
     * @throws RuntimeException when the object ends before its size
     */
    public function file(string $key, StreamInterface $body, int $size, int $modified, ?Closure $read = null): void
    {
        $done = 0;
        $counted = FnStream::decorate($body, ['read' => function (int $length) use ($body, $read, &$done): string {
            $data = $body->read($length);
            // Nothing for the whole read timeout: ZipStream would go on asking for ever.
            if ($data === '' && ! $body->eof()) {
                throw new RuntimeException('The connection with Garage was cut.');
            }
            $done += strlen($data);
            if ($read !== null) {
                $read(strlen($data));
            }

            return $data;
        }]);

        // The size is checked here and not given to ZipStream: with it, ZipStream stops reading at the
        // last byte, before the end of the stream, and the compressed data is never closed. An empty
        // file has nothing to compress: deflated, it is an entry no program can read.
        $this->zip->addFileFromPsr7Stream(
            ZipNames::path($key),
            $counted,
            compressionMethod: $size === 0 ? CompressionMethod::STORE : ZipNames::method($key),
            lastModificationDateTime: ZipNames::date($modified),
        );

        if ($done !== $size) {
            throw new RuntimeException('The connection with Garage was cut.');
        }
    }

    public function finish(): void
    {
        $this->zip->finish();
    }
}
