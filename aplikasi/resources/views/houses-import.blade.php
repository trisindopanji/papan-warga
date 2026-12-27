@extends('layouts.papan-warga')
@section('title','Impor rumah')
@section('content')
<div class="sectionhead"><p class="eyebrow">Data lingkungan</p><h1>Impor daftar rumah</h1><p class="muted">Tambahkan rumah dari CSV UTF-8. Data rumah yang sudah ada tidak diubah. Gunakan data fiktif pada demo.</p>
<a class="edit-link" href="{{ route('houses.index') }}">Kembali ke rumah</a></div>
@if(session('success'))
<div class="notice" role="status">{{ session('success') }}</div>
@endif
@if($errors->any())
<div class="notice error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif
<section class="panel"><h2>1. Unduh template dan pilih CSV</h2><a class="edit-link" href="{{ route('houses.import.template') }}">Unduh template CSV</a>
<form method="post" action="{{ route('houses.import.preview') }}" enctype="multipart/form-data">@csrf
<label for="csv">Daftar rumah (kode_rumah, alamat)</label><input id="csv" type="file" name="csv" accept=".csv,text/csv" required><p class="hint">Maksimal 500 rumah atau 512 KB. Kolom alamat boleh kosong. Gunakan pemisah koma atau titik koma.</p><button type="submit">Pratinjau impor</button></form></section>
@if($preview)
<section class="panel"><h2>2. Periksa pratinjau</h2><p><strong>{{ count($preview['new']) }}</strong> baru · <strong>{{ count($preview['skipped']) }}</strong> sudah ada · <strong>{{ count($preview['errors']) }}</strong> kesalahan</p>
@if($preview['errors'])
<div class="notice error"><strong>Impor belum dapat diterbitkan. Perbaiki seluruh kesalahan dan unggah ulang.</strong><ul>
@foreach($preview['errors'] as $error)
<li>Baris {{ $error['line'] }}: {{ $error['reason'] }}</li>
@endforeach
</ul></div>
@endif
<h3>Rumah baru</h3><ul class="announcement-list">@forelse($preview['new'] as $row)<li class="announcement-row"><strong>{{ $row['code'] }}</strong><p>{{ $row['address'] ?? '(alamat kosong)' }}</p></li>@empty<li>Belum ada rumah baru.</li>@endforelse</ul>
<h3>Dilewati karena kode sudah ada</h3><ul class="announcement-list">@forelse($preview['skipped'] as $row)<li class="announcement-row">{{ $row['code'] }}</li>@empty<li>Tidak ada.</li>@endforelse</ul>
@if(!$preview['errors'] && $preview['new'])
<form method="post" action="{{ route('houses.import.commit') }}">@csrf<input type="hidden" name="batch_key" value="{{ $preview['token'] }}"><label class="check-row"><input type="checkbox" name="confirmed" value="1" required> Saya sudah memeriksa daftar rumah baru. Data lama tidak ditimpa.</label><button type="submit">Konfirmasi impor</button><p class="hint">Pratinjau berlaku 15 menit. Jika kode sudah dibuat saat konfirmasi, baris itu dilewati.</p></form>
@endif
</section>
@endif
<section class="panel"><h2>Riwayat impor</h2><ul class="announcement-list">@forelse($history as $batch)<li class="announcement-row"><strong>Impor #{{ $batch->id }}</strong><p>{{ $batch->created_count }} rumah baru · {{ $batch->skipped_count }} dilewati</p><small>{{ $batch->created_at }}</small></li>@empty<li>Belum ada impor.</li>@endforelse</ul><nav class="pages">@if($history->previousPageUrl())<a href="{{ $history->previousPageUrl() }}">Sebelumnya</a>@endif<span>Halaman {{ $history->currentPage() }} dari {{ $history->lastPage() }}</span>@if($history->nextPageUrl())<a href="{{ $history->nextPageUrl() }}">Berikutnya</a>@endif</nav></section>
@endsection