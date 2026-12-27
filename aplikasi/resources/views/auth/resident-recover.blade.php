<!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="referrer" content="no-referrer"><title>Pemulihan akun warga | Papan Warga</title><link rel="stylesheet" href="{{ asset('papan-warga.css') }}">
@include('partials.pwa-head')
</head>
<body><main class="login-wrap"><section class="panel login-card">
<div class="brand"><img src="{{ asset('logo-papan-warga.svg') }}" alt=""><div><strong>Papan Warga</strong><small>LINGKUNGAN KITA</small></div></div>
<h1>Pemulihan akun</h1><p class="muted">Minta kode pemulihan langsung kepada administrator RT setelah identitas dan nomor HP diverifikasi.</p>
@if($errors->any())
<div class="notice error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif
<form method="post" action="{{ route('resident.recover.store') }}" autocomplete="off">@csrf
<label for="code">Kode pemulihan</label><input type="password" id="code" name="code" maxlength="48" minlength="48" required autocomplete="off" spellcheck="false">
<label for="password">Kata sandi baru (minimal 12 karakter)</label><input type="password" id="password" name="password" minlength="12" maxlength="72" required autocomplete="new-password">
<label for="password_confirmation">Ulangi kata sandi baru</label><input type="password" id="password_confirmation" name="password_confirmation" minlength="12" maxlength="72" required autocomplete="new-password">
<button type="submit">Pulihkan akun</button></form><p class="hint"><a href="{{ route('resident.login') }}">Kembali ke masuk warga</a></p></section></main></body></html>