<nav id="sidebar" aria-label="Main Navigation">
    <!-- En-tête -->
    <div class="bg-header-dark">
        <div class="content-header bg-white-5">
            <a class="fw-semibold text-white tracking-wide d-flex align-items-center" href="{{ route('dashboard') }}">
                <img src="{{ asset('image/logo/logo1.png') }}" class="smini-hidden ms-2 px-2 py-1 rounded"
                    style="max-height: 50px; background-color: transparent;" alt="Mali Kènèya Hub">
            </a>
            <div class="d-flex align-items-center gap-1">
                <div class="dropdown">
                    <button class="btn btn-sm btn-alt-secondary" data-bs-toggle="dropdown">
                        <i class="far fa-fw fa-moon"></i>
                    </button>
                    <div class="dropdown-menu dropdown-menu-end smini-hide border-0">
                        <button class="dropdown-item" data-toggle="layout" data-action="dark_mode_off">Clair</button>
                        <button class="dropdown-item" data-toggle="layout" data-action="dark_mode_on">Sombre</button>
                        <button class="dropdown-item" data-toggle="layout" data-action="dark_mode_system">Système</button>
                    </div>
                </div>
                <button class="btn btn-sm btn-alt-secondary d-lg-none" data-toggle="layout" data-action="sidebar_close">
                    <i class="fa fa-times-circle"></i>
                </button>
            </div>
        </div>
    </div>

    <!-- Contenu -->
    <div class="js-sidebar-scroll">
        <div class="content-side">
            {{-- Liens de la catégorie choisie dans les onglets du haut (voir App\Support\MenuCategories) --}}
            @php $menu = $menu ?? \App\Support\MenuCategories::construire(); @endphp
            @foreach($menu['categories'] as $cle => $categorie)
                <div class="menu-categorie" data-categorie="{{ $cle }}" @if($cle !== ($menu['active'] ?? array_key_first($menu['categories']))) hidden @endif>
                    <div class="menu-categorie-titre">
                        <i class="fa {{ $categorie['icone'] }} me-2"></i>{{ $categorie['label'] }}
                    </div>
                    <ul class="nav-main">
                        {!! $categorie['html'] !!}
                    </ul>
                </div>
            @endforeach
        </div>
    </div>
</nav>
