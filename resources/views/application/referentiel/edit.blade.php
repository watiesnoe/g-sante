@extends('layouts.app')

@section('title_page', 'Modifier : ' . $fiche->nom)

@section('styles')
    <style>
        .fiche-tableau-edit { font-family: ui-monospace, "DejaVu Sans Mono", monospace; font-size: .875rem; white-space: pre; overflow-x: auto; }
    </style>
@endsection

@section('content')
    <div class="content">
        <a href="{{ route('referentiel.show', $fiche) }}" class="small"><i class="fa fa-arrow-left me-1"></i>Retour à la fiche</a>
        <h2 class="h3 fw-bold mt-2 mb-1"><i class="fa fa-pen me-2"></i>Modifier la fiche</h2>
        <div class="small text-muted mb-3">{{ $fiche->source }} · page {{ $fiche->page }}</div>

        <div class="alert alert-warning small">
            <i class="fa fa-exclamation-triangle me-1"></i>
            Le guide est <strong>commun à tous les établissements</strong> : votre modification s'appliquera partout.
            Si le contenu clinique change, la fiche redeviendra <strong>« à valider »</strong> dans chaque établissement, y compris le vôtre.
            Une nouvelle importation du guide remplacerait les modifications faites ici.
        </div>

        @if($errors->any())
            <div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
        @endif

        <form method="POST" action="{{ route('referentiel.update', $fiche) }}">
            @csrf
            @method('PUT')

            <div class="block block-rounded"><div class="block-content pb-3">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold" for="nom">Nom du médicament <span class="text-danger">*</span></label>
                        <input id="nom" name="nom" class="form-control @error('nom') is-invalid @enderror" value="{{ old('nom', $fiche->nom) }}" required maxlength="255">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold" for="voie">Voie <span class="text-danger">*</span></label>
                        <select id="voie" name="voie" class="form-select no-select2 @error('voie') is-invalid @enderror" required>
                            @foreach(\App\Models\FicheMedicament::VOIES as $code => $libelle)
                                <option value="{{ $code }}" @selected(old('voie', $fiche->voie) === $code)>{{ $libelle }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3 d-flex align-items-end">
                        <div class="form-check mb-2">
                            <input type="hidden" name="deconseille" value="0">
                            <input class="form-check-input" type="checkbox" id="deconseille" name="deconseille" value="1" @checked(old('deconseille', $fiche->deconseille))>
                            <label class="form-check-label" for="deconseille">Déconseillé (dangereux, obsolète)</label>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold" for="categorie">Catégorie</label>
                        <input id="categorie" name="categorie" class="form-control" value="{{ old('categorie', $fiche->categorie) }}" maxlength="150">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold" for="mention">Mention</label>
                        <input id="mention" name="mention" class="form-control" value="{{ old('mention', $fiche->mention) }}" maxlength="255" placeholder="Ex. prescription sous contrôle médical">
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-semibold" for="avertissement">Avertissement</label>
                        <textarea id="avertissement" name="avertissement" class="form-control" rows="2">{{ old('avertissement', $fiche->avertissement) }}</textarea>
                    </div>
                </div>
            </div></div>

            <div class="block block-rounded"><div class="block-content pb-3">
                @foreach(\App\Models\FicheMedicament::RUBRIQUES as $colonne => $libelle)
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="{{ $colonne }}">{{ $libelle }}</label>
                        @if($colonne === 'posologie')
                            <div class="form-text mt-0 mb-1">Les tableaux sont alignés avec des espaces : gardez la mise en colonnes.</div>
                        @endif
                        <textarea id="{{ $colonne }}" name="{{ $colonne }}"
                                  class="form-control @error($colonne) is-invalid @enderror {{ $colonne === 'posologie' ? 'fiche-tableau-edit' : '' }}"
                                  rows="{{ $colonne === 'posologie' ? 14 : 4 }}">{{ old($colonne, $fiche->$colonne) }}</textarea>
                    </div>
                @endforeach
            </div></div>

            <div class="d-flex gap-2 mb-4">
                <button class="btn btn-primary"><i class="fa fa-save me-1"></i>Enregistrer</button>
                <a href="{{ route('referentiel.show', $fiche) }}" class="btn btn-alt-secondary">Annuler</a>
            </div>
        </form>
    </div>
@endsection
