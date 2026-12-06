<#
  G-SANTÉ — configuration de l'ordinateur serveur sous Windows.
  Lancé par l'installateur (droits administrateur), à la première installation
  comme à chaque mise à jour. Rejouable : ne remplace jamais le mot de passe de la
  base, la clé de chiffrement (APP_KEY) ni les données.

    MariaDB  : service « GSanteBD », port 3307, écoute 127.0.0.1 uniquement
    Apache   : service « GSanteWeb », port 8090, ouvert au réseau local
    Tâches   : « G-SANTE\Planificateur » chaque minute (sauvegarde nocturne, rappels, synchro)

  Journal : <Racine>\donnees\journaux\installation-<date>.log
#>
param(
    [string]$Racine = 'C:\G-SANTE',
    [int]$PortWeb = 8090,
    [int]$PortBD = 3307
)

$ErrorActionPreference = 'Stop'
$Donnees  = Join-Path $Racine 'donnees'
$Journaux = Join-Path $Donnees 'journaux'
New-Item -ItemType Directory -Force -Path $Journaux | Out-Null
Start-Transcript -Path (Join-Path $Journaux ("installation-{0:yyyyMMdd-HHmmss}.log" -f (Get-Date))) | Out-Null

$App       = Join-Path $Racine 'app'
$Php       = Join-Path $Racine 'php\php.exe'
$MariaBin  = Join-Path $Racine 'mariadb\bin'
$DataBD    = Join-Path $Donnees 'mariadb'
$Httpd     = Join-Path $Racine 'apache\bin\httpd.exe'
$Env       = Join-Path $App '.env'
$SansBOM   = New-Object System.Text.UTF8Encoding $false
# Chemins à barres obliques pour Apache, PHP et .env
function Slash([string]$p) { $p -replace '\\', '/' }

function Ecrire([string]$Chemin, [string]$Texte) {
    [System.IO.File]::WriteAllText($Chemin, $Texte, $SansBOM)
}

function Remplir([string]$Modele, [hashtable]$Valeurs) {
    $texte = [System.IO.File]::ReadAllText($Modele)
    foreach ($cle in $Valeurs.Keys) { $texte = $texte.Replace("@$cle@", [string]$Valeurs[$cle]) }
    return $texte
}

# Générateur cryptographique (Get-Random n'est pas fait pour les mots de passe)
function Secret { $o = New-Object byte[] 24; [System.Security.Cryptography.RandomNumberGenerator]::Create().GetBytes($o); -join ($o | ForEach-Object { '{0:x2}' -f $_ }) }

# Fichier lisible par les administrateurs et SYSTEM seulement
function Proteger([string]$Chemin) {
    & icacls.exe $Chemin /inheritance:r /grant:r '*S-1-5-32-544:F' '*S-1-5-18:F' | Out-Null
}

function Etape([string]$Texte) { Write-Host "`n==> $Texte" }

# MariaDB 11 a renommé ses outils (mysqld → mariadbd…) : on prend celui qui existe
function OutilBD([string]$Nouveau, [string]$Ancien) {
    foreach ($nom in $Nouveau, $Ancien) {
        $chemin = Join-Path $MariaBin "$nom.exe"
        if (Test-Path $chemin) { return $chemin }
    }
    throw "Outil MariaDB introuvable : $Nouveau.exe"
}

