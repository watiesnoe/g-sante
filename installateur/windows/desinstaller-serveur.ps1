<#
  G-SANTÉ — retrait des services Windows à la désinstallation.
  Les DONNÉES sont conservées : <Racine>\donnees (base MariaDB, sauvegardes),
  <Racine>\app\.env (clé de chiffrement) et <Racine>\app\storage (documents).
  Une réinstallation les retrouve telles quelles.
#>
param([string]$Racine = 'C:\G-SANTE')

$ErrorActionPreference = 'Continue'

& schtasks.exe /Delete /F /TN 'G-SANTE\Planificateur' 2>$null | Out-Null
Get-NetFirewallRule -Name 'GSANTE-Web' -ErrorAction SilentlyContinue | Remove-NetFirewallRule

foreach ($service in 'GSanteWeb', 'GSanteBD') {
    if (Get-Service $service -ErrorAction SilentlyContinue) {
        Stop-Service $service -Force -ErrorAction SilentlyContinue
        & sc.exe delete $service | Out-Null
    }
}

exit 0
