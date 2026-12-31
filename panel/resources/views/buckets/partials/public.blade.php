{{-- The Public tab of a bucket (admins): its address, its domain and certificate, its cache. --}}
@use('App\Models\PublicBucket')
@use('App\Public\ReadyPages')

@php
    $rows = old('rules', $public?->rules ?? []);
    $rows = array_values(array_pad(array_values((array) $rows), max(3, count((array) $rows) + 1), []));
    $certs = $publicState['certificates'] ?? [];
    $ttlSelect = function (string $name, int $value, string $id) {
        $options = PublicBucket::TTLS;
        if (! isset($options[$value])) {
            $options[$value] = PublicBucket::describeTtl($value);
            ksort($options);
        }
        $html = '<select name="'.e($name).'" id="'.e($id).'">';
        foreach ($options as $seconds => $label) {
            $html .= '<option value="'.$seconds.'"'.($seconds === $value ? ' selected' : '').'>'.e($label).'</option>';
        }

        return $html.'</select>';
    };
@endphp

@if ($public && $public->status === PublicBucket::FAILED)
    <div class="flash flash-err" role="alert"><span><strong>The server is not set up.</strong> {{ $public->message }}</span></div>
@endif

@if ($public)
    <section class="card">
        <div class="card-head">
            <h2>Public <span class="badge badge-public">on</span></h2>
        </div>
        <p class="card-sub">Anyone can read the files of {{ $bucket }} over HTTPS, without a key: only reading, file by file — the list of files is never shown. Writing still needs a key.</p>
        <dl class="kv public-facts">
            <dt>Johnny's address</dt>
            <dd><a href="{{ $public->defaultUrl() }}" target="_blank" rel="noopener"><code>{{ $public->defaultUrl() }}</code></a></dd>
            @if ($public->domain)
                <dt>Own domain</dt>
                <dd>
                    <a href="https://{{ $public->domain }}/" target="_blank" rel="noopener"><code>https://{{ $public->domain }}/</code></a>
                    @php($cert = $certs[$public->domain] ?? 'pending')
                    <span @class(['badge', 'badge-ok' => $cert === 'ok', 'badge-warn' => $cert !== 'ok'])>{{ $cert === 'ok' ? 'certificate ok' : 'waiting for the certificate' }}</span>
                    @if ($cert !== 'ok')
                        <span class="cell-sub">Point an A or AAAA record of {{ $public->domain }} to this server: Caddy gets the certificate from Let's Encrypt as soon as the DNS answers, and retries on its own. Reload the page to see it.</span>
                    @endif
                </dd>
            @endif
            <dt>Cache</dt>
            <dd>{{ PublicBucket::describeTtl($public->cache_ttl) }} on the server, {{ PublicBucket::describeTtl($public->browser_ttl) }} in browsers, up to {{ number_format($public->max_size_mb) }} MB @if ($public->rules) · {{ count($public->rules) }} {{ Str::plural('rule', count($public->rules)) }} @endif</dd>
        </dl>
    </section>
@endif

