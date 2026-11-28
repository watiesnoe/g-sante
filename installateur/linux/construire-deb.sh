#!/usr/bin/env bash
# Paquets Debian/Ubuntu de G-SANTÉ (appelé par installateur/construire.sh).
# Cible : Ubuntu 24.04 LTS (PHP 8.3 et MariaDB dans les dépôts officiels).
set -euo pipefail

ICI="$(cd "$(dirname "$0")" && pwd)"
: "${VERSION:?}" "${SORTIE:?}"
TRAVAIL="$SORTIE/.deb"
rm -rf "$TRAVAIL"

icones() {
    php "$ICI/../commun/icones.php" "$SORTIE/app/public/image/logo/logo3.png" "$TRAVAIL/icones" >/dev/null
}

lanceur() {  # $1 = racine du paquet
    install -Dm755 "$ICI/commun/gsante" "$1/usr/bin/gsante"
    install -Dm644 "$ICI/commun/gsante.desktop" "$1/usr/share/applications/gsante.desktop"
    install -Dm644 "$TRAVAIL/icones/gsante.png" "$1/usr/share/icons/hicolor/256x256/apps/gsante.png"
}

controle() {  # $1 = racine du paquet, $2 = dossier DEBIAN source
    mkdir -p "$1/DEBIAN"
    local taille
    taille="$(du -sk --exclude=DEBIAN "$1" | cut -f1)"
    sed -e "s/@VERSION@/$VERSION/" -e "s/@TAILLE@/$taille/" "$2/control.in" > "$1/DEBIAN/control"
    for script in config postinst prerm postrm templates; do
        [[ -f "$2/$script" ]] && install -m755 "$2/$script" "$1/DEBIAN/$script"
    done
    [[ -f "$1/DEBIAN/templates" ]] && chmod 644 "$1/DEBIAN/templates"
    return 0
}

icones

# ------------------------------------------------------------- gsante-serveur
echo "Paquet gsante-serveur…"
R="$TRAVAIL/serveur"
mkdir -p "$R/opt"
rsync -a "$SORTIE/app/" "$R/opt/gsante/"
A="$R/opt/gsante"

# Données hors de /opt (conservées aux mises à jour) : storage, cache, .env
rm -rf "$A/storage" "$A/bootstrap/cache"
ln -s /var/lib/gsante/storage "$A/storage"
ln -s /var/lib/gsante/cache "$A/bootstrap/cache"
ln -s /etc/gsante/gsante.env "$A/.env"
ln -sfn ../storage/app/public "$A/public/storage"
install -Dm644 "$ICI/serveur/gsante-apache.conf" "$A/installateur/gsante-apache.conf"
install -Dm644 "$ICI/serveur/gsante.cron" "$R/etc/cron.d/gsante"
lanceur "$R"
controle "$R" "$ICI/serveur/DEBIAN"
fakeroot dpkg-deb --build -Zxz "$R" "$SORTIE/gsante-serveur_${VERSION}_all.deb" >/dev/null

# --------------------------------------------------------------- gsante-poste
echo "Paquet gsante-poste…"
R="$TRAVAIL/poste"
mkdir -p "$R"
lanceur "$R"
controle "$R" "$ICI/poste/DEBIAN"
fakeroot dpkg-deb --build -Zxz "$R" "$SORTIE/gsante-poste_${VERSION}_all.deb" >/dev/null

rm -rf "$TRAVAIL"
