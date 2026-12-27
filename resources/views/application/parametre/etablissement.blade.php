@extends('layouts.app')

@section('titre')
    ⚙️ Configuration - Établissement
@endsection

@section('content')
    <div class="container mt-4">
        <div class="row">
            <!-- Sidebar gauche -->
            @include('layouts.partials.configside')

            <!-- Contenu principal -->
            <div class="col-xl-9 col-lg-8">
                @if(session('success'))
                    <div class="alert alert-success">{{ session('success') }}</div>
                @endif
                @if($errors->any())
                    <div class="alert alert-danger">
                        <ul class="mb-0">
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <form action="{{ route('etablissement.update') }}" method="POST" enctype="multipart/form-data">
                    @csrf
                    @method('PUT')

                    {{-- 1. Identité --}}
                    <div class="block block-rounded">
                        <div class="block-header block-header-default">
                            <h3 class="block-title">1. Votre établissement</h3>
                        </div>
                        <div class="block-content">
                            <p class="text-muted small">Ces informations sont imprimées sur les tickets, ordonnances et reçus.</p>
                            <div class="row g-3 mb-4">
                                <div class="col-md-6">
                                    <label class="form-label">Nom <span class="text-danger">*</span></label>
                                    <input type="text" name="nom" class="form-control" value="{{ old('nom', $etablissement->nom) }}" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Slogan / sous-titre</label>
                                    <input type="text" name="slogan" class="form-control" value="{{ old('slogan', $etablissement->slogan) }}">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Adresse</label>
                                    <input type="text" name="adresse" class="form-control" value="{{ old('adresse', $etablissement->adresse) }}">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">Région</label>
                                    <input type="text" name="region" class="form-control" value="{{ old('region', $etablissement->region) }}">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">District sanitaire</label>
                                    <input type="text" name="district" class="form-control" value="{{ old('district', $etablissement->district) }}">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Téléphone</label>
                                    <input type="text" name="telephone" class="form-control" value="{{ old('telephone', $etablissement->telephone) }}">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">E-mail</label>
                                    <input type="email" name="email" class="form-control" value="{{ old('email', $etablissement->email) }}">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Site web</label>
                                    <input type="text" name="site_web" class="form-control" value="{{ old('site_web', $etablissement->site_web) }}">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Logo (PNG ou JPG, 2 Mo max)</label>
                                    <input type="file" name="logo" class="form-control" accept=".png,.jpg,.jpeg">
                                </div>
                                <div class="col-md-6 d-flex align-items-end">
                                    @if(file_exists($etablissement->logoPath()))
                                        <img src="{{ asset($etablissement->logo ?: 'image/logo/logo.png') }}?v={{ filemtime($etablissement->logoPath()) }}" alt="Logo" style="max-height: 70px;">
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>

                    @if($etablissement->estCscom())
                        @php($aire = $etablissement->aireSante)
                        <div class="block block-rounded">
                            <div class="block-header block-header-default">
                                <h3 class="block-title">2. Aire de santé</h3>
                            </div>
                            <div class="block-content pb-3">
                                <p class="text-muted small">La population de l'aire sert au calcul des taux de couverture (CPN, vaccination, accouchements) et au microplan.</p>
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label class="form-label">Commune</label>
                                        <input type="text" name="aire[commune]" class="form-control @error('aire.commune') is-invalid @enderror" value="{{ old('aire.commune', $aire?->commune) }}" maxlength="255">
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label">Population de l'aire</label>
                                        <input type="number" name="aire[population]" min="0" max="4000000000" class="form-control @error('aire.population') is-invalid @enderror" value="{{ old('aire.population', $aire?->population) }}">
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label">Année de référence</label>
                                        <input type="number" name="aire[annee_population]" min="1990" max="{{ now()->year + 1 }}" class="form-control @error('aire.annee_population') is-invalid @enderror" value="{{ old('aire.annee_population', $aire?->annee_population) }}" placeholder="{{ now()->year }}">
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label">Villages et quartiers couverts <span class="text-muted small">(un par ligne)</span></label>
                                        <textarea name="aire[villages]" rows="4" class="form-control @error('aire.villages') is-invalid @enderror">{{ old('aire.villages', $aire?->villages) }}</textarea>
                                    </div>
                                </div>
                            </div>
                        </div>
                    @endif

                    <div class="alert alert-light border small">
                        <i class="fa fa-info-circle me-1"></i> Le type d'établissement, les modules, les règles de fonctionnement et le serveur en ligne sont gérés par l'administrateur de la plateforme.
                        @can('etablissements.gerer')
                            <a href="{{ route('plateforme.configuration', $etablissement) }}" class="alert-link ms-1">Les configurer dans l'Administration</a>
                        @endcan
                    </div>

                    <div class="text-end mb-4">
                        <button type="submit" class="btn btn-primary px-4">
                            <i class="fa fa-save me-1"></i> Enregistrer
                        </button>
                    </div>
                </form>


            </div>
        </div>
    </div>
@endsection
