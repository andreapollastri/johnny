@extends('layouts.app')

@use('App\Support\Format')
@use('App\Models\DecryptedFile')

@section('title', 'Decrypt '.basename($file->key).' — '.config('app.name'))

@section('crumbs')
    <a href="{{ route('buckets.index') }}">Buckets</a>
    <span class="sep">/</span>
    <a href="{{ route('buckets.show', $file->bucket) }}">{{ $file->bucket }}</a>
    <span class="sep">/</span>
    <span>Decrypt</span>
@endsection

@section('content')
<div class="page-head">
    <div>
        <h1 class="page-title">{{ basename($file->key) }}</h1>
        <p class="page-sub mono text-sm">{{ $file->bucket }}/{{ $file->key }}</p>
    </div>
</div>

<section class="card" data-decrypt-status="{{ route('decrypted.show', $file) }}" data-status="{{ $file->status }}">
    @if ($file->status === DecryptedFile::RUNNING)
        <h2>Decrypting…</h2>
        <p class="card-sub">Johnny is downloading the file to the server and opening it. This page updates by itself; a large file takes a while.</p>
        <span class="progress is-indeterminate" role="progressbar" aria-label="Decrypting"><span class="progress-fill"></span></span>
    @elseif ($file->isReady())
        <h2>Ready</h2>
        <p class="card-sub"><strong>{{ $file->name }}</strong>, {{ Format::bytes((int) $file->size) }}. The copy is deleted from the server {{ $file->expires_at->diffForHumans() }}, or now if you delete it.</p>
        <div class="form-row">
            <a href="{{ route('decrypted.download', $file) }}" class="btn btn-primary">Download {{ $file->name }}</a>
            <form method="POST" action="{{ route('decrypted.destroy', $file) }}" class="inline-form">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn">Delete the copy now</button>
            </form>
        </div>
    @elseif ($file->status === DecryptedFile::FAILED)
        <h2>It did not open</h2>
        <p class="text-danger">{{ $file->message }}</p>
        <p class="card-sub">Nothing was kept. Go back to the file and try again with another password or format.</p>
        <a href="{{ route('buckets.show', ['bucket' => $file->bucket, 'tab' => 'objects', 'prefix' => str_contains($file->key, '/') ? dirname($file->key).'/' : null]) }}" class="btn">Back to the files</a>
    @else
        <h2>Expired</h2>
        <p class="card-sub">The decrypted copy was deleted from the server. Decrypt the file again to download it.</p>
        <a href="{{ route('buckets.show', $file->bucket) }}" class="btn">Back to the files</a>
    @endif
</section>
@endsection

@push('scripts')
<script>
// While it runs, look every two seconds and reload when it is done.
(function () {
    var box = document.querySelector('[data-decrypt-status]');
    if (!box || box.getAttribute('data-status') !== 'running') return;
    var timer = setInterval(function () {
        fetch(box.getAttribute('data-decrypt-status'), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
            .then(function (response) { return response.json(); })
            .then(function (data) {
                if (data.status !== 'running') { clearInterval(timer); location.reload(); }
            })
            .catch(function () {});
    }, 2000);
})();
</script>
@endpush
