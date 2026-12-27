<!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Daftar warga | Papan Warga</title><link rel="stylesheet" href="{{ asset('papan-warga.css') }}">
@include('partials.pwa-head')
</head>
<body><main class="login-wrap"><section class="panel login-card">
<div class="brand"><img src="{{ asset('logo-papan-warga.svg') }}" alt=""><div><strong>Papan Warga</strong><small>LINGKUNGAN KITA</small></div></div>
<p class="eyebrow">Pendaftaran warga</p><h1>Daftar warga</h1><p class="muted">Akun akan aktif setelah identitas diverifikasi langsung oleh pengurus RT. Tidak menggunakan OTP.</p>
@if($errors->any())<div class="notice error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<form method="post" action="{{ route('resident.register.store') }}">@csrf
<label for="name">Nama lengkap</label><input id="name" name="name" autocomplete="name" maxlength="120" value="{{ is_string(old('name')) ? old('name') : '' }}" required>
<label for="phone">Nomor HP</label><input id="phone" name="phone" type="tel" inputmode="tel" autocomplete="tel" maxlength="32" value="{{ is_string(old('phone')) ? old('phone') : '' }}" required><p class="hint">Contoh format: 08xxxxxxxxxx atau +628xxxxxxxxxx.</p>
<label for="password">Kata sandi (minimal 12 karakter)</label><input id="password" name="password" type="password" autocomplete="new-password" minlength="12" maxlength="72" required>
<label for="password_confirmation">Ulangi kata sandi</label><input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="12" maxlength="72" required>
<button type="submit">Daftar dan tunggu verifikasi</button></form>
<p class="hint" style="margin-top:20px">Sudah memiliki akun? <a href="{{ route('resident.login') }}">Masuk sebagai warga</a></p>
<p class="hint">Pengembangan lokal. Gunakan data contoh saja.</p></section></main></body></html>
