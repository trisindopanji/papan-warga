@extends('help.layout')
@section('title','Bantuan darurat')
@section('content')
<div class="sectionhead"><p class="eyebrow">Bantuan lingkungan</p><h1>Bantuan darurat</h1><p class="muted">Uji alur meminta bantuan dan lihat status respons pengurus.</p></div>
@if($active)<section class="panel"><span class="badge">{{ $labels[$active->status] }}</span><h2>Permintaan masih berjalan</h2><p>Anda memiliki satu permintaan aktif. Pantau statusnya sebelum membuat laporan lain.</p><a class="button" href="{{ route('help.show',$active->id) }}">Lihat status bantuan</a></section>
@else
<section class="panel help-form"><h2>Ajukan simulasi bantuan</h2>
<form method="post" action="{{ route('help.store') }}">@csrf<input type="hidden" name="submission_key" value="{{ $submissionKey }}">
<div class="gps-panel" data-gps-form>
<label>Lokasi perangkat</label><button class="secondary" type="button" data-gps-button>Gunakan lokasi perangkat (GPS)</button>
<p data-gps-message role="status" aria-live="polite">Lokasi tidak diambil sebelum Anda memilih tombol.</p>
<button class="secondary" type="button" data-gps-clear hidden>Hapus koordinat</button>
<input type="hidden" name="latitude" data-gps-lat><input type="hidden" name="longitude" data-gps-lon><input type="hidden" name="accuracy_m" data-gps-accuracy><input type="hidden" name="located_at_ms" data-gps-time>
<p class="hint">Koordinat dari browser perangkat tidak independen terverifikasi. Hanya pengurus dan pelapor dapat melihatnya. Untuk demo gunakan lokasi fiktif/lingkungan uji.</p></div>
<script defer src="{{ asset('help-gps.js') }}"></script>
<label for="location">Lokasi atau patokan berdasarkan laporan warga</label><input id="location" name="location" maxlength="200" placeholder="Contoh: depan pos ronda RT Uji" value="{{ is_string(old('location')) ? old('location') : '' }}" data-gps-manual><p class="hint">Isi patokan agar lokasi lebih jelas; wajib jika koordinat perangkat tidak tersedia.</p>
<label for="category">Jenis bantuan</label><select id="category" name="category" required>@foreach($categories as $key=>$label)<option value="{{ $key }}" @selected(old('category','lainnya') === $key)>{{ $label }}</option>@endforeach</select>
<label for="details">Keterangan (opsional)</label><textarea id="details" name="details" maxlength="500" rows="3">{{ is_string(old('details')) ? old('details') : '' }}</textarea>
<label class="check-row"><input type="checkbox" name="simulation_confirmed" value="1" required> Saya paham ini hanya latihan, bukan panggilan darurat sungguhan.</label>
<button type="submit" class="emergency-button">Kirim simulasi bantuan</button></form></section>
@endif
<section class="panel help-history"><h2>Riwayat bantuan saya</h2><ul class="announcement-list">@forelse($history as $case)<li class="announcement-row"><span class="badge">{{ $labels[$case->status] }}</span><h3>#{{ $case->id }} - {{ $categories[$case->category] }}</h3><p>{{ $case->location }}</p><a class="edit-link" href="{{ route('help.show',$case->id) }}">Lihat status</a></li>@empty<li class="empty">Belum ada permintaan simulasi.</li>@endforelse</ul><nav class="pages" aria-label="Halaman riwayat">@if($history->previousPageUrl())<a href="{{ $history->previousPageUrl() }}">Sebelumnya</a>@endif<span>Halaman {{ $history->currentPage() }} dari {{ $history->lastPage() }}</span>@if($history->nextPageUrl())<a href="{{ $history->nextPageUrl() }}">Berikutnya</a>@endif</nav></section>
@endsection
