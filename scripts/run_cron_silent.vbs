Set fso = CreateObject("Scripting.FileSystemObject")
scriptDir = fso.GetParentFolderName(WScript.ScriptFullName)
projectDir = fso.GetParentFolderName(scriptDir)
xamppPhp = fso.BuildPath(fso.GetParentFolderName(fso.GetParentFolderName(projectDir)), "php\php.exe")
If fso.FileExists(xamppPhp) Then
    phpExe = xamppPhp
ElseIf fso.FileExists("C:\xampp\php\php.exe") Then
    phpExe = "C:\xampp\php\php.exe"
Else
    phpExe = "php.exe"
End If
cronScript = fso.BuildPath(scriptDir, "cron_sync.php")
Set WshShell = CreateObject("WScript.Shell")
WshShell.Run "cmd /c """"" & phpExe & """ """ & cronScript & """ --target=all""", 0, False
