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
@if(app()->environment('local','testing'))<section class="panel"><h2>Logo lingkungan (opsional)</h2><p>Logo RT akan tampil bersama identitas, tidak menggantikan merek Papan Warga. JPG/PNG 32–1024 piksel, maksimal 512 KB.</p>
@if(\Illuminate\Support\Facades\DB::table('community_logos')->where('community_id',$community->id)->exists())<p><img src="{{ route('community.logo') }}" alt="Logo RT" style="width:100px;height:100px;object-fit:contain"></p>@endif
<form method="post" enctype="multipart/form-data" action="{{ route('community.logo.update') }}">@csrf<label>Logo RT<input name="logo" type="file" accept=".png,.jpg,.jpeg" required></label><label class="check-row"><input type="checkbox" name="confirmed" value="1" required> Saya memiliki izin penggunaan logo ini dan setuju mengganti logo RT sebelumnya.</label><button>Simpan logo RT</button></form></section>@endif
@endsection