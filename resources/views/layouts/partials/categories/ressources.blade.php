@if(auth()->user()->hasModuleAccess('rh'))
    @include('layouts.partials.menus.rh')
@endif

@if(auth()->user()->hasModuleAccess('maintenance'))
    @include('layouts.partials.menus.maintenance')
@endif

@can('syntheses.view')
<li class="nav-main-item">
    <a class="nav-main-link {{ request()->routeIs('syntheses.*') ? 'active' : '' }}" href="{{ route('syntheses.index') }}">
        <i class="nav-main-link-icon fa fa-route"></i>
        <span class="nav-main-link-name">Fiches de synthèse</span>
    </a>
</li>
@endcan

@can('referentiel.view')
<li class="nav-main-item">
    <a class="nav-main-link {{ request()->routeIs('guide-clinique.*') ? 'active' : '' }}" href="{{ route('guide-clinique.index') }}">
        <i class="nav-main-link-icon fa fa-stethoscope"></i>
        <span class="nav-main-link-name">Guide clinique</span>
    </a>
</li>
@endcan

@can('referentiel.view')
<li class="nav-main-item">
    <a class="nav-main-link {{ request()->routeIs('referentiel.*') ? 'active' : '' }}" href="{{ route('referentiel.index') }}">
        <i class="nav-main-link-icon fa fa-book-medical"></i>
        <span class="nav-main-link-name">Guide des médicaments</span>
    </a>
</li>
@endcan
