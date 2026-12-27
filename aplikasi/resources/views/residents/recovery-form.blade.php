@extends('layouts.papan-warga')
@section('title', 'Pemulihan akun')
@section('content')
<section class="panel"><p class="eyebrow">Verifikasi manual administrator</p><h1>Pemulihan akun warga</h1>
<p>Warga: <strong>{{ $resident->name }}</strong> ({{ $resident->phone }})</p>
<div class="notice">Hanya lakukan setelah bertemu dan memverifikasi warga serta nomor HP yang dikuasainya. Penerbitan kode langsung mencabut kata sandi dan sesi sebelumnya. Kode berlaku 15 menit dan hanya sekali.</div>
@if($errors->any())
<div class="notice error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif
<form method="post" action="{{ route('residents.recovery.issue', $resident->id) }}">@csrf
<label for="replacement_phone">Nomor HP baru (opsional)</label><input id="replacement_phone" type="tel" name="replacement_phone" autocomplete="off" maxlength="32" placeholder="Kosongkan bila nomor tetap sama" value="{{ is_string(old('replacement_phone')) ? old('replacement_phone') : '' }}">
<label class="check-row"><input type="checkbox" name="identity_checked" value="1" required> Identitas warga sudah saya verifikasi secara langsung.</label>
<label class="check-row"><input type="checkbox" name="phone_checked" value="1" required> Warga menguasai nomor HP yang akan digunakan.</label>
<label class="check-row"><input type="checkbox" name="revoke_confirmed" value="1" required> Saya memahami akses lama segera dicabut.</label>
<label for="password">Kata sandi administrator</label><input id="password" type="password" name="password" autocomplete="current-password" required maxlength="72">
<div class="form-actions"><button type="submit">Terbitkan kode pemulihan</button><a href="{{ route('residents.review') }}">Batal</a></div>
</form></section>
@endsection