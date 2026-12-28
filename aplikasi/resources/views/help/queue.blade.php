@extends('layouts.papan-warga')
@section('title','Respons bantuan')
@section('content')
<div class="notice help-warning"><strong>Simulasi lokal saja.</strong> Tidak ada alarm di luar aplikasi atau petugas nyata.</div>
<div class="sectionhead"><p class="eyebrow">Respons lingkungan</p><h1>Permintaan bantuan</h1><p class="muted">Tinjau permintaan yang belum ditanggapi terlebih dahulu. Perbarui status secara berurutan sesuai tahapan latihan.</p><a class="button secondary" href="{{ route('help.queue') }}">Perbarui daftar</a></div>
@if(session('success'))<div class="notice" role="status">{{ session('success') }}</div>@endif
@if($errors->any())<div class="notice error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<div class="notice" data-queue-revision="{{ $liveRevision }}" data-queue-changed hidden role="status"><strong>Daftar berubah.</strong> <a href="{{ route('help.queue') }}">Perbarui daftar</a> untuk melihat laporan dan tindakan terbaru.</div>
<section class="panel"><h2>Daftar simulasi bantuan</h2><ul class="announcement-list">@forelse($cases as $case)<li class="announcement-row"><div class="announcement-top"><span class="badge {{ $case->status === 'pending' ? 'off' : '' }}">{{ $labels[$case->status] }}</span><small>{{ \Illuminate\Support\Carbon::parse($case->created_at)->format('d/m/Y H:i') }}</small></div><h3>#{{ $case->id }} - {{ $case->resident_name }} / {{ $categories[$case->category] }}</h3><p class="muted">Lokasi berdasarkan laporan warga / perangkat</p><p class="message-body">{{ $case->location }}</p>@if($case->incident_house_code)<p><strong>{{ $case->incident_house_verified ? 'Rumah terdaftar pelapor' : 'Nomor rumah dilaporkan (belum terverifikasi)' }}:</strong> {{ $case->incident_house_code }}</p>@endif
@include('help.coordinates',['case'=>$case])
@if($case->details)<p class="message-body">{{ $case->details }}</p>@endif
@if(isset($next[$case->status]))<form method="post" action="{{ route('help.advance',$case->id) }}">@csrf<input type="hidden" name="next" value="{{ $next[$case->status] }}"><button type="submit">Catat: {{ $labels[$next[$case->status]] }}</button></form>@endif
@if($case->status === 'pending')<form method="post" action="{{ route('help.cancel',$case->id) }}">@csrf<button type="submit" class="secondary">Batalkan laporan latihan</button></form>@endif</li>@empty<li class="empty">Belum ada simulasi bantuan.</li>@endforelse</ul>
<nav class="pages" aria-label="Halaman bantuan">@if($cases->previousPageUrl())<a href="{{ $cases->previousPageUrl() }}">Sebelumnya</a>@endif<span>Halaman {{ $cases->currentPage() }} dari {{ $cases->lastPage() }}</span>@if($cases->nextPageUrl())<a href="{{ $cases->nextPageUrl() }}">Berikutnya</a>@endif</nav></section>
@endsection
