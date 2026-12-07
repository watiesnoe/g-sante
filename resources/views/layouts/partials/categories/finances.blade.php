@if(auth()->user()->hasModuleAccess('caisse'))
    @include('layouts.partials.menus.caisse')
@endif

@if(auth()->user()->hasModuleAccess('finances'))
    @include('layouts.partials.menus.finances')
@endif

@if(auth()->user()->hasModuleAccess('tiers_payants'))
    @include('layouts.partials.menus.tiers_payants')
@endif

@if(auth()->user()->can('rapports.mensuel'))
    <li class="nav-main-item">
        <a class="nav-main-link {{ request()->routeIs('rapports-mensuels.*') ? 'active' : '' }}" href="{{ route('rapports-mensuels.index') }}">
            <i class="nav-main-link-icon fa fa-file-medical-alt"></i>
            <span class="nav-main-link-name">Rapports mensuels</span>
        </a>
    </li>
@endif

@can('rapports.view')
    <li class="nav-main-item">
        <a class="nav-main-link {{ request()->routeIs('rapports.*') ? 'active' : '' }}" href="{{ route('rapports.index') }}">
            <i class="nav-main-link-icon fa fa-chart-bar"></i>
            <span class="nav-main-link-name">Rapports</span>
        </a>
    </li>
@endcan
