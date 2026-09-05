Set WshShell = CreateObject("WScript.Shell")
WshShell.Run "cmd /c ""C:\xampp\php\php.exe"" ""e:\php projects\Price\scripts\cron_sync.php"" --target=all", 0, False
