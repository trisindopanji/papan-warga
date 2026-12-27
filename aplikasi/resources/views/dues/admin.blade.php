@extends('layouts.papan-warga')
@section('title','Iuran RT')
@section('content')
<div class="notice help-warning"><strong>Simulasi keuangan lokal.</strong> Nominal dan transaksi fiktif. Tidak memproses transfer uang.</div>
<div class="sectionhead"><p class="eyebrow">Administrasi RT</p><h1>Tagihan iuran per rumah</h1><a class="button secondary" href="{{ route('dues.batch') }}">Penerbitan massal</a><p class="muted">Satu tagihan per rumah, periode dan jenis. Pembayaran baru menambah kas setelah diperiksa pengurus.</p></div>
<section class="panel"><p class="eyebrow">Penerimaan iuran bersih terverifikasi</p><h2>Rp{{ number_format($received,0,',','.') }}</h2><p class="hint">Ini penerimaan iuran setelah koreksi, bukan saldo kas akhir. Lihat Buku kas untuk seluruh transaksi.</p></section>
@if(session('success'))<div class="notice" role="status">{{ session('success') }}</div>@endif
@if($errors->any())<div class="notice error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<div class="house-grid"><section class="panel"><h2>Buat tagihan contoh</h2>
@if($houses->isEmpty())<p>Tambahkan rumah aktif terlebih dahulu.</p><a class="button" href="{{ route('houses.index') }}">Daftar rumah</a>@else
<form method="post" action="{{ route('dues.store') }}">@csrf
<label for="house_id">Rumah</label><select id="house_id" name="house_id" required><option value="">Pilih rumah</option>@foreach($houses as $house)<option value="{{ $house->id }}" @selected((string)(is_scalar(old('house_id'))?old('house_id'):'')===(string)$house->id)>{{ $house->code }}</option>@endforeach</select>
<label for="period">Periode</label><input type="month" id="period" name="period" value="{{ is_string(old('period'))?old('period'):now('Asia/Jakarta')->format('Y-m') }}" required>
<label for="kind">Jenis iuran</label><input id="kind" name="kind" maxlength="64" value="{{ is_string(old('kind'))?old('kind'):'' }}" placeholder="Contoh: iuran bulanan" required>
<label for="amount">Nominal tagihan (Rp)</label><input type="number" inputmode="numeric" id="amount" name="amount" min="1" max="1000000000" step="1" value="{{ is_scalar(old('amount'))?old('amount'):'' }}" required><button type="submit">Terbitkan tagihan contoh</button></form>@endif</section>
<section class="panel"><h2>Daftar tagihan</h2><ul class="announcement-list">@forelse($bills as $bill)<li class="announcement-row"><div class="announcement-top"><span class="badge {{ $bill->paid_amount==$bill->amount?'':'off' }}">{{ $bill->paid_amount==$bill->amount?'Lunas':($bill->paid_amount?'Sebagian':'Belum dibayar') }}</span><small>{{ $bill->period }}</small></div><h3>Rumah {{ $bill->house_code }} · {{ $bill->kind }}</h3><p>Tagihan Rp{{ number_format($bill->amount,0,',','.') }} · Sisa Rp{{ number_format($bill->amount-$bill->paid_amount,0,',','.') }}</p><a class="edit-link" href="{{ route('dues.admin-show',$bill->id) }}">Detail &amp; verifikasi</a></li>@empty<li class="empty">Belum ada tagihan.</li>@endforelse</ul>
<nav class="pages" aria-label="Halaman tagihan">@if($bills->previousPageUrl())<a href="{{ $bills->previousPageUrl() }}">Sebelumnya</a>@endif<span>Halaman {{ $bills->currentPage() }} dari {{ $bills->lastPage() }}</span>@if($bills->nextPageUrl())<a href="{{ $bills->nextPageUrl() }}">Berikutnya</a>@endif</nav></section></div>
@endsection
