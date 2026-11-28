#!/usr/bin/env bash
# Dossier de l'installateur Windows (appelé par installateur/construire.sh).
#
# Télécharge les composants officiels, vérifie leurs empreintes SHA-256 quand
# l'éditeur les publie, et assemble installateur/sortie/windows/ :
#   app/ php/ apache/ mariadb/ outils/ lanceur/ gsante.ico gsante.iss version.iss
# Il reste à compiler gsante.iss avec Inno Setup 6 (voir installateur/README.md).
#
# Composants (versions surchargeables par variables d'environnement) :
#   PHP 8.3 Thread Safe x64 (windows.php.net)       PHP_BRANCHE=8.3
#   MariaDB LTS x64 (mariadb.org)                   MARIADB_BRANCHE=11.4
#   Apache 2.4 x64 (Apache Lounge, compilé VS17)    APACHE_ZIP_URL=… (sinon détection sur la page)
#   Visual C++ v14 x64, dernière version (Microsoft)
set -euo pipefail

ICI="$(cd "$(dirname "$0")" && pwd)"
: "${VERSION:?}" "${SORTIE:?}"
PHP_BRANCHE="${PHP_BRANCHE:-8.3}"
MARIADB_BRANCHE="${MARIADB_BRANCHE:-11.4}"
CACHE="$ICI/../cache"           # téléchargements gardés entre deux constructions
W="$SORTIE/windows"
AGENT="Mozilla/5.0 (X11; Linux x86_64) G-SANTE-construction"

mkdir -p "$CACHE"
rm -rf "$W"
mkdir -p "$W"/{outils/modeles,lanceur}

telecharger() {  # $1 = URL, $2 = fichier dans le cache, $3 = sha256 attendu (facultatif)
    local cible="$CACHE/$2"
    if [[ ! -s "$cible" ]]; then
        echo "  téléchargement de $2"
        # Reprise là où une connexion coupée s'est arrêtée (-C -)
        local essai
        for essai in 1 2 3 4 5 6; do
            curl -fL --retry 3 --retry-all-errors -C - -A "$AGENT" -o "$cible.part" "$1" && break
            [[ $essai -lt 6 ]] || { echo "Téléchargement impossible : $1" >&2; exit 1; }
            echo "  connexion interrompue, reprise ($essai)…"; sleep 5
        done
        mv "$cible.part" "$cible"
    fi
    if [[ -n "${3:-}" ]]; then
        echo "${3}  $cible" | sha256sum -c --quiet - || { rm -f "$cible"; echo "Empreinte incorrecte : $2" >&2; exit 1; }
    else
        echo "  (pas d'empreinte publiée pour $2 : sha256 $(sha256sum "$cible" | cut -c1-16)…)"
    fi
}

