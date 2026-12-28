@extends('help.layout')
@section('title','Pantau bantuan RT')
@section('content')
<div class="sectionhead"><p class="eyebrow">Papan status bersama</p><h1>Pantau bantuan RT</h1><p class="muted">Seluruh warga terverifikasi dapat memantau seluruh laporan aktif dan hingga 20 laporan selesai/dibatalkan dalam 24 jam terakhir. Hanya pengurus berwenang yang dapat memperbarui status. Nomor rumah, patokan dan GPS yang disetujui pelapor terlihat hanya selama laporan aktif. Nama, jenis bantuan dan keterangan pribadi tidak ditampilkan.</p><a class="button emergency-button" href="{{ route('help.index') }}">Minta bantuan (simulasi)</a></div>
<div class="notice help-warning"><strong>Bantu dengan aman.</strong> Hubungi pengurus atau petugas keamanan bila diperlukan; jangan menghadapi orang yang mengancam, berkerumun atau melakukan tindakan main hakim sendiri. Jangan sebarkan tangkapan layar lokasi. Simulasi ini bukan layanan darurat nyata.</div>
<section class="panel"><h2>Status laporan</h2><ul class="announcement-list" data-community-list>
@forelse($summary['cases'] as $case)<li class="announcement-row"><h3>Laporan #{{ $case['id'] }}</h3><span class="badge {{ $case['status'] === 'pending' ? 'off' : '' }}">{{ $case['label'] }}</span><p class="hint">{{ $case['time'] }}</p>
@if(isset($case['location'])) @include('help.community-location',['loc'=>$case['location']]) @endif</li>
@empty<li class="empty">Belum ada laporan aktif atau laporan selesai baru.</li>@endforelse
</ul><p class="hint">Status berubah otomatis saat halaman terbuka. Jika koneksi terputus, periksa ulang; ini bukan layanan darurat nyata.</p></section>
@endsection
