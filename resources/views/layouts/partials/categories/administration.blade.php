@if(auth()->user()->hasModuleAccess('asaco') && auth()->user()->can('asaco.view'))
    <li class="nav-main-item">
        <a class="nav-main-link {{ request()->routeIs('asaco.*') ? 'active' : '' }}" href="{{ route('asaco.index') }}">
            <i class="nav-main-link-icon fa fa-people-group"></i>
            <span class="nav-main-link-name">ASACO</span>
        </a>
    </li>
@endif

@if(auth()->user()->hasModuleAccess('parametre'))
    <li class="nav-main-item">
        <a class="nav-main-link {{ request()->routeIs('services.*') ? 'active' : '' }}" href="{{ route('services.index') }}">
            <i class="nav-main-link-icon fa fa-cogs"></i>
            <span class="nav-main-link-name">Paramètres</span>
        </a>
    </li>
@endif

@can('etablissements.gerer')
<li class="nav-main-item">
    <a class="nav-main-link {{ request()->routeIs('plateforme.*', 'admin.roles.*', 'admin.permissions.*') ? 'active' : '' }}" href="{{ route('plateforme.tableau') }}">
        <i class="nav-main-link-icon fa fa-building"></i>
        <span class="nav-main-link-name">Plateforme</span>
    </a>
</li>
@endcan
