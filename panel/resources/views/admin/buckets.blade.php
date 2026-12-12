@extends('layouts.settings')

@section('title', 'Buckets — '.config('app.name'))

@section('crumbs')
    <a href="{{ route('settings.show') }}">Settings</a>
    <span class="sep">/</span>
    <span>Buckets</span>
@endsection

@section('settings')
<div class="page-head">
    <div>
        <h1 class="page-title">Buckets</h1>
        <p class="page-sub">How the panel lists the buckets.</p>
    </div>
</div>

<form method="POST" action="{{ route('bucket-preferences.update') }}" class="card">
    @csrf
    @method('PUT')
    <h2>The default bucket</h2>
    <p class="card-sub"><code>default</code> is Johnny's own bucket, made at install for the applications of this server (<code>/etc/johnny/credentials/default-s3.env</code>). It is hidden from the list of buckets and the dashboard unless you show it. Shown or not, it stays protected: it cannot be deleted, made public or assigned to a user, and it still counts in the totals.</p>
    <label class="toggle-row">
        <span><strong>Show the default bucket</strong><br><span class="muted text-sm">In Buckets, on the dashboard and in Jump to….</span></span>
        <input type="hidden" name="show_default" value="0"><input type="checkbox" name="show_default" value="1" @checked($showDefault)>
    </label>
    <div class="form-actions"><button type="submit" class="btn btn-primary">Save</button></div>
</form>
@endsection
