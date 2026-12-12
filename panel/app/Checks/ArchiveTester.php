<?php

namespace App\Checks;

use Illuminate\Support\Facades\Process;
use ZipArchive;

/**
 * Whether an archive opens and reads to the end without errors: every entry of a zip with its
 * checksum, a tar through its compression, a gzip/bzip2/xz stream, a 7z. Returns null when it is
 * fine, or what is wrong.
 */
class ArchiveTester
{
    public const KINDS = ['.zip', '.tar', '.tar.gz', '.tgz', '.tar.bz2', '.tbz2', '.tar.xz', '.txz', '.tar.zst', '.gz', '.bz2', '.xz', '.zst', '.7z'];

    public static function kindOf(string $name): ?string
    {
        $name = strtolower($name);
        // The longest suffix first: .tar.gz before .gz.
        $kinds = self::KINDS;
        usort($kinds, fn ($a, $b) => strlen($b) <=> strlen($a));
        foreach ($kinds as $kind) {
            if (str_ends_with($name, $kind)) {
                return $kind;
            }
        }

        return null;
    }

    public function test(string $file, string $kind): ?string
    {
        return match ($kind) {
            '.zip' => $this->zip($file),
            '.tar' => $this->run(['tar', '-tf', $file], 'tar', $file),
            '.tar.gz', '.tgz' => $this->run(['tar', '-tzf', $file], 'tar', $file),
            '.tar.bz2', '.tbz2' => $this->run(['tar', '-tjf', $file], 'tar', $file),
            '.tar.xz', '.txz' => $this->run(['tar', '-tJf', $file], 'tar', $file),
            '.tar.zst' => $this->run(['tar', '--zstd', '-tf', $file], 'tar', $file),
            '.gz' => $this->run(['gzip', '-t', $file], 'gzip', $file),
            '.bz2' => $this->run(['bzip2', '-t', $file], 'bzip2', $file),
            '.xz' => $this->run(['xz', '-t', $file], 'xz', $file),
            '.zst' => $this->run(['zstd', '-t', '-q', $file], 'zstd', $file),
            '.7z' => $this->run(['7z', 't', '-p', '-bso0', '-bsp0', $file], '7z', $file),
            default => 'not an archive Johnny can test',
        };
    }

    private function zip(string $file): ?string
    {
        $zip = new ZipArchive;
        $opened = $zip->open($file, ZipArchive::CHECKCONS | ZipArchive::RDONLY);
        if ($opened !== true) {
            return 'the zip does not open (error '.$opened.')';
        }

        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                if ($stat === false || str_ends_with((string) $stat['name'], '/')) {
                    continue;
                }
                if (($stat['encryption_method'] ?? 0) !== 0) {
                    return null; // encrypted entries need the password: the structure is fine
                }
                // Read each entry to the end and compare its checksum: libzip does not, through PHP.
                $stream = $zip->getStreamIndex($i);
                if ($stream === false) {
                    return "{$stat['name']} cannot be read";
                }
                $crc = hash_init('crc32b');
                $read = 0;
                while (! feof($stream)) {
                    $chunk = fread($stream, 1 << 20);
                    if ($chunk === false) {
                        fclose($stream);

                        return "{$stat['name']} cannot be read to the end";
                    }
                    if ($chunk === '') {
                        break;
                    }
                    hash_update($crc, $chunk);
                    $read += strlen($chunk);
                }
                fclose($stream);

                if ($read !== (int) $stat['size']) {
                    return "{$stat['name']} is cut short";
                }
                if (hexdec(hash_final($crc)) !== (int) $stat['crc']) {
                    return "{$stat['name']} is damaged (bad checksum)";
                }
            }

            return $zip->numFiles === 0 ? 'the zip is empty' : null;
        } finally {
            $zip->close();
        }
    }

    /**
     * @param  list<string>  $command
     */
    private function run(array $command, string $tool, string $file): ?string
    {
        try {
            $result = Process::timeout(6 * 3600)->run($command);
        } catch (\Throwable $e) {
            return "{$tool} could not run: ".$e->getMessage();
        }

        if ($result->successful()) {
            return null;
        }

        if ($result->exitCode() === 127) {
            return "{$tool} is not installed on the server";
        }

        // The tools name the panel's temporary copy: the message names the object already.
        $output = str_replace([$file.': ', $file], ['', 'the file'], trim($result->errorOutput() ?: $result->output()));
        $lines = array_values(array_filter(preg_split('/\R/', $output)));

        return mb_substr(implode(' ', array_slice($lines, -2)) ?: "{$tool} failed (exit code {$result->exitCode()})", 0, 500);
    }
}
