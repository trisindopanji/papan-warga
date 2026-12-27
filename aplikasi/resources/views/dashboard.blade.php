@extends('layouts.papan-warga')
@section('title', 'Beranda')
@section('content')
<section class="hero"><div><p class="eyebrow">{{ $community->name ?? 'RT belum tersedia' }}</p><h1>Halo, {{ auth()->user()->name }}</h1><div class="stroke"></div><p class="muted">{{ \App\Support\StaffAccess::LABELS[auth()->user()->role] }}. Selamat datang di ruang pengurus. Mulai kelola data lingkungan dari satu tempat.</p></div>
<svg class="hero-art" viewBox="0 0 330 170" role="img" aria-label="Ilustrasi rumah dan pepohonan">
<path d="M4 147Q45 119 80 143T158 142T240 132T327 148" fill="none" stroke="#c2ae75" stroke-width="3" stroke-linecap="round"/>
<circle cx="252" cy="34" r="24" fill="#e7c579" opacity=".75"/>
<path d="M43 139v-45l46-39 45 39v45z" fill="#e7c579" stroke="#173e31" stroke-width="3"/><path d="M35 95l54-46 54 46" fill="none" stroke="#af4426" stroke-width="6" stroke-linecap="round" stroke-linejoin="round"/><rect x="79" y="110" width="19" height="29" rx="2" fill="#173e31"/><rect x="55" y="100" width="15" height="15" rx="2" fill="#fcf6eb"/>
<path d="M150 142V77l53-45 54 45v65z" fill="#fcf6eb" stroke="#173e31" stroke-width="3"/><path d="M143 79l60-51 60 51" fill="none" stroke="#af4426" stroke-width="6" stroke-linecap="round" stroke-linejoin="round"/><rect x="191" y="105" width="24" height="37" rx="2" fill="#173e31"/><rect x="165" y="84" width="17" height="18" rx="2" fill="#e7c579"/><rect x="224" y="84" width="17" height="18" rx="2" fill="#e7c579"/><path d="M281 144v-36" stroke="#173e31" stroke-width="4"/><path d="M281 112c-26 0-30-35-8-48 23-14 45 14 29 35-5 9-12 13-21 13z" fill="#77916b" stroke="#173e31" stroke-width="2"/><path d="M20 145v-26" stroke="#173e31" stroke-width="3"/><circle cx="20" cy="111" r="15" fill="#77916b"/>
</svg></section>
<div class="dash-grid">
@if(\App\Support\StaffAccess::allows(auth()->user(),'settings'))
<section class="panel"><p class="eyebrow">Perawatan aplikasi</p><h2>Pembaruan Papan Warga</h2><p>Versi {{ config('papan-warga.version') }}. Cek rilis resmi dan langkah pembaruan aman.</p><a class="button secondary" href="{{ route('updates.index') }}">Pembaruan</a></section>
@endif
@if(app()->environment('local','testing') && \App\Support\StaffAccess::allows(auth()->user(),'settings'))
<section class="panel"><p class="eyebrow">Simulasi lokal</p><h2>CCTV lingkungan</h2><p>Inventaris dan izin kamera sementara. Belum ada kamera terhubung.</p><a class="button" href="{{ route('cctv.admin') }}">Kelola CCTV latihan</a></section>
@endif
@if(app()->environment('local','testing') && auth()->user()->role==='ketua')
<section class="panel"><h2>CCTV latihan</h2><p>Akses kamera sesuai izin.</p><a class="button" href="{{ route('cctv.list') }}">Lihat kamera</a></section>
@endif
@if(\App\Support\StaffAccess::allows(auth()->user(), 'staff'))
<section class="panel"><p class="eyebrow">Keamanan</p><h2>Kelola akun pengurus</h2><p class="muted">Buat akun, ubah jabatan, cabut akses dan lihat audit.</p><a class="button" href="{{ route('staff.index') }}">Kelola pengurus</a></section>
@endif
@if(\App\Support\StaffAccess::allows(auth()->user(), 'settings'))
<section class="panel"><p class="eyebrow">Pengaturan</p><h2>Identitas RT/RW</h2><p class="muted">Nama lingkungan, wilayah, dan nomor resmi pengurus.</p><a class="button" href="{{ route('community.profile') }}">Atur identitas</a></section>
@endif
@if(\App\Support\StaffAccess::allows(auth()->user(), 'finance'))

