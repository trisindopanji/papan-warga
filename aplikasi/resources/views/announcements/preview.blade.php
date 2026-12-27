@extends('layouts.papan-warga')
@section('title', 'Pratinjau warga')
@section('content')
<section class="hero community-hero"><div>
  <p class="eyebrow">{{ $community->name ?? 'Lingkungan' }}</p>
  <h1>Kabar warga</h1><div class="stroke"></div>
  <p>Informasi lingkungan, untuk hidup bertetangga yang lebih baik.</p>
</div><div class="preview-mark">Pratinjau pengurus<br><small>Simulasi tampilan bagi akun warga aktif.</small></div></section>
<section class="announcement-feed">
  <div class="sectionhead"><h2>Pengumuman terbaru</h2><p class="muted">Hanya pengumuman yang sudah diterbitkan ditampilkan.</p></div>
  @forelse($announcements as $announcement)
  <article class="panel">
    <div class="announcement-top"><span class="badge">Informasi RT</span><small class="muted">{{ \Illuminate\Support\Carbon::parse($announcement->published_at)->format('d/m/Y') }}</small></div>
    <h2>{{ $announcement->title }}</h2><p class="message-body">{{ $announcement->body }}</p>
  </article>
  @empty <div class="panel"><h3>Belum ada kabar terbaru</h3><p class="muted">Pengumuman yang diterbitkan pengurus akan muncul di sini.</p></div>
  @endforelse
  <nav class="pages" aria-label="Halaman kabar warga">@if($announcements->previousPageUrl())<a href="{{ $announcements->previousPageUrl() }}">Sebelumnya</a>@endif<span>Halaman {{ $announcements->currentPage() }} dari {{ $announcements->lastPage() }}</span>@if($announcements->nextPageUrl())<a href="{{ $announcements->nextPageUrl() }}">Berikutnya</a>@endif</nav>
</section>
<a class="button secondary" href="{{ route('announcements.index') }}">Kembali ke pengumuman</a>
@endsection