extraire() {  # $1 = zip, $2 = destination ; un éventuel dossier racine unique est aplati
    local tmp
    tmp="$(mktemp -d)"
    unzip -q "$CACHE/$1" -d "$tmp"
    local entrees=("$tmp"/*)
    if [[ ${#entrees[@]} -eq 1 && -d "${entrees[0]}" ]]; then
        mv "${entrees[0]}" "$2"
    else
        mkdir -p "$2" && mv "$tmp"/* "$2"/
    fi
    rm -rf "$tmp"
}

# ------------------------------------------------------------------ PHP
echo "PHP $PHP_BRANCHE (Thread Safe, x64)…"
# Sans réseau pour la recherche de version : dernière archive déjà téléchargée
en_cache() { ls -1 "$CACHE" 2>/dev/null | grep -E "$1" | sort -V | tail -1; }

read -r PHP_CHEMIN PHP_SHA < <(curl -fsSL --retry 3 -A "$AGENT" https://windows.php.net/downloads/releases/releases.json | php -r '
    $b = $argv[1]; $j = json_decode(stream_get_contents(STDIN), true)[$b] ?? null;
    if (!$j) { fwrite(STDERR, "Branche PHP $b introuvable\n"); exit(1); }
    foreach ($j as $cle => $v) {
        if (preg_match("/^ts-vs1[67]-x64$/", $cle)) { echo $v["zip"]["path"], " ", $v["zip"]["sha256"], "\n"; exit; }
    }
    fwrite(STDERR, "Paquet PHP Thread Safe x64 introuvable\n"); exit(1);' "$PHP_BRANCHE" || true)
if [[ -z "${PHP_CHEMIN:-}" ]]; then
    PHP_CHEMIN="$(en_cache "^php-${PHP_BRANCHE//./\\.}\\.[0-9]+-Win32-vs1[67]-x64\\.zip$")"
    [[ -n "$PHP_CHEMIN" ]] || { echo "PHP introuvable (ni en ligne, ni dans $CACHE)." >&2; exit 1; }
    PHP_SHA=""; echo "  recherche en ligne impossible : archive du cache $PHP_CHEMIN"
fi
telecharger "https://windows.php.net/downloads/releases/$PHP_CHEMIN" "$PHP_CHEMIN" "$PHP_SHA"
extraire "$PHP_CHEMIN" "$W/php"
rm -rf "$W/php/"{dev,extras} "$W/php/"*.pdb "$W/php/php.ini-"*
test -f "$W/php/php8apache2_4.dll" || { echo "php8apache2_4.dll absent : il faut la version Thread Safe." >&2; exit 1; }

# ------------------------------------------------------------------ MariaDB
echo "MariaDB $MARIADB_BRANCHE (x64)…"
read -r MARIA_URL MARIA_FICHIER MARIA_SHA < <(curl -fsSL --retry 3 -A "$AGENT" "https://downloads.mariadb.org/rest-api/mariadb/$MARIADB_BRANCHE/latest/" | php -r '
    $j = json_decode(stream_get_contents(STDIN), true);
    foreach ($j["releases"] ?? [] as $r) foreach ($r["files"] as $f) {
        if (preg_match("/winx64\\.zip$/", $f["file_name"]) && !str_contains($f["file_name"], "debug")) {
            echo $f["file_download_url"], " ", $f["file_name"], " ", $f["checksum"]["sha256sum"] ?? "", "\n"; exit;
        }
    }
    fwrite(STDERR, "Archive MariaDB winx64 introuvable\n"); exit(1);' || true)
if [[ -z "${MARIA_FICHIER:-}" ]]; then
    MARIA_FICHIER="$(en_cache "^mariadb-${MARIADB_BRANCHE//./\\.}\\.[0-9]+-winx64\\.zip$")"
    [[ -n "$MARIA_FICHIER" ]] || { echo "MariaDB introuvable (ni en ligne, ni dans $CACHE)." >&2; exit 1; }
    MARIA_URL="file://$CACHE/$MARIA_FICHIER"; MARIA_SHA=""; echo "  recherche en ligne impossible : archive du cache $MARIA_FICHIER"
fi
telecharger "$MARIA_URL" "$MARIA_FICHIER" "$MARIA_SHA"
extraire "$MARIA_FICHIER" "$W/mariadb"
# Inutile en production : tests, symboles de débogage, en-têtes, bibliothèques statiques
rm -rf "$W/mariadb/"{mysql-test,sql-bench,include,data} "$W/mariadb/lib/"*.lib
find "$W/mariadb" -name '*.pdb' -delete

# ------------------------------------------------------------------ Apache
echo "Apache 2.4 (Apache Lounge, x64)…"
if [[ -z "${APACHE_ZIP_URL:-}" ]]; then
    APACHE_ZIP_URL="$(curl -fsSL -A "$AGENT" https://www.apachelounge.com/download/ \
        | grep -oE 'href="[^"]*httpd-2\.4\.[0-9]+-[0-9]+-[Ww]in64-VS1[78]\.zip"' | head -1 | sed -E 's/^href="//; s/"$//')"
    [[ -n "$APACHE_ZIP_URL" ]] || { echo "Archive Apache introuvable : fixez APACHE_ZIP_URL." >&2; exit 1; }
    [[ "$APACHE_ZIP_URL" == http* ]] || APACHE_ZIP_URL="https://www.apachelounge.com$APACHE_ZIP_URL"
fi
APACHE_FICHIER="$(basename "$APACHE_ZIP_URL")"
# Apache Lounge publie l'empreinte dans un fichier .txt voisin
APACHE_SHA="$(curl -fsSL -A "$AGENT" "${APACHE_ZIP_URL%.zip}.txt" 2>/dev/null | grep -ioE '\b[0-9a-f]{64}\b' | head -1 || true)"
telecharger "$APACHE_ZIP_URL" "$APACHE_FICHIER" "$APACHE_SHA"
TMP_APACHE="$(mktemp -d)"
unzip -q "$CACHE/$APACHE_FICHIER" -d "$TMP_APACHE"
mv "$TMP_APACHE/Apache24" "$W/apache"
rm -rf "$TMP_APACHE" "$W/apache/"{manual,cgi-bin,htdocs,include,lib} "$W/apache/conf/original" "$W/apache/conf/extra"
find "$W/apache" -name '*.pdb' -delete

# ------------------------------------------------------------------ Visual C++
echo "Visual C++ v14 (x64)…"
# Lien permanent vers la dernière version v14 (compatible VS 2015 à VS 2026)
telecharger "https://aka.ms/vc14/vc_redist.x64.exe" "vc_redist.x64.exe"
cp "$CACHE/vc_redist.x64.exe" "$W/outils/"

# ------------------------------------------------------------------ Application et scripts
echo "Application et scripts…"
rsync -a "$SORTIE/app/" "$W/app/"

# PowerShell 5 et Inno Setup lisent l'UTF-8 seulement avec BOM ; VBScript veut de l'UTF-16
avec_bom() { printf '\xEF\xBB\xBF' > "$2"; cat "$1" >> "$2"; }
avec_bom "$ICI/configurer-serveur.ps1" "$W/outils/configurer-serveur.ps1"
avec_bom "$ICI/desinstaller-serveur.ps1" "$W/outils/desinstaller-serveur.ps1"
cp "$ICI/modeles/php.ini" "$ICI/modeles/httpd.conf" "$W/outils/modeles/"
{ printf '\xFF\xFE'; iconv -f UTF-8 -t UTF-16LE "$ICI/lanceur/gsante.vbs"; } > "$W/lanceur/gsante.vbs"
avec_bom "$ICI/gsante.iss" "$W/gsante.iss"
printf '#define VersionGsante "%s"\n' "$VERSION" > "$W/version.iss"
php "$ICI/../commun/icones.php" "$SORTIE/app/public/image/logo/logo3.png" "$W" >/dev/null
rm -f "$W/gsante.png"

# Fins de ligne Windows pour les fichiers que l'on ouvre dans le Bloc-notes
for f in "$W/outils/modeles/"* "$W/app/.env.modele"; do sed -i 's/\r\?$/\r/' "$f"; done

du -sh "$W" | awk '{print "Dossier Windows : " $1 " (avant compression)"}'
