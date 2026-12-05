{{-- What the last action did (session "status") and the first thing that went wrong. --}}
@if (session('status') || session('success'))
    <div class="flash flash-ok" role="status">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
        <span>{{ session('status') ?? session('success') }}</span>
    </div>
@endif
@if (session('error'))
    <div class="flash flash-err" role="alert"><span>{{ session('error') }}</span></div>
@endif
@if ($errors->any())
    <div class="flash flash-err" role="alert">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
        <span>{{ $errors->first() }}</span>
    </div>
@endif
