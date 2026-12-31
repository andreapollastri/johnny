@extends('layouts.app')

@use('App\Support\Format')
@use('App\Support\KeyScopes')
@use('App\Http\Controllers\BucketSettingsController')

@section('title', $bucket.' — '.config('app.name'))

@section('crumbs')
    <a href="{{ route('buckets.index') }}">Buckets</a>
    <span class="sep">/</span>
    <span>{{ $bucket }}</span>
@endsection

@section('content')
<div class="page-head">
    <h1 class="page-title">
        {{ $bucket }}
        @if ($isProtected)
            <span class="badge badge-muted">protected</span>
        @endif
        @if ($public)
            <span class="badge badge-public" title="Anyone can read its files at {{ $public->url() }}">public</span>
        @endif
        @if ($mirrorOf)
            <span class="badge badge-mirror">mirror of {{ $mirrorOf }}</span>
        @elseif ($mirror)
            <span @class(['badge', 'badge-muted' => $removing, 'badge-warn' => ! $removing && $mirror->isFrozen(), 'badge-ok' => ! $removing && ! $mirror->isFrozen()])>{{ $removing ? 'mirror off' : ($mirror->isFrozen() ? 'mirror frozen' : 'mirrored') }}</span>
        @endif
    </h1>
</div>

@if ($mirrorOf && $removing && $isAdmin)
    @include('buckets.partials.mirror-removal', ['mirrorBucket' => $bucket])
@elseif ($isOrphan && $isAdmin)
    <div class="flash flash-info op-live" role="note">
        <span>The mirror of <strong>{{ $mirrorOf }}</strong>, a bucket that is not there any more. Its copy is kept until an admin deletes it: take what you need first.</span>
        <form method="POST" action="{{ route('mirrors.destroy', $mirrorOf) }}" class="inline-form"
              data-confirm-title="Delete {{ $bucket }}?" data-confirm-label="Delete the mirror" data-confirm-danger data-confirm-type="{{ $bucket }}"
              data-confirm="It is emptied and deleted, with its copy and all its history, in the background. {{ $mirrorOf }} is gone already: this is the only copy left here. This cannot be undone.">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn btn-danger btn-sm">Delete the mirror</button>
        </form>
    </div>
@elseif ($mirrorOf)
    <div class="flash flash-info" role="note">
        <span>A copy of <a href="{{ route('buckets.show', ['bucket' => $mirrorOf, 'tab' => 'mirror']) }}">{{ $mirrorOf }}</a> kept by Johnny: <code>current/</code> is the latest copy, <code>history/</code> the files deleted or overwritten since. Nobody can change or delete it; keys can only read it. It goes away when the mirror of {{ $mirrorOf }} is turned off, or {{ $mirrorOf }} is deleted.</span>
    </div>
@endif

@if ($emptying)
    <div class="flash flash-info op-live" role="status" data-operation="{{ $emptying->id }}" data-reload>
        <span class="spinner" aria-hidden="true"></span>
        <span><strong>{{ $bucket }} is being emptied.</strong> <span data-op="progress">{{ $emptying->progressLine() }}</span>. What is uploaded from now on stays. You can leave this page.@if ($emptying->isVisibleTo(auth()->user())) <a href="{{ route('operations.index') }}">Follow it in Operations</a>.@endif</span>
    </div>
@endif

<nav class="tabs" aria-label="Bucket">
    <a href="{{ route('buckets.show', ['bucket' => $bucket, 'tab' => 'objects']) }}" @class(['tab', 'is-active' => $tab === 'objects'])>Objects</a>
    <a href="{{ route('buckets.show', ['bucket' => $bucket, 'tab' => 'usage']) }}" @class(['tab', 'is-active' => $tab === 'usage'])>Usage</a>
    <a href="{{ route('buckets.show', ['bucket' => $bucket, 'tab' => 'keys']) }}" @class(['tab', 'is-active' => $tab === 'keys'])>Access keys</a>
    <a href="{{ route('buckets.show', ['bucket' => $bucket, 'tab' => 'connect']) }}" @class(['tab', 'is-active' => $tab === 'connect'])>Connect</a>
    @if ($isAdmin && ! $mirrorOf && ! $isProtected)
        <a href="{{ route('buckets.show', ['bucket' => $bucket, 'tab' => 'public']) }}" @class(['tab', 'is-active' => $tab === 'public'])>Public @if ($public)<span class="tab-dot" aria-label="on"></span>@endif</a>
    @endif
    @if ($isAdmin && ! $mirrorOf)
        <a href="{{ route('buckets.show', ['bucket' => $bucket, 'tab' => 'mirror']) }}" @class(['tab', 'is-active' => $tab === 'mirror'])>Mirror</a>
    @endif
    <a href="{{ route('buckets.show', ['bucket' => $bucket, 'tab' => 'settings']) }}" @class(['tab', 'is-active' => $tab === 'settings'])>Settings</a>
</nav>

@if ($tab === 'objects')
    {{-- ===== Objects ===== --}}
    @if ($objectsError)
        <div class="flash flash-err" role="alert"><span>{{ $objectsError }}</span></div>
    @else
        @php
            $breadcrumbs = [];
            $cumulative = '';
            foreach (array_filter(explode('/', $prefix), 'strlen') as $part) {
                $cumulative .= $part.'/';
                $breadcrumbs[] = ['name' => $part, 'prefix' => $cumulative];
            }
            $parentPrefix = count($breadcrumbs) >= 2 ? $breadcrumbs[count($breadcrumbs) - 2]['prefix'] : '';
            $folderUrl = fn (string $p) => route('buckets.show', array_filter(['bucket' => $bucket, 'tab' => 'objects', 'prefix' => $p]));
            $isEmpty = empty($folders) && empty($objects);
        @endphp

        <section @class(['card', 'card-flush', 'fm', 'is-readonly' => $mirrorOf]) data-fm
            data-bucket="{{ $bucket }}"
            data-prefix="{{ $prefix }}"
            data-folder-url="{{ $folderUrl($prefix) }}"
            data-chunk-url="{{ $mirrorOf ? '' : route('objects.chunk', $bucket) }}"
            data-chunk-bytes="{{ $chunkBytes }}"
            data-zip-url="{{ route('objects.zip', $bucket) }}"
            data-info-url="{{ route('objects.info', $bucket) }}"
            data-share-url="{{ route('objects.share', $bucket) }}">

            <div class="fm-bar">
                <div class="fm-path">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/></svg>
                    @if (count($breadcrumbs) === 0)
                        <span class="active">{{ $bucket }}</span>
                    @else
                        <a href="{{ $folderUrl('') }}">{{ $bucket }}</a>
                    @endif
                    @foreach ($breadcrumbs as $bc)
                        <span class="sep">/</span>
                        @if ($loop->last)
                            <span class="active">{{ $bc['name'] }}</span>
                        @else
                            <a href="{{ $folderUrl($bc['prefix']) }}">{{ $bc['name'] }}</a>
                        @endif
                    @endforeach
                </div>
                <div class="fm-tools">
                    <form method="GET" action="{{ route('buckets.show', $bucket) }}" class="inline-form" role="search">
                        <input type="hidden" name="tab" value="objects">
                        @if ($prefix)
                            <input type="hidden" name="prefix" value="{{ $prefix }}">
                        @endif
                        <input type="search" name="q" value="{{ $search }}" class="input-sm" placeholder="Names starting with…" aria-label="Show names that start with">
                    </form>
                    <button type="button" class="btn btn-sm" data-toggle="#fm-new-folder" aria-expanded="false" data-fm-write>New folder</button>
                    <form method="POST" action="{{ route('objects.zip', $bucket) }}" class="inline-form" data-start-operation>
                        @csrf
                        <input type="hidden" name="prefix" value="{{ $prefix }}">
                        <input type="hidden" name="q" value="{{ $search }}">
                        <button type="submit" class="btn btn-sm" @disabled($isEmpty) title="{{ $search !== '' ? 'Everything here that starts with “'.$search.'”' : ($prefix ? 'This folder' : 'The whole bucket') }}, subfolders included, as one ZIP. It is prepared in the background.">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                            Download ZIP
                        </button>
                    </form>
                    <button type="button" class="btn btn-sm" data-dialog-open="#fm-zip" data-fm-write>Extract ZIP</button>
                    <button type="button" class="btn btn-primary btn-sm" data-fm-upload data-fm-write>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
                        Upload
                    </button>
                    <input type="file" id="fm-files" multiple hidden aria-label="Files to upload">
                </div>
            </div>

            <form method="POST" action="{{ route('objects.folder', $bucket) }}" class="fm-new-folder" id="fm-new-folder" hidden>
                @csrf
                <input type="hidden" name="prefix" value="{{ $prefix }}">
                <label for="fm-folder-name" class="mb-0">Folder name</label>
                <input type="text" id="fm-folder-name" name="name" class="input-sm input-mono" placeholder="new-folder" required maxlength="255" pattern="[^/\\]+" title="A name without slashes">
                <button type="submit" class="btn btn-sm">Create folder</button>
            </form>

            <div class="fm-queue" id="fm-queue" hidden>
                <div class="fm-queue-head">
                    <span id="fm-queue-title">Uploading</span>
                    <a href="{{ $folderUrl($prefix) }}" class="btn btn-sm" id="fm-queue-done" hidden>Show the files</a>
                </div>
                <ul class="fm-queue-list" id="fm-queue-list"></ul>
            </div>

            <noscript>
                <form method="POST" action="{{ route('objects.store', $bucket) }}" data-fm-write enctype="multipart/form-data" class="fm-new-folder">
                    @csrf
                    <input type="hidden" name="prefix" value="{{ $prefix }}">
                    <input type="file" name="files[]" multiple required aria-label="Files to upload">
                    <button type="submit" class="btn btn-sm">Upload</button>
                </form>
            </noscript>

            @if ($isEmpty && ! $prefix && ! $isPaged && $search === '')
                <div class="empty">
                    <h3>This bucket is empty</h3>
                    <p>Drop files anywhere on this panel, use Upload, or point any S3 client at it — the Connect tab has the settings.</p>
                </div>
            @else
                <form method="POST" action="{{ route('objects.destroy-many', $bucket) }}" id="fm-bulk" data-confirm="Delete the selected items? This cannot be undone." data-confirm-title="Delete" data-confirm-label="Delete" data-confirm-danger>
                    @csrf
                    <input type="hidden" name="prefix" value="{{ $prefix }}">
                    <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th class="col-check"><input type="checkbox" data-fm-check-all aria-label="Select everything on this page"></th>
                                <th>Name</th>
                                <th class="col-num">Size</th>
                                <th class="hide-sm">Last modified</th>
                                <th class="col-actions"><span class="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @if ($prefix)
                                <tr>
                                    <td class="col-check"></td>
                                    <td colspan="4">
                                        <a href="{{ $folderUrl($parentPrefix) }}" class="fm-entry fm-folder">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 18 9 12 15 6"/></svg>
                                            Parent folder
                                        </a>
                                    </td>
                                </tr>
                            @endif
                            @foreach ($folders as $folder)
                                <tr>
                                    <td class="col-check"><input type="checkbox" class="fm-check" name="folders[]" value="{{ $folder }}" aria-label="Select folder {{ basename(rtrim($folder, '/')) }}"></td>
                                    <td colspan="4">
                                        <a href="{{ $folderUrl($folder) }}" class="fm-entry fm-folder">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/></svg>
                                            {{ basename(rtrim($folder, '/')) }}/
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                            @foreach ($objects as $obj)
                                <tr>
                                    <td class="col-check"><input type="checkbox" class="fm-check" name="keys[]" value="{{ $obj['key'] }}" aria-label="Select {{ basename($obj['key']) }}"></td>
                                    <td>
                                        <span class="fm-entry fm-file">
                                            <x-file-icon :name="$obj['key']" />
                                            <button type="button" class="fm-name" data-fm-open="{{ $obj['key'] }}" title="Details and preview">{{ basename($obj['key']) }}</button>
                                        </span>
                                    </td>
                                    <td class="muted fm-size col-num">{{ Format::bytes($obj['size']) }}</td>
                                    <td class="muted text-sm nowrap hide-sm" title="{{ $obj['last_modified'] }}">{{ Format::date($obj['last_modified']) }}</td>
                                    <td class="col-actions">
                                        <a href="{{ route('objects.download', ['bucket' => $bucket, 'key' => $obj['key']]) }}" class="btn btn-ghost btn-sm">Download</a>
                                    </td>
                                </tr>
                            @endforeach
                            @if ($isEmpty)
                                <tr><td colspan="5" class="empty-row">{{ $search !== '' ? 'No name here starts with "'.$search.'".' : 'This folder is empty.' }}</td></tr>
                            @endif
                        </tbody>
                    </table>
                    </div>

                    <div class="fm-select-bar" id="fm-select-bar" hidden>
                        <span id="fm-select-count">0 selected</span>
                        <button type="button" class="btn btn-sm" data-fm-clear>Clear</button>
                        <button type="button" class="btn btn-sm" data-fm-zip>Download ZIP</button>
                        <button type="submit" class="btn btn-danger btn-sm" data-fm-write>Delete</button>
                    </div>
                </form>

                @if ($nextToken || $isPaged)
                    <div class="pager">
                        @if ($isPaged)
                            <a href="{{ route('buckets.show', array_filter(['bucket' => $bucket, 'tab' => 'objects', 'prefix' => $prefix, 'q' => $search])) }}" class="btn btn-sm">First page</a>
                        @endif
                        @if ($nextToken)
                            <a href="{{ route('buckets.show', array_filter(['bucket' => $bucket, 'tab' => 'objects', 'prefix' => $prefix, 'q' => $search, 'token' => $nextToken])) }}" class="btn btn-sm">Next page</a>
                        @endif
                    </div>
                @endif
            @endif

            <div class="fm-drop" id="fm-drop" hidden>Drop to upload into {{ $bucket }}/{{ $prefix }}</div>
        </section>

        {{-- Details of one object: filled in by js/browser.js --}}
        <div class="scrim" id="fm-scrim" hidden></div>
        <aside class="drawer" id="fm-drawer" hidden aria-label="File details">
            <div class="drawer-head">
                <h2 class="drawer-title" data-d="name"></h2>
                <button type="button" class="icon-btn" data-drawer-close aria-label="Close">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                </button>
            </div>
            <div class="drawer-body">
                <div class="preview" data-d="preview" hidden></div>
                <dl class="kv">
                    <dt>Key</dt><dd class="mono text-sm" data-d="key"></dd>
                    <dt>Size</dt><dd data-d="size"></dd>
                    <dt>Last modified</dt><dd data-d="modified"></dd>
                    <dt>Content type</dt><dd data-d="type"></dd>
                    <dt>ETag</dt><dd class="mono text-sm" data-d="etag"></dd>
                    <dt>S3 URI</dt>
                    <dd><span class="inline-copy"><span class="mono text-sm" id="fm-uri" data-d="uri"></span> <button type="button" class="btn btn-xs" data-copy-from="#fm-uri">Copy</button></span></dd>
                </dl>
            </div>
            <div class="drawer-foot">
                <a href="#" class="btn btn-primary" data-d="download">Download</a>
                <button type="button" class="btn" data-fm-decrypt hidden>Decrypt and download</button>
                <button type="button" class="btn" data-fm-share>Share link</button>
                <button type="button" class="btn" data-fm-move data-fm-write>Rename or move</button>
                <form method="POST" action="{{ route('objects.destroy', $bucket) }}" data-fm-write class="inline-form" data-confirm="Delete this file? This cannot be undone." data-confirm-title="Delete">
                    @csrf
                    @method('DELETE')
                    <input type="hidden" name="key" data-d-key>
                    <input type="hidden" name="prefix" value="{{ $prefix }}">
                    <button type="submit" class="btn btn-danger">Delete</button>
                </form>
            </div>
        </aside>

        <dialog id="fm-zip" aria-labelledby="fm-zip-title">
            <form method="dialog" id="fm-zip-form">
                <div class="dialog-body">
                    <h2 class="dialog-title" id="fm-zip-title">Upload and extract ZIP</h2>
                    <p class="text-sm">Extract into <strong>{{ $bucket }}/{{ $prefix }}</strong> and keep the folder structure. Files with matching paths will be overwritten. The ZIP itself won’t be saved. Once it is uploaded it is extracted in the background: you can leave the page.</p>
                    <div class="field mt-3">
                        <label for="fm-archives">ZIP files</label>
                        <input type="file" id="fm-archives" accept=".zip,application/zip" multiple required>
                        <p class="field-hint">Up to {{ number_format(config('services.johnny.operations.zip_max_entries')) }} entries and {{ Format::bytes(config('services.johnny.operations.zip_max_bytes')) }} extracted per archive. No passwords.</p>
                    </div>
                </div>
                <div class="dialog-actions">
                    <button type="button" class="btn" data-dialog-close>Cancel</button>
                    <button type="submit" class="btn btn-primary">Upload and extract</button>
                </div>
            </form>
        </dialog>

        <dialog id="fm-share" aria-labelledby="fm-share-title">
            <div class="dialog-body">
                <h2 class="dialog-title" id="fm-share-title">Share <span data-share-name></span></h2>
                <p class="text-sm">A share link lets anyone download this one file, without a key, until it expires.</p>
                <div class="field mt-3">
                    <label for="fm-share-expires">The link works for</label>
                    <select id="fm-share-expires">
                        @foreach ($shareLifetimes as $seconds => $label)
                            <option value="{{ $seconds }}" @selected($seconds === 86400)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field" data-share-result hidden>
                    <label for="fm-share-url">Link</label>
                    <input type="text" id="fm-share-url" class="input-mono" data-share-url readonly>
                    <p class="field-hint" data-share-note></p>
                </div>
            </div>
            <div class="dialog-actions">
                <button type="button" class="btn" data-dialog-close>Close</button>
                <button type="button" class="btn" data-copy-from="#fm-share-url">Copy link</button>
                <button type="button" class="btn btn-primary" data-share-create>Create link</button>
            </div>
        </dialog>

        <dialog id="fm-decrypt" aria-labelledby="fm-decrypt-title">
            <form method="POST" action="{{ route('objects.decrypt', $bucket) }}" autocomplete="off">
                @csrf
                <input type="hidden" name="key">
                <div class="dialog-body">
                    <h2 class="dialog-title" id="fm-decrypt-title">Decrypt <span data-decrypt-name></span></h2>
                    <p class="text-sm">Johnny opens a copy on the server and gives it to you to download, for an hour. The password is used once and never stored.</p>
                    <div class="field mt-3">
                        <label for="fm-decrypt-format">Encrypted with</label>
                        <select id="fm-decrypt-format" name="format">
                            @foreach (\App\Decrypt\Decryptor::FORMATS as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field">
                        <label for="fm-decrypt-password">Password or passphrase</label>
                        <input type="password" id="fm-decrypt-password" name="password" required maxlength="4096" autocomplete="off">
                    </div>
                    <div data-openssl-fields>
                        <div class="form-grid">
                            <div class="field">
                                <label for="fm-decrypt-cipher">Cipher <span class="muted text-xs">(OpenSSL)</span></label>
                                <select id="fm-decrypt-cipher" name="cipher">
                                    @foreach (\App\Decrypt\Decryptor::CIPHERS as $cipher)
                                        <option value="{{ $cipher }}">{{ $cipher }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="field">
                                <label for="fm-decrypt-derivation">Key from the password</label>
                                <select id="fm-decrypt-derivation" name="derivation">
                                    @foreach (\App\Decrypt\Decryptor::DERIVATIONS as $value => $label)
                                        <option value="{{ $value }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="field">
                            <label for="fm-decrypt-iter">PBKDF2 iterations <span class="muted text-xs">(only if -iter was given)</span></label>
                            <input type="number" id="fm-decrypt-iter" name="iterations" min="1" placeholder="10000">
                        </div>
                    </div>
                </div>
                <div class="dialog-actions">
                    <button type="button" class="btn" data-dialog-close>Cancel</button>
                    <button type="submit" class="btn btn-primary">Decrypt</button>
                </div>
            </form>
        </dialog>

        <dialog id="fm-move" aria-labelledby="fm-move-title">
            <form method="POST" action="{{ route('objects.move', $bucket) }}">
                @csrf
                <input type="hidden" name="key">
                <input type="hidden" name="prefix" value="{{ $prefix }}">
                <div class="dialog-body">
                    <h2 class="dialog-title" id="fm-move-title">Rename or move</h2>
                    <div class="field">
                        <label for="fm-move-to">New path in {{ $bucket }}</label>
                        <input type="text" id="fm-move-to" name="to" class="input-mono" required maxlength="1024" autocomplete="off" spellcheck="false">
                        <p class="field-hint">Change the name, or the folders before it to move the file. Folders that do not exist are created.</p>
                    </div>
                </div>
                <div class="dialog-actions">
                    <button type="button" class="btn" data-dialog-close>Cancel</button>
                    <button type="submit" class="btn btn-primary">Save</button>
                </div>
            </form>
        </dialog>

        @push('scripts')
            <script src="{{ asset('js/browser.js') }}?v={{ filemtime(public_path('js/browser.js')) }}" defer></script>
        @endpush
    @endif

@elseif ($tab === 'keys')
    {{-- ===== Access keys ===== --}}
    @if ($newKey = session('new_key'))
        @include('partials.new-key', ['newKey' => $newKey])
    @endif

    <div class="grid-2">
        <section class="card">
            <h2>New key for this bucket</h2>
            <p class="card-sub">Credentials that work on <strong>{{ $bucket }}</strong> and nowhere else.</p>
            <form method="POST" action="{{ route('buckets.keys.store', $bucket) }}">
                @csrf
                <div class="field">
                    <label for="new_key_name">Name</label>
                    <input type="text" id="new_key_name" name="name" class="input-mono" value="{{ old('name') }}" placeholder="{{ $bucket }}-app" required maxlength="128" pattern="[a-zA-Z0-9][a-zA-Z0-9._\-]*" title="Letters, digits, dot, dash and underscore">
                </div>
                <div class="field">
                    <label for="new_key_scope">What it may do</label>
                    <select id="new_key_scope" name="scope">
                        @foreach ($scopes as $value => $scope)
                            @continue($mirrorOf && $value !== 'read')
                            <option value="{{ $value }}" @selected(old('scope', $mirrorOf ? 'read' : 'read-write') === $value)>{{ $scope['label'] }}</option>
                        @endforeach
                    </select>
                    @if ($mirrorOf)
                        <p class="field-hint">On a mirror, keys can only read.</p>
                    @endif
                </div>
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">Create key</button>
                </div>
            </form>
        </section>

        <section class="card">
            <h2>Grant access to an existing key</h2>
            <p class="card-sub">The key gets exactly this scope here, replacing what it had.</p>
            @if (count($allKeys) > 0)
                <form method="POST" action="{{ route('buckets.allow', $bucket) }}">
                    @csrf
                    <div class="field">
                        <label for="allow_key">Key</label>
                        <select id="allow_key" name="key_id" required>
                            @foreach ($allKeys as $k)
                                <option value="{{ $k['id'] }}" @selected(old('key_id') === $k['id'])>{{ $k['name'] }} — {{ $k['id'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field">
                        <label for="allow_scope">What it may do</label>
                        <select id="allow_scope" name="scope">
                            @foreach ($scopes as $value => $scope)
                                @continue($mirrorOf && $value !== 'read')
                                <option value="{{ $value }}" @selected($value === ($mirrorOf ? 'read' : 'read-write'))>{{ $scope['label'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-actions">
                        <button type="submit" class="btn">Grant access</button>
                    </div>
                </form>
            @else
                <p class="muted">There are no other keys yet. Create the first one here.
                    @if ($isAdmin) A key for all buckets is made in <a href="{{ route('keys.index') }}#create">Access keys</a>. @endif
                </p>
            @endif
        </section>
    </div>

    <section class="card card-flush">
        <div class="card-head">
            <h2>Keys with access <span class="count">{{ count($authorizedKeys) }}</span></h2>
        </div>
        @if (empty($authorizedKeys))
            <div class="empty">
                <p>No application key can use this bucket yet.</p>
            </div>
        @else
            <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Name</th>
                        <th class="hide-sm">Key ID</th>
                        <th>Access</th>
                        <th class="col-actions"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                @foreach ($authorizedKeys as $k)
                    <tr>
                        <td>
                            <a href="{{ route('keys.show', $k['id']) }}" class="cell-main key-name">{{ $k['name'] ?: '—' }}</a>
                            @if (isset($globalKeys[$k['id']]))
                                <span class="badge">All buckets</span>
                            @endif
                        </td>
                        <td class="hide-sm"><code class="text-xs">{{ $k['id'] }}</code></td>
                        <td>
                            {{ KeyScopes::describe($k['permissions']) }}
                            <span class="perm-chips">
                                @foreach (['read', 'write', 'owner'] as $perm)
                                    <span @class(['perm-chip', 'is-on' => str_contains($k['permissions'], $perm)])>{{ $perm }}</span>
                                @endforeach
                            </span>
                        </td>
                        <td class="col-actions">
                            @if (isset($globalKeys[$k['id']]))
                                <a href="{{ route('keys.show', $k['id']) }}" class="btn btn-sm">Manage</a>
                            @else
                                <form method="POST" action="{{ route('buckets.deny', $bucket) }}" class="inline-form" data-confirm="Revoke all permissions of {{ $k['name'] ?: $k['id'] }} on {{ $bucket }}?">
                                    @csrf
                                    <input type="hidden" name="key_id" value="{{ $k['id'] }}">
                                    <input type="hidden" name="read" value="1">
                                    <input type="hidden" name="write" value="1">
                                    <input type="hidden" name="owner" value="1">
                                    <button type="submit" class="btn btn-danger btn-sm">Revoke</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            </div>
        @endif
    </section>

    @include('partials.scope-legend')

    <p class="muted text-xs">The keys Johnny uses itself (panel, nightly backup and mirrors) always have access and are not listed.</p>

@elseif ($tab === 'usage')
    @include('buckets.partials.usage')

@elseif ($tab === 'settings')
    @include('buckets.partials.settings')

@elseif ($tab === 'public')
    @include('buckets.partials.public')

@elseif ($tab === 'mirror')
    @include('buckets.partials.mirror')

@else
    {{-- ===== Connect ===== --}}
    @if ($public)
    <section class="card">
        <h2>Public address</h2>
        <p class="card-sub">Anyone can read the files of this bucket over HTTPS, without a key: <code>{{ $public->url() }}&lt;path of the file&gt;</code>. Writing still needs a key.</p>
        <div class="copy-fields">
            <div class="copy-field">
                <span class="copy-label">URL</span>
                <code id="public-url">{{ $public->url() }}</code>
                <button type="button" class="btn btn-sm" data-copy-from="#public-url">Copy</button>
            </div>
        </div>
    </section>
    @endif

    <section class="card">
        <h2>Connection details</h2>
        <p class="card-sub">Johnny speaks the S3 API: any S3 client works with these three values and an access key that has permissions on this bucket.</p>
        <div class="copy-fields">
            <div class="copy-field">
                <span class="copy-label">Endpoint</span>
                <code id="connect-endpoint">{{ $endpoint }}</code>
                <button type="button" class="btn btn-sm" data-copy-from="#connect-endpoint">Copy</button>
            </div>
            <div class="copy-field">
                <span class="copy-label">Region</span>
                <code id="connect-region">{{ $region }}</code>
                <button type="button" class="btn btn-sm" data-copy-from="#connect-region">Copy</button>
            </div>
            <div class="copy-field">
                <span class="copy-label">Bucket</span>
                <code id="connect-bucket">{{ $bucket }}</code>
                <button type="button" class="btn btn-sm" data-copy-from="#connect-bucket">Copy</button>
            </div>
        </div>
        <p class="field-hint mt-2">Use path-style addressing (<code>{{ rtrim($endpoint, '/') }}/{{ $bucket }}/…</code>). Secrets are shown once, when a key is created: <a href="{{ route('keys.index') }}#create">create a key</a>, then grant it access in the Access keys tab.</p>
    </section>

    <section class="card">
        <h2>Configuration for your client</h2>
        @include('partials.connect-snippets', ['keyId' => 'YOUR_ACCESS_KEY_ID', 'secret' => 'YOUR_SECRET_ACCESS_KEY'])
    </section>
@endif
@endsection
