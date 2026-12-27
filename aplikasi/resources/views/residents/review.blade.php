@extends('layouts.papan-warga')
@section('title', 'Verifikasi warga')
@section('content')
<div class="sectionhead"><p class="eyebrow">Pengelolaan akun</p><h1>Verifikasi warga</h1><p class="muted">Pastikan nama dan nomor HP sesuai warga yang Anda kenal atau verifikasi secara langsung. Jangan menyetujui berdasarkan formulir saja.</p></div>
@if(session('success'))<div class="notice" role="status">{{ session('success') }}</div>@endif
@if($errors->any())<div class="notice error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<section class="panel"><h2>Daftar akun</h2><p class="muted">{{ $residents->total() }} akun warga</p><ul class="announcement-list">
@forelse($residents as $resident)
<li class="announcement-row"><div class="announcement-top"><h3>{{ $resident->name }}</h3><span class="badge {{ $resident->resident_status === 'approved' && !$resident->recovery_unfinished ? '' : 'off' }}">{{ $resident->resident_status === 'approved' && $resident->recovery_unfinished ? 'Pemulihan belum selesai' : (['pending'=>'Menunggu verifikasi','approved'=>'Aktif','rejected'=>'Ditolak','disabled'=>'Nonaktif'][$resident->resident_status] ?? 'Belum terverifikasi') }}</span></div>
<p>{{ $resident->phone }}</p><p><a class="edit-link" href="{{ route('residents.family',$resident->id) }}">Tautkan keluarga</a></p>
@if(in_array($resident->resident_status, ['pending','rejected','disabled'], true))
<form method="post" action="{{ route('residents.approve', $resident->id) }}">@csrf<label class="check-row"><input type="checkbox" name="identity_checked" value="1" required> Saya sudah memverifikasi identitas warga ini.</label><button type="submit">{{ $resident->resident_status === 'pending' ? 'Setujui akun' : 'Aktifkan setelah verifikasi ulang' }}</button></form>
@if($resident->resident_status === 'pending')<form class="form-actions" method="post" action="{{ route('residents.reject', $resident->id) }}">@csrf<button class="secondary" type="submit">Tolak pendaftaran</button></form>@endif
@elseif($resident->resident_status === 'approved')
@if(\App\Support\StaffAccess::allows(auth()->user(), 'recovery'))
<p><a class="edit-link" href="{{ route('residents.recovery', $resident->id) }}">Pemulihan akun</a></p>
@endif
<form method="post" action="{{ route('residents.disable', $resident->id) }}">@csrf<button class="secondary" type="submit">Nonaktifkan akses</button></form>
@endif
</li>
@empty <li class="empty">Belum ada pendaftaran warga.</li>@endforelse
</ul><nav class="pages" aria-label="Halaman akun warga">@if($residents->previousPageUrl())<a href="{{ $residents->previousPageUrl() }}">Sebelumnya</a>@endif<span>Halaman {{ $residents->currentPage() }} dari {{ $residents->lastPage() }}</span>@if($residents->nextPageUrl())<a href="{{ $residents->nextPageUrl() }}">Berikutnya</a>@endif</nav></section>
@endsection
