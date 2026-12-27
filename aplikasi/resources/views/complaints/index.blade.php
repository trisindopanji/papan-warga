@extends('complaints.resident-layout')
@section('title','Aduan saya')
@section('content')
<div class="sectionhead"><p class="eyebrow">Suara warga</p><h1>Aduan &amp; saran</h1><p class="muted">Laporkan persoalan lingkungan non-darurat, lalu pantau tanggapan dari pengurus. Aduan privat, hanya Anda dan pengurus yang memiliki akses.</p></div>
<div class="notice help-warning"><strong>Bukan jalur darurat.</strong> Dalam keadaan darurat nyata, hubungi layanan darurat setempat langsung.</div>
@if(session('success'))<div class="notice" role="status">{{ session('success') }}</div>@endif
@if($errors->any())<div class="notice error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<div class="house-grid"><section class="panel"><h2>Buat aduan</h2><form method="post" action="{{ route('complaints.store') }}">@csrf<input type="hidden" name="submission_key" value="{{ $key }}">
<label for="category">Kategori</label><select id="category" name="category" required>@foreach($categories as $id=>$label)<option value="{{ $id }}" @selected(old('category')===$id)>{{ $label }}</option>@endforeach</select>
<label for="title">Judul aduan</label><input id="title" name="title" maxlength="140" value="{{ is_string(old('title')) ? old('title') : '' }}" required>
<label for="description">Ceritakan masalahnya</label><textarea id="description" name="description" rows="6" maxlength="3000" required>{{ is_string(old('description')) ? old('description') : '' }}</textarea>
<p class="hint">Sebutkan lokasi bila relevan. Hindari NIK, kontak, atau informasi pribadi pihak lain.</p><button type="submit">Kirim aduan</button></form></section>
<section class="panel"><h2>Aduan saya</h2><ul class="announcement-list">@forelse($complaints as $complaint)<li class="announcement-row"><div class="announcement-top"><span class="badge">{{ $statuses[$complaint->status] }}</span><small>{{ $categories[$complaint->category] }}</small></div><h3>{{ $complaint->title }}</h3><a class="edit-link" href="{{ route('complaints.show',$complaint->id) }}">Lihat aduan</a></li>@empty<li class="empty">Belum ada aduan.</li>@endforelse</ul>
<nav class="pages" aria-label="Halaman aduan">@if($complaints->previousPageUrl())<a href="{{ $complaints->previousPageUrl() }}">Sebelumnya</a>@endif<span>Halaman {{ $complaints->currentPage() }} dari {{ $complaints->lastPage() }}</span>@if($complaints->nextPageUrl())<a href="{{ $complaints->nextPageUrl() }}">Berikutnya</a>@endif</nav></section></div>
@endsection
