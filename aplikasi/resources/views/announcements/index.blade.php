@extends('layouts.papan-warga')
@section('title', 'Pengumuman')
@section('content')
<div class="sectionhead">
  <p class="eyebrow">Pusat informasi</p>
  <h1>Pengumuman RT</h1>
  <p class="muted">Sampaikan kabar penting lingkungan. Simpan sebagai draf sebelum diterbitkan.</p>
  <a class="button secondary" href="{{ route('announcements.preview') }}">Lihat pratinjau warga</a>
</div>
@if(session('success')) <div class="notice" role="status">{{ session('success') }}</div> @endif
@if($errors->any()) <div class="notice error" role="alert"><strong>Periksa isian:</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div> @endif
<div class="house-grid">
<section class="panel">
  <h2>{{ $editing ? 'Ubah draf' : 'Buat pengumuman' }}</h2>
  <p class="muted">Jangan cantumkan NIK, nomor pribadi, atau data keluarga.</p>
  <form method="post" action="{{ $editing ? route('announcements.update', $editing->id) : route('announcements.store') }}">
    @csrf @if($editing) @method('PUT') @endif
    <label for="title">Judul</label>
    <input id="title" name="title" maxlength="140" value="{{ is_string(old('title', $editing->title ?? '')) ? old('title', $editing->title ?? '') : '' }}" required>
    <label for="body">Isi pengumuman</label>
    <textarea id="body" name="body" rows="7" maxlength="5000" required>{{ is_string(old('body', $editing->body ?? '')) ? old('body', $editing->body ?? '') : '' }}</textarea>
    <p class="hint">Maksimal 5.000 karakter. Teks biasa, bukan HTML.</p>
    <div class="form-actions"><button type="submit">Simpan draf</button>@if($editing)<a class="button secondary" href="{{ route('announcements.index') }}">Batal</a>@endif</div>
  </form>
</section>
<section class="panel">
  <h2>Daftar pengumuman</h2>
  <p class="muted">{{ $announcements->total() }} pengumuman</p>
  <ul class="announcement-list">
  @forelse($announcements as $announcement)
    <li class="announcement-row">
      <div class="announcement-top"><span class="badge {{ $announcement->published_at ? '' : 'off' }}">{{ $announcement->published_at ? 'Terbit' : 'Draf' }}</span><small class="muted">{{ \Illuminate\Support\Carbon::parse($announcement->updated_at)->format('d/m/Y') }}</small></div>
      <h3>{{ $announcement->title }}</h3>
      <p class="message-body">{{ $announcement->body }}</p>
@if(app()->environment('local','testing'))<p><a class="button secondary" href="{{ route('info.files',['pengumuman',$announcement->id]) }}">Lampiran</a></p>@endif
      <div class="form-actions">
        @if($announcement->published_at)
          <form method="post" action="{{ route('announcements.withdraw', $announcement->id) }}">@csrf<button class="secondary" type="submit" aria-label="Tarik {{ $announcement->title }}">Tarik ke draf</button></form>
        @else
          <a class="button secondary" href="{{ route('announcements.edit', $announcement->id) }}" aria-label="Ubah {{ $announcement->title }}">Ubah</a>
          <form method="post" action="{{ route('announcements.publish', $announcement->id) }}">@csrf<button type="submit" aria-label="Terbitkan {{ $announcement->title }}">Terbitkan</button></form>
        @endif
      </div>
    </li>
  @empty <li class="empty">Belum ada pengumuman. Buat draf pertama di atas.</li>
  @endforelse
  </ul>
  <nav class="pages" aria-label="Halaman pengumuman">@if($announcements->previousPageUrl())<a href="{{ $announcements->previousPageUrl() }}">Sebelumnya</a>@endif<span>Halaman {{ $announcements->currentPage() }} dari {{ $announcements->lastPage() }}</span>@if($announcements->nextPageUrl())<a href="{{ $announcements->nextPageUrl() }}">Berikutnya</a>@endif</nav>
</section>
</div>
@endsection
