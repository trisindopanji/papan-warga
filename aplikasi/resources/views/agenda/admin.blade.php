@extends('layouts.papan-warga')
@section('title','Agenda RT')
@section('content')
<div class="sectionhead"><p class="eyebrow">Pusat informasi</p><h1>Agenda kegiatan RT</h1><p class="muted">Jadwalkan kerja bakti, rapat dan kegiatan warga. Waktu dalam WIB untuk demo lingkungan ini.</p></div>
@if(session('success'))<div class="notice" role="status">{{ session('success') }}</div>@endif
@if($errors->any())<div class="notice error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<div class="house-grid"><section class="panel"><h2>{{ $editing?'Ubah draf':'Buat agenda' }}</h2>
<form method="post" action="{{ $editing?route('agenda.update',$editing->id):route('agenda.store') }}">@csrf @if($editing) @method('PUT') @endif
<label for="title">Nama kegiatan</label><input id="title" name="title" maxlength="140" value="{{ is_string(old('title',$editing->title??''))?old('title',$editing->title??''):'' }}" required>
<label for="event_date">Tanggal kegiatan</label><input type="date" id="event_date" name="event_date" value="{{ is_string(old('event_date',$editing->event_date??''))?old('event_date',$editing->event_date??''):'' }}" required>
<label for="start_time">Mulai (WIB)</label><input type="time" id="start_time" name="start_time" value="{{ is_string(old('start_time',substr($editing->start_time??'',0,5)))?old('start_time',substr($editing->start_time??'',0,5)):'' }}" required>
<label for="end_time">Selesai (opsional, WIB)</label><input type="time" id="end_time" name="end_time" value="{{ is_string(old('end_time',substr($editing->end_time??'',0,5)))?old('end_time',substr($editing->end_time??'',0,5)):'' }}">
<label for="location">Tempat</label><input id="location" name="location" maxlength="160" value="{{ is_string(old('location',$editing->location??''))?old('location',$editing->location??''):'' }}" required>
<label for="description">Keterangan</label><textarea id="description" name="description" maxlength="2000" rows="4" required>{{ is_string(old('description',$editing->description??''))?old('description',$editing->description??''):'' }}</textarea>
<div class="form-actions"><button type="submit">Simpan draf</button>@if($editing)<a class="button secondary" href="{{ route('agenda.admin') }}">Batal</a>@endif</div></form></section>
<section class="panel"><h2>Daftar kegiatan</h2><ul class="announcement-list">@forelse($events as $event)<li class="announcement-row"><div class="announcement-top"><span class="badge {{ $event->status==='published'?'':'off' }}">{{ $statuses[$event->status] }}</span><small>{{ \Illuminate\Support\Carbon::parse($event->event_date)->format('d/m/Y') }}</small></div><h3>{{ $event->title }}</h3><p>{{ substr($event->start_time,0,5) }}{{ $event->end_time?' - '.substr($event->end_time,0,5):'' }} WIB · {{ $event->location }}</p><p class="message-body">{{ $event->description }}</p>@if(app()->environment('local','testing'))<p><a class="button secondary" href="{{ route('info.files',['agenda',$event->id]) }}">Lampiran</a></p>@endif
@if($event->status==='draft')<div class="form-actions"><a class="button secondary" href="{{ route('agenda.edit',$event->id) }}">Ubah</a><form method="post" action="{{ route('agenda.publish',$event->id) }}">@csrf<button type="submit">Terbitkan</button></form></div>
@elseif($event->status==='published')<form method="post" action="{{ route('agenda.cancel',$event->id) }}">@csrf<label for="reason-{{ $event->id }}">Alasan jika dibatalkan (terlihat warga)</label><input id="reason-{{ $event->id }}" name="cancel_reason" maxlength="500" required><button class="secondary" type="submit">Batalkan agenda</button></form>
@else<p class="notice">Dibatalkan: {{ $event->cancel_reason }}</p>@endif</li>@empty<li class="empty">Belum ada agenda kegiatan.</li>@endforelse</ul>
<nav class="pages" aria-label="Halaman agenda">@if($events->previousPageUrl())<a href="{{ $events->previousPageUrl() }}">Sebelumnya</a>@endif<span>Halaman {{ $events->currentPage() }} dari {{ $events->lastPage() }}</span>@if($events->nextPageUrl())<a href="{{ $events->nextPageUrl() }}">Berikutnya</a>@endif</nav></section></div>
@endsection
