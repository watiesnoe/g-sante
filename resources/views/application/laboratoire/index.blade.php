@extends('layouts.app')

@section('title_page', 'Laboratoire et imagerie')

@section('content')
    <div class="content">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <h2 class="h3 fw-bold mb-0"><i class="fa fa-flask me-2"></i>Laboratoire et imagerie</h2>
            <form method="GET" class="d-flex flex-wrap gap-2" id="filtres-laboratoire">
                <input type="search" name="q" value="{{ request('q') }}" class="form-control form-control-sm" style="min-width: 260px"
                       placeholder="Patient, n° dossier, examen, prescripteur…" autocomplete="off" aria-label="Rechercher">
                <select name="type" class="form-select form-select-sm no-select2">
                    <option value="">Labo + imagerie</option>
                    <option value="laboratoire" {{ request('type') === 'laboratoire' ? 'selected' : '' }}>Laboratoire</option>
                    <option value="imagerie" {{ request('type') === 'imagerie' ? 'selected' : '' }}>Imagerie</option>
                </select>
                @can('consultations.create')
                    <select name="mes" class="form-select form-select-sm no-select2">
                        <option value="">Tous les prescripteurs</option>
                        <option value="1" {{ request()->boolean('mes') ? 'selected' : '' }}>Mes prescriptions</option>
                    </select>
                @endcan
                <select name="statut" class="form-select form-select-sm no-select2">
                    <option value="en_cours" {{ $statut === 'en_cours' ? 'selected' : '' }}>À traiter</option>
                    @foreach(\App\Models\PrescriptionExamen::STATUTS as $code => $libelle)
                        <option value="{{ $code }}" {{ $statut === $code ? 'selected' : '' }}>{{ $libelle }}</option>
                    @endforeach
                </select>
            </form>
        </div>
        <div id="laboratoire-message" role="status" aria-live="polite"></div>
        @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
        @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif

        <div class="block block-rounded"><div class="block-content block-content-full">
            <div class="d-flex justify-content-between align-items-center mb-2 small text-muted">
                <span id="laboratoire-compte">{{ $examens->count() }} examen(s){{ $examens->count() >= 300 ? ' — 300 au plus, précisez la recherche' : '' }}</span>
                <span id="laboratoire-chargement" class="d-none"><i class="fa fa-spinner fa-spin me-1"></i>Recherche…</span>
            </div>
            <table class="table table-sm table-bordered table-striped table-vcenter">
                <thead><tr><th>Demandé le</th><th>Patient</th><th>Examen</th><th>Prescripteur</th><th>Statut</th><th>Résultat</th><th class="text-center">Actions</th></tr></thead>
                <tbody id="laboratoire-lignes">
                    @include('application.laboratoire._lignes')
                </tbody>
            </table>
        </div></div>
    </div>
@endsection

@section('scripts')
    <script>
        // Filtres et recherche sans recharger la page ; l'adresse reste à jour (lien partageable, retour arrière)
        (function () {
            const form = document.getElementById('filtres-laboratoire');
            const tbody = document.getElementById('laboratoire-lignes');
            const compte = document.getElementById('laboratoire-compte');
            const chargement = document.getElementById('laboratoire-chargement');
            let minuterie = null, requete = null;

            function rafraichir() {
                const params = new URLSearchParams(new FormData(form));
                for (const [cle, valeur] of [...params]) { if (valeur === '') params.delete(cle); }
                const url = form.action.split('?')[0] + (params.toString() ? '?' + params : '');
                history.replaceState(null, '', url);

                if (requete) requete.abort();
                requete = new AbortController();
                chargement.classList.remove('d-none');
                fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, signal: requete.signal })
                    .then(r => { if (!r.ok) throw new Error(r.status); return r.text(); })
                    .then(html => {
                        tbody.innerHTML = html;
                        const n = tbody.querySelectorAll('tr[data-examen]').length;
                        compte.textContent = n + ' examen(s)' + (n >= 300 ? ' — 300 au plus, précisez la recherche' : '');
                    })
                    .catch(e => { if (e.name !== 'AbortError') window.location = url; })
                    .finally(() => chargement.classList.add('d-none'));
            }

            form.addEventListener('submit', e => { e.preventDefault(); clearTimeout(minuterie); rafraichir(); });
            form.querySelectorAll('select').forEach(s => s.addEventListener('change', rafraichir));
            form.q.addEventListener('input', () => { clearTimeout(minuterie); minuterie = setTimeout(rafraichir, 300); });

            // Boutons des lignes (Prélevé, Réalisé, Annuler, Valider…) : envoi en AJAX, puis le tableau est rafraîchi
            const zoneMessage = document.getElementById('laboratoire-message');
            function message(texte, reussi) {
                const div = document.createElement('div');
                div.className = 'alert alert-' + (reussi ? 'success' : 'danger') + ' alert-dismissible';
                div.textContent = texte;
                const fermer = document.createElement('button');
                fermer.type = 'button'; fermer.className = 'btn-close'; fermer.setAttribute('data-bs-dismiss', 'alert'); fermer.setAttribute('aria-label', 'Fermer');
                div.appendChild(fermer);
                zoneMessage.replaceChildren(div);
                if (reussi) setTimeout(() => div.remove(), 5000);
            }

            tbody.addEventListener('submit', function (e) {
                const action = e.target;
                if (action.tagName !== 'FORM' || action.method.toLowerCase() !== 'post') return;
                e.preventDefault();
                if (action.classList.contains('form-annuler-examen') && !action.motif.value) {
                    const motif = prompt('Motif de l\'annulation (obligatoire) :');
                    if (!motif || !motif.trim()) return;
                    action.motif.value = motif.trim();
                }
                const bouton = action.querySelector('button');
                if (bouton) bouton.disabled = true;
                fetch(action.action, {
                    method: 'POST', body: new FormData(action),
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                })
                    .then(r => r.json().catch(() => ({})).then(d => ({ ok: r.ok, statut: r.status, d })))
                    .then(({ ok, statut, d }) => {
                        if (statut === 419 || statut === 401) { window.location.reload(); return; }
                        const texte = d.message || (d.errors ? Object.values(d.errors).flat()[0] : 'Action impossible.');
                        message(texte, ok);
                        rafraichir();
                    })
                    .catch(() => { message('Serveur injoignable : réessayez.', false); if (bouton) bouton.disabled = false; });
            });
        })();
    </script>
@endsection
