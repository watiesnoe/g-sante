@if(auth()->user()->hasModuleAccess('ordonnance'))
    @include('layouts.partials.menus.ordonnance')
@endif

@if(auth()->user()->hasModuleAccess('examens'))
    @include('layouts.partials.menus.examens')
@endif

@if(auth()->user()->hasModuleAccess('stock'))
    @include('layouts.partials.menus.stock')
@endif

@if(auth()->user()->hasModuleAccess('paiements'))
    @include('layouts.partials.menus.paiements')
@endif
