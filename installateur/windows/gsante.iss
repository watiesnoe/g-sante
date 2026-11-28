; G-SANTÉ — installateur Windows (Inno Setup 6)
;
; Préparé par installateur/construire.sh (dossier installateur/sortie/windows),
; puis compilé :  iscc gsante.iss   →  G-SANTE-Setup-<version>.exe
;
; Deux types d'installation, choisis dans l'assistant :
;   Serveur : PHP, Apache, MariaDB et l'application, en services Windows
;   Poste   : uniquement le raccourci, relié au serveur par le réseau local

#include "version.iss"

[Setup]
AppId={{6B1F2C0E-5A7D-4C1B-9E3A-2D8F4B6C1A90}
AppName=G-SANTÉ
AppVersion={#VersionGsante}
AppVerName=G-SANTÉ {#VersionGsante}
AppPublisher=G-SANTÉ
DefaultDirName={sd}\G-SANTE
DisableDirPage=yes
DefaultGroupName=G-SANTÉ
DisableProgramGroupPage=yes
OutputDir=.
OutputBaseFilename=G-SANTE-Setup-{#VersionGsante}
SetupIconFile=gsante.ico
UninstallDisplayIcon={app}\lanceur\gsante.ico
Compression=lzma2/max
SolidCompression=yes
ArchitecturesAllowed=x64compatible
ArchitecturesInstallIn64BitMode=x64compatible
PrivilegesRequired=admin
MinVersion=10.0
WizardStyle=modern
CloseApplications=no
UsePreviousSetupType=yes

[Languages]
Name: "fr"; MessagesFile: "compiler:Languages\French.isl"

[Types]
Name: "serveur"; Description: "Serveur de l'établissement (un seul ordinateur, qui garde les données)"
Name: "poste"; Description: "Poste de travail (se connecte au serveur par le réseau local)"

[Components]
Name: "serveur"; Description: "Serveur G-SANTÉ (base de données, application)"; Types: serveur; Flags: fixed
Name: "lanceur"; Description: "Raccourci G-SANTÉ"; Types: serveur poste; Flags: fixed

[InstallDelete]
; Mise à jour : l'ancien code est retiré (une migration supprimée ne doit pas rester).
; Jamais touchés : app\.env, app\storage, donnees\
Type: filesandordirs; Name: "{app}\app\app"; Components: serveur
Type: filesandordirs; Name: "{app}\app\bootstrap\cache"; Components: serveur
Type: filesandordirs; Name: "{app}\app\config"; Components: serveur
Type: filesandordirs; Name: "{app}\app\database"; Components: serveur
Type: filesandordirs; Name: "{app}\app\lang"; Components: serveur
Type: filesandordirs; Name: "{app}\app\public\build"; Components: serveur
Type: filesandordirs; Name: "{app}\app\resources"; Components: serveur
Type: filesandordirs; Name: "{app}\app\routes"; Components: serveur
Type: filesandordirs; Name: "{app}\app\vendor"; Components: serveur
Type: filesandordirs; Name: "{app}\php"; Components: serveur
Type: filesandordirs; Name: "{app}\apache"; Components: serveur
Type: filesandordirs; Name: "{app}\mariadb"; Components: serveur

[Dirs]
Name: "{app}\donnees"; Components: serveur; Flags: uninsneveruninstall
Name: "{app}\app\storage"; Components: serveur; Flags: uninsneveruninstall

[Files]
Source: "app\*"; DestDir: "{app}\app"; Components: serveur; Flags: recursesubdirs createallsubdirs ignoreversion
Source: "php\*"; DestDir: "{app}\php"; Components: serveur; Flags: recursesubdirs createallsubdirs ignoreversion
Source: "apache\*"; DestDir: "{app}\apache"; Components: serveur; Flags: recursesubdirs createallsubdirs ignoreversion
Source: "mariadb\*"; DestDir: "{app}\mariadb"; Components: serveur; Flags: recursesubdirs createallsubdirs ignoreversion
Source: "outils\*"; DestDir: "{app}\outils"; Components: serveur; Flags: recursesubdirs createallsubdirs ignoreversion
Source: "lanceur\gsante.vbs"; DestDir: "{app}\lanceur"; Flags: ignoreversion
Source: "gsante.ico"; DestDir: "{app}\lanceur"; Flags: ignoreversion
Source: "app\docs\guides\pdf\G-SANTE-guide-utilisateur.pdf"; DestDir: "{app}\lanceur"; Flags: ignoreversion skipifsourcedoesntexist

[Icons]
Name: "{autodesktop}\G-SANTÉ"; Filename: "{sys}\wscript.exe"; Parameters: """{app}\lanceur\gsante.vbs"""; IconFilename: "{app}\lanceur\gsante.ico"
Name: "{group}\G-SANTÉ"; Filename: "{sys}\wscript.exe"; Parameters: """{app}\lanceur\gsante.vbs"""; IconFilename: "{app}\lanceur\gsante.ico"
Name: "{group}\Guide utilisateur"; Filename: "{app}\lanceur\G-SANTE-guide-utilisateur.pdf"; Check: FileExists(ExpandConstant('{app}\lanceur\G-SANTE-guide-utilisateur.pdf'))
Name: "{group}\Journaux d'installation"; Filename: "{app}\donnees\journaux"; Components: serveur
Name: "{group}\Désinstaller G-SANTÉ"; Filename: "{uninstallexe}"

[Run]
Filename: "{sys}\wscript.exe"; Parameters: """{app}\lanceur\gsante.vbs"""; Description: "Ouvrir G-SANTÉ maintenant"; Flags: postinstall nowait skipifsilent

[UninstallRun]
Filename: "{sys}\WindowsPowerShell\v1.0\powershell.exe"; Parameters: "-NoProfile -ExecutionPolicy Bypass -File ""{app}\outils\desinstaller-serveur.ps1"" -Racine ""{app}"""; Flags: runhidden waituntilterminated; Components: serveur; RunOnceId: "RetirerServices"

[UninstallDelete]
Type: files; Name: "{app}\lanceur\adresse.txt"

[Messages]
fr.FinishedLabel=G-SANTÉ est installé sur cet ordinateur.

[Code]
var
  PageAdresse: TInputQueryWizardPage;

function EstPoste(): Boolean;
begin
  Result := WizardSetupType(False) = 'poste';
end;

procedure InitializeWizard();
var
  Precedente: AnsiString;
begin
  PageAdresse := CreateInputQueryPage(wpSelectComponents,
    'Adresse du serveur', 'Quel ordinateur garde les données de l''établissement ?',
    'Saisissez l''adresse affichée sur le serveur à la fin de son installation ' +
    '(page « G-SANTÉ est prêt »), par exemple 192.168.1.10:8090');
  PageAdresse.Add('Adresse du serveur :', False);
  if LoadStringFromFile(ExpandConstant('{sd}\G-SANTE\lanceur\adresse.txt'), Precedente) then
    PageAdresse.Values[0] := Trim(String(Precedente))
  else
    PageAdresse.Values[0] := 'http://192.168.1.10:8090';
end;

function ShouldSkipPage(PageID: Integer): Boolean;
begin
  Result := (PageID = PageAdresse.ID) and not EstPoste();
end;

{ « 192.168.1.10 » → « http://192.168.1.10:8090 » }
function NormaliserAdresse(Valeur: String): String;
var
  Hote: String;
begin
  Result := Trim(Valeur);
  while (Length(Result) > 0) and (Result[Length(Result)] = '/') do
    Result := Copy(Result, 1, Length(Result) - 1);
  if (Pos('http://', Lowercase(Result)) <> 1) and (Pos('https://', Lowercase(Result)) <> 1) then
    Result := 'http://' + Result;
  Hote := Copy(Result, Pos('//', Result) + 2, MaxInt);
  if Pos(':', Hote) = 0 then
    Result := Result + ':8090';
end;

function NextButtonClick(CurPageID: Integer): Boolean;
begin
  Result := True;
  if (CurPageID = PageAdresse.ID) and (Trim(PageAdresse.Values[0]) = '') then
  begin
    MsgBox('Saisissez l''adresse du serveur G-SANTÉ.', mbError, MB_OK);
    Result := False;
  end;
end;

{ Mise à jour d'un serveur : services arrêtés pour libérer les fichiers }
function PrepareToInstall(var NeedsRestart: Boolean): String;
var
  Code: Integer;
begin
  Result := '';
  if not EstPoste() then
  begin
    Exec(ExpandConstant('{sys}\net.exe'), 'stop GSanteWeb', '', SW_HIDE, ewWaitUntilTerminated, Code);
    Exec(ExpandConstant('{sys}\net.exe'), 'stop GSanteBD', '', SW_HIDE, ewWaitUntilTerminated, Code);
  end;
end;

procedure CurStepChanged(CurStep: TSetupStep);
var
  Code: Integer;
begin
  if CurStep <> ssPostInstall then
    Exit;

  if EstPoste() then
  begin
    SaveStringToFile(ExpandConstant('{app}\lanceur\adresse.txt'), NormaliserAdresse(PageAdresse.Values[0]), False);
    Exit;
  end;

  WizardForm.StatusLabel.Caption := 'Configuration de la base de données et du serveur (quelques minutes)…';
  WizardForm.ProgressGauge.Style := npbstMarquee;
  try
    if not Exec(ExpandConstant('{sys}\WindowsPowerShell\v1.0\powershell.exe'),
        '-NoProfile -ExecutionPolicy Bypass -File "' + ExpandConstant('{app}\outils\configurer-serveur.ps1') +
        '" -Racine "' + ExpandConstant('{app}') + '"',
        '', SW_HIDE, ewWaitUntilTerminated, Code) or (Code <> 0) then
      MsgBox('La configuration du serveur G-SANTÉ a échoué.' + #13#10#13#10 +
        'Le détail se trouve dans ' + ExpandConstant('{app}\donnees\journaux') + '.' + #13#10 +
        'Corrigez le problème indiqué puis relancez l''installateur : il reprendra sans perdre de données.',
        mbCriticalError, MB_OK);
  finally
    WizardForm.ProgressGauge.Style := npbstNormal;
  end;
end;
