<li class="nav-main-item">
    <a class="nav-main-link nav-main-link-submenu" data-toggle="submenu" href="#">
        <i class="nav-main-link-icon fa fa-user-clock"></i>
        <span class="nav-main-link-name">Personnel</span>
    </a>
    <ul class="nav-main-submenu">
        <li class="nav-main-item"><a class="nav-main-link" href="{{ route('gardes.index') }}"><span class="nav-main-link-name">Gardes et astreintes</span></a></li>
        @if(auth()->user()->hasRole(['super_admin', 'superadmin', 'admin', 'medecin']) || auth()->user()->can('rendezvous.create'))
        <li class="nav-main-item"><a class="nav-main-link" href="{{ route('emploi-du-temps.index') }}"><span class="nav-main-link-name">Emploi du temps</span></a></li>
        @endif
    </ul>
</li>
