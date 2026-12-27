<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="theme-color" content="#173e31">
<title>@yield('title') | Papan Warga</title>
<link rel="stylesheet" href="{{ asset('papan-warga.css') }}">

@include('partials.pwa-head')
</head>
<body class="app-body">
<a class="skip" href="#main-content">Lewati ke konten</a>
<header class="top"><div class="shell bar">
<a class="brand" href="{{ route('dashboard') }}"><img src="{{ asset('logo-papan-warga.svg') }}" alt=""><div><strong>Papan Warga</strong><small>RUANG PENGURUS</small></div></a>
<nav class="nav" aria-label="Navigasi utama"><a href="{{ route('dashboard') }}" @if(request()->routeIs('dashboard')) aria-current="page" @endif>Beranda</a>@if(\App\Support\StaffAccess::allows(auth()->user(), 'registry'))
<a href="{{ route('houses.index') }}" @if(request()->routeIs('houses.*')) aria-current="page" @endif>Rumah</a>@endif
@if(\App\Support\StaffAccess::allows(auth()->user(), 'communication'))
<a href="{{ route('announcements.index') }}" @if(request()->routeIs('announcements.*')) aria-current="page" @endif>Pengumuman</a>@endif</nav>
<div class="actions"><form method="post" action="{{ route('logout') }}">@csrf <button type="submit" class="secondary">Keluar</button></form></div>
</div></header>
<main id="main-content" class="shell content">
@if(app()->environment('local','testing') && \App\Support\StaffAccess::allows(auth()->user(), 'emergency'))

<section class="live-alert" data-help-live="admin" data-ticket-url="{{ route('help.stream-ticket', [], false) }}" data-url="{{ route('help.admin-live', [], false) }}" aria-label="Notifikasi latihan bantuan">
<div><strong>Notifikasi bantuan (simulasi)</strong><p data-live-message role="status" aria-live="polite">Memeriksa laporan...</p><p data-live-connection class="hint">Pembaruan saat halaman terbuka.</p></div><a class="button secondary" href="{{ route('help.queue') }}">Respons bantuan</a>
</section>
<script defer src="{{ asset('help-live.js') }}"></script><script defer src="{{ asset('help-stream-client.js') }}"></script>
@endif
@yield('content')</main>
<footer class="shell foot">Papan Warga · Fondasi pengembangan lokal</footer>
<nav class="mobile-nav" aria-label="Navigasi mobile">
<a href="{{ route('dashboard') }}" @if(request()->routeIs('dashboard')) aria-current="page" @endif><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 11 12 3l9 8v9H3zM9 20v-6h6v6"/></svg>Beranda</a>
@if(\App\Support\StaffAccess::allows(auth()->user(), 'registry'))
<a href="{{ route('houses.index') }}" @if(request()->routeIs('houses.*')) aria-current="page" @endif><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 11 9 5l6 6v9H3zM15 8l3-3 3 3v12h-6M7 20v-5h4v5"/></svg>Rumah</a>@endif
@if(\App\Support\StaffAccess::allows(auth()->user(), 'communication'))
<a href="{{ route('announcements.index') }}" @if(request()->routeIs('announcements.*')) aria-current="page" @endif><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true"><path d="M4 5h16v14H4zM7 9h10M7 12h10M7 15h6"/></svg>Pengumuman</a>@endif
@if(\App\Support\StaffAccess::allows(auth()->user(), 'finance') && !\App\Support\StaffAccess::allows(auth()->user(), 'registry') && app()->environment('local','testing'))
<a href="{{ route('dues.admin') }}" @if(request()->routeIs('dues.*')) aria-current="page" @endif><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M5 3h14v18l-3-2-4 2-4-2-3 2zM8 8h8M8 12h8"/></svg>Iuran</a>
<a href="{{ route('cash.index') }}" @if(request()->routeIs('cash.*')) aria-current="page" @endif><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M3 6h18v14H3zM3 10h18M15 15h3"/></svg>Kas</a>
@endif
@if(\App\Support\StaffAccess::allows(auth()->user(), 'emergency') && !\App\Support\StaffAccess::allows(auth()->user(), 'registry') && app()->environment('local','testing'))
<a href="{{ route('help.queue') }}" @if(request()->routeIs('help.queue')) aria-current="page" @endif><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M12 3 2 21h20zM12 9v5M12 17v1"/></svg>Bantuan</a>
@endif
</nav></body></html>
