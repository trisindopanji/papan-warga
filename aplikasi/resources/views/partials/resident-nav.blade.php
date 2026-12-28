<nav class="mobile-nav resident-nav" aria-label="Navigasi warga">
<a href="{{ route('resident.home') }}" @if(request()->routeIs('resident.home')) aria-current="page" @endif>@include('partials.menu-icon',['icon'=>'home'])<span>Beranda</span></a>
<a href="{{ route('agenda.resident') }}" @if(request()->routeIs('agenda.resident')) aria-current="page" @endif>@include('partials.menu-icon',['icon'=>'calendar'])<span>Agenda</span></a>
<a href="{{ route('complaints.index') }}" @if(request()->routeIs('complaints.*')) aria-current="page" @endif>@include('partials.menu-icon',['icon'=>'chat'])<span>Aduan</span></a>
@if(app()->environment('local','testing'))
<a href="{{ route('help.index') }}" @if(request()->routeIs('help.*')) aria-current="page" @endif>@include('partials.menu-icon',['icon'=>'alert'])<span>Bantuan</span></a>
@endif
</nav>