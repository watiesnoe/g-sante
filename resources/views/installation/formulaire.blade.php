<!DOCTYPE html>
<html lang="fr">
<head>
    <title>Installation — G-SANTÉ</title>
    @include('installation._entete')
    <link rel="stylesheet" href="{{ asset('css/lisibilite.css') }}?v=4"><!-- texte à 14 px, comme le reste de l'application -->
</head>
<body>
<main class="cadre">
    <div class="carte">
        <div class="entete">
            <img src="{{ asset('image/logo/logo.png') }}" alt="G-SANTÉ">
            <h1>Bienvenue dans G-SANTÉ</h1>
            <p>Dernière étape de l'installation : votre établissement et votre compte administrateur.</p>
        </div>

        @if ($errors->any())
            <div class="message erreur" role="alert">
                <strong>Vérifiez le formulaire :</strong>
                <ul class="mb-0 mt-1">
                    @foreach ($errors->all() as $erreur)
                        <li>{{ $erreur }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ route('installation.enregistrer') }}" id="installation">
            @csrf
            <fieldset>
                <legend>Établissement</legend>
                <div class="row g-3 mb-3">
                    <div class="col-md-5">
                        <label class="form-label" for="type">Type</label>
                        <select class="form-select" id="type" name="etablissement[type]" required>
                            @foreach ($types as $cle => $libelle)
                                <option value="{{ $cle }}" @selected(old('etablissement.type', 'clinique') === $cle)>{{ $libelle }}</option>
                            @endforeach
                        </select>
                        <div class="aide mt-1">Détermine les modules activés au départ ; modifiable ensuite.</div>
                    </div>
                    <div class="col-md-7">
                        <label class="form-label" for="nom">Nom de l'établissement</label>
                        <input class="form-control" id="nom" name="etablissement[nom]" value="{{ old('etablissement.nom') }}" required maxlength="255" autofocus>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="region">Région</label>
                        <input class="form-control" id="region" name="etablissement[region]" value="{{ old('etablissement.region') }}" maxlength="255">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="district">District sanitaire</label>
                        <input class="form-control" id="district" name="etablissement[district]" value="{{ old('etablissement.district') }}" maxlength="255">
                    </div>
                    <div class="col-md-8">
                        <label class="form-label" for="adresse">Adresse</label>
                        <input class="form-control" id="adresse" name="etablissement[adresse]" value="{{ old('etablissement.adresse') }}" maxlength="255">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="telephone">Téléphone</label>
                        <input class="form-control" id="telephone" name="etablissement[telephone]" value="{{ old('etablissement.telephone') }}" maxlength="255">
                    </div>
                </div>
            </fieldset>

            <fieldset>
                <legend>Compte administrateur</legend>
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label" for="prenom">Prénom</label>
                        <input class="form-control" id="prenom" name="admin[prenom]" value="{{ old('admin.prenom') }}" required maxlength="100">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="nom_admin">Nom</label>
                        <input class="form-control" id="nom_admin" name="admin[nom]" value="{{ old('admin.nom') }}" required maxlength="100">
                    </div>
                    <div class="col-md-7">
                        <label class="form-label" for="email">E-mail (identifiant de connexion)</label>
                        <input class="form-control" type="email" id="email" name="admin[email]" value="{{ old('admin.email') }}" required maxlength="255" autocomplete="username">
                    </div>
                    <div class="col-md-5">
                        <label class="form-label" for="tel_admin">Téléphone</label>
                        <input class="form-control" id="tel_admin" name="admin[telephone]" value="{{ old('admin.telephone') }}" maxlength="30">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="password">Mot de passe</label>
                        <input class="form-control" type="password" id="password" name="admin[password]" required minlength="10" autocomplete="new-password">
                        <div class="aide mt-1">10 caractères au moins, avec des lettres et des chiffres.</div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="password_confirmation">Confirmez le mot de passe</label>
                        <input class="form-control" type="password" id="password_confirmation" name="admin[password_confirmation]" required minlength="10" autocomplete="new-password">
                    </div>
                </div>
            </fieldset>

            <button type="submit" class="bouton" id="valider">Terminer l'installation</button>
        </form>
    </div>
</main>
<script>
    document.getElementById('installation').addEventListener('submit', function () {
        var b = document.getElementById('valider');
        b.disabled = true;
        b.textContent = 'Installation en cours…';
    });
</script>
</body>
</html>
