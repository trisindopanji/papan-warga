@extends('help.layout')
@section('title','Status bantuan')
@section('content')
<div class="sectionhead"><p class="eyebrow">Simulasi #{{ $case->id }}</p><h1 id="case-heading">{{ $labels[$case->status] }}</h1><p class="muted">Status ini hanya mencatat latihan respons dalam aplikasi, bukan bukti bahwa petugas sebenarnya sedang datang.</p></div>
<section class="live-alert" data-help-live="case" data-ticket-url="{{ route('help.stream-ticket', [], false) }}" data-url="{{ route('help.case-live', $case->id, false) }}" aria-label="Status bantuan terkini"><div><strong>Status otomatis (simulasi)</strong><p data-live-message role="status" aria-live="polite">{{ $labels[$case->status] }}</p><p data-live-connection class="hint">Memeriksa pembaruan...</p></div><a class="button secondary" href="{{ route('help.show',$case->id) }}">Perbarui manual</a></section>
<section class="panel help-form"><h2>Lokasi laporan</h2><p class="message-body">{{ $case->location }}</p><p class="hint">Berdasarkan laporan warga, belum diverifikasi.</p>@if($case->incident_house_code)<p><strong>{{ $case->incident_house_verified ? 'Rumah terdaftar pelapor' : 'Nomor rumah dilaporkan (belum terverifikasi)' }}:</strong> {{ $case->incident_house_code }}</p>@endif
@include('help.coordinates',['case'=>$case])
<h3>{{ $categories[$case->category] }}</h3>@if($case->details)<p class="message-body">{{ $case->details }}</p>@endif
<div class="form-actions"><a class="button" href="{{ route('help.show',$case->id) }}">Perbarui status</a>@if($case->status === 'pending')<p class="hint">Jika keliru mengirim laporan, hubungi pengurus agar status dapat dibatalkan.</p>@endif</div></section>
<section class="panel help-history"><h2>Jejak respons</h2><ol class="status-timeline" id="case-timeline">@foreach($events as $event)<li><strong>{{ $labels[$event->status] }}</strong><small>{{ \Illuminate\Support\Carbon::parse($event->created_at)->format('d/m/Y H:i:s') }} (waktu aplikasi)</small></li>@endforeach</ol></section>
<a class="button secondary" href="{{ route('help.index') }}">Kembali ke bantuan saya</a>
@endsection
