@extends('layouts.papan-warga')
@section('title','CCTV latihan')
@section('content')
<section class="hero"><h1>Daftar CCTV latihan</h1><p>Hanya area bersama yang disepakati. Belum ada NVR, gambar live, URL stream, kredensial kamera, atau alarm fisik terhubung.</p></section>
@if(session('success'))<div class="notice">{{ session('success') }}</div>@endif
@if($errors->any())<div class="notice error"><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
<section class="panel"><h2>Tambah kamera latihan</h2><form action="{{ route('cctv.create') }}" method="post">@csrf
<label>Kode kamera<input name="code" required maxlength="40" placeholder="CAM-UJI-01"></label><label>Nama<input name="name" required maxlength="100"></label><label>Area bersama<input name="zone" required maxlength="120"></label>
<label class="check-row"><input type="checkbox" name="public_area" value="1" required> Area bersama, bukan ruang pribadi; rencana penggunaan disepakati.</label><label>Alasan<input name="reason" required minlength="5" maxlength="255"></label><label class="check-row"><input type="checkbox" name="confirmed" value="1" required> Setujui pencatatan latihan.</label><label>Kata sandi administrator<input type="password" name="password" required autocomplete="current-password"></label><button type="submit">Daftarkan</button></form></section>
<section class="panel"><h2>Inventaris kamera</h2>@forelse($cameras as $c)<article class="panel"><h3>{{ $c->code }} | {{ $c->name }}</h3><p>{{ $c->zone }} · {{ $c->enabled?'Aktif':'Nonaktif' }}</p><a class="button secondary" href="{{ route('cctv.manage',$c->id) }}">Kelola izin</a></article>@empty<p>Belum ada kamera latihan.</p>@endforelse{{ $cameras->links() }}</section>
@endsection