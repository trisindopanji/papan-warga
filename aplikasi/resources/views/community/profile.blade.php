@extends('layouts.papan-warga')
@section('title', 'Identitas RT/RW')
@section('content')
<section class="panel"><p class="eyebrow">Pengaturan lingkungan</p><h1>Identitas RT/RW</h1><p class="muted">Atur nama dan wilayah lingkungan yang tampil di beranda warga. Tidak mengubah database lingkungan lain.</p>
@if(session('success'))
<div class="notice" role="status">{{ session('success') }}</div>
@endif
@if($errors->any())
<div class="notice error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif
<form method="post" action="{{ route('community.profile.update') }}">@csrf @method('PUT')
@foreach(['name'=>'Nama lingkungan','rt_number'=>'Nomor RT','rw_number'=>'Nomor RW','village'=>'Desa/Kelurahan','district'=>'Kecamatan','city'=>'Kabupaten/Kota','province'=>'Provinsi','office_contact'=>'Telepon resmi pengurus (opsional)'] as $field=>$label)
<label for="{{ $field }}">{{ $label }}</label><input id="{{ $field }}" name="{{ $field }}" value="{{ is_array(old($field)) ? '' : old($field, $community->{$field} ?? '') }}" maxlength="{{ in_array($field,['rt_number','rw_number'])?3:($field==='name'?120:($field==='office_contact'?32:100)) }}" @if($field==='name') required @endif @if(in_array($field,['rt_number','rw_number'])) inputmode="numeric" @endif>
@endforeach
<label class="check-row"><input type="checkbox" name="contact_visible" value="1" @checked(old('_token') ? old('contact_visible') : $community->contact_visible)> Tampilkan nomor resmi ini kepada warga terverifikasi.</label><p class="hint">Nomor untuk administrasi, bukan nomor tanggap darurat. Jangan gunakan nomor pribadi tanpa izin.</p>
<div class="form-actions"><button type="submit">Simpan identitas</button><a class="button secondary" href="{{ route('dashboard') }}">Kembali</a></div></form></section>
@endsection