<li class="nav-main-item">
    <a class="nav-main-link {{ request()->routeIs('dashboard') ? 'active' : '' }}" href="{{ route('dashboard') }}">
        <i class="nav-main-link-icon fa fa-home"></i>
        <span class="nav-main-link-name">Tableau de bord</span>
    </a>
</li>

@if(auth()->user()->hasModuleAccess('patient'))
    @include('layouts.partials.menus.patient')
@endif

@if(auth()->user()->hasModuleAccess('ticket'))
    @include('layouts.partials.menus.ticket')
@endif

@if(auth()->user()->hasModuleAccess('rendezvous'))
    @include('layouts.partials.menus.rendezvous')
@endif
