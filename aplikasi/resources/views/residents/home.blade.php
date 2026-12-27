<!doctype html><html lang="id">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="theme-color" content="#173e31"><title>Beranda warga | Papan Warga</title><link rel="stylesheet" href="{{ asset('papan-warga.css') }}">
@include('partials.pwa-head')
</head>
<body><a class="skip" href="#main-content">Lewati ke konten</a><header class="top"><div class="shell bar"><a class="brand" href="{{ route('resident.home') }}"><img src="{{ asset('logo-papan-warga.svg') }}" alt=""><div><strong>Papan Warga</strong><small>RUANG WARGA</small></div></a><div class="actions"><form method="post" action="{{ route('logout') }}">@csrf<button class="secondary" type="submit">Keluar</button></form></div></div></header>
<main id="main-content" class="shell content"><section class="hero community-hero"><div><p class="eyebrow">{{ $community->name }}</p><h1>Halo, {{ auth()->user()->name }}</h1><div class="stroke"></div><p>Temukan kabar terbaru lingkungan Anda.</p>
@if($community->rt_number || $community->rw_number || $community->village || $community->district || $community->city || $community->province)
<p class="muted">{{ implode(' · ', array_filter([$community->rt_number ? 'RT '.$community->rt_number : null, $community->rw_number ? 'RW '.$community->rw_number : null, $community->village, $community->district, $community->city, $community->province])) }}</p>
@endif
@if($community->contact_visible && $community->office_contact)
<p class="hint">Kontak administrasi RT: {{ $community->office_contact }}</p>
@endif</div><div class="preview-mark">Akun terverifikasi<br><small>Selamat datang di ruang warga.</small></div></section>
@if(app()->environment('local','testing'))<section class="panel emergency-card"><div><p class="eyebrow">Simulasi lokal</p><h2>Bantuan darurat</h2><p>Ajukan latihan bantuan &amp; pantau status respons. Tidak menghubungi petugas sungguhan.</p></div><a class="button emergency-button" href="{{ route('help.index') }}">Minta bantuan (simulasi)</a></section>@endif
@if(app()->environment('local','testing'))
<section class="live-alert resident-live" data-help-live="resident" data-ticket-url="{{ route('help.stream-ticket', [], false) }}" data-url="{{ route('help.resident-live', [], false) }}" aria-label="Status bantuan saya"><div><strong>Status bantuan saya</strong><p data-live-message role="status" aria-live="polite">Memeriksa status...</p><p data-live-connection class="hint">Pembaruan saat halaman terbuka.</p></div><a class="button secondary" data-live-link href="{{ route('help.index') }}">Buka riwayat</a></section>
<script defer src="{{ asset('help-live.js') }}"></script><script defer src="{{ asset('help-stream-client.js') }}"></script>
@endif
@include('partials.help-push')
@if(app()->environment('local','testing'))<section class="panel residence-card"><h2>CCTV latihan</h2><p>Hanya kamera dengan izin sementara. Belum ada video nyata.</p><a class="button secondary" href="{{ route('cctv.list') }}">Lihat kamera saya</a></section>@endif
@include('partials.free-notice')
<section class="panel residence-card"><h2>Rumah saya</h2>@if($residence)<p><strong>Rumah {{ $residence->house_code }}</strong> · Keluarga {{ $residence->family_code }}</p><p class="hint">Tautan terverifikasi pengurus. Data pribadi anggota lain tidak ditampilkan.</p>@else<p class="muted">Belum ada tautan rumah aktif. Hubungi pengurus untuk verifikasi keluarga.</p>@endif</section>
<section class="panel residence-card"><h2>Aduan &amp; saran</h2><p class="muted">Sampaikan masalah lingkungan atau saran dan pantau tanggapan pengurus secara privat.</p><a class="button secondary" href="{{ route('complaints.index') }}">Buka aduan saya</a></section>
<section class="panel residence-card"><h2>Agenda lingkungan</h2><p class="muted">Lihat jadwal kegiatan RT mendatang dan riwayat kegiatan.</p><a class="button secondary" href="{{ route('agenda.resident') }}">Lihat agenda</a></section>
@if(app()->environment('local','testing'))<section class="panel residence-card"><p class="eyebrow">Simulasi keuangan</p><h2>Iuran rumah saya</h2><p class="muted">Lihat tagihan contoh dan riwayat pembayaran sesuai rumah terverifikasi.</p><a class="button secondary" href="{{ route('dues.resident') }}">Lihat iuran</a></section>@endif
<section class="announcement-feed"><h2>Pengumuman terbaru</h2>@forelse($announcements as $announcement)<article class="panel"><div class="announcement-top"><span class="badge">Informasi RT</span><small class="muted">{{ \Illuminate\Support\Carbon::parse($announcement->published_at)->format('d/m/Y') }}</small></div><h2>{{ $announcement->title }}</h2><p class="message-body">{{ $announcement->body }}</p></article>@empty<div class="panel"><h3>Belum ada pengumuman</h3><p class="muted">Informasi yang diterbitkan pengurus akan tampil di sini.</p></div>@endforelse
<nav class="pages" aria-label="Halaman kabar warga">@if($announcements->previousPageUrl())<a href="{{ $announcements->previousPageUrl() }}">Sebelumnya</a>@endif<span>Halaman {{ $announcements->currentPage() }} dari {{ $announcements->lastPage() }}</span>@if($announcements->nextPageUrl())<a href="{{ $announcements->nextPageUrl() }}">Berikutnya</a>@endif</nav></section>
<p class="muted">Layanan warga lain masih dalam pengembangan.</p></main><footer class="shell foot">Papan Warga - pengembangan lokal</footer></body></html>
