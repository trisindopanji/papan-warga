<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>@yield('title') | Papan Warga</title><link rel="stylesheet" href="{{ asset('papan-warga.css') }}">
@include('partials.pwa-head')
</head>
<body class="resident-app"><a class="skip" href="#main-content">Lewati ke konten</a><header class="top"><div class="shell bar"><a class="brand" href="{{ route('resident.home') }}"><img src="{{ asset('logo-papan-warga.svg') }}" alt=""><div><strong>Papan Warga</strong><small>RUANG WARGA</small></div></a><div class="actions"><form method="post" action="{{ route('logout') }}">@csrf<button class="secondary" type="submit">Keluar</button></form></div></div></header>
<main id="main-content" class="shell content">@include('partials.help-community')<div class="notice help-warning" role="note"><strong>Simulasi lokal, bukan layanan darurat nyata.</strong> Tidak menghubungi petugas atau mengirim alarm di luar aplikasi. Dalam keadaan darurat sungguhan, hubungi layanan darurat setempat secara langsung.</div>
@if(session('success'))<div class="notice" role="status">{{ session('success') }}</div>@endif
@if($errors->any())<div class="notice error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
@yield('content')</main><footer class="shell foot"><a href="{{ route('resident.home') }}">Kembali ke beranda warga</a></footer>@include('partials.resident-nav')</body></html>
