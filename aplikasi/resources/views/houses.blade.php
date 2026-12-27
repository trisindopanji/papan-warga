@extends('layouts.papan-warga')
@section('title', 'Rumah')
@section('content')
<div class="sectionhead"><p class="eyebrow">Data lingkungan</p><h1>Rumah</h1><p class="muted">Daftar rumah lingkungan. Buka keluarga untuk melihat penghuni setiap rumah.</p><a class="button secondary" href="{{ route('houses.import') }}">Impor CSV rumah</a></div>
@if(session('success'))<div class="notice" role="status">{{ session('success') }}</div>@endif
@if($errors->any())<div class="notice error" role="alert"><strong>Periksa isian:</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<div class="house-grid">
<section class="panel"><h2>{{ $editing ? 'Ubah rumah' : 'Tambah rumah' }}</h2><p class="muted">Gunakan kode unik untuk setiap rumah.</p>
<form method="post" action="{{ $editing ? route('houses.update', $editing->id) : route('houses.store') }}">@csrf @if($editing) @method('PUT') @endif
<label for="code">Nomor atau kode rumah</label><input id="code" name="code" value="{{ is_array(old('code')) ? '' : old('code', $editing->code ?? '') }}" maxlength="64" required><p class="hint">Contoh: A-01.</p>
<label for="address">Alamat atau keterangan lokasi</label><input id="address" name="address" value="{{ is_array(old('address')) ? '' : old('address', $editing->address ?? '') }}" maxlength="255">
@if($editing)<label for="status">Status</label><select id="status" name="status"><option value="aktif" @selected(old('status', $editing->status) === 'aktif')>Aktif</option><option value="nonaktif" @selected(old('status', $editing->status) === 'nonaktif')>Nonaktif</option></select>@endif
<div class="form-actions"><button type="submit">{{ $editing ? 'Simpan perubahan' : 'Tambah rumah' }}</button>@if($editing)<a class="button secondary" href="{{ route('houses.index') }}">Batal</a>@endif</div></form></section>
<section class="panel"><h2>Daftar rumah</h2><p class="muted">{{ $houses->total() }} catatan rumah</p>
<ul class="house-list">@forelse($houses as $house)<li class="house-row"><div><span class="field-name">Kode</span><strong>{{ $house->code }}</strong></div><div><span class="field-name">Lokasi</span>{{ $house->address ?: '-' }}</div><div><span class="field-name">Status</span><span class="badge {{ $house->status === 'nonaktif' ? 'off' : '' }}">{{ ucfirst($house->status) }}</span></div><div class="house-actions"><a class="edit-link" href="{{ route('houses.edit', $house->id) }}" aria-label="Ubah rumah {{ $house->code }}">Ubah</a><a class="edit-link" href="{{ route('families.index',['house'=>$house->id]) }}" aria-label="Keluarga rumah {{ $house->code }}">Keluarga</a></div></li>@empty<li class="empty">Belum ada rumah.</li>@endforelse</ul>
<nav class="pages" aria-label="Halaman daftar rumah">@if($houses->previousPageUrl())<a href="{{ $houses->previousPageUrl() }}">Sebelumnya</a>@endif<span>Halaman {{ $houses->currentPage() }} dari {{ $houses->lastPage() }}</span>@if($houses->nextPageUrl())<a href="{{ $houses->nextPageUrl() }}">Berikutnya</a>@endif</nav></section>
</div>
@endsection
