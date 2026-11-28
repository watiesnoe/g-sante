' G-SANTÉ — ouvre l'application dans sa propre fenêtre (mode application d'Edge ou de Chrome).
' L'adresse du serveur de l'établissement est dans adresse.txt, à côté de ce fichier.
Option Explicit
Dim fso, shell, dossier, adresse, fichier, http, essai, ok, navigateurs, chemin

Set fso = CreateObject("Scripting.FileSystemObject")
Set shell = CreateObject("WScript.Shell")
dossier = fso.GetParentFolderName(WScript.ScriptFullName)

adresse = "http://localhost:8090"
If fso.FileExists(dossier & "\adresse.txt") Then
    Set fichier = fso.OpenTextFile(dossier & "\adresse.txt", 1)
    If Not fichier.AtEndOfStream Then adresse = Trim(fichier.ReadLine)
    fichier.Close
End If

' Le serveur répond-il ? (au démarrage de l'ordinateur, il lui faut quelques secondes)
ok = False
For essai = 1 To 15
    On Error Resume Next
    Set http = CreateObject("MSXML2.ServerXMLHTTP.6.0")
    http.setTimeouts 3000, 3000, 3000, 3000
    http.Open "GET", adresse & "/up", False
    http.Send
    If Err.Number = 0 Then
        If http.Status = 200 Then ok = True
    End If
    On Error GoTo 0
    If ok Then Exit For
    WScript.Sleep 2000
Next

If Not ok Then
    MsgBox "Le serveur G-SANTÉ (" & adresse & ") ne répond pas." & vbCrLf & vbCrLf & _
           "Vérifiez que l'ordinateur serveur est allumé et branché au réseau de l'établissement.", _
           vbExclamation, "G-SANTÉ"
    WScript.Quit 1
End If

navigateurs = Array( _
    shell.ExpandEnvironmentStrings("%ProgramFiles(x86)%") & "\Microsoft\Edge\Application\msedge.exe", _
    shell.ExpandEnvironmentStrings("%ProgramFiles%") & "\Microsoft\Edge\Application\msedge.exe", _
    shell.ExpandEnvironmentStrings("%ProgramFiles%") & "\Google\Chrome\Application\chrome.exe", _
    shell.ExpandEnvironmentStrings("%ProgramFiles(x86)%") & "\Google\Chrome\Application\chrome.exe", _
    shell.ExpandEnvironmentStrings("%LocalAppData%") & "\Google\Chrome\Application\chrome.exe")

For Each chemin In navigateurs
    If fso.FileExists(chemin) Then
        shell.Run """" & chemin & """ --app=" & adresse & " --start-maximized", 1, False
        WScript.Quit 0
    End If
Next

' Aucun navigateur compatible avec le mode application : navigateur par défaut
shell.Run adresse, 1, False
