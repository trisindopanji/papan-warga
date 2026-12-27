@extends('layouts.papan-warga')
@section('title','Kelola pengurus')
@section('content')
<section class="hero"><h1>Kelola akun pengurus</h1><p>Administrator dapat membuat dan mengatur akun ketua, sekretaris, dan bendahara. Administrator utama tidak dapat diubah melalui halaman ini.</p></section>
@if(session('success'))<div class="notice" role="status">{{ session('success') }}</div>@endif
@if($errors->any())<div class="notice error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<section class="panel"><h2>Buat pengurus baru</h2><form method="post" action="{{ route('staff.create') }}">@csrf
<label>Nama<input name="name" required maxlength="120" value="{{ is_string(old('name'))?old('name'):'' }}"></label>
<label>Email<input type="email" name="email" required maxlength="255" value="{{ is_string(old('email'))?old('email'):'' }}"></label>
<label>Jabatan<select name="role" required>@foreach($roles as $role)<option value="{{ $role }}">{{ \App\Support\StaffAccess::LABELS[$role] }}</option>@endforeach</select></label>
<label>Alasan pencatatan (tanpa data sensitif)<input name="reason" required minlength="5" maxlength="255"></label>
<label class="check-row"><input type="checkbox" name="confirmed" value="1" required> Identitas telah diperiksa dan jabatan disetujui.</label>
<label>Kata sandi administrator<input type="password" name="password" required autocomplete="current-password" maxlength="72"></label><button type="submit">Buat dan terbitkan kode aktivasi</button></form></section>
<section class="panel"><h2>Daftar pengurus</h2>@forelse($staff as $u)<article class="panel"><h3>{{ $u->name }}</h3><p>{{ $u->email }} | {{ \App\Support\StaffAccess::LABELS[$u->role] }}</p><p>Status: {{ $u->staff_enabled?'Aktif':'Nonaktif' }}</p><a class="button secondary" href="{{ route('staff.edit',$u->id) }}">Atur akses</a></article>@empty<p>Belum ada pengurus selain administrator.</p>@endforelse{{ $staff->links() }}</section>
<section class="panel"><h2>Audit perubahan (30 terbaru)</h2>@forelse($audit as $a)<p>{{ $a->created_at }} · {{ $a->name }} · {{ $a->action }} · {{ $a->new_role }} · {{ $a->enabled?'aktif':'nonaktif' }} · {{ $a->reason }}</p>@empty<p>Belum ada perubahan.</p>@endforelse</section>
@endsection