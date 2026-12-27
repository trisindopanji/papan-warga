@extends('layouts.papan-warga')
@section('title', 'Kode pemulihan')
@section('content')
<section class="panel"><p class="eyebrow">Kode sekali pakai</p><h1 id="recovery-title">Kode pemulihan diterbitkan</h1><p>Berikan langsung kepada warga yang telah diverifikasi. Jangan kirim ke grup chat atau simpan dalam catatan umum.</p>
<label for="recovery-code">Kode pemulihan (15 menit)</label>
<input readonly id="recovery-code" value="{{ $code }}" aria-describedby="recovery-hint" autocomplete="off" spellcheck="false">
<p id="recovery-hint" class="hint">Kode hanya ditampilkan di halaman ini. Warga memasukkannya pada menu pemulihan dan menentukan kata sandi sendiri.</p>
<div class="notice">Kata sandi dan sesi warga sebelumnya sudah dicabut. Jika kode kedaluwarsa, terbitkan ulang setelah verifikasi. Jangan memuat ulang halaman ini.</div>
<a class="button" href="{{ route('residents.review') }}">Tutup kode</a></section>
@endsection