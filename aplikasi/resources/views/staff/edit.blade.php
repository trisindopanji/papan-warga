@extends('layouts.papan-warga')
@section('title','Atur akses pengurus')
@section('content')
<section class="panel"><h1>{{ $staff->name }}</h1><p>{{ $staff->email }} | {{ \App\Support\StaffAccess::LABELS[$staff->role] }} | {{ $staff->staff_enabled?'Aktif':'Nonaktif' }}</p><p>Setiap perubahan mencabut sesi dan langganan notifikasi lama. Pengaktifan kembali dan pemulihan menerbitkan kode sekali pakai, berlaku 15 menit.</p>
@if($errors->any())<div class="notice error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<form method="post" action="{{ route('staff.change',$staff->id) }}">@csrf<input type="hidden" name="version" value="{{ $staff->staff_access_version }}">
<label>Tindakan<select name="action" required>@if($staff->staff_enabled)<option value="role">Ubah jabatan</option><option value="disable">Nonaktifkan</option><option value="recover">Pulihkan kata sandi</option>@else<option value="enable">Aktifkan kembali</option>@endif</select></label>
<label>Jabatan baru (hanya untuk ubah jabatan)<select name="role"><option value="">Pilih</option>@foreach($roles as $role)<option value="{{ $role }}">{{ \App\Support\StaffAccess::LABELS[$role] }}</option>@endforeach</select></label>
<label>Alasan pencatatan (tanpa data sensitif)<input name="reason" required minlength="5" maxlength="255"></label><label class="check-row"><input type="checkbox" name="confirmed" value="1" required> Identitas dan perubahan telah diverifikasi; setuju mencabut seluruh sesi.</label>
<label>Kata sandi administrator<input type="password" name="password" required autocomplete="current-password" maxlength="72"></label><button type="submit">Simpan perubahan</button> <a href="{{ route('staff.index') }}">Batal</a></form></section>
@endsection