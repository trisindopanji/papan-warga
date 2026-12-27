<!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Masuk warga | Papan Warga</title><link rel="stylesheet" href="{{ asset('papan-warga.css') }}">
@include('partials.pwa-head')
</head>
<body><main class="login-wrap"><section class="panel login-card">
<div class="brand"><img src="{{ asset('logo-papan-warga.svg') }}" alt=""><div><strong>Papan Warga</strong><small>LINGKUNGAN KITA</small></div></div>
<nav class="login-choice" aria-label="Pilih jenis akun"><a href="{{ route('resident.login') }}" aria-current="page">Warga<br><small>Nomor HP</small></a><a href="{{ route('login') }}">Pengurus<br><small>Email</small></a></nav>
<p class="eyebrow">Ruang warga</p><h1>Masuk warga</h1><div class="stroke"></div><p class="muted">Masuk dengan nomor HP yang sudah diverifikasi pengurus.</p>
@if(session('success'))<div class="notice" role="status">{{ session('success') }}</div>@endif
@if($errors->any())<div class="notice error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<form method="post" action="{{ route('resident.login.store') }}">@csrf
<label for="phone">Nomor HP</label><input id="phone" name="phone" type="tel" inputmode="tel" autocomplete="username" maxlength="32" value="{{ is_string(old('phone')) ? old('phone') : '' }}" required>
<label for="password">Kata sandi</label><input id="password" name="password" type="password" autocomplete="current-password" maxlength="72" required>
<button type="submit">Masuk</button></form>
@include('partials.free-notice')
<p class="hint" style="margin-top:20px">Belum punya akun? <a href="{{ route('resident.register') }}">Daftar warga</a></p><p class="hint"><a href="{{ route('login') }}">Masuk pengurus</a></p><p class="hint">Lupa kata sandi atau ganti nomor HP? Hubungi administrator RT, lalu <a href="{{ route('resident.recover') }}">masukkan kode pemulihan</a>.</p></section></main></body></html>
