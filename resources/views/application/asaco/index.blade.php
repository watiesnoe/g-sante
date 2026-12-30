@extends('layouts.app')

@section('titre')
    ASACO
@endsection

@php
    use App\Models\MandatAsaco;
@endphp

@section('content')
<main id="main-container">
    <div class="content">
        <h2 class="h3 fw-bold mb-1">{{ $asaco->nom ?: 'ASACO' }}{{ $asaco->sigle ? ' (' . $asaco->sigle . ')' : '' }}</h2>
        <p class="text-muted mb-3">Association de santé communautaire qui gère le CSCOM : ses organes, ses membres et leurs mandats.</p>

        @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
        @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
        @if(session('identifiants'))
            <div class="alert alert-warning">
                <strong>Identifiants à remettre à l'élu</strong> (ils ne seront plus affichés) :
                adresse <code>{{ session('identifiants')['email'] }}</code>, mot de passe provisoire <code>{{ session('identifiants')['mot_de_passe'] }}</code>.
                Il devra le changer à sa première connexion.
            </div>
        @endif

        {{-- Composition des organes --}}
        <div class="block block-rounded">
            <div class="block-header block-header-default"><h3 class="block-title">Organes en fonction</h3></div>
            <div class="block-content block-content-full">
                <div class="row g-3">
                    @foreach(MandatAsaco::ORGANES as $organe => $libelle)
                        <div class="col-md-6">
                            <h5 class="mb-2">{{ $libelle }}</h5>
                            <table class="table table-sm table-bordered table-vcenter mb-0">
                                @forelse(($parOrgane[$organe] ?? collect())->sortBy(fn($m) => array_search($m->fonction, array_keys(MandatAsaco::FONCTIONS))) as $m)
                                    <tr>
                                        <td class="text-nowrap">{{ MandatAsaco::FONCTIONS[$m->fonction] ?? $m->fonction }}</td>
                                        <td>
                                            {{ $m->membre->nomComplet() }}
                                            @if($m->voix === 'consultative')<span class="badge bg-secondary">voix consultative</span>@endif
                                            <div class="fs-xs text-muted">depuis le {{ $m->date_debut->format('d/m/Y') }}{{ $m->date_fin ? ', jusqu\'au ' . $m->date_fin->format('d/m/Y') : '' }}</div>
                                        </td>
                                        @if($peutGerer)
                                            <td class="text-end">
                                                <button class="btn btn-sm btn-alt-secondary" type="button" data-bs-toggle="collapse" data-bs-target="#clore{{ $m->id }}">Clore</button>
                                            </td>
                                        @endif
                                    </tr>
                                    @if($peutGerer)
                                        <tr class="collapse" id="clore{{ $m->id }}">
                                            <td colspan="3">
                                                <form method="POST" action="{{ route('asaco.mandats.clore', $m) }}" class="d-flex gap-2">
                                                    @csrf
                                                    <input type="date" name="clos_le" class="form-control form-control-sm" value="{{ now()->toDateString() }}" max="{{ now()->toDateString() }}" required>
                                                    <input type="text" name="motif_cloture" class="form-control form-control-sm" placeholder="Motif (fin de mandat, démission…)" maxlength="255" required>
                                                    <button class="btn btn-sm btn-danger">Clore</button>
                                                </form>
                                            </td>
                                        </tr>
                                    @endif
                                @empty
                                    <tr><td class="text-muted">Aucun mandat en cours.</td></tr>
                                @endforelse
                            </table>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        {{-- Membres --}}
        <div class="block block-rounded">
            <div class="block-header block-header-default"><h3 class="block-title">Membres</h3></div>
            <div class="block-content block-content-full">
                <p class="text-muted small">
                    Seuls le <strong>président</strong> et le <strong>trésorier</strong> en mandat ont un compte de connexion. Leurs droits
                    (validation des dépenses, livre de caisse, dépôts) prennent fin avec le mandat. Ils ne voient jamais les dossiers des patients.
                </p>
                <table class="table table-sm table-bordered table-vcenter">
                    <thead><tr><th>Membre</th><th>Téléphone</th><th>Village / quartier</th><th>Mandats en cours</th><th>Compte de connexion</th></tr></thead>
                    <tbody>
                        @forelse($membres as $mb)
                            @php
                                $actuels = $mb->mandats->filter->enCours();
                                $avecCompte = $actuels->contains(fn($m) => isset(MandatAsaco::FONCTIONS_AVEC_COMPTE[$m->fonction]));
                            @endphp
                            <tr>
                                <td>{{ $mb->nomComplet() }}<div class="fs-xs text-muted">{{ $mb->profession }}</div></td>
                                <td>{{ $mb->telephone ?: '—' }}</td>
                                <td>{{ $mb->village ?: '—' }}</td>
                                <td class="small">
                                    {{ $actuels->map(fn($m) => (MandatAsaco::FONCTIONS[$m->fonction] ?? $m->fonction) . ' — ' . (MandatAsaco::ORGANES[$m->organe] ?? $m->organe))->implode(' ; ') ?: '—' }}
                                </td>
                                <td>
                                    @if($mb->user)
                                        {{ $mb->user->email }}
                                        {!! $mb->user->statut === 'actif' ? '<span class="badge bg-success">Actif</span>' : '<span class="badge bg-secondary">Désactivé</span>' !!}
                                    @elseif($avecCompte && $peutGerer)
                                        <form method="POST" action="{{ route('asaco.membres.compte', $mb) }}" class="d-flex gap-1">
                                            @csrf
                                            <input type="email" name="email" class="form-control form-control-sm" placeholder="Adresse de connexion" required>
                                            <button class="btn btn-sm btn-primary text-nowrap">Créer le compte</button>
                                        </form>
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-muted">Aucun membre enregistré.</td></tr>
                        @endforelse
                    </tbody>
                </table>

                @if($peutGerer)
                    <div class="row g-4 mt-1">
                        <div class="col-lg-5">
                            <h5>Ajouter un membre</h5>
                            <form method="POST" action="{{ route('asaco.membres.store') }}" class="row g-2">
                                @csrf
                                <div class="col-6"><input type="text" name="prenom" class="form-control" placeholder="Prénom" maxlength="100" required></div>
                                <div class="col-6"><input type="text" name="nom" class="form-control" placeholder="Nom" maxlength="100" required></div>
                                <div class="col-6"><input type="text" name="telephone" class="form-control" placeholder="Téléphone" maxlength="30"></div>
                                <div class="col-6"><input type="text" name="village" class="form-control" placeholder="Village / quartier" maxlength="100"></div>
                                <div class="col-12"><input type="text" name="profession" class="form-control" placeholder="Profession" maxlength="100"></div>
                                <div class="col-12"><button class="btn btn-primary">Ajouter le membre</button></div>
                            </form>
                        </div>
                        @if($membres->isNotEmpty())
                            <div class="col-lg-7">
                                <h5>Enregistrer un mandat</h5>
                                <form method="POST" id="form-mandat" class="row g-2" data-action="{{ route('asaco.mandats.store', '__ID__') }}"
                                      onsubmit="this.action = this.dataset.action.replace('__ID__', this.membre.value)">
                                    @csrf
                                    <div class="col-md-6">
                                        <label class="form-label">Membre</label>
                                        <select name="membre" class="form-select no-select2" required>
                                            <option value="">—</option>
                                            @foreach($membres as $mb)<option value="{{ $mb->id }}">{{ $mb->nomComplet() }}</option>@endforeach
                                        </select>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Organe</label>
                                        <select name="organe" class="form-select no-select2" required>
                                            @foreach(MandatAsaco::ORGANES as $cle => $libelle)<option value="{{ $cle }}" @selected($cle === 'comite_gestion')>{{ $libelle }}</option>@endforeach
                                        </select>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Fonction</label>
                                        <select name="fonction" class="form-select no-select2" required>
                                            @foreach(MandatAsaco::FONCTIONS as $cle => $libelle)<option value="{{ $cle }}">{{ $libelle }}</option>@endforeach
                                        </select>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Voix</label>
                                        <select name="voix" class="form-select no-select2">
                                            @foreach(MandatAsaco::VOIX as $cle => $libelle)<option value="{{ $cle }}">{{ $libelle }}</option>@endforeach
                                        </select>
                                    </div>
                                    <div class="col-md-6"><label class="form-label">Début</label><input type="date" name="date_debut" class="form-control" value="{{ now()->toDateString() }}" required></div>
                                    <div class="col-md-6"><label class="form-label">Fin prévue (statuts)</label><input type="date" name="date_fin" class="form-control"></div>
                                    <div class="col-12"><button class="btn btn-primary">Enregistrer le mandat</button></div>
                                </form>
                            </div>
                        @endif
                    </div>
                @endif
            </div>
        </div>

        {{-- Fiche --}}
        <div class="block block-rounded">
            <div class="block-header block-header-default"><h3 class="block-title">Fiche de l'association</h3></div>
            <div class="block-content block-content-full">
                <form method="POST" action="{{ route('asaco.update') }}" class="row g-2">
                    @csrf
                    <fieldset class="contents" @disabled(! $peutGerer) style="display: contents">
                        <div class="col-md-6"><label class="form-label">Nom</label><input type="text" name="nom" class="form-control" value="{{ old('nom', $asaco->nom) }}" maxlength="150" required></div>
                        <div class="col-md-2"><label class="form-label">Sigle</label><input type="text" name="sigle" class="form-control" value="{{ old('sigle', $asaco->sigle) }}" maxlength="30"></div>
                        <div class="col-md-4"><label class="form-label">Siège</label><input type="text" name="siege" class="form-control" value="{{ old('siege', $asaco->siege) }}" maxlength="150"></div>
                        <div class="col-md-4"><label class="form-label">N° de récépissé</label><input type="text" name="numero_recepisse" class="form-control" value="{{ old('numero_recepisse', $asaco->numero_recepisse) }}" maxlength="50"></div>
                        <div class="col-md-4"><label class="form-label">Date du récépissé</label><input type="date" name="date_recepisse" class="form-control" value="{{ old('date_recepisse', $asaco->date_recepisse?->toDateString()) }}"></div>
                        <div class="col-md-4"><label class="form-label">Assemblée constitutive</label><input type="date" name="date_assemblee_constitutive" class="form-control" value="{{ old('date_assemblee_constitutive', $asaco->date_assemblee_constitutive?->toDateString()) }}"></div>
                        @if($peutGerer)<div class="col-12"><button class="btn btn-primary"><i class="fa fa-save me-1"></i> Enregistrer</button></div>@endif
                    </fieldset>
                </form>
            </div>
        </div>

        {{-- Historique --}}
        @if($historique->isNotEmpty())
            <div class="block block-rounded">
                <div class="block-header block-header-default"><h3 class="block-title">Mandats terminés ou à venir</h3></div>
                <div class="block-content block-content-full">
                    <table class="table table-sm table-bordered">
                        <thead><tr><th>Membre</th><th>Organe</th><th>Fonction</th><th>Début</th><th>Fin</th><th>Motif</th></tr></thead>
                        <tbody>
                            @foreach($historique as $m)
                                <tr>
                                    <td>{{ $m->membre->nomComplet() }}</td>
                                    <td>{{ MandatAsaco::ORGANES[$m->organe] ?? $m->organe }}</td>
                                    <td>{{ MandatAsaco::FONCTIONS[$m->fonction] ?? $m->fonction }}</td>
                                    <td>{{ $m->date_debut->format('d/m/Y') }}</td>
                                    <td>{{ ($m->clos_le ?? $m->date_fin)?->format('d/m/Y') ?? '—' }}</td>
                                    <td>{{ $m->motif_cloture ?: ($m->date_debut->isFuture() ? 'À venir' : 'Fin prévue atteinte') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </div>
</main>
@endsection