try {
    # ------------------------------------------------------------------ 1. Visual C++
    Etape 'Bibliothèques Visual C++'
    # Toujours lancé : sans effet si une version égale ou plus récente est présente (code 1638)
    $p = Start-Process -FilePath (Join-Path $Racine 'outils\vc_redist.x64.exe') -ArgumentList '/install', '/quiet', '/norestart' -Wait -PassThru
    if ($p.ExitCode -notin 0, 1638, 3010) { throw "Installation de Visual C++ impossible (code $($p.ExitCode))." }

    # ------------------------------------------------------------------ 2. MariaDB
    Etape 'Base de données (MariaDB)'
    $FichierRoot = Join-Path $Donnees 'mariadb-root.txt'
    if (-not (Test-Path (Join-Path $DataBD 'mysql'))) {
        $Root = Secret
        Ecrire $FichierRoot $Root
        Proteger $FichierRoot
        & (OutilBD 'mariadb-install-db' 'mysql_install_db') "--datadir=$DataBD" '--service=GSanteBD' "--port=$PortBD" "--password=$Root"
        if ($LASTEXITCODE -ne 0) { throw 'Initialisation de MariaDB impossible.' }
        # Écoute locale uniquement, UTF-8 complet
        Add-Content -Path (Join-Path $DataBD 'my.ini') -Encoding ASCII -Value @"

bind-address=127.0.0.1
character-set-server=utf8mb4
collation-server=utf8mb4_unicode_ci
innodb_buffer_pool_size=512M
max_allowed_packet=64M
"@
    } elseif (-not (Get-Service GSanteBD -ErrorAction SilentlyContinue)) {
        # Données conservées d'une installation précédente : on remet le service
        & (OutilBD 'mariadbd' 'mysqld') --install GSanteBD "--defaults-file=$(Join-Path $DataBD 'my.ini')"
        if ($LASTEXITCODE -ne 0) { throw 'Enregistrement du service MariaDB impossible.' }
    }
    Set-Service GSanteBD -StartupType Automatic
    Start-Service GSanteBD

    # Sauvegardes : Laravel appelle « mysqldump »
    $dump = Join-Path $MariaBin 'mysqldump.exe'
    if (-not (Test-Path $dump)) { Copy-Item (OutilBD 'mariadb-dump' 'mysqldump') $dump }

    # ------------------------------------------------------------------ 3. .env et compte de la base
    if (-not (Test-Path $Env)) {
        Etape 'Compte de la base et configuration'
        if (-not (Test-Path $FichierRoot)) { throw "Mot de passe administrateur de MariaDB introuvable ($FichierRoot)." }
        $Root = ([System.IO.File]::ReadAllText($FichierRoot)).Trim()
        $Mdp = Secret
        $sql = @"
CREATE DATABASE IF NOT EXISTS gsante CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS 'gsante'@'localhost' IDENTIFIED BY '$Mdp';
CREATE USER IF NOT EXISTS 'gsante'@'127.0.0.1' IDENTIFIED BY '$Mdp';
ALTER USER 'gsante'@'localhost' IDENTIFIED BY '$Mdp';
ALTER USER 'gsante'@'127.0.0.1' IDENTIFIED BY '$Mdp';
GRANT ALL PRIVILEGES ON gsante.* TO 'gsante'@'localhost';
GRANT ALL PRIVILEGES ON gsante.* TO 'gsante'@'127.0.0.1';
FLUSH PRIVILEGES;
"@
        $essai = 0
        do {
            $sql | & (OutilBD 'mariadb' 'mysql') -uroot "-p$Root" -h127.0.0.1 "-P$PortBD"
            if ($LASTEXITCODE -eq 0) { break }
            $essai++; Start-Sleep -Seconds 2
        } while ($essai -lt 15)
        if ($LASTEXITCODE -ne 0) { throw 'Création de la base gsante impossible.' }

        Ecrire $Env (Remplir (Join-Path $App '.env.modele') @{
            PORT_WEB = $PortWeb; PORT_BD = $PortBD; MOT_DE_PASSE_BD = $Mdp; MOT_DE_PASSE_SAUVEGARDE = (Secret); DOSSIER_MYSQLDUMP = (Slash $MariaBin)
        })
        Proteger $Env
    }

    # ------------------------------------------------------------------ 4. PHP
    Etape 'PHP'
    Ecrire (Join-Path $Racine 'php\php.ini') (Remplir (Join-Path $Racine 'outils\modeles\php.ini') @{
        RACINE = (Slash $Racine)
    })

    # ------------------------------------------------------------------ 5. Application
    Etape 'Application (migrations, rôles, référentiel)'
    $env:PATH = "$(Join-Path $Racine 'php');$MariaBin;$env:PATH"
    & $Php (Join-Path $App 'artisan') gsante:preparer --no-interaction
    if ($LASTEXITCODE -ne 0) { throw 'Préparation de l''application impossible (voir ce journal et app\storage\logs).' }

    # ------------------------------------------------------------------ 6. Apache
    Etape 'Serveur web (Apache)'
    Ecrire (Join-Path $Racine 'apache\conf\httpd.conf') (Remplir (Join-Path $Racine 'outils\modeles\httpd.conf') @{
        RACINE = (Slash $Racine); PORT_WEB = $PortWeb
    })
    & $Httpd -t
    if ($LASTEXITCODE -ne 0) { throw 'Configuration Apache invalide.' }
    if (-not (Get-Service GSanteWeb -ErrorAction SilentlyContinue)) {
        & $Httpd -k install -n GSanteWeb
        if ($LASTEXITCODE -ne 0) { throw "Enregistrement du service Apache impossible (port $PortWeb déjà utilisé ?)." }
    }
    # Le module PHP d'Apache charge les DLL de PHP (OpenSSL, ICU…) : dossier PHP dans le
    # PATH du service seulement (le PATH système ne serait vu qu'après redémarrage)
    $cleService = 'HKLM:\SYSTEM\CurrentControlSet\Services\GSanteWeb'
    New-ItemProperty -Path $cleService -Name Environment -PropertyType MultiString -Force `
        -Value @("PATH=$(Join-Path $Racine 'php');$env:SystemRoot\System32;$env:SystemRoot") | Out-Null
    Set-Service GSanteWeb -StartupType Automatic
    Restart-Service GSanteWeb -Force -ErrorAction SilentlyContinue
    Start-Service GSanteWeb

    # ------------------------------------------------------------------ 7. Tâches planifiées
    Etape 'Tâches planifiées'
    & schtasks.exe /Create /F /TN 'G-SANTE\Planificateur' /SC MINUTE /MO 1 /RU SYSTEM /RL HIGHEST `
        /TR "`"$Php`" `"$(Join-Path $App 'artisan')`" schedule:run" | Out-Null
    if ($LASTEXITCODE -ne 0) { throw 'Création de la tâche planifiée impossible.' }

    # ------------------------------------------------------------------ 8. Pare-feu
    Etape 'Pare-feu (réseau local seulement)'
    Get-NetFirewallRule -Name 'GSANTE-Web' -ErrorAction SilentlyContinue | Remove-NetFirewallRule
    # Tous les profils (un réseau d'établissement est souvent classé « public »),
    # mais uniquement depuis le sous-réseau local
    New-NetFirewallRule -Name 'GSANTE-Web' -DisplayName 'G-SANTÉ (postes du réseau local)' -Direction Inbound `
        -Protocol TCP -LocalPort $PortWeb -RemoteAddress LocalSubnet -Action Allow -Profile Any | Out-Null

    # ------------------------------------------------------------------ 9. Lanceur
    Ecrire (Join-Path $Racine 'lanceur\adresse.txt') "http://localhost:$PortWeb"

    # Vérification finale
    $ok = $false
    foreach ($i in 1..15) {
        try { if ((Invoke-WebRequest "http://127.0.0.1:$PortWeb/up" -UseBasicParsing -TimeoutSec 5).StatusCode -eq 200) { $ok = $true; break } } catch { }
        Start-Sleep -Seconds 2
    }
    if (-not $ok) { throw "G-SANTÉ ne répond pas sur le port $PortWeb." }

    Etape 'G-SANTÉ est installé.'
    Stop-Transcript | Out-Null
    exit 0
}
catch {
    Write-Host "ERREUR : $($_.Exception.Message)"
    Write-Host $_.ScriptStackTrace
    Stop-Transcript | Out-Null
    exit 1
}