@if(app()->environment('local','testing'))<section class="panel"><p class="eyebrow">Simulasi keuangan</p><h2>Buku kas RT</h2><p class="muted">Penerimaan, pengeluaran, koreksi, dan laporan bulanan.</p><a class="button" href="{{ route('cash.index') }}">Buka buku kas</a></section>@endif
@endif
@if(\App\Support\StaffAccess::allows(auth()->user(), 'finance'))

@if(app()->environment('local','testing'))<section class="panel"><p class="eyebrow">Simulasi keuangan</p><h2>Iuran RT</h2><p class="muted">Terbitkan tagihan contoh per rumah dan verifikasi pembayaran.</p><a class="button" href="{{ route('dues.admin') }}">Kelola iuran</a></section>@endif
@endif
@if(\App\Support\StaffAccess::allows(auth()->user(), 'communication'))
<section class="panel"><div class="panel-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M4 5h16v16H4zM7 3v5M17 3v5M4 10h16M7 14h4M13 14h4"/></svg></div><h2>Agenda RT</h2><p class="muted">Susun jadwal kegiatan dan beri tahu warga.</p><a class="button" href="{{ route('agenda.admin') }}">Kelola agenda</a></section>@endif
@if(\App\Support\StaffAccess::allows(auth()->user(), 'complaints'))
<section class="panel"><div class="panel-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M3 4h18v13H9l-6 4zM7 8h10M7 12h7"/></svg></div><h2>Aduan warga</h2><p class="muted">Buka laporan non-darurat dan catat tindak lanjut pengurus.</p><a class="button" href="{{ route('complaints.queue') }}">Kelola aduan</a></section>@endif
@if(\App\Support\StaffAccess::allows(auth()->user(), 'registry'))
<section class="panel"><div class="panel-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="8" cy="7" r="3"/><circle cx="17" cy="8" r="2.5"/><path d="M2 21v-3a6 6 0 0 1 12 0v3M15 14a5 5 0 0 1 7 5v2"/></svg></div><h2>Keluarga (KK)</h2><p class="muted">Catat keluarga dan anggota yang tinggal di setiap rumah.</p><a class="button" href="{{ route('families.index') }}">Kelola keluarga</a></section>@endif
@if(\App\Support\StaffAccess::allows(auth()->user(), 'emergency'))
@include('partials.help-push')

@if(app()->environment('local','testing'))<section class="panel emergency-card"><div><p class="eyebrow">Simulasi lokal</p><h2>Respons bantuan</h2><p>Terima latihan permintaan bantuan dan catat respons hingga selesai.</p></div><a class="button emergency-button" href="{{ route('help.queue') }}">Buka respons bantuan</a></section>@endif
@endif
@if(\App\Support\StaffAccess::allows(auth()->user(), 'verification'))
<section class="panel"><div class="panel-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true"><circle cx="10" cy="7" r="4"/><path d="M3 21v-3a7 7 0 0 1 12-5M15 18l2 2 5-6"/></svg></div><h2>Verifikasi warga</h2><p class="muted">Tinjau pendaftaran baru dan aktifkan akses setelah verifikasi identitas.</p><a class="button" href="{{ route('residents.review') }}">Kelola akun warga</a></section>@endif
@if(\App\Support\StaffAccess::allows(auth()->user(), 'communication'))
<section class="panel"><div class="panel-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true"><path d="M4 5h16v14H4zM7 9h10M7 12h10M7 15h6"/></svg></div><h2>Pengumuman RT</h2><p class="muted">Buat kabar lingkungan, simpan draf, dan pratinjau informasi warga.</p><a class="button" href="{{ route('announcements.index') }}">Kelola pengumuman</a></section>@endif
@if(\App\Support\StaffAccess::allows(auth()->user(), 'registry'))
<section class="panel"><div class="panel-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true"><path d="M3 11 12 3l9 8v9H3zM9 20v-6h6v6"/></svg></div><h2>Daftar rumah</h2><p class="muted">Kelola nomor dan lokasi rumah, serta status aktif atau nonaktif.</p><a class="button" href="{{ route('houses.index') }}">Buka daftar rumah</a></section>@endif
<section class="panel"><p class="eyebrow">Tahap pengembangan</p><h2>Fondasi Papan Warga</h2><p class="muted">Akun warga, rumah, keluarga, anggota dan pengumuman tersedia. Iuran, kas, agenda dan aduan sudah tersedia dalam pengembangan lokal.</p><span class="badge off">Belum siap produksi</span></section>
</div>
@endsection