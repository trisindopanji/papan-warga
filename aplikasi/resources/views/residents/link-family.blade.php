@extends('layouts.papan-warga')
@section('title','Tautkan keluarga')
@section('content')
<div class="sectionhead"><p class="eyebrow">Verifikasi identitas</p><h1>Tautkan keluarga</h1><p>{{ $resident->name }} · {{ $resident->phone }}</p><p class="muted">Cocokkan identitas warga langsung sebelum menghubungkan akun. Satu identitas keluarga hanya boleh ditautkan pada satu akun.</p><a class="button secondary" href="{{ route('residents.review') }}">Kembali ke verifikasi warga</a></div>
@if(session('success'))<div class="notice" role="status">{{ session('success') }}</div>@endif
@if($errors->any())<div class="notice error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<section class="panel"><h2>Tautan saat ini</h2>
@if($current)<p><strong>{{ $current->identity_key==='head' ? $current->head_name : $current->member_name }}</strong> · Keluarga {{ $current->family_code }} · Rumah {{ $current->house_code }}</p><p class="hint">{{ $current->family_status==='aktif'&&$current->house_status==='aktif'&&($current->identity_key==='head'||$current->member_status==='aktif')?'Data aktif':'Data keluarga/rumah/anggota tidak aktif; warga tidak melihat rincian.' }}</p>
<form method="post" action="{{ route('residents.family.unlink',$resident->id) }}">@csrf<label class="check-row"><input type="checkbox" name="unlink_confirmed" value="1" required> Putuskan tautan ini; riwayat dipertahankan.</label><button class="secondary" type="submit">Putus tautan</button></form>
@else<p class="muted">Belum ditautkan dengan keluarga.</p>@endif
</section>
@if($resident->resident_status==='approved')
<div class="house-grid"><section class="panel"><h2>1. Pilih keluarga</h2>
@if($families->isEmpty())<p>Belum ada keluarga dan rumah aktif.</p><a class="button" href="{{ route('families.index') }}">Kelola keluarga</a>
@else<form method="get" action="{{ route('residents.family',$resident->id) }}"><label for="family">Keluarga aktif</label><select name="family" id="family" required><option value="">Pilih keluarga</option>@foreach($families as $family)<option value="{{ $family->id }}" @selected($selected&&$selected->id===$family->id)>{{ $family->house_code }} · {{ $family->code }} · {{ $family->head_name }}</option>@endforeach</select><button type="submit" class="secondary">Lihat anggota</button></form>@endif</section>
<section class="panel"><h2>2. Pilih identitas</h2>
@if($selected)<p>{{ $selected->code }} · Rumah {{ $selected->house_code }}</p><form method="post" action="{{ route('residents.family.assign',$resident->id) }}">@csrf<input type="hidden" name="family_id" value="{{ $selected->id }}">
<label for="identity">Anggota keluarga</label><select id="identity" name="identity" required><option value="">Pilih identitas</option><option value="head">{{ $selected->head_name }} (kepala keluarga)</option>@foreach($members as $member)<option value="member:{{ $member->id }}">{{ $member->name }} ({{ \App\Http\Controllers\FamilyController::RELATIONS[$member->relationship] }})</option>@endforeach</select>
<label class="check-row"><input type="checkbox" name="identity_checked" value="1" required> Saya sudah memastikan akun ini milik orang tersebut secara langsung.</label><button type="submit">Tautkan keluarga</button></form>
@else<p class="muted">Pilih keluarga aktif terlebih dahulu.</p>@endif</section></div>
@else<p class="notice">Akun belum aktif. Setujui atau aktifkan kembali akun setelah verifikasi sebelum membuat tautan baru.</p>@endif
@endsection
