@extends('layouts.app')

@section('titre')
    ⚙️ Configuration - Caisses et comptes
@endsection

@section('content')
    <div class="container mt-4">
        <div class="row">
            @include('layouts.partials.configside')
            <div class="col-xl-9 col-lg-8">
                @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
                @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

                <p class="text-muted small">
                    Chaque opération de caisse est imputée au compte de sa nature : par exemple, les consultations au compte « Prestations »
                    et les médicaments au compte « Médicaments ». Les soldes des comptes restent séparés. Sans compte paramétré, la caisse fonctionne en un seul compte.
                </p>

                {{-- 1. Comptes --}}
                <div class="block block-rounded">
                    <div class="block-header block-header-default"><h3 class="block-title">1. Comptes</h3></div>
                    <div class="block-content">
                        <form method="POST" action="{{ route('guichets.comptes.store') }}" class="d-flex gap-2 mb-3">
                            @csrf
                            <input type="text" name="libelle" class="form-control" placeholder="Ex. Prestations, Médicaments" maxlength="100" required>
                            <button class="btn btn-primary text-nowrap">Ajouter un compte</button>
                        </form>
                        <table class="table table-sm table-bordered">
                            @forelse($comptes as $c)
                                <tr>
                                    <td>{{ $c->libelle }}</td>
                                    <td class="text-end text-nowrap">Solde : <strong>{{ number_format($soldes[$c->id], 0, ',', ' ') }} F CFA</strong></td>
                                    <td class="text-center">{!! $c->actif ? '<span class="badge bg-success">Actif</span>' : '<span class="badge bg-secondary">Inactif</span>' !!}</td>
                                    <td class="text-end"><form method="POST" action="{{ route('guichets.comptes.basculer', $c) }}">@csrf<button class="btn btn-sm btn-outline-secondary">{{ $c->actif ? 'Désactiver' : 'Activer' }}</button></form></td>
                                </tr>
                            @empty
                                <tr><td class="text-muted">Aucun compte : toutes les opérations vont dans la même caisse.</td></tr>
                            @endforelse
                        </table>
                    </div>
                </div>

                {{-- 2. Affectation --}}
                @if($comptes->where('actif', true)->isNotEmpty())
                    <div class="block block-rounded">
                        <div class="block-header block-header-default"><h3 class="block-title">2. Affectation des opérations</h3></div>
                        <div class="block-content">
                            <form method="POST" action="{{ route('guichets.affectations') }}">
                                @csrf
                                <table class="table table-sm table-vcenter">
                                    <thead><tr><th>Opération</th><th style="width: 45%">Compte</th></tr></thead>
                                    @foreach($natures as $nature => $libelle)
                                        <tr>
                                            <td>{{ $libelle }}</td>
                                            <td>
                                                <select name="affectations[{{ $nature }}]" class="form-select form-select-sm no-select2">
                                                    <option value="">— Non affectée —</option>
                                                    @foreach($comptes->where('actif', true) as $c)
                                                        <option value="{{ $c->id }}" @selected(($affectations[$nature] ?? null) == $c->id)>{{ $c->libelle }}</option>
                                                    @endforeach
                                                </select>
                                            </td>
                                        </tr>
                                    @endforeach
                                </table>
                                <div class="text-end mb-3"><button class="btn btn-primary"><i class="fa fa-save me-1"></i> Enregistrer l'affectation</button></div>
                            </form>
                        </div>
                    </div>
                @endif

                {{-- 3. Caisses --}}
                <div class="block block-rounded">
                    <div class="block-header block-header-default"><h3 class="block-title">{{ $comptes->isNotEmpty() ? '3. ' : '' }}Caisses (guichets)</h3></div>
                    <div class="block-content">
                        @unless(\App\Models\Etablissement::courant()->parametre('caisse.multi_guichets'))
                            <div class="alert alert-info small">La règle « Plusieurs guichets de caisse » est désactivée : la caisse n'est pas demandée à l'ouverture.</div>
                        @endunless
                        <form method="POST" action="{{ route('guichets.store') }}" class="d-flex gap-2 mb-3">
                            @csrf
                            <input type="text" name="nom" class="form-control" placeholder="Ex. Caisse de l'accueil, Caisse du dépôt" required>
                            <button class="btn btn-primary text-nowrap">Ajouter une caisse</button>
                        </form>
                        <table class="table table-sm table-bordered table-vcenter">
                            @forelse($guichets as $g)
                                <tr>
                                    <td>{{ $g->nom }}</td>
                                    @if($comptes->isNotEmpty())
                                        <td>
                                            <form method="POST" action="{{ route('guichets.comptes', $g) }}" class="d-flex flex-wrap align-items-center gap-3">
                                                @csrf
                                                @foreach($comptes->where('actif', true) as $c)
                                                    <div class="form-check mb-0">
                                                        <input class="form-check-input" type="checkbox" name="comptes[]" value="{{ $c->id }}" id="g{{ $g->id }}c{{ $c->id }}" @checked($g->comptes->contains('id', $c->id))>
                                                        <label class="form-check-label small" for="g{{ $g->id }}c{{ $c->id }}">{{ $c->libelle }}</label>
                                                    </div>
                                                @endforeach
                                                <button class="btn btn-sm btn-alt-primary">Enregistrer</button>
                                            </form>
                                            <div class="form-text mt-0">{{ $g->comptes->isEmpty() ? 'Aucune case cochée : cette caisse encaisse tous les comptes.' : 'Encaisse seulement : ' . $g->comptes->pluck('libelle')->implode(', ') }}</div>
                                        </td>
                                    @endif
                                    <td class="text-center">{!! $g->actif ? '<span class="badge bg-success">Active</span>' : '<span class="badge bg-secondary">Inactive</span>' !!}</td>
                                    <td class="text-end"><form method="POST" action="{{ route('guichets.basculer', $g) }}">@csrf<button class="btn btn-sm btn-outline-secondary">{{ $g->actif ? 'Désactiver' : 'Activer' }}</button></form></td>
                                </tr>
                            @empty
                                <tr><td class="text-muted">Aucune caisse.</td></tr>
                            @endforelse
                        </table>
                    </div>
                </div>

                {{-- 4. Comptes bancaires --}}
                @if($comptes->isNotEmpty())
                    <div class="block block-rounded">
                        <div class="block-header block-header-default"><h3 class="block-title">4. Comptes bancaires</h3></div>
                        <div class="block-content">
                            <p class="text-muted small">L'argent de chaque compte de caisse est déposé sur son propre compte bancaire (Caisse → Dépôts en banque).</p>
                            <form method="POST" action="{{ route('guichets.banques.store') }}" class="row g-2 mb-3">
                                @csrf
                                <div class="col-md-3">
                                    <select name="compte_caisse_id" class="form-select no-select2" required>
                                        <option value="">Compte de caisse…</option>
                                        @foreach($comptes->where('actif', true) as $c)<option value="{{ $c->id }}" @selected(old('compte_caisse_id') == $c->id)>{{ $c->libelle }}</option>@endforeach
                                    </select>
                                </div>
                                <div class="col-md-3"><input type="text" name="banque" class="form-control" placeholder="Banque (ex. BNDA)" value="{{ old('banque') }}" maxlength="100" required></div>
                                <div class="col-md-2"><input type="text" name="numero" class="form-control" placeholder="N° de compte" value="{{ old('numero') }}" maxlength="50" required></div>
                                <div class="col-md-2"><input type="text" name="intitule" class="form-control" placeholder="Intitulé" value="{{ old('intitule') }}" maxlength="150"></div>
                                <div class="col-md-2"><button class="btn btn-primary w-100">Ajouter</button></div>
                            </form>
                            <table class="table table-sm table-bordered table-vcenter">
                                @forelse($comptesBancaires as $b)
                                    <tr>
                                        <td>{{ $b->libelleComplet() }}{{ $b->intitule ? ' — ' . $b->intitule : '' }}</td>
                                        <td>Compte « {{ $b->compte->libelle ?? '—' }} »</td>
                                        <td class="text-center">{!! $b->actif ? '<span class="badge bg-success">Actif</span>' : '<span class="badge bg-secondary">Inactif</span>' !!}</td>
                                        <td class="text-end"><form method="POST" action="{{ route('guichets.banques.basculer', $b) }}">@csrf<button class="btn btn-sm btn-outline-secondary">{{ $b->actif ? 'Désactiver' : 'Activer' }}</button></form></td>
                                    </tr>
                                @empty
                                    <tr><td class="text-muted">Aucun compte bancaire.</td></tr>
                                @endforelse
                            </table>
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </div>
@endsection
