@extends('layouts.papan-warga')
@section('title','Keluarga')
@section('content')
<p><a class="button secondary" href="{{ route('families.import') }}">Impor keluarga dan anggota CSV</a></p>
<div class="sectionhead"><p class="eyebrow">Data lingkungan</p><h1>Keluarga (KK)</h1><p class="muted">Satu rumah bisa dihuni beberapa keluarga. Gunakan kode internal RT, bukan nomor KK atau NIK resmi.</p><a class="button secondary" href="{{ route('houses.index') }}">Daftar rumah</a></div>
@if(session('success'))<div class="notice" role="status">{{ session('success') }}</div>@endif
@if($errors->any())<div class="notice error" role="alert"><strong>Periksa isian:</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<div class="house-grid"><section class="panel"><h2>{{ $editing ? 'Ubah keluarga' : 'Tambah keluarga' }}</h2>
@if($houses->isEmpty())<p class="muted">Tambahkan rumah aktif terlebih dahulu.</p><a class="button" href="{{ route('houses.index') }}">Tambah rumah</a>
@else<form method="post" action="{{ $editing ? route('families.update',$editing->id) : route('families.store') }}">@csrf @if($editing) @method('PUT') @endif
<label for="house_id">Rumah</label><select id="house_id" name="house_id" required><option value="">Pilih rumah</option>@foreach($houses as $house)<option value="{{ $house->id }}" @selected(is_scalar(old('house_id',$editing->house_id ?? $filter)) && (string)old('house_id',$editing->house_id ?? $filter)===(string)$house->id)>{{ $house->code }}{{ $house->status==='nonaktif'?' (nonaktif)':'' }}</option>@endforeach</select>
<label for="code">Kode keluarga internal</label><input id="code" name="code" maxlength="64" value="{{ is_string(old('code',$editing->code ?? '')) ? old('code',$editing->code ?? '') : '' }}" placeholder="Contoh: A01-KK01" required>
<label for="head_name">Nama kepala keluarga</label><input id="head_name" name="head_name" maxlength="120" value="{{ is_string(old('head_name',$editing->head_name ?? '')) ? old('head_name',$editing->head_name ?? '') : '' }}" required>
@if($editing)<label for="status">Status keluarga</label><select id="status" name="status"><option value="aktif" @selected(old('status',$editing->status)==='aktif')>Aktif</option><option value="nonaktif" @selected(old('status',$editing->status)==='nonaktif')>Nonaktif</option></select>@endif
<div class="form-actions"><button type="submit">{{ $editing ? 'Simpan perubahan' : 'Tambah keluarga' }}</button>@if($editing)<a class="button secondary" href="{{ route('families.show',$editing->id) }}">Batal</a>@endif</div>
</form>@endif
<p class="hint">Data keluarga hanya dapat dilihat pengurus. Gunakan data fiktif selama pengembangan.</p></section>
<section class="panel"><h2>Daftar keluarga</h2><form method="get" action="{{ route('families.index') }}"><label for="house-filter">Filter rumah</label><div class="form-actions"><select name="house" id="house-filter"><option value="">Semua rumah</option>@foreach($houses as $house)<option value="{{ $house->id }}" @selected((string)$filter===(string)$house->id)>{{ $house->code }}</option>@endforeach</select><button class="secondary" type="submit">Tampilkan</button></div></form>
<p class="muted" style="margin-top:12px">{{ $families->total() }} keluarga</p>
<ul class="announcement-list">@forelse($families as $family)<li class="announcement-row"><div class="announcement-top"><span class="badge {{ $family->status==='aktif'?'':'off' }}">{{ ucfirst($family->status) }}</span><small>Rumah {{ $family->house_code }}{{ $family->house_status==='nonaktif'?' (nonaktif)':'' }}</small></div><h3>{{ $family->head_name }}</h3><p>{{ $family->code }} · {{ 1+$family->active_members }} orang tercatat (kepala dan anggota aktif)</p><a class="edit-link" href="{{ route('families.show',$family->id) }}">Detail keluarga</a></li>@empty<li class="empty">Belum ada keluarga.</li>@endforelse</ul>
<nav class="pages" aria-label="Halaman keluarga">@if($families->previousPageUrl())<a href="{{ $families->previousPageUrl() }}">Sebelumnya</a>@endif<span>Halaman {{ $families->currentPage() }} dari {{ $families->lastPage() }}</span>@if($families->nextPageUrl())<a href="{{ $families->nextPageUrl() }}">Berikutnya</a>@endif</nav></section></div>
@endsection
