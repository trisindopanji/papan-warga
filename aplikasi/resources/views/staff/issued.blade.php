@extends('layouts.papan-warga')
@section('title','Kode aktivasi pengurus')
@section('content')
<section class="panel"><h1>Kode sekali pakai</h1><p>Untuk {{ $staff->name }}. Berikan secara langsung kepada pengurus yang telah diverifikasi. Jangan kirim melalui grup atau simpan pada catatan terbuka.</p><p style="overflow-wrap:anywhere;font-size:1.25rem"><strong>{{ $code }}</strong></p><p>Berlaku 15 menit. Pengurus membuka halaman Pemulihan pengurus untuk menetapkan kata sandi. Kode tidak dapat ditampilkan ulang.</p><a class="button secondary" href="{{ route('staff.index') }}">Kembali</a></section>
@endsection