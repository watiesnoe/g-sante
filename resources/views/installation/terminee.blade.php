<!DOCTYPE html>
<html lang="fr">
<head>
    <title>Installation terminée — G-SANTÉ</title>
    @include('installation._entete')
    <link rel="stylesheet" href="{{ asset('css/lisibilite.css') }}?v=4"><!-- texte à 14 px, comme le reste de l'application -->
</head>
<body>
<main class="cadre">
    <div class="carte">
        <div class="entete">
            <img src="{{ asset('image/logo/logo.png') }}" alt="G-SANTÉ">
            <h1>G-SANTÉ est prêt</h1>
            <p>Votre établissement et votre compte sont créés. Cet ordinateur est le serveur de l'établissement.</p>
        </div>

        <h2 class="h5 fw-bold">Brancher les autres postes</h2>
        @if (count($adresses))
            <p>Sur chaque autre ordinateur du réseau, installez <strong>G-SANTÉ — édition Poste</strong> et donnez cette adresse quand elle est demandée :</p>
            @foreach ($adresses as $adresse)
                <div><span class="adresse">{{ $adresse }}</span></div>
            @endforeach
            <p class="aide mt-2">Elle s'ouvre aussi dans n'importe quel navigateur du réseau. Notez-la : elle reste valable tant que ce serveur garde son adresse réseau (une adresse fixe est conseillée).</p>
        @else
            <div class="message info">Aucun réseau local détecté. Branchez ce serveur au réseau de l'établissement, puis rouvrez cette page (<code>/installation/terminee</code>) pour voir l'adresse à donner aux autres postes.</div>
        @endif

        <div class="message info mt-3">
            <strong>À garder en tête :</strong> cet ordinateur doit rester allumé (et sur onduleur) pendant les heures d'activité. Les autres postes travaillent à travers lui, même sans Internet.
        </div>

        <a href="{{ $accueil }}" class="bouton mt-3">Ouvrir G-SANTÉ</a>
    </div>
</main>
</body>
</html>
