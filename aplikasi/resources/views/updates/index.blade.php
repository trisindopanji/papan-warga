@extends('layouts.papan-warga')
@section('title','Pembaruan')
@section('content')
<section class="hero"><h1>Pembaruan Papan Warga</h1><p>Versi terpasang: <strong>{{ $version }}</strong></p><p>Periksa rilis resmi GitHub ketika diperlukan. Tidak ada pemeriksaan berkala atau instalasi otomatis. Permintaan hanya membaca daftar rilis publik, tanpa mengirim data warga atau identitas akun.</p></section>
<section class="panel"><h2>Cek versi terbaru</h2><form method="post" action="{{ route('updates.check') }}">@csrf<label class="check-row"><input type="checkbox" name="preview" value="1"> Sertakan versi uji/prarilis</label><button type="submit">Periksa pembaruan</button></form>
@if($errors->any())<div class="notice error"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
@if($result)<div class="notice" role="status">
@if($result['status']==='available')<strong>Versi baru {{ $result['version'] }} tersedia.</strong><p>Tinjau catatan rilis, checksum, dan petunjuk migrasi sebelum memasang.</p><a class="button secondary" href="{{ $result['url'] }}" rel="noopener noreferrer">Lihat rilis resmi</a>
@elseif($result['status']==='current')<p>Tidak ada versi lebih baru pada kanal yang diperiksa. Rilis ditemukan: {{ $result['version'] }}.</p>
@elseif($result['status']==='none')<p>Belum ada rilis yang cocok pada kanal ini.</p>
@else<p>Tidak berhasil menghubungi GitHub. Coba lagi nanti; versi tidak dianggap terbaru.</p>@endif</div>@endif
<p><a href="{{ $releases }}" rel="noopener noreferrer">Semua rilis resmi</a></p></section>
<section class="panel"><h2>Langkah pembaruan aman</h2><ol><li>Hentikan sementara perubahan data dan simpan backup database, lampiran dan konfigurasi secara privat.</li><li>Unduh paket resmi dan periksa checksum.</li><li>Siapkan versi baru di folder terpisah. Operator server menjalankan <code>php artisan papan:upgrade-stage &lt;backup&gt; &lt;staging-baru&gt;</code> (mulai alpha.2) dari versi baru untuk uji pemulihan, migrasi salinan dan doctor. Periksa hasil, kemudian uji login dan fitur.</li><li>Pindahkan layanan hanya setelah tes berhasil. Simpan versi lama untuk rollback sebelum menerima transaksi baru.</li></ol><p>Jangan menimpa .env, database atau storage. Jangan menjalankan installer baru pada instalasi yang sudah berisi data. Ikuti PANDUAN_UPDATE.md. Staging SQLite lokal tidak otomatis mengalihkan layanan. Auto-install dari browser belum tersedia.</p></section>
@endsection