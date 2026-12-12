<?php

namespace App\Http\Controllers\Admin;

use App\Audit\Audit;
use App\Http\Controllers\Controller;
use App\Models\SsoProvider;
use App\Services\JohnnyDomains;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;

/**
 * Settings → Domains: the domains of the S3 API and of the panel. The panel has no roles: every
 * signed-in user is an administrator, and confirms it is them before getting here.
 */
class DomainController extends Controller
{
    /** The form field of each site. */
    private const array FIELDS = [JohnnyDomains::S3 => 's3_domain', JohnnyDomains::PANEL => 'panel_domain'];

    public function __construct(private JohnnyDomains $domains) {}

    public function show(): View
    {
        $managed = $this->domains->managed();
        $state = $this->domains->status() ?? [];
        $change = is_array($state['change'] ?? null) ? $state['change'] : [];

        return view('admin.domains', [
            'managed' => $managed,
            's3' => $this->site(JohnnyDomains::S3, (string) config('services.garage.endpoint')),
            'panel' => $this->site(JohnnyDomains::PANEL, (string) config('app.url')),
            'state' => $state,
            'running' => ($state['status'] ?? null) === 'running',
            'moved' => [
                JohnnyDomains::S3 => $this->move($change, JohnnyDomains::S3),
                JohnnyDomains::PANEL => $this->move($change, JohnnyDomains::PANEL),
            ],
            'panelUrl' => $this->panelUrl($state),
            'hasProviders' => SsoProvider::usable()->isNotEmpty(),
            'callbackPattern' => str_replace('provider-name', '{name}', route('sso.callback', ['provider' => 'provider-name'])),
        ]);
    }

    /**
     * What the page follows while a change runs. It reads the file the root tool writes: this
     * address stops answering the moment the panel moves, and `panel_url` is where it went.
     */
    public function status(): JsonResponse
    {
        $state = $this->domains->state();

        return response()->json([
            'running' => ($state['status'] ?? null) === 'running',
            'status' => $state['status'] ?? null,
            'message' => $state['message'] ?? null,
            'log' => array_values((array) ($state['log'] ?? [])),
            'panel_url' => $this->panelUrl($state),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $input = $request->validate([
            's3_domain' => ['nullable', 'string', 'max:255'],
            'panel_domain' => ['nullable', 'string', 'max:255'],
        ]);

        if (! $this->domains->managed()) {
            return redirect()->route('domains.show')->withErrors(['domains' => 'The domains are set on the server, where Johnny was installed.']);
        }

        $moves = [];
        $after = [];
        $same = null;

        foreach (self::FIELDS as $which => $field) {
            $site = $this->domains->site($which);
            $domain = JohnnyDomains::clean($input[$field] ?? null);
            $after[$which] = $site['domain'];

            if ($domain === '') {
                continue;
            }

            if (! JohnnyDomains::valid($domain)) {
                throw ValidationException::withMessages([$field => "“{$domain}” is not a domain name: use one like ".($which === JohnnyDomains::S3 ? 'storage' : 'panel').'.example.com.']);
            }

            if ($domain === $site['domain']) {
                $same ??= $field;

                continue;
            }

            if (! $site['managed']) {
                throw ValidationException::withMessages([$field => 'Johnny does not manage this domain on this server: it is set in its web server.']);
            }

            $moves[$which] = ['from' => $site['domain'], 'to' => $domain];
            $after[$which] = $domain;
        }

        if ($moves === []) {
            throw ValidationException::withMessages($same !== null
                ? [$same => 'Nothing to change: it answers on that domain already.']
                : ['s3_domain' => 'Type the new domain.']);
        }

        if ($after[JohnnyDomains::S3] === $after[JohnnyDomains::PANEL]) {
            throw ValidationException::withMessages([self::FIELDS[array_key_first($moves)] => 'The S3 API and the panel need a domain each.']);
        }

        try {
            $this->domains->change($moves[JohnnyDomains::S3]['to'] ?? null, $moves[JohnnyDomains::PANEL]['to'] ?? null);
        } catch (RuntimeException $e) {
            return redirect()->route('domains.show')->withInput()->withErrors(['domains' => 'The domains were not changed: '.rtrim($e->getMessage(), '.').'.']);
        }

        Audit::action('domains.change-started', null, $moves);

        return redirect()->route('domains.show')->with('status', 'The change has started: Johnny gets the certificate of the new domain, then switches.');
    }

    /**
     * A site as the page shows it: what the root tool says, or the address the panel is configured with.
     *
     * @return array{domain: string, managed: bool, reason: string}
     */
    private function site(string $which, string $configuredUrl): array
    {
        $site = $this->domains->site($which);

        if ($site['domain'] === '') {
            $site['domain'] = (string) parse_url($configuredUrl, PHP_URL_HOST);
        }

        return $site;
    }

    /**
     * @param  array<string, mixed>  $change
     * @return array{from: string, to: string}|null
     */
    private function move(array $change, string $which): ?array
    {
        $move = $change[$which] ?? null;

        return is_array($move) && is_string($move['from'] ?? null) && is_string($move['to'] ?? null)
            ? ['from' => $move['from'], 'to' => $move['to']]
            : null;
    }

    /**
     * This page on the domain the panel is moving to, or has just moved to.
     *
     * @param  array<string, mixed>  $state
     */
    private function panelUrl(array $state): ?string
    {
        $to = $state['change'][JohnnyDomains::PANEL]['to'] ?? null;

        if (! is_string($to) || ! JohnnyDomains::valid($to) || ! in_array($state['status'] ?? null, ['running', 'ok'], true)) {
            return null;
        }

        return "https://{$to}".route('domains.show', absolute: false);
    }
}
