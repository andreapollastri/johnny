<?php

namespace App\Services;

use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * The two domains this server answers on: the S3 API and the panel. The root tool
 * (scripts/johnny-domains) reads them from Johnny's Caddy files, moves either to a new domain
 * and keeps its state in a JSON file the panel may read. The panel asks for the status and
 * starts a change through `sudo -n /usr/local/bin/johnny domains status|start`, as root: the
 * new domains are never arguments, they go on standard input.
 */
class JohnnyDomains
{
    public const string S3 = 's3';

    public const string PANEL = 'panel';

    /** @var array<string, mixed>|false|null */
    private array|false|null $status = null;

    /**
     * The root tool answers on this server. Otherwise (a local panel, the demo, a server whose
     * sudo rules are older than this page) the domains are set where the server was installed.
     */
    public function managed(): bool
    {
        return $this->status() !== null;
    }

    /**
     * Where the S3 API and the panel answer now and how the last change went, asked from the
     * root tool: s3{domain, managed, reason}, panel{…}, status, message, started_at,
     * finished_at, change{s3{from, to}, panel{from, to}}, log. Null when it cannot be asked.
     *
     * @return array<string, mixed>|null
     */
    public function status(): ?array
    {
        if ($this->status === null) {
            $result = $this->runResult(['status']);
            $decoded = $result->successful() ? json_decode($result->output(), true) : null;

            $this->status = is_array($decoded) ? $decoded : false;
        }

        return $this->status === false ? null : $this->status;
    }

    /**
     * What the root tool last wrote, read from its file: enough to follow a change while it
     * runs, without asking root every few seconds.
     *
     * @return array<string, mixed>
     */
    public function state(): array
    {
        $path = (string) config('services.johnny.domains.state');

        if (! is_file($path) || ! is_readable($path)) {
            return [];
        }

        $state = json_decode((string) file_get_contents($path), true);

        return is_array($state) ? $state : [];
    }

    /**
     * One of the two sites, as the root tool sees it. Johnny manages a domain when its Caddy
     * file is as the installer wrote it; `reason` says why not: missing, custom, not-installed.
     *
     * @return array{domain: string, managed: bool, reason: string}
     */
    public function site(string $which): array
    {
        $site = $this->status()[$which] ?? [];
        $site = is_array($site) ? $site : [];

        return [
            'domain' => (string) ($site['domain'] ?? ''),
            'managed' => ($site['managed'] ?? false) === true,
            'reason' => (string) ($site['reason'] ?? ''),
        ];
    }

    /**
     * Move the S3 API, the panel, or both, to a new domain: the root tool checks them at once,
     * then does the change as a unit of its own (systemd-run). What it refuses, it says in words:
     * that is the message of the exception.
     */
    public function change(?string $s3, ?string $panel): void
    {
        $request = json_encode((object) array_filter([self::S3 => $s3, self::PANEL => $panel], filled(...)), JSON_THROW_ON_ERROR);
        $result = Process::timeout(60)->input($request)->run($this->command(['start']));

        if (! $result->successful()) {
            throw new RuntimeException(trim($result->errorOutput() ?: $result->output()) ?: 'the change could not be started');
        }

        $this->status = null;
    }

    /**
     * What people paste, as a hostname: a URL, capitals, a slash or a dot at the end.
     */
    public static function clean(?string $value): string
    {
        $value = Str::lower(trim((string) $value));
        $value = (string) preg_replace('#^https?://#', '', $value);

        return rtrim(rtrim($value, '/'), '.');
    }

    /**
     * A public hostname, like storage.example.com: what Caddy can get a certificate for.
     */
    public static function valid(string $domain): bool
    {
        return strlen($domain) <= 253
            && preg_match('/^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]([a-z0-9-]{0,61}[a-z0-9])?$/D', $domain) === 1;
    }

    /**
     * Full argv: `sudo -n /usr/local/bin/johnny domains …` (JOHNNY_DOMAINS_SUDO=false calls the binary directly).
     *
     * @param  list<string>  $args
     * @return list<string>
     */
    public function command(array $args): array
    {
        $binary = (string) config('services.johnny.binary', '/usr/local/bin/johnny');
        $prefix = config('services.johnny.domains.sudo', true) ? ['sudo', '-n'] : [];

        return [...$prefix, $binary, 'domains', ...$args];
    }

    /** @param  list<string>  $args */
    private function runResult(array $args): ProcessResult
    {
        return Process::timeout(60)->run($this->command($args));
    }
}
