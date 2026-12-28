{{-- Onglets des catégories du menu : un clic affiche les liens de la catégorie dans la barre latérale --}}
@php $menu = $menu ?? \App\Support\MenuCategories::construire(); @endphp
@if(count($menu['categories']) > 1)
    @php $ongletActif = $menu['active'] ?? array_key_first($menu['categories']); @endphp
    <div class="menu-onglets bg-body-extra-light border-bottom" data-categorie-page="{{ $menu['active'] }}">
        <div class="menu-onglets-defilement" role="tablist" aria-label="Catégories du menu">
            @foreach($menu['categories'] as $cle => $categorie)
                <button type="button" role="tab" class="menu-onglet {{ $cle === $ongletActif ? 'active' : '' }}"
                        data-categorie="{{ $cle }}" aria-selected="{{ $cle === $ongletActif ? 'true' : 'false' }}">
                    <i class="fa {{ $categorie['icone'] }}"></i>
                    <span>{{ $categorie['label'] }}</span>
                </button>
            @endforeach
        </div>
    </div>

    <style>
        .menu-onglets { position: sticky; top: 4rem; z-index: 1020; }
        .menu-onglets-defilement { display: flex; gap: .25rem; overflow-x: auto; padding: 0 1rem; scrollbar-width: none; }
        .menu-onglets-defilement::-webkit-scrollbar { display: none; }
        .menu-onglet {
            display: inline-flex; align-items: center; gap: .5rem; white-space: nowrap;
            padding: .85rem 1rem .75rem; border: 0; border-bottom: 3px solid transparent;
            background: none; color: inherit; opacity: .7; font-weight: 600; font-size: .875rem;
        }
        .menu-onglet:hover { opacity: 1; }
        .menu-onglet.active { opacity: 1; color: var(--bs-primary, #0665d0); border-bottom-color: currentColor; }
        .menu-categorie-titre {
            font-size: .875rem; font-weight: 700; text-transform: uppercase; letter-spacing: .06em;
            opacity: .55; padding: .75rem .625rem .25rem;
        }
        .sidebar-mini .menu-categorie-titre { display: none; }
    </style>

    <script>
        (function () {
            var onglets = document.querySelectorAll('.menu-onglet');
            var groupes = document.querySelectorAll('#sidebar .menu-categorie');

            function afficher(cle) {
                var existe = false;
                groupes.forEach(function (g) { if (g.dataset.categorie === cle) existe = true; });
                if (!existe) return false;
                groupes.forEach(function (g) { g.hidden = g.dataset.categorie !== cle; });
                onglets.forEach(function (o) {
                    var actif = o.dataset.categorie === cle;
                    o.classList.toggle('active', actif);
                    o.setAttribute('aria-selected', actif ? 'true' : 'false');
                });
                try { localStorage.setItem('menuCategorie', cle); } catch (e) {}
                return true;
            }

            onglets.forEach(function (o) {
                o.addEventListener('click', function () {
                    afficher(o.dataset.categorie);
                    // Sur téléphone la barre latérale est fermée : on l'ouvre pour montrer les liens.
                    if (window.innerWidth < 992 && window.Dashmix && Dashmix.layout) {
                        Dashmix.layout('sidebar_open');
                    }
                });
            });

            // Page sans catégorie connue : on reprend le dernier onglet choisi.
            var barre = document.querySelector('.menu-onglets');
            if (barre && !barre.dataset.categoriePage) {
                try { var memo = localStorage.getItem('menuCategorie'); if (memo) afficher(memo); } catch (e) {}
            } else if (barre) {
                try { localStorage.setItem('menuCategorie', barre.dataset.categoriePage); } catch (e) {}
            }
        })();
    </script>
@endif
