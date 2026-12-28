<div class="notice community-location" data-shared-location>
@if($loc['house'])<strong>{{ $loc['house_verified'] ? 'Rumah terdaftar pelapor' : 'Nomor rumah dilaporkan (belum terverifikasi)' }}: {{ $loc['house'] }}</strong>@else<strong>Nomor rumah belum tersedia</strong>@endif
@if($loc['landmark'])<p>Patokan kejadian: {{ $loc['landmark'] }}</p>@endif
@if($loc['gps'])
<p>GPS: {{ number_format($loc['gps']['latitude'],6,'.','') }}, {{ number_format($loc['gps']['longitude'],6,'.','') }} (akurasi sekitar {{ round($loc['gps']['accuracy_m']) }} m)</p>
<p class="hint">Titik saat laporan dibuat: {{ $loc['gps']['time'] }}. Lokasi dari perangkat, belum diverifikasi; bukan pelacakan langsung.</p>
<a class="button secondary" rel="noopener noreferrer" referrerpolicy="no-referrer" target="_blank" href="https://www.google.com/maps/search/?api=1&amp;query={{ rawurlencode($loc['gps']['latitude'].','.$loc['gps']['longitude']) }}">Buka titik di Google Maps</a>
@else<p class="hint">GPS tidak tersedia. Gunakan patokan yang dilaporkan dan konfirmasi titik kejadian dengan pengurus. Rumah terdaftar bukan bukti lokasi kejadian.</p>@endif
</div>
