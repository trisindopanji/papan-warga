@extends($isAdmin?'layouts.papan-warga':'complaints.resident-layout')
@section('title','Detail aduan')
@section('content')
<div class="sectionhead"><p class="eyebrow">Aduan #{{ $complaint->id }} · {{ $categories[$complaint->category] }}</p><h1>{{ $complaint->title }}</h1><span class="badge">{{ $statuses[$complaint->status] }}</span>@if($isAdmin)<p style="margin-top:12px">Pelapor: {{ $complaint->resident_name }}</p>@endif<div class="form-actions"><a class="button secondary" href="{{ route($isAdmin?'complaints.queue':'complaints.index') }}">Kembali ke daftar aduan</a></div></div>
@if(session('success'))<div class="notice" role="status">{{ session('success') }}</div>@endif
@if($errors->any())<div class="notice error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<section class="panel"><h2>Laporan awal</h2><p class="message-body">{{ $complaint->description }}</p><p class="hint">Tercatat {{ \Illuminate\Support\Carbon::parse($complaint->created_at)->format('d/m/Y H:i') }} waktu aplikasi.</p></section>
<section class="panel help-history"><h2>Riwayat tindak lanjut</h2><ul class="announcement-list">@foreach($updates as $update)<li class="announcement-row"><div class="announcement-top"><span class="badge">{{ $actions[$update->action] }}</span><small>{{ $update->actor_role==='admin'?'Pengurus':'Pelapor' }} · {{ \Illuminate\Support\Carbon::parse($update->created_at)->format('d/m/Y H:i') }}</small></div>@if($update->message)<p class="message-body">{{ $update->message }}</p>@endif</li>@endforeach</ul></section>
@if(in_array($complaint->status,['open','processing'],true))
<section class="panel help-form"><h2>{{ $isAdmin?'Tanggapi aduan':'Tambahkan keterangan' }}</h2>
<form method="post" action="{{ route($isAdmin?'complaints.admin-update':'complaints.resident-update',$complaint->id) }}">@csrf<input type="hidden" name="submission_key" value="{{ $key }}">
@if($isAdmin)<label for="action">Tindakan</label><select id="action" name="action"><option value="reply">Beri tanggapan</option>@if($complaint->status==='open')<option value="processing">Mulai ditindaklanjuti</option>@else<option value="resolved">Tandai selesai</option>@endif</select>@else<input type="hidden" name="action" value="reply">@endif
<label for="message">{{ $isAdmin?'Tanggapan / hasil':'Keterangan tambahan' }}</label><textarea id="message" name="message" rows="4" maxlength="1500" required>{{ is_string(old('message'))?old('message'):'' }}</textarea><button type="submit">Simpan tanggapan</button></form>
@if(!$isAdmin&&$complaint->status==='open')<form class="form-actions" method="post" action="{{ route('complaints.resident-update',$complaint->id) }}">@csrf<input type="hidden" name="submission_key" value="{{ $withdrawKey }}"><input type="hidden" name="action" value="withdrawn"><button class="secondary" type="submit">Tarik aduan (riwayat tetap ada)</button></form>@endif</section>
@else<section class="notice">Aduan telah {{ $statuses[$complaint->status] }}. Bila ada masalah baru, buat laporan baru.</section>@endif
@endsection
