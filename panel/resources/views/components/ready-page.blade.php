{{--
    The two pages a public bucket can have without writing any: App\Public\ReadyPages puts them in the
    bucket as they come out of here. One file each, nothing loaded from anywhere, no name and no brand.
    data-theme on <html> is auto (as the device), light or dark.
    A component and not a layout: it is also rendered inside a page of the panel, as a preview, and the
    sections of the two would mix.
--}}
@props(['theme', 'title', 'style'])
@php
    $dark = '--bg: #15171c; --ink: #f4f1ea; --soft: #a5a29a; --ground: #ffffff14; --paper: #f4f1ea; --lines: #c9c4b8; --metal: #7d7a74; --moth: #d9d4c7; color-scheme: dark;';
@endphp
<!doctype html>
<html lang="en" data-theme="{{ $theme }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>{{ $title }}</title>
<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Cpath d='M6 11C6-1 26-1 26 11' fill='none' stroke='%23999' stroke-width='2.5'/%3E%3Cpath d='M4 11h24l-3 18H7z' fill='%23ffb545'/%3E%3Ccircle cx='12.5' cy='19' r='1.8'/%3E%3Ccircle cx='19.5' cy='19' r='1.8'/%3E%3C/svg%3E">
<style>
:root { --bg: #faf7f0; --ink: #26231d; --soft: #6d685e; --ground: #26231d14; --paper: #fff; --lines: #d8d1c2; --metal: #a39c8e; --moth: #8d8474; --pail: #ffb545; --shade: #f09a24; --rim: #ffd38c; --inside: #7a4a10; --face: #3a2508; color-scheme: light; }
:root[data-theme="dark"] { {!! $dark !!} }
@media (prefers-color-scheme: dark) { :root[data-theme="auto"] { {!! $dark !!} } }
* { box-sizing: border-box; }
body { display: grid; place-items: center; min-height: 100vh; min-height: 100svh; margin: 0; padding: 2rem 1.25rem; font: 1.0625rem/1.6 ui-rounded, "SF Pro Rounded", system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; color: var(--ink); background: var(--bg); }
main { width: min(100%, 30rem); text-align: center; }
svg { display: block; width: min(100%, 20rem); margin: 0 auto 1.25rem; overflow: visible; }
h1 { margin: 0; font-size: clamp(1.7rem, 7vw, 2.4rem); font-weight: 700; line-height: 1.15; letter-spacing: -.025em; text-wrap: balance; }
p { margin: .75rem auto 0; max-width: 34ch; color: var(--soft); text-wrap: balance; overflow-wrap: anywhere; }
b { color: var(--ink); font-weight: 600; }
.eye { transform-box: fill-box; transform-origin: center; animation: blink 5s infinite; }
@keyframes blink { 0%, 94%, 100% { transform: none; } 97% { transform: scaleY(.1); } }
{{ $style }}
@media (prefers-reduced-motion: reduce) { *, *::before, *::after { animation: none !important; } }
</style>
</head>
<body>
<main>
{{ $slot }}
</main>
</body>
</html>
