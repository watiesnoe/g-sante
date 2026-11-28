# G-SANTÉ — version installable (Windows et Linux)

Chaque établissement installe G-SANTÉ sur **un ordinateur serveur**. Les autres postes
s'y connectent par le réseau local. Tout fonctionne **sans Internet** : il n'y a
qu'une seule base, sur le serveur, donc aucun conflit entre postes.

```
            Réseau local de l'établissement (sans Internet)
  ┌─────────────────────────────┐
  │ SERVEUR (édition Serveur)   │◄──── Poste accueil  (édition Poste)
  │ MariaDB + Apache + PHP      │◄──── Poste caisse   (édition Poste)
  │ G-SANTÉ, sauvegarde nocturne│◄──── Poste médecin  (édition Poste ou navigateur)
  └─────────────────────────────┘
```

| | Windows 10/11 x64 | Ubuntu 24.04 LTS |
|---|---|---|
| Serveur | `G-SANTE-Setup-<version>.exe`, type « Serveur » | `sudo apt install ./gsante-serveur_<version>_all.deb` |
| Poste | même `.exe`, type « Poste » (l'adresse du serveur est demandée) | `sudo apt install ./gsante-poste_<version>_all.deb` |
| Fenêtre | Edge ou Chrome en mode application | Chromium/Chrome/Edge en mode application (sinon Firefox) |

## Construire les installateurs

Sur une machine Linux de construction (git, rsync, php 8.3, composer, npm, dpkg-deb, curl, unzip) :

```bash
installateur/construire.sh            # tout
installateur/construire.sh linux      # paquets .deb seulement
installateur/construire.sh windows    # dossier Windows seulement
```

Le résultat se trouve dans `installateur/sortie/`. Les téléchargements des composants
Windows sont gardés dans `installateur/cache/`, pour ne pas les refaire.

**Ce qui est livré :** l'application sans outils de développement (`composer --no-dev`),
avec les ressources compilées par Vite. Les règles sont dans `commun/filtres.txt`. Les
scripts de maintenance de `public/` (`drop_tables.php`, `run_artisan.php`…) ne sont
**jamais** livrés : la construction s'arrête si l'un d'eux passe le filtre.

**Version :** fichier `installateur/VERSION`.

### Compiler l'installateur Windows (.exe)

`construire.sh windows` prépare `installateur/sortie/windows/` avec :
- PHP 8.3 Thread Safe ;
- MariaDB 11.4 LTS ;
- Apache 2.4 (Apache Lounge) ;
- Visual C++ ;
- l'application et les scripts.

Les empreintes SHA-256 sont vérifiées quand l'éditeur les publie. Il reste à compiler avec **Inno Setup 6** :

- **sous Windows** : installer Inno Setup 6, copier le dossier `windows/`, puis
  `"C:\Program Files (x86)\Inno Setup 6\ISCC.exe" gsante.iss` ;
- **sous Linux, avec Docker** :
  `docker run --rm -v "$PWD/installateur/sortie/windows:/work" amake/innosetup gsante.iss`.

On obtient `G-SANTE-Setup-<version>.exe`, d'environ 150 Mo.

## Ce que fait l'installation

### Serveur Windows (`C:\G-SANTE`)

| Élément | Détail |
|---|---|
| `app\` | l'application ; `app\.env` et `app\storage\` sont conservés lors des mises à jour |
| `donnees\mariadb\` | la base (service **GSanteBD**, port 3307, écoute 127.0.0.1 uniquement) |
| `donnees\journaux\` | journaux d'installation, d'Apache et de PHP |
| Apache | service **GSanteWeb**, port **8090**, ouvert au sous-réseau local seulement (pare-feu) |
| Tâche planifiée | « G-SANTE\Planificateur » chaque minute : sauvegarde nocturne, rappels SMS, synchronisation |
| Raccourcis | bureau et menu Démarrer : G-SANTÉ, guide utilisateur, journaux |

Le mot de passe administrateur de MariaDB se trouve dans `donnees\mariadb-root.txt`, lisible par les administrateurs seulement.

### Serveur Linux

| Élément | Détail |
|---|---|
| `/opt/gsante` | l'application (remplacée à chaque mise à jour) |
| `/etc/gsante/gsante.env` | configuration et clé de chiffrement |
| `/var/lib/gsante/storage` | documents, sauvegardes, journaux de Laravel |
| Base | MariaDB du système, base et compte `gsante` (mot de passe aléatoire) |
| Apache | site `gsante`, port **8090** ; ufw ouvert aux réseaux privés s'il est actif |
| Cron | `/etc/cron.d/gsante`, chaque minute |

### Premier lancement

La première ouverture de G-SANTÉ **sur le serveur** affiche l'assistant `/installation` :
1. Saisir l'établissement : type, nom, région, district, adresse, téléphone.
2. Créer le compte administrateur.

L'assistant indique ensuite l'adresse à donner aux autres postes, par exemple `http://192.168.1.10:8090`.

- L'assistant ne s'ouvre que depuis le serveur lui-même. Pour un serveur sans écran, ajoutez `GSANTE_INSTALLATION_DISTANTE=true` dans le `.env`, puis lancez `php artisan config:cache` (la configuration est mise en cache). Terminez l'assistant depuis un poste, remettez `false` et relancez `config:cache`.
- Aucun compte de démonstration n'est créé en production.

**Conseil :** donnez une **adresse IP fixe** au serveur, par une réservation DHCP dans la box ou le routeur. Sinon, les postes le perdront.

## Mises à jour

Il suffit de relancer le nouvel installateur, ou `sudo apt install ./gsante-serveur_<nouvelle>.deb`.
La commande `php artisan gsante:preparer` :
1. **sauvegarde la base** avant toute migration en attente, et s'arrête si la sauvegarde échoue ;
2. applique les migrations ;
3. ajoute les nouvelles permissions, **sans toucher** aux réglages de rôles faits par l'administrateur ;
4. reconstruit les caches.

Elle ne remplace jamais la clé de chiffrement ni le mot de passe de la base.

## Désinstallation

Les services, la tâche planifiée, la règle de pare-feu et le site Apache sont retirés.
**Les données sont conservées**, même avec `apt purge` : ce sont des données de santé. Une réinstallation les retrouve.

Pour tout supprimer, après une dernière sauvegarde :
- **Windows** : supprimer `C:\G-SANTE` ;
- **Linux** : `sudo mysql -e "DROP DATABASE gsante; DROP USER 'gsante'@'localhost'"`, puis `sudo rm -rf /etc/gsante /var/lib/gsante`.

## Dépannage

| Symptôme | Piste |
|---|---|
| Le poste affiche « le serveur ne répond pas » | Le serveur est-il allumé ? Est-il sur le même réseau ? Son IP a-t-elle changé ? Pour changer l'adresse : Windows, relancer l'installateur (type Poste) ; Linux, `sudo dpkg-reconfigure gsante-poste` |
| Échec à l'installation (Windows) | `C:\G-SANTE\donnees\journaux\installation-*.log`, puis relancer l'installateur, qui reprend là où il s'était arrêté |
| Port 8090 déjà pris | Windows : paramètre `-PortWeb` de `outils\configurer-serveur.ps1`. Linux : `PORT_WEB` dans `postinst` |
| Erreur 500 | `app\storage\logs\` (Windows) ou `/var/lib/gsante/storage/logs/` (Linux) |
