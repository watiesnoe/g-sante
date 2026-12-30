<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Connexion — Mali Kènèya Hub</title>
    <link rel="icon" type="image/png" href="{{ asset('image/logo/logo.png') }}">
    {{-- Ressources locales (gabarit Dashmix : Bootstrap, Font Awesome 6, police Inter) : la page
         s'affiche correctement même sur un serveur d'établissement sans Internet --}}
    <link rel="stylesheet" href="{{ asset('admin/css/dashmix.min.css') }}">
    @php
        // Photo du centre de santé en fond (facultative) : déposer un fichier JPEG à cet endroit.
        // Sans photo, le fond reste un dégradé bleu, sans dépendre d'Internet.
        $photoFond = file_exists(public_path('image/connexion/fond.jpg')) ? asset('image/connexion/fond.jpg') : null;
    @endphp
    <style>
        :root {
            --bleu: #1565d8; --bleu-vif: #1e7bf0; --bleu-nuit: #0a2a66; --bleu-encre: #0d2a5c;
            --vert: #1e9e46; --vert-vif: #3cc35c; --jaune: #ffd23f;
            --texte: #1d2733; --gris: #5f6b7a; --bord: #d9e1ec; --fond-champ: #f7f9fc;
        }
        html, body { height: 100%; margin: 0; }
        body { font-family: 'Inter', -apple-system, "Segoe UI", Roboto, Arial, sans-serif; color: var(--texte); background: var(--bleu-nuit); }

        /* ── Scène : fond sur toute la page ─────────────────────────────── */
        .scene {
            position: relative; min-height: 100vh; overflow: hidden; display: flex; align-items: center;
            background:
                linear-gradient(100deg, rgba(8, 36, 92, .92) 0%, rgba(12, 58, 140, .78) 42%, rgba(21, 101, 216, .35) 62%, rgba(232, 241, 252, .96) 74%, #eef5fd 100%),
                @if($photoFond) url('{{ $photoFond }}') left center / 62% auto no-repeat, @endif
                linear-gradient(160deg, #1c5fc4 0%, #0a2a66 70%);
        }
        .scene::after { /* halo clair derrière la carte */
            content: ""; position: absolute; right: -10%; top: -20%; width: 60%; height: 140%;
            background: radial-gradient(closest-side, rgba(255, 255, 255, .55), rgba(255, 255, 255, 0)); pointer-events: none;
        }
        .vagues { position: absolute; left: 0; right: 0; bottom: 0; width: 100%; height: 26vh; min-height: 150px; pointer-events: none; }
        .deco-pouls { position: absolute; top: 34px; right: 190px; width: 120px; opacity: .55; pointer-events: none; }
        .deco-croix { position: absolute; top: 26px; right: 44px; width: 78px; height: 78px; pointer-events: none; }
        .deco-croix::before, .deco-croix::after { content: ""; position: absolute; background: #2f8af5; border-radius: 6px; box-shadow: 0 8px 22px rgba(21, 101, 216, .35); }
        .deco-croix::before { left: 27px; top: 0; width: 24px; height: 78px; }
        .deco-croix::after { left: 0; top: 27px; width: 78px; height: 24px; }

        .cadre { position: relative; z-index: 2; width: 100%; max-width: 1440px; margin: 0 auto; padding: 36px clamp(20px, 4vw, 64px) 48px;
                 display: grid; grid-template-columns: minmax(0, 1.25fr) minmax(360px, 460px); gap: clamp(24px, 4vw, 72px); align-items: center; }

        /* ── Côté gauche : la plateforme ───────────────────────────────── */
        .vitrine { color: #fff; }
        .bandeau { display: flex; align-items: center; gap: 22px; margin-bottom: clamp(36px, 7vh, 88px); }
        .bandeau .embleme { text-align: center; flex: none; }
        .bandeau .embleme img { width: 104px; height: 104px; object-fit: contain; background: #fff; border-radius: 50%; padding: 8px; box-shadow: 0 10px 26px rgba(0, 0, 0, .25); }
        .bandeau .separateur { width: 2px; align-self: stretch; background: rgba(255, 255, 255, .55); border-radius: 2px; }
        .bandeau h1 { margin: 0; font-size: clamp(2rem, 3.6vw, 3.2rem); font-weight: 800; letter-spacing: -1px; line-height: 1.05; color: #fff; text-shadow: 0 2px 12px rgba(0, 0, 0, .25); }
        .bandeau .devise { margin: 8px 0 0; font-family: "Segoe Script", "Brush Script MT", "URW Chancery L", cursive; font-style: italic; font-size: clamp(1.15rem, 1.9vw, 1.6rem); color: #fff; opacity: .95; }
        .bandeau .trait { display: block; width: 62%; height: 12px; margin-top: 4px; }
        .bandeau .drapeau { width: 64px; height: 92px; flex: none; margin-left: 6px; }

        .accroche { font-size: clamp(1.7rem, 3vw, 2.6rem); font-weight: 800; line-height: 1.12; margin: 0 0 26px; color: #fff; text-shadow: 0 2px 14px rgba(0, 0, 0, .3); max-width: 620px; }
        .accroche em { font-style: normal; color: var(--jaune); }

        .atouts { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; max-width: 620px; margin: 0 0 34px; padding: 0; list-style: none; }
        .atouts li { display: flex; align-items: center; gap: 16px; padding: 16px 18px; border-radius: 14px; font-weight: 600; font-size: .875rem; line-height: 1.3;
                     background: rgba(13, 46, 110, .72); border: 1px solid rgba(255, 255, 255, .18); box-shadow: 0 8px 20px rgba(0, 0, 0, .18); backdrop-filter: blur(3px); }
        .atouts i { font-size: 1.7rem; width: 36px; text-align: center; flex: none; }

        .publics { max-width: 620px; }
        .publics .titre { display: flex; align-items: center; gap: 14px; font-weight: 600; font-size: .875rem; margin-bottom: 16px; }
        .publics .titre::before, .publics .titre::after { content: ""; flex: 1; height: 1px; background: rgba(255, 255, 255, .6); }
        .publics ul { display: flex; justify-content: space-between; list-style: none; margin: 0; padding: 0; }
        .publics li { flex: 1; text-align: center; font-weight: 700; font-size: .875rem; }
        .publics li + li { border-left: 1px solid rgba(255, 255, 255, .5); }
        .publics i { display: block; font-size: 2.3rem; margin-bottom: 8px; }

        /* ── Côté droit : la carte de connexion ────────────────────────── */
        .carte { position: relative; background: #fff; border-radius: 24px; padding: 34px clamp(24px, 3vw, 44px) 26px; box-shadow: 0 24px 60px rgba(10, 42, 102, .22); }
        .entete { text-align: center; }
        .entete img { width: 118px; height: 118px; object-fit: contain; }
        .entete .nom { margin: 6px 0 0; font-size: 1.9rem; font-weight: 800; color: var(--bleu-encre); letter-spacing: -.5px; }
        .entete .sous-titre { display: flex; align-items: center; gap: 12px; color: var(--bleu-encre); font-size: .875rem; margin: 2px 0 18px; }
        .entete .sous-titre::before, .entete .sous-titre::after { content: ""; flex: 1; height: 2px; background: var(--vert); border-radius: 2px; }
        .entete h2 { display: inline-flex; align-items: center; gap: 12px; margin: 0; font-size: 2rem; font-weight: 800; color: var(--bleu-encre); }
        .entete h2 i { color: var(--bleu); font-size: 1.7rem; }
        .entete .invite { color: var(--bleu-encre); margin: 6px 0 22px; font-size: .875rem; }

        .champ { margin-bottom: 16px; }
        .saisie { display: flex; align-items: stretch; border: 1.5px solid var(--bord); border-radius: 12px; background: var(--fond-champ); transition: border-color .15s, box-shadow .15s, background .15s; }
        .saisie:focus-within { border-color: var(--bleu); background: #fff; box-shadow: 0 0 0 4px rgba(21, 101, 216, .12); }
        .saisie.invalide { border-color: #dc2626; }
        .saisie .icone { display: flex; align-items: center; padding: 0 12px 0 18px; color: var(--bleu-encre); font-size: 1.15rem; }
        .saisie input { flex: 1; min-width: 0; border: 0; background: transparent; padding: 15px 8px; font-size: .875rem; color: var(--texte); outline: none; }
        .saisie input::placeholder { color: #6b7787; }
        .saisie .voir { border: 0; background: transparent; color: #5b6676; padding: 0 16px; cursor: pointer; font-size: 1.1rem; }
        .saisie .voir:focus-visible { outline: 2px solid var(--bleu); border-radius: 8px; }

        .options { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 8px 16px; margin: 2px 0 20px; font-size: .875rem; }
        .options .form-check-input { width: 1.2em; height: 1.2em; margin-top: .15em; }
        .options .form-check-input:checked { background-color: var(--bleu); border-color: var(--bleu); }
        .options .form-check-label { color: var(--texte); }
        .options a { color: var(--bleu); font-weight: 600; text-decoration: none; }
        .options a:hover { text-decoration: underline; }

        .bouton { width: 100%; display: inline-flex; align-items: center; justify-content: center; gap: 12px; border: 0; border-radius: 12px; padding: 15px; font-weight: 700; font-size: 1.1rem; color: #fff;
                  background: linear-gradient(90deg, var(--bleu-vif), #0b52c4); box-shadow: 0 10px 22px rgba(21, 101, 216, .28); transition: transform .15s, box-shadow .15s, opacity .15s; }
        .bouton:hover { transform: translateY(-1px); box-shadow: 0 14px 28px rgba(21, 101, 216, .36); }
        .bouton:focus-visible { outline: 3px solid var(--bleu-encre); outline-offset: 2px; }
        .bouton:disabled { opacity: .75; transform: none; cursor: wait; }

        .rassurance { display: flex; align-items: center; gap: 12px; margin: 22px 0 14px; color: var(--vert); font-weight: 600; font-size: .875rem; }
        .rassurance::before, .rassurance::after { content: ""; flex: 1; height: 1px; background: var(--bord); }
        .rassurance i { font-size: 1.15rem; }

        .message { display: flex; gap: 12px; border-radius: 12px; padding: 12px 14px; margin-bottom: 18px; font-size: .875rem; line-height: 1.45; text-align: left; }
        .message i { margin-top: 3px; }
        .message.erreur { background: #fef2f2; color: #991b1b; border: 1px solid #fecaca; }
        .message.attention { background: #fff7ed; color: #9a3412; border: 1px solid #fed7aa; }
        .message.info { background: #eff6ff; color: #1e40af; border: 1px solid #bfdbfe; }
        .message strong { display: block; margin-bottom: 2px; }

        .patient { text-align: center; margin: 0 0 12px; font-size: .875rem; }
        .patient a { color: var(--bleu); font-weight: 600; text-decoration: none; }
        .pied { text-align: center; color: var(--texte); font-size: .875rem; margin: 0; }
        .pied strong { color: var(--bleu); }

        /* ── Écrans moyens et petits : la carte seule, en tête un bandeau réduit ── */
        @media (max-width: 1100px) {
            .cadre { grid-template-columns: minmax(0, 1fr) minmax(340px, 420px); }
            .atouts li { font-size: .875rem; padding: 14px; }
            .bandeau .drapeau { display: none; }
        }
        @media (max-width: 900px) {
            .scene { background: linear-gradient(170deg, #1c5fc4 0%, #0a2a66 60%); align-items: flex-start; }
            .scene::after, .deco-pouls, .deco-croix { display: none; }
            .cadre { grid-template-columns: minmax(0, 1fr); max-width: 520px; padding-top: 24px; }
            .vitrine .accroche, .vitrine .atouts, .vitrine .publics { display: none; }
            .bandeau { margin-bottom: 0; justify-content: center; }
            .bandeau .embleme, .bandeau .separateur { display: none; }
            .bandeau .texte { text-align: center; }
            .bandeau .trait { margin: 4px auto 0; }
        }
        @media (max-width: 480px) {
            .bandeau { display: none; }
            .carte { border-radius: 18px; }
            .entete .nom { font-size: 1.55rem; }
            .entete h2 { font-size: 1.6rem; }
        }
        @media (prefers-reduced-motion: reduce) { * { transition: none !important; } }
    </style>
    <link rel="stylesheet" href="{{ asset('css/lisibilite.css') }}?v=4"><!-- texte à 14 px, comme le reste de l'application -->
</head>

<body>
    <div class="scene">
        <svg class="deco-pouls" viewBox="0 0 120 40" aria-hidden="true"><path d="M0 22h34l6-10 8 22 9-30 7 18h56" fill="none" stroke="#2f8af5" stroke-width="3" stroke-linejoin="round" stroke-linecap="round"/></svg>
        <span class="deco-croix" aria-hidden="true"></span>

        <div class="cadre">
            <!-- Côté gauche : la plateforme -->
            <section class="vitrine" aria-label="Présentation de Mali Kènèya Hub">
                <div class="bandeau">
                    <div class="embleme"><img src="{{ asset('image/logo/embleme.png') }}" alt=""></div>
                    <span class="separateur" aria-hidden="true"></span>
                    <div class="texte">
                        <h1>Mali Kènèya Hub</h1>
                        <p class="devise">« Ensemble pour une santé de qualité »</p>
                        <svg class="trait" viewBox="0 0 300 12" preserveAspectRatio="none" aria-hidden="true"><path d="M4 10 C 90 0, 200 0, 296 6" fill="none" stroke="#3cc35c" stroke-width="4" stroke-linecap="round"/></svg>
                    </div>
                    {{-- Drapeau du Mali : vert, or, rouge --}}
                    <svg class="drapeau" viewBox="0 0 64 92" aria-label="Drapeau du Mali" role="img">
                        <rect x="2" y="2" width="3" height="90" rx="1.5" fill="#e6ecf5"/>
                        <path d="M5 6 C 25 0, 40 12, 62 6 V 46 C 40 52, 25 40, 5 46 Z" fill="#14b53a"/>
                        <path d="M24 3.6 C 31 4.8, 37 7.6, 43 8.4 V 48.4 C 37 47.6, 31 44.8, 24 43.6 Z" fill="#fcd116"/>
                        <path d="M43 8.4 C 50 9.2, 56 8.2, 62 6 V 46 C 56 48.2, 50 49.2, 43 48.4 Z" fill="#ce1126"/>
                    </svg>
                </div>

                <p class="accroche">Une gestion intelligente,<br>des soins <em>mieux organisés.</em></p>

                <ul class="atouts">
                    <li><i class="fa fa-user-group" aria-hidden="true"></i><span>Gestion des patients<br>et consultations</span></li>
                    <li><i class="fa fa-pills" aria-hidden="true"></i><span>Pharmacie, laboratoire<br>et hospitalisation</span></li>
                    <li><i class="fa fa-cash-register" aria-hidden="true"></i><span>Caisse, finances<br>et assurances</span></li>
                    <li><i class="fa fa-chart-column" aria-hidden="true"></i><span>Rapports et statistiques</span></li>
                </ul>

                <div class="publics">
                    <div class="titre">Pour tous les établissements de santé :</div>
                    <ul>
                        <li><i class="fa fa-house-medical" aria-hidden="true"></i>Cabinet</li>
                        <li><i class="fa fa-clinic-medical" aria-hidden="true"></i>Clinique</li>
                        <li><i class="fa fa-people-roof" aria-hidden="true"></i>CSCom</li>
                        <li><i class="fa fa-hospital" aria-hidden="true"></i>CSRéf</li>
                        <li><i class="fa fa-hospital-user" aria-hidden="true"></i>Hôpital</li>
                    </ul>
                </div>
            </section>

            <!-- Côté droit : la carte de connexion -->
            <main class="carte">
                <div class="entete">
                    <img src="{{ asset('image/logo/embleme.png') }}" alt="Mali Kènèya Hub">
                    <p class="nom">Mali Kènèya Hub</p>
                    <p class="sous-titre">Centre de santé du Mali</p>
                    <h2><i class="fa fa-lock" aria-hidden="true"></i>Connexion</h2>
                    <p class="invite">Connectez-vous à votre espace de travail.</p>
                </div>

                @php
                    $erreurConnexion = $errors->first('email') ?: $errors->first('password');
                    $typeErreur = match (true) {
                        str_contains((string) $erreurConnexion, 'suspendu')                   => ['attention', 'fa-pause-circle', 'Espace suspendu'],
                        str_contains((string) $erreurConnexion, 'verrouillé')                 => ['attention', 'fa-lock', 'Compte temporairement verrouillé'],
                        str_contains((string) $erreurConnexion, 'Trop de tentatives')         => ['attention', 'fa-hourglass-half', 'Trop de tentatives'],
                        str_contains((string) $erreurConnexion, 'désactivé')
                            || str_contains((string) $erreurConnexion, 'inactif')             => ['attention', 'fa-user-slash', 'Compte désactivé'],
                        default                                                                => ['erreur', 'fa-exclamation-circle', 'Connexion impossible'],
                    };
                @endphp

                @if (session('status'))
                    <div class="message info" role="status"><i class="fa fa-info-circle"></i><span>{{ session('status') }}</span></div>
                @endif
                @if ($erreurConnexion)
                    <div class="message {{ $typeErreur[0] }}" role="alert">
                        <i class="fa {{ $typeErreur[1] }}"></i>
                        <span><strong>{{ $typeErreur[2] }}</strong>{{ $erreurConnexion }}</span>
                    </div>
                @endif

                <form method="POST" action="{{ route('login') }}" id="formConnexion" novalidate>
                    @csrf

                    <div class="champ">
                        <label for="email" class="visually-hidden">Adresse e-mail</label>
                        <div class="saisie {{ $errors->has('email') ? 'invalide' : '' }}">
                            <span class="icone" aria-hidden="true"><i class="fa fa-envelope"></i></span>
                            <input type="email" id="email" name="email" value="{{ old('email') }}" placeholder="Adresse e-mail"
                                   required autocomplete="username" inputmode="email" {{ old('email') ? '' : 'autofocus' }}>
                        </div>
                    </div>

                    <div class="champ">
                        <label for="password" class="visually-hidden">Mot de passe</label>
                        <div class="saisie {{ $errors->has('password') ? 'invalide' : '' }}">
                            <span class="icone" aria-hidden="true"><i class="fa fa-lock"></i></span>
                            <input type="password" id="password" name="password" placeholder="Mot de passe" required
                                   autocomplete="current-password" {{ old('email') ? 'autofocus' : '' }}>
                            <button type="button" class="voir" id="voirMotDePasse" aria-label="Afficher le mot de passe" aria-pressed="false">
                                <i class="fa fa-eye" id="iconeVoir"></i>
                            </button>
                        </div>
                    </div>

                    <div class="options">
                        <div class="form-check mb-0">
                            <input class="form-check-input" type="checkbox" name="remember" id="remember_me">
                            <label class="form-check-label" for="remember_me">Se souvenir de moi</label>
                        </div>
                        @if (Route::has('password.request'))
                            <a href="{{ route('password.request') }}">Mot de passe oublié ?</a>
                        @endif
                    </div>

                    <button type="submit" class="bouton" id="boutonConnexion">
                        <i class="fa fa-right-to-bracket" aria-hidden="true"></i><span>Se connecter</span>
                    </button>
                </form>

                <div class="rassurance"><i class="fa fa-shield-halved" aria-hidden="true"></i>Vos données sont sécurisées</div>

                @if(\App\Models\Etablissement::espacePatientDisponible())
                    <p class="patient">Vous êtes patient ? <a href="{{ route('patient.connexion') }}"><i class="fa fa-mobile-screen me-1"></i>Espace patient</a></p>
                @endif

                <p class="pied">&copy; {{ date('Y') }} Mali Kènèya Hub – Développé par <strong>DigitAfrika</strong></p>
            </main>
        </div>

        {{-- Vagues vertes et bleues du bas de page --}}
        <svg class="vagues" viewBox="0 0 1440 260" preserveAspectRatio="none" aria-hidden="true">
            <path d="M0 150 C 260 110, 520 200, 760 190 C 980 180, 1180 120, 1440 70 V 260 H 0 Z" fill="#3cc35c" opacity=".9"/>
            <path d="M0 190 C 300 150, 560 230, 820 222 C 1060 214, 1240 160, 1440 120 V 260 H 0 Z" fill="#0b4fc0"/>
            <path d="M0 226 C 340 200, 620 252, 900 246 C 1140 241, 1300 206, 1440 186 V 260 H 0 Z" fill="#082f80"/>
        </svg>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const champ = document.getElementById('password');
            const bouton = document.getElementById('voirMotDePasse');
            const icone = document.getElementById('iconeVoir');
            bouton.addEventListener('click', function () {
                const visible = champ.type === 'password';
                champ.type = visible ? 'text' : 'password';
                icone.classList.toggle('fa-eye', !visible);
                icone.classList.toggle('fa-eye-slash', visible);
                bouton.setAttribute('aria-pressed', String(visible));
                bouton.setAttribute('aria-label', visible ? 'Masquer le mot de passe' : 'Afficher le mot de passe');
            });

            // Un seul envoi : pas de double clic sur une connexion lente
            document.getElementById('formConnexion').addEventListener('submit', function (e) {
                if (!this.checkValidity()) { e.preventDefault(); this.reportValidity(); return; }
                const envoi = document.getElementById('boutonConnexion');
                envoi.disabled = true;
                envoi.innerHTML = '<i class="fa fa-circle-notch fa-spin"></i><span>Connexion…</span>';
            });
        });
    </script>
</body>

</html>
