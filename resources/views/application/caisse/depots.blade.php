@extends('layouts.app')

@section('titre')
    Dépôts en banque
@endsection

@section('content')
<main id="main-container">
    <div class="content">
        <h2 class="h3 fw-bold mb-3">Dépôts en banque</h2>

        @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
        @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
        @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

        @if($comptesBancaires->where('actif', true)->isEmpty())
            <div class="alert alert-info">
                Aucun compte bancaire actif : ajoutez-en un dans <strong>Paramètres → Caisses et comptes</strong> (partie « Comptes bancaires »),
                rattaché au compte de caisse dont il reçoit l'argent.
            </div>
        @endif

        {{-- Situation par compte --}}
        <div class="block block-rounded">
            <div class="block-header block-header-default"><h3 class="block-title">Situation des comptes</h3></div>
            <div class="block-content block-content-full">
                <table class="table table-sm table-bordered table-vcenter mb-0">
                    <thead><tr><th>Compte</th><th class="text-end">En caisse</th><th class="text-end">Déposé, à confirmer</th><th class="text-end">Confirmé en banque</th><th>Comptes bancaires</th></tr></thead>
                    <tbody>
                        @foreach($comptes as $l)
                            <tr>
                                <td>{{ $l['compte']->libelle }}</td>
                                <td class="text-end fw-bold">{{ number_format($l['caisse'], 0, ',', ' ') }} F CFA</td>
                                <td class="text-end">{{ number_format($l['a_confirmer'], 0, ',', ' ') }}</td>
                                <td class="text-end">{{ number_format($l['confirme'], 0, ',', ' ') }}</td>
                                <td class="small">{{ $l['compte']->comptesBancaires->map->libelleComplet()->implode(', ') ?: '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <div class="form-text">« Confirmé en banque » est le total des dépôts confirmés depuis le début, et non le solde du relevé : la banque peut prélever des frais ou recevoir d'autres versements.</div>
            </div>
        </div>

        {{-- Nouveau dépôt --}}
        @php $peutGerer = \App\Http\Controllers\DepotBanqueController::peutGerer(); @endphp
        @if($peutGerer && $comptesBancaires->where('actif', true)->isNotEmpty())
            <div class="block block-rounded">
                <div class="block-header block-header-default"><h3 class="block-title">Nouveau dépôt</h3></div>
                <div class="block-content block-content-full">
                    <p class="text-muted small">
                        Le montant sort de votre caisse ouverte (sortie au livre de caisse du compte). Un autre responsable confirme ensuite le dépôt,
                        sur le bordereau visé par la banque ou le relevé.
                    </p>
                    <form method="POST" action="{{ route('depots.store') }}" enctype="multipart/form-data" class="row g-2">
                        @csrf
                        <div class="col-md-4">
                            <label class="form-label">Compte bancaire</label>
                            <select name="compte_bancaire_id" class="form-select no-select2" required>
                                <option value="">—</option>
                                @foreach($comptesBancaires->where('actif', true) as $b)
                                    <option value="{{ $b->id }}" @selected(old('compte_bancaire_id') == $b->id)>{{ $b->libelleComplet() }} (compte « {{ $b->compte->libelle ?? '—' }} »)</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Montant (F CFA)</label>
                            <input type="text" name="montant" class="form-control" value="{{ old('montant') }}" required>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Date du dépôt</label>
                            <input type="date" name="date_depot" class="form-control" value="{{ old('date_depot', now()->toDateString()) }}" max="{{ now()->toDateString() }}" required>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">N° de bordereau</label>
                            <input type="text" name="numero_bordereau" class="form-control" value="{{ old('numero_bordereau') }}" maxlength="50" required>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Déposant</label>
                            <input type="text" name="deposant" class="form-control" value="{{ old('deposant', auth()->user()->name) }}" maxlength="150" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Scan du bordereau (PDF ou photo, facultatif)</label>
                            <input type="file" name="bordereau" class="form-control" accept=".pdf,.jpg,.jpeg,.png">
                        </div>
                        <div class="col-12"><button class="btn btn-primary"><i class="fa fa-building-columns me-1"></i> Enregistrer le dépôt</button></div>
                    </form>
                </div>
            </div>
        @endif

        {{-- Liste --}}
        <div class="block block-rounded">
            <div class="block-header block-header-default">
                <h3 class="block-title">Dépôts</h3>
                <form method="GET">
                    <select name="statut" class="form-select form-select-sm no-select2" onchange="this.form.submit()">
                        <option value="">Tous</option>
                        @foreach(\App\Models\DepotBanque::STATUTS as $cle => $libelle)
                            <option value="{{ $cle }}" @selected(request('statut') === $cle)>{{ $libelle }}</option>
                        @endforeach
                    </select>
                </form>
            </div>
            <div class="block-content block-content-full">
                <table class="table table-sm table-bordered table-vcenter">
                    <thead><tr><th>Date</th><th>Compte</th><th>Banque</th><th>Bordereau</th><th>Déposant</th><th class="text-end">Montant</th><th>Statut</th><th class="no-print"></th></tr></thead>
                    <tbody>
                        @forelse($liste as $d)
                            <tr>
                                <td>{{ $d->date_depot->format('d/m/Y') }}</td>
                                <td>{{ $d->compte->libelle ?? '—' }}</td>
                                <td>{{ $d->compteBancaire?->libelleComplet() }}</td>
                                <td>
                                    {{ $d->numero_bordereau }}
                                    @if($d->bordereau)<a href="{{ route('depots.bordereau', $d) }}" target="_blank" title="Voir le scan"><i class="fa fa-paperclip"></i></a>@endif
                                </td>
                                <td>{{ $d->deposant }}<div class="fs-xs text-muted">saisi par {{ $d->auteur->name ?? '—' }}</div></td>
                                <td class="text-end">{{ number_format($d->montant, 0, ',', ' ') }}</td>
                                <td>
                                    @if($d->statut === 'confirme')
                                        <span class="badge bg-success">Confirmé</span>
                                        <div class="fs-xs text-muted">{{ $d->confirmePar->name ?? '—' }}, {{ $d->confirme_at->format('d/m/Y') }}{{ $d->reference_releve ? ' — ' . $d->reference_releve : '' }}</div>
                                    @elseif($d->statut === 'annule')
                                        <span class="badge bg-dark">Annulé</span>
                                        <div class="fs-xs text-muted">{{ $d->annulePar->name ?? '—' }} : {{ $d->motif_annulation }}</div>
                                    @else
                                        <span class="badge bg-warning text-dark">À confirmer</span>
                                    @endif
                                </td>
                                <td class="text-nowrap">
                                    @if($peutGerer && $d->statut === 'depose')
                                        <form method="POST" action="{{ route('depots.confirmer', $d) }}" class="d-flex gap-1 mb-1">
                                            @csrf
                                            <input type="text" name="reference_releve" class="form-control form-control-sm" placeholder="Réf. relevé" maxlength="100">
                                            <button class="btn btn-sm btn-success" title="La banque a crédité ce dépôt">Confirmer</button>
                                        </form>
                                        <form method="POST" action="{{ route('depots.annuler', $d) }}" class="d-flex gap-1"
                                              onsubmit="return confirm('Annuler ce dépôt ? Le montant reviendra en caisse.')">
                                            @csrf
                                            <input type="text" name="motif" class="form-control form-control-sm" placeholder="Motif d'annulation" maxlength="500" required>
                                            <button class="btn btn-sm btn-outline-danger">Annuler</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="text-muted">Aucun dépôt.</td></tr>
                        @endforelse
                    </tbody>
                </table>
                {{ $liste->links() }}
            </div>
        </div>
    </div>
</main>
@endsection
