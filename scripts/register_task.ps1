$TaskName = "PriceCompetitorSyncDaily"
$ScriptPath = "e:\php projects\Price\scripts\run_cron_silent.vbs"

$Action = New-ScheduledTaskAction -Execute "wscript.exe" -Argument "`"$ScriptPath`""
$Trigger = New-ScheduledTaskTrigger -Daily -At 10:00AM
$Settings = New-ScheduledTaskSettingsSet -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries -StartWhenAvailable

Register-ScheduledTask -TaskName $TaskName -Action $Action -Trigger $Trigger -Settings $Settings -Description "Daily Automated Competitor Price & Catalog Sync for Snapp and Okala" -Force
Write-Host "Task $TaskName registered successfully!"
