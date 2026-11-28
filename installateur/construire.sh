#!/usr/bin/env bash
# Construit les installateurs de G-SANTÉ à partir de l'arbre de travail.
#
#   installateur/construire.sh            application + paquets Linux + dossier Windows
#   installateur/construire.sh linux      paquets .deb seulement
#   installateur/construire.sh windows    dossier prêt pour Inno Setup seulement
#
# Résultat dans installateur/sortie/ :
#   app/                                  l'application épurée (sans outils de dev ni scripts de test)
#   gsante-serveur_<version>_all.deb      Linux, ordinateur serveur
#   gsante-poste_<version>_all.deb        Linux, autres postes
#   windows/                              à compiler avec Inno Setup (voir installateur/README.md)
#
# Prérequis sur la machine de construction : git, rsync, php 8.3, composer, npm, dpkg-deb, curl, unzip.
set -euo pipefail

ICI="$(cd "$(dirname "$0")" && pwd)"
RACINE="$(cd "$ICI/.." && pwd)"
VERSION="$(tr -d '[:space:]' < "$ICI/VERSION")"
SORTIE="$ICI/sortie"
CIBLE="${1:-tout}"

etape() { printf '\n\033[1;34m==> %s\033[0m\n' "$*"; }

preparer_application() {
    etape "Application G-SANTÉ $VERSION"
    rm -rf "$SORTIE/app"
    mkdir -p "$SORTIE/app"

    # Arbre de travail filtré par commun/filtres.txt puis par les .gitignore :
    # les scripts de maintenance de public/ ne doivent JAMAIS être livrés.
    rsync -a --prune-empty-dirs --filter="merge $ICI/commun/filtres.txt" --filter=':- .gitignore' \
        "$RACINE/" "$SORTIE/app/"

    # Garde-fou : aucun script PHP dans public/ en dehors du point d'entrée
    local intrus
    intrus="$(find "$SORTIE/app/public" -name '*.php' ! -path "$SORTIE/app/public/index.php" | head -5)"
    if [[ -n "$intrus" ]]; then
        echo "ERREUR : scripts PHP exposés dans public/ :" >&2
        echo "$intrus" >&2
        exit 1
    fi

    # Dossiers vides attendus par Laravel (les données vivent sur la machine du client)
    for d in app/public app/private framework/cache/data framework/sessions framework/views framework/testing logs; do
        mkdir -p "$SORTIE/app/storage/$d"
    done
    mkdir -p "$SORTIE/app/bootstrap/cache"

    etape "Dépendances PHP (sans outils de développement)"
    (cd "$SORTIE/app" && composer install --no-dev --optimize-autoloader --no-interaction --no-progress --quiet)

    etape "Feuilles de style et scripts (Vite)"
    (cd "$RACINE" && { [[ -d node_modules ]] || npm ci --no-audit --no-fund; } && npm run build --silent)
    rsync -a --delete "$RACINE/public/build/" "$SORTIE/app/public/build/"

    # Seuls les manifestes de paquets restent : config, routes et vues sont mis en cache chez le client
    rm -f "$SORTIE/app/bootstrap/cache/"{config,routes-v7,events}.php
    cp "$ICI/commun/env.modele" "$SORTIE/app/.env.modele"
    echo "$VERSION" > "$SORTIE/app/VERSION"

    du -sh "$SORTIE/app" | awk '{print "Taille de l'\''application : " $1}'
}

case "$CIBLE" in
    tout)
        preparer_application
        VERSION="$VERSION" SORTIE="$SORTIE" "$ICI/linux/construire-deb.sh"
        VERSION="$VERSION" SORTIE="$SORTIE" "$ICI/windows/preparer.sh"
        ;;
    linux)
        preparer_application
        VERSION="$VERSION" SORTIE="$SORTIE" "$ICI/linux/construire-deb.sh"
        ;;
    windows)
        preparer_application
        VERSION="$VERSION" SORTIE="$SORTIE" "$ICI/windows/preparer.sh"
        ;;
    *)
        echo "Usage : $0 [tout|linux|windows]" >&2
        exit 2
        ;;
esac

etape "Terminé : $SORTIE"
ls -lh "$SORTIE" | sed 1d
