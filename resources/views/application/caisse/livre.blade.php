@extends('layouts.app')

@section('titre')
    Livre de caisse
@endsection

@section('content')
<main id="main-container">
    <div class="content">
        <style>
            @media print {
                #page-header, #sidebar, #page-footer, .no-print { display: none !important; }
                #main-container { padding: 0 !important; }
                .block { box-shadow: none !important; border: 0 !important; }
            }
        </style>

        @if(session('success'))<div class="alert alert-success no-print">{{ session('success') }}</div>@endif
        @if($errors->any())<div class="alert alert-danger no-print">{{ $errors->first() }}</div>@endif

        @if(! $compte)
            <h2 class="h3 fw-bold">Livre de caisse</h2>
            <div class="alert alert-info">
                Aucun compte de caisse n'est paramétré : créez-en un dans <strong>Paramètres → Caisses et comptes</strong>
                pour tenir un livre de caisse par compte et le clôturer chaque mois.
            </div>
        @else
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <h2 class="h3 fw-bold mb-0">Livre de caisse — {{ $compte->libelle }} — {{ ucfirst($libelleMois($livre['mois'])) }}</h2>
                <form method="GET" class="d-flex gap-2 no-print">
                    <select name="compte" class="form-select" onchange="this.form.submit()">
                        @foreach($comptes as $c)
                            <option value="{{ $c->id }}" @selected($c->id === $compte->id)>{{ $c->libelle }}{{ $c->actif ? '' : ' (inactif)' }}</option>
                        @endforeach
                    </select>
                    <input type="month" name="mois" class="form-control" value="{{ $livre['mois']->format('Y-m') }}" onchange="this.form.submit()">
                    <button type="button" class="btn btn-alt-secondary text-nowrap" onclick="window.print()"><i class="fa fa-print me-1"></i> Imprimer</button>
                </form>
            </div>

            @if($livre['cloture'])
                @php $cl = $livre['cloture']; @endphp
                <div class="alert alert-secondary">
                    <i class="fa fa-lock me-1"></i>
                    Mois clôturé le {{ $cl->cloture_at->format('d/m/Y à H:i') }} par {{ $cl->cloturePar->name ?? '—' }}.
                    Solde de clôture <strong>{{ number_format($cl->solde_cloture, 0, ',', ' ') }} F CFA</strong>,
                    solde constaté <strong>{{ number_format($cl->solde_constate, 0, ',', ' ') }} F CFA</strong>
                    @if($cl->ecart != 0)
                        — <span class="text-danger fw-bold">écart {{ number_format($cl->ecart, 0, ',', ' ') }} F CFA</span> : {{ $cl->justification_ecart }}
                    @endif
                </div>
            @endif

            <div class="row g-3 mb-3">
                @foreach([['Solde d\'ouverture', $livre['solde_ouverture'], ''], ['Entrées', $livre['total_entrees'], 'text-success'], ['Sorties', $livre['total_sorties'], 'text-danger'], ['Solde de clôture', $livre['solde_cloture'], 'fw-bold']] as [$titre, $valeur, $classe])
                    <div class="col-6 col-md-3">
                        <div class="block block-rounded mb-0"><div class="block-content block-content-full">
                            <div class="fs-sm text-muted">{{ $titre }}</div>
                            <div class="fs-4 {{ $classe }}">{{ number_format($valeur, 0, ',', ' ') }} F CFA</div>
                        </div></div>
                    </div>
                @endforeach
            </div>

            <div class="block block-rounded">
                <div class="block-content block-content-full">
                    <table class="table table-sm table-bordered table-vcenter">
                        <thead>
                            <tr><th>Date</th><th>Libellé</th><th>Guichet / caissier</th><th>Mode</th><th class="text-end">Entrée</th><th class="text-end">Sortie</th><th class="text-end">Solde</th></tr>
                        </thead>
                        <tbody>
                            <tr class="table-light"><td colspan="6">Report du mois précédent</td><td class="text-end">{{ number_format($livre['solde_ouverture'], 0, ',', ' ') }}</td></tr>
                            @forelse($livre['lignes'] as $l)
                                @php $m = $l['mouvement']; @endphp
                                <tr>
                                    <td class="text-nowrap">{{ $m->created_at->format('d/m/Y H:i') }}</td>
                                    <td>
                                        {{ $m->motif }}
                                        @if($m->statut === 'annule')<span class="badge bg-dark" title="{{ $m->motif_annulation }}">Annulé</span>@endif
                                        @if($m->mouvement_annule_id)<span class="badge bg-warning text-dark">Annulation</span>@endif
                                    </td>
                                    <td>{{ $m->session->guichet->nom ?? '—' }} / {{ $m->user->name ?? '—' }}</td>
                                    <td>{{ \App\Models\CaisseMouvement::MODES[$m->mode] ?? $m->mode }}</td>
                                    <td class="text-end">{{ $m->type === 'entree' ? number_format($m->montant, 0, ',', ' ') : '' }}</td>
                                    <td class="text-end">{{ $m->type === 'sortie' ? number_format($m->montant, 0, ',', ' ') : '' }}</td>
                                    <td class="text-end">{{ number_format($l['solde'], 0, ',', ' ') }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="text-muted">Aucun mouvement sur ce compte ce mois-ci.</td></tr>
                            @endforelse
                        </tbody>
                        <tfoot class="fw-bold">
                            <tr>
                                <td colspan="4">Totaux du mois</td>
                                <td class="text-end">{{ number_format($livre['total_entrees'], 0, ',', ' ') }}</td>
                                <td class="text-end">{{ number_format($livre['total_sorties'], 0, ',', ' ') }}</td>
                                <td class="text-end">{{ number_format($livre['solde_cloture'], 0, ',', ' ') }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>

            <div class="block block-rounded no-print">
                <div class="block-header block-header-default"><h3 class="block-title">Clôture mensuelle</h3></div>
                <div class="block-content block-content-full">
                    @if($cloturable && \App\Http\Controllers\LivreCaisseController::peutGerer())
                        <p class="text-muted small mb-2">
                            Comptez l'argent en caisse du compte « {{ $compte->libelle }} » et saisissez le montant constaté. Les dépôts en banque sont déjà sortis du livre.
                            Un écart avec le solde du livre doit être justifié. <strong>Une fois clôturé, le mois est verrouillé</strong> :
                            aucune opération ne peut plus y être passée ni modifiée.
                        </p>
                        <form method="POST" action="{{ route('caisse.livre.cloturer', $compte) }}" class="row g-2"
                              onsubmit="return confirm('Clôturer définitivement {{ $libelleMois($livre['mois']) }} pour le compte « {{ $compte->libelle }} » ?')">
                            @csrf
                            <input type="hidden" name="mois" value="{{ $livre['mois']->format('Y-m') }}">
                            <div class="col-md-4">
                                <label class="form-label">Solde constaté (F CFA)</label>
                                <input type="text" name="solde_constate" class="form-control" value="{{ old('solde_constate', (int) $livre['solde_cloture']) }}" required>
                            </div>
                            <div class="col-md-8">
                                <label class="form-label">Justification de l'écart (si le montant diffère)</label>
                                <input type="text" name="justification_ecart" class="form-control" value="{{ old('justification_ecart') }}" maxlength="1000">
                            </div>
                            <div class="col-12"><button class="btn btn-danger"><i class="fa fa-lock me-1"></i> Clôturer {{ $libelleMois($livre['mois']) }}</button></div>
                        </form>
                    @elseif($livre['cloture'])
                        <p class="mb-0 text-muted">Ce mois est clôturé.</p>
                    @elseif($livre['mois']->gte(now()->startOfMonth()))
                        <p class="mb-0 text-muted">Le mois n'est pas terminé : il pourra être clôturé à partir du 1<sup>er</sup> du mois suivant.</p>
                    @else
                        <p class="mb-0 text-muted">
                            Les mois se clôturent dans l'ordre. Prochain mois à clôturer :
                            <a href="{{ route('caisse.livre', ['compte' => $compte->id, 'mois' => $prochain->format('Y-m')]) }}">{{ $libelleMois($prochain) }}</a>.
                        </p>
                    @endif

                    @if($clotures->isNotEmpty())
                        <h5 class="mt-4">Dernières clôtures</h5>
                        <table class="table table-sm table-bordered w-auto">
                            <thead><tr><th>Mois</th><th class="text-end">Ouverture</th><th class="text-end">Entrées</th><th class="text-end">Sorties</th><th class="text-end">Clôture</th><th class="text-end">Constaté</th><th class="text-end">Écart</th><th>Par</th></tr></thead>
                            <tbody>
                                @foreach($clotures as $c)
                                    <tr>
                                        <td><a href="{{ route('caisse.livre', ['compte' => $compte->id, 'mois' => $c->mois->format('Y-m')]) }}">{{ ucfirst($libelleMois($c->mois)) }}</a></td>
                                        <td class="text-end">{{ number_format($c->solde_ouverture, 0, ',', ' ') }}</td>
                                        <td class="text-end">{{ number_format($c->total_entrees, 0, ',', ' ') }}</td>
                                        <td class="text-end">{{ number_format($c->total_sorties, 0, ',', ' ') }}</td>
                                        <td class="text-end">{{ number_format($c->solde_cloture, 0, ',', ' ') }}</td>
                                        <td class="text-end">{{ number_format($c->solde_constate, 0, ',', ' ') }}</td>
                                        <td class="text-end {{ $c->ecart != 0 ? 'text-danger fw-bold' : '' }}">{{ number_format($c->ecart, 0, ',', ' ') }}</td>
                                        <td>{{ $c->cloturePar->name ?? '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                </div>
            </div>
        @endif
    </div>
</main>
@endsection
