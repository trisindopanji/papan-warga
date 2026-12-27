<!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="theme-color" content="#173e31"><title>Masuk Pengurus | Papan Warga</title><link rel="stylesheet" href="{{ asset('papan-warga.css') }}">
@include('partials.pwa-head')
</head>
<body><main class="login-wrap"><section class="panel login-card">
<div class="brand"><img src="{{ asset('logo-papan-warga.svg') }}" alt=""><div><strong>Papan Warga</strong><small>LINGKUNGAN KITA</small></div></div>
<nav class="login-choice" aria-label="Pilih jenis akun"><a href="{{ route('resident.login') }}">Warga<br><small>Nomor HP</small></a><a href="{{ route('login') }}" aria-current="page">Pengurus<br><small>Email</small></a></nav>
<p class="eyebrow">Ruang pengurus</p><h1>Masuk pengurus</h1><div class="stroke"></div>
<p class="muted">Gunakan akun pengurus yang telah diverifikasi.</p>@if(session('success'))<div class="notice" role="status">{{ session('success') }}</div>@endif
@if ($errors->any())<div class="notice error" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<form method="post" action="{{ route('login.store') }}">@csrf
<label for="email">Email</label><input id="email" name="email" type="email" value="{{ is_string(old('email')) ? old('email') : '' }}" autocomplete="username" required>
<label for="password">Kata sandi</label><input id="password" name="password" type="password" autocomplete="current-password" required>
<button type="submit">Masuk</button></form>
@include('partials.free-notice')
<p class="hint"><a href="{{ route('staff.recover') }}">Aktivasi atau pemulihan akun pengurus</a></p><p class="hint" style="margin-top:20px">Bukan pengurus? <a href="{{ route('resident.login') }}">Masuk sebagai warga</a> atau <a href="{{ route('resident.register') }}">daftar warga</a>.</p></section></main></body></html>