<form method="POST" action="{{ route('public.update', $bucket) }}" class="card">
    @csrf
    @method('PUT')
    <h2>{{ $public ? 'Settings' : 'Make this bucket public' }}</h2>
    @unless ($public)
        <p class="card-sub">Anyone will read its files over HTTPS, without a key — for a website, images, downloads. It is served at <code>{{ rtrim((string) config('services.garage.endpoint'), '/') }}/_public/{{ $bucket }}/</code>, and on a domain of its own if you give one, through a cache on this server.</p>
    @endunless

    <div class="form-grid">
        <div class="field">
            <label for="public-domain">Own domain <span class="muted text-sm">— optional</span></label>
            <input type="text" id="public-domain" name="domain" class="input-mono" value="{{ old('domain', $public?->domain) }}" placeholder="cdn.example.com" maxlength="253" spellcheck="false" autocomplete="off">
            <p class="field-hint">A domain or subdomain whose DNS points to this server. Caddy gets its HTTPS certificate. Empty: Johnny's address only.</p>
            @error('domain') <p class="field-error">{{ $message }}</p> @enderror
        </div>
        <div class="field">
            <label for="public-index">Index document</label>
            <input type="text" id="public-index" name="index_document" class="input-mono" value="{{ old('index_document', $public?->index_document ?? 'index.html') }}" maxlength="200" required>
            <p class="field-hint">Served for a folder: <code>/docs/</code> is <code>/docs/index.html</code>. For a static website.</p>
        </div>
        <div class="field">
            <label for="public-error">Error document <span class="muted text-sm">— optional</span></label>
            <input type="text" id="public-error" name="error_document" class="input-mono" value="{{ old('error_document', $public?->error_document) }}" maxlength="200" placeholder="404.html">
            <p class="field-hint">Served, with the status 404, for what is not there.</p>
            @error('error_document') <p class="field-error">{{ $message }}</p> @enderror
        </div>
    </div>

    @php($theme = old('pages.theme', $readyPages['theme']))
    <h3 class="mt-3">Ready-made pages</h3>
    <p class="field-hint">For a bucket that is not a website: two small pages, with no name and no brand, that Johnny writes in it. They load nothing from anywhere, and a page of yours is never replaced.</p>
    @error('pages') <p class="field-error">{{ $message }}</p> @enderror
    <div class="ready-pages" data-ready-pages>
        @foreach ([
            ReadyPages::INDEX => ['A first page', $public?->index_document ?? 'index.html', 'At the address of the bucket: the list of files is never shown, and this says so.'],
            ReadyPages::ERROR => ['A 404 page', $public?->error_document ?? ReadyPages::ERROR_DOCUMENT, 'For links to files that are not there.'],
        ] as $page => [$label, $document, $hint])
            @php($own = $readyPages[$page] === ReadyPages::OWN)
            <div @class(['ready-page', 'is-own' => $own])>
                <div class="ready-page-frame">
                    <iframe srcdoc="{{ app(ReadyPages::class)->html($page, $theme) }}" title="{{ $label }}, a preview" sandbox="allow-scripts" loading="lazy" tabindex="-1"></iframe>
                </div>
                <div class="ready-page-text">
                    <input type="hidden" name="pages[{{ $page }}]" value="0" @disabled($own)>
                    <label class="check"><input type="checkbox" name="pages[{{ $page }}]" value="1" @checked(! $own && old("pages.{$page}", $readyPages[$page] === ReadyPages::READY)) @disabled($own)> {{ $label }}</label>
                    <p class="field-hint">
                        @if ($own)
                            <code>{{ $document }}</code> is a file of yours: it stays. Delete or rename it to use this page.
                        @else
                            {{ $hint }}
                        @endif
                        <a href="{{ route('public.preview', ['page' => $page, 'theme' => $theme]) }}" target="_blank" rel="noopener" data-ready-link>See it</a>
                    </p>
                </div>
            </div>
        @endforeach
    </div>
    <div class="form-grid">
        <div class="field">
            <label for="public-theme">Their look</label>
            <select id="public-theme" name="pages[theme]" data-ready-theme>
                @foreach (ReadyPages::THEMES as $value => $label)
                    <option value="{{ $value }}" @selected($value === $theme)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
    </div>

    <h3 class="mt-3">Cache</h3>
    <p class="field-hint">A file read once is kept on this server and served from there, without asking Garage again, for as long as the rule says. Browsers keep it as long as their time says. After changing files, purge the cache below.</p>
    <div class="form-grid">
        <div class="field">
            <label for="public-cache">On the server</label>
            {!! $ttlSelect('cache_ttl', (int) old('cache_ttl', $public?->cache_ttl ?? 3600), 'public-cache') !!}
        </div>
        <div class="field">
            <label for="public-browser">In browsers</label>
            {!! $ttlSelect('browser_ttl', (int) old('browser_ttl', $public?->browser_ttl ?? 300), 'public-browser') !!}
        </div>
        <div class="field">
            <label for="public-size">Largest cache</label>
            <div class="input-group"><input type="number" id="public-size" name="max_size_mb" value="{{ old('max_size_mb', $public?->max_size_mb ?? 1024) }}" min="16" max="1048576" required><span class="input-suffix">MB</span></div>
            <p class="field-hint">The least used files go first when it is full.</p>
        </div>
    </div>

    <h3 class="mt-2">Rules for some files</h3>
    <p class="field-hint">Override the times above for a folder or a kind of file: <code>assets/</code> a year, <code>html</code> 5 minutes. A folder wins over an extension.</p>
    <div class="table-wrap">
    <table class="mirror-rules">
        <thead><tr><th>For</th><th>Folder or extension</th><th>On the server</th><th>In browsers</th></tr></thead>
        <tbody>
        @foreach ($rows as $i => $row)
            <tr>
                <td>
                    <select name="rules[{{ $i }}][match]" aria-label="Kind of rule {{ $i + 1 }}">
                        <option value="prefix" @selected(($row['match'] ?? 'prefix') === 'prefix')>Folder</option>
                        <option value="extension" @selected(($row['match'] ?? '') === 'extension')>Extension</option>
                    </select>
                </td>
                <td><input type="text" name="rules[{{ $i }}][value]" class="input-mono" value="{{ $row['value'] ?? '' }}" placeholder="{{ $i === 0 ? 'assets/ or html' : '' }}" aria-label="Folder or extension {{ $i + 1 }}"></td>
                <td>{!! $ttlSelect("rules[{$i}][cache_ttl]", (int) ($row['cache_ttl'] ?? 86400), "rule-cache-{$i}") !!}</td>
                <td>{!! $ttlSelect("rules[{$i}][browser_ttl]", (int) ($row['browser_ttl'] ?? 3600), "rule-browser-{$i}") !!}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>
    @if ($errors->has('rules.*'))
        <p class="field-error">{{ collect($errors->get('rules.*'))->flatten()->first() }}</p>
    @endif

    <div class="form-actions">
        <button type="submit" class="btn btn-primary">{{ $public ? 'Save' : 'Make it public' }}</button>
    </div>
</form>

@if ($public)
    <form method="POST" action="{{ route('public.purge', $bucket) }}" class="card">
        @csrf
        <h2>Purge the cache</h2>
        <p class="card-sub">After files change, so the new ones are served at once. Browsers keep what they have until their own time is up.</p>
        <div class="field">
            <label for="purge-paths">Paths <span class="muted text-sm">— one per line; empty for everything</span></label>
            <textarea id="purge-paths" name="paths" rows="3" class="input-mono" placeholder="/index.html&#10;/assets/"></textarea>
            <p class="field-hint">A path ending in <code>/</code> purges everything under it.</p>
        </div>
        <div class="form-actions">
            <button type="submit" class="btn">Purge</button>
        </div>
    </form>

    <section class="card danger-zone">
        <h2>Danger zone</h2>
        <form method="POST" action="{{ route('public.destroy', $bucket) }}" class="danger-row"
              data-confirm-title="Make {{ $bucket }} private?" data-confirm-label="Make it private" data-confirm-danger data-confirm-type="{{ $bucket }}"
              data-confirm="Its files stop answering at {{ $public->url() }}{{ $public->domain ? ' and at '.$public->defaultUrl() : '' }}, and its cache is deleted. Links to them break. The files stay in the bucket.">
            @csrf
            @method('DELETE')
            <div>
                <h3>Make it private</h3>
                <p>The public address{{ $public->domain ? 'es stop' : ' stops' }} answering and the cache is deleted; the files stay.</p>
            </div>
            <button type="submit" class="btn btn-danger">Make private</button>
        </form>
    </section>
@endif
