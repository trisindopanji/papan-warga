@if(app()->environment('local','testing') && auth()->user()?->role === 'warga' && auth()->user()->resident_status === 'approved' && (int) auth()->user()->community_id === 1 && session('resident_access_version') === (int) auth()->user()->resident_access_version)
<section class="live-alert resident-live community-live" data-help-live="community" data-ticket-url="{{ route('help.stream-ticket', [], false) }}" data-url="{{ route('help.community-live', [], false) }}" aria-label="Pemberitahuan bantuan seluruh RT">
    <div><strong>@include('partials.menu-icon',['icon'=>'alert']) Bantuan lingkungan (simulasi)</strong><p data-live-message role="status" aria-live="polite">Memeriksa laporan RT...</p><p data-community-quick class="hint" hidden></p><p data-live-connection class="hint">Pembaruan saat halaman terbuka.</p></div>
    <a class="button secondary" href="{{ route('help.community') }}">Pantau status RT</a>
</section>
<script defer src="{{ asset('help-live.js') }}"></script><script defer src="{{ asset('help-stream-client.js') }}"></script>
@endif
