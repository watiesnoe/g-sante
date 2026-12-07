@if(auth()->user()->hasModuleAccess('consultation'))
    @include('layouts.partials.menus.consultation')
@endif

@if(auth()->user()->hasModuleAccess('urgences'))
    @include('layouts.partials.menus.urgences')
@endif

@if(auth()->user()->hasModuleAccess('hospitalisation'))
    @include('layouts.partials.menus.hospitalisation')
@endif

@if(auth()->user()->hasModuleAccess('maternity'))
    @include('layouts.partials.menus.maternity')
@endif

@if(auth()->user()->hasModuleAccess('bloc'))
    @include('layouts.partials.menus.bloc')
@endif

@if(auth()->user()->hasModuleAccess('references'))
    @include('layouts.partials.menus.references')
@endif

@if(auth()->user()->hasModuleAccess('transfert'))
    @include('layouts.partials.menus.transfert')
@endif

@if(auth()->user()->hasModuleAccess('infectiologie'))
    @include('layouts.partials.menus.infectiologie')
@endif
