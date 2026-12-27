@if(\App\Support\HelpPush::ready())
<section class="panel residence-card" data-help-push data-public="{{ config('papan-push.public') }}" data-url="{{ route('help.push.store',[],false) }}" data-csrf="{{ csrf_token() }}">
<h2>Notifikasi latihan di perangkat</h2><p class="muted">Aktifkan pada perangkat pribadi. Keluar dari akun menonaktifkan semua langganan akun; aktifkan lagi setelah masuk. Notifikasi tidak mencantumkan nama atau lokasi. Pengiriman tidak menjamin tampil atau ditanggapi.</p><p data-push-status role="status">Memeriksa dukungan browser...</p><button type="button" data-push-enable disabled>Aktifkan notifikasi</button> <button type="button" data-push-disable class="secondary" disabled>Nonaktifkan</button></section>
<script defer src="{{ asset('help-push.js') }}"></script>
@endif