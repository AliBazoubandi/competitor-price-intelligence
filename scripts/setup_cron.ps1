param(
    [string[]]$Times = @(),
    [string]$Target = '',
    [string]$Mode = '',
    [switch]$Disable,
    [switch]$NonInteractive,
    [switch]$NoElevate,
    [switch]$CurrentUserOnly,
    [string]$TaskName = 'PriceCompetitorSyncDaily'
)

$ErrorActionPreference = 'Stop'

$scriptsDir = $PSScriptRoot
$projectDir = Split-Path $scriptsDir -Parent
$cronScriptPath = Join-Path $scriptsDir 'cron_sync.php'
$scheduleFilePath = Join-Path $projectDir 'data\sync_schedule.json'

if (-not (Test-Path $cronScriptPath)) {
    throw "Cron worker script was not found at '$cronScriptPath'."
}

function Test-IsAdministrator {
    $identity = [Security.Principal.WindowsIdentity]::GetCurrent()
    $principal = [Security.Principal.WindowsPrincipal]::new($identity)
    return $principal.IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)
}

function Convert-ToAsciiDigits([string]$Value) {
    if (-not $Value) { return '' }
    $map = @{
        [char]0x06F0 = '0'; [char]0x06F1 = '1'; [char]0x06F2 = '2'; [char]0x06F3 = '3'; [char]0x06F4 = '4'
        [char]0x06F5 = '5'; [char]0x06F6 = '6'; [char]0x06F7 = '7'; [char]0x06F8 = '8'; [char]0x06F9 = '9'
        [char]0x0660 = '0'; [char]0x0661 = '1'; [char]0x0662 = '2'; [char]0x0663 = '3'; [char]0x0664 = '4'
        [char]0x0665 = '5'; [char]0x0666 = '6'; [char]0x0667 = '7'; [char]0x0668 = '8'; [char]0x0669 = '9'
        [char]0xFF1A = ':'
    }
    $sb = [System.Text.StringBuilder]::new($Value.Length)
    foreach ($ch in $Value.ToCharArray()) {
        if ($map.ContainsKey($ch)) {
            [void]$sb.Append($map[$ch])
        } else {
            [void]$sb.Append($ch)
        }
    }
    return $sb.ToString()
}

function Parse-ScheduleTime([string]$RawInput) {
    $clean = (Convert-ToAsciiDigits $RawInput).Trim().Trim("'`"")
    if (-not $clean) {
        return $null
    }

    $parsed = [datetime]::MinValue
    [string[]]$formats = @('H:mm', 'HH:mm')
    if ([datetime]::TryParseExact(
        $clean,
        $formats,
        [System.Globalization.CultureInfo]::InvariantCulture,
        [System.Globalization.DateTimeStyles]::None,
        [ref]$parsed
    )) {
        return $parsed.ToString('HH:mm', [System.Globalization.CultureInfo]::InvariantCulture)
    }

    return $null
}

function Find-XamppPhp {
    $candidates = @()
    $enclosingRoot = Split-Path (Split-Path $projectDir -Parent) -Parent
    if ($enclosingRoot) {
        $candidates += (Join-Path $enclosingRoot 'php\php.exe')
    }
    $phpCmd = Get-Command php -ErrorAction SilentlyContinue
    if ($phpCmd) {
        $candidates += $phpCmd.Source
    }
    $candidates += (Join-Path $env:SystemDrive 'xampp\php\php.exe')
    $candidates += 'C:\xampp\php\php.exe'

    foreach ($candidate in ($candidates | Select-Object -Unique)) {
        if ($candidate -and (Test-Path $candidate)) {
            return $candidate
        }
    }
    return $null
}

function Get-EnvValueLocal([string]$EnvPath, [string]$Name, [string]$DefaultValue) {
    if (Test-Path $EnvPath) {
        foreach ($line in Get-Content $EnvPath) {
            $trimmed = $line.Trim()
            if (-not $trimmed -or $trimmed.StartsWith('#')) { continue }
            if ($trimmed -match "^$([regex]::Escape($Name))\s*=\s*(.*)$") {
                $val = $Matches[1].Trim()
                if (-not $val.StartsWith('"') -and -not $val.StartsWith("'")) {
                    $idx = $val.IndexOf('#')
                    if ($idx -ge 0) { $val = $val.Substring(0, $idx).Trim() }
                }
                if (($val.StartsWith('"') -and $val.EndsWith('"')) -or ($val.StartsWith("'") -and $val.EndsWith("'"))) {
                    $val = $val.Substring(1, $val.Length - 2)
                }
                if ($val) { return $val }
            }
        }
    }
    return $DefaultValue
}

$isAdmin = Test-IsAdministrator
if (-not $NonInteractive -and -not $isAdmin -and -not $NoElevate -and -not $CurrentUserOnly) {
    Write-Host ''
    Write-Host 'Note: Running as Administrator lets the scheduled task run as SYSTEM' -ForegroundColor Yellow
    Write-Host 'even when no user is logged into the server (recommended for servers).' -ForegroundColor Yellow
    $elevateAnswer = Read-Host 'Restart this setup as Administrator now? (Y/n)'
    if ([string]::IsNullOrWhiteSpace($elevateAnswer) -or $elevateAnswer.Trim() -match '^(y|yes)$') {
        try {
            $argList = @('-NoProfile', '-ExecutionPolicy', 'Bypass', '-File', "`"$PSCommandPath`"", '-NoElevate')
            if ($TaskName -ne 'PriceCompetitorSyncDaily') {
                $argList += @('-TaskName', "`"$TaskName`"")
            }
            $proc = Start-Process -FilePath 'powershell.exe' -ArgumentList $argList -Verb RunAs -Wait -PassThru
            exit $proc.ExitCode
        } catch {
            Write-Warning 'Elevation was cancelled or unavailable. Continuing for the current user only.'
        }
    }
}

$isAdmin = Test-IsAdministrator
$phpPath = Find-XamppPhp
if (-not $phpPath) {
    throw 'php.exe was not found. Install XAMPP (e.g. C:\xampp) or add php.exe to PATH.'
}

# Ensure .env exists when deployed to a fresh server folder.
$envPath = Join-Path $projectDir '.env'
$envExamplePath = Join-Path $projectDir '.env.example'
if (-not (Test-Path $envPath) -and (Test-Path $envExamplePath)) {
    $exampleContent = Get-Content $envExamplePath -Raw
    $exampleContent = $exampleContent -replace '(?m)^(\s*DB_HOST\s*=)\s*db\s*$', '${1}127.0.0.1'
    $exampleContent = $exampleContent -replace '(?m)^(\s*DB_PASS\s*=)\s*root\s*$', '${1}'
    [System.IO.File]::WriteAllText($envPath, $exampleContent, [System.Text.UTF8Encoding]::new($false))
    Write-Host 'Created .env from .env.example (configured for local XAMPP).' -ForegroundColor Green
}

Write-Host ''
Write-Host '============================================================' -ForegroundColor Cyan
Write-Host '  Price Intelligence - Automated Server Sync Setup' -ForegroundColor Cyan
Write-Host '============================================================' -ForegroundColor Cyan
Write-Host "Project directory : $projectDir"
Write-Host "PHP executable    : $phpPath"
Write-Host "Task name         : $TaskName"
Write-Host ("Privilege mode    : {0}" -f $(if ($isAdmin -and -not $CurrentUserOnly) { 'Administrator (SYSTEM - runs even when logged out)' } else { 'Current User (Interactive logon only)' }))

if (Test-Path $scheduleFilePath) {
    try {
        $existingSchedule = Get-Content $scheduleFilePath -Raw | ConvertFrom-Json
        $existingTimes = @($existingSchedule.times) -join ', '
        $existingStatus = if ($existingSchedule.enabled) { "ENABLED ($existingTimes)" } else { 'DISABLED' }
        Write-Host "Current schedule  : $existingStatus | target=$($existingSchedule.target) | mode=$($existingSchedule.mode)" -ForegroundColor Gray
    } catch {
        # Ignore malformed existing file
    }
}
Write-Host ''

# Resolve schedule parameters interactively or from CLI flags.
$shouldDisable = [bool]$Disable
$normalizedTimes = @()

if (-not $shouldDisable) {
    if ($Times.Count -gt 0) {
        foreach ($entry in $Times) {
            foreach ($token in ($entry -split '[,\s;]+')) {
                if (-not $token) { continue }
                $parsed = Parse-ScheduleTime $token
                if (-not $parsed) {
                    throw "Invalid time '$token'. Use 24-hour HH:mm format (e.g. 10:00, 22:30)."
                }
                $normalizedTimes += $parsed
            }
        }
    } elseif ($NonInteractive) {
        $normalizedTimes = @('10:00')
    } else {
        while ($true) {
            $countInput = (Convert-ToAsciiDigits (Read-Host 'How many times per day should sync run? (1-12, 0 to disable, or enter times like 10:00,22:00) [default: 1]')).Trim()
            if (-not $countInput) {
                $countInput = '1'
            }

            if ($countInput -eq '0') {
                $shouldDisable = $true
                break
            }

            if ($countInput -match ':') {
                $candidateTokens = @($countInput -split '[,\s;]+' | Where-Object { $_ })
                $parsedList = @()
                $allValid = $true
                foreach ($token in $candidateTokens) {
                    $parsed = Parse-ScheduleTime $token
                    if (-not $parsed) {
                        Write-Host "Invalid time '$token'. Use 24-hour HH:mm format (e.g. 10:00, 22:00)." -ForegroundColor Red
                        $allValid = $false
                        break
                    }
                    $parsedList += $parsed
                }
                if ($allValid -and $parsedList.Count -gt 0) {
                    $normalizedTimes = $parsedList
                    break
                }
                continue
            }

            $runCount = 0
            if (-not [int]::TryParse($countInput, [ref]$runCount) -or $runCount -lt 1 -or $runCount -gt 12) {
                Write-Host 'Please enter a number between 1 and 12 (or 0 to disable).' -ForegroundColor Red
                continue
            }

            $collected = @()
            for ($i = 1; $i -le $runCount; $i++) {
                $defaultPrompt = if ($runCount -eq 1) { ' [default: 10:00]' } else { '' }
                while ($true) {
                    $timeRaw = Read-Host "Enter time #$i in 24-hour HH:mm format (e.g. 10:00 or 22:30)$defaultPrompt"
                    if (-not $timeRaw -and $runCount -eq 1) {
                        $timeRaw = '10:00'
                    }
                    $parsed = Parse-ScheduleTime $timeRaw
                    if ($parsed) {
                        $collected += $parsed
                        break
                    }
                    Write-Host 'Invalid time. Use 24-hour format between 00:00 and 23:59 (e.g. 09:30, 21:00).' -ForegroundColor Red
                }
            }
            $normalizedTimes = $collected
            break
        }
    }
}

$normalizedTimes = @($normalizedTimes | Select-Object -Unique | Sort-Object)

$selectedTarget = $Target.ToLower().Trim()
if (-not $selectedTarget) {
    if ($NonInteractive -or $shouldDisable) {
        $selectedTarget = 'all'
    } else {
        Write-Host ''
        Write-Host 'Which competitor platforms should run on schedule?'
        Write-Host '  [1] All (Snapp Express + Okala)  [default]'
        Write-Host '  [2] Okala only'
        Write-Host '  [3] Snapp Express only'
        $targetChoice = (Convert-ToAsciiDigits (Read-Host 'Select [1-3]')).Trim()
        switch ($targetChoice) {
            '2' { $selectedTarget = 'okala' }
            '3' { $selectedTarget = 'snapp' }
            default { $selectedTarget = 'all' }
        }
    }
}
if ($selectedTarget -notin @('all', 'okala', 'snapp')) {
    throw "Invalid target '$selectedTarget'. Must be all, okala, or snapp."
}

$selectedMode = $Mode.ToLower().Trim()
if (-not $selectedMode) {
    if ($NonInteractive -or $shouldDisable) {
        $selectedMode = 'full'
    } else {
        Write-Host ''
        Write-Host 'Which sync mode should run on schedule?'
        Write-Host '  [1] Full (all cities & full Okala stores)  [default]'
        Write-Host '  [2] Quick (faster subset for Snapp)'
        $modeChoice = (Convert-ToAsciiDigits (Read-Host 'Select [1-2]')).Trim()
        $selectedMode = if ($modeChoice -eq '2') { 'quick' } else { 'full' }
    }
}
if ($selectedMode -notin @('full', 'quick')) {
    throw "Invalid mode '$selectedMode'. Must be full or quick."
}

# Check server MySQL service readiness
$dbHost = Get-EnvValueLocal $envPath 'DB_HOST' '127.0.0.1'
$dbPort = [int](Get-EnvValueLocal $envPath 'DB_PORT' '3306')
if ($dbHost -in @('127.0.0.1', 'localhost', '::1')) {
    $mysqlSvc = Get-CimInstance Win32_Service -ErrorAction SilentlyContinue |
        Where-Object { $_.PathName -like '*mysqld*' } |
        Select-Object -First 1
    if (-not $mysqlSvc) {
        Write-Host ''
        Write-Host '[Server Reminder] XAMPP MySQL is not registered as a Windows Service.' -ForegroundColor Yellow
        Write-Host 'On a server, enable "Svc" next to MySQL in XAMPP Control Panel so MySQL stays running at your scheduled times.' -ForegroundColor Yellow
    } elseif ($mysqlSvc.State -ne 'Running') {
        Write-Host ''
        Write-Host "[Server Warning] MySQL service '$($mysqlSvc.Name)' is currently $($mysqlSvc.State). Make sure it is running before the next sync." -ForegroundColor Yellow
    }
}

$dataDir = Split-Path $scheduleFilePath -Parent
New-Item -ItemType Directory -Path $dataDir -Force | Out-Null

if ($shouldDisable) {
    $existingTask = Get-ScheduledTask -TaskName $TaskName -ErrorAction SilentlyContinue
    if ($existingTask) {
        Unregister-ScheduledTask -TaskName $TaskName -Confirm:$false
        Write-Host "Removed scheduled task '$TaskName'." -ForegroundColor Yellow
    }

    $schedulePayload = [ordered]@{
        enabled      = $false
        task_name    = $TaskName
        target       = $selectedTarget
        mode         = $selectedMode
        times        = @()
        runs_per_day = 0
        timezone     = 'Asia/Tehran'
        run_as       = $null
        updated_at   = (Get-Date -Format 'yyyy-MM-dd HH:mm:ss')
    }
    $jsonOut = $schedulePayload | ConvertTo-Json -Depth 4
    [System.IO.File]::WriteAllText($scheduleFilePath, $jsonOut, [System.Text.UTF8Encoding]::new($false))

    Write-Host "Saved disabled schedule state to $scheduleFilePath." -ForegroundColor Green
    exit 0
}

$triggers = @($normalizedTimes | ForEach-Object { New-ScheduledTaskTrigger -Daily -At $_ })
$taskArguments = "`"$cronScriptPath`" --target=$selectedTarget"
if ($selectedMode -eq 'quick') {
    $taskArguments += ' --quick'
}

$action = New-ScheduledTaskAction -Execute $phpPath -Argument $taskArguments -WorkingDirectory $projectDir
$settings = New-ScheduledTaskSettingsSet `
    -AllowStartIfOnBatteries `
    -DontStopIfGoingOnBatteries `
    -StartWhenAvailable `
    -ExecutionTimeLimit (New-TimeSpan -Hours 2) `
    -MultipleInstances IgnoreNew

if ($isAdmin -and -not $CurrentUserOnly) {
    $runAs = 'SYSTEM'
    $principal = New-ScheduledTaskPrincipal -UserId 'NT AUTHORITY\SYSTEM' -LogonType ServiceAccount -RunLevel Highest
} else {
    $runAs = 'InteractiveUser'
    $currentUser = [System.Security.Principal.WindowsIdentity]::GetCurrent().Name
    $principal = New-ScheduledTaskPrincipal -UserId $currentUser -LogonType Interactive -RunLevel Limited
}

Register-ScheduledTask `
    -TaskName $TaskName `
    -Action $action `
    -Trigger $triggers `
    -Settings $settings `
    -Principal $principal `
    -Description "Automated Competitor Price Sync ($selectedTarget, $selectedMode) at $($normalizedTimes -join ', ')" `
    -Force | Out-Null

$schedulePayload = [ordered]@{
    enabled      = $true
    task_name    = $TaskName
    target       = $selectedTarget
    mode         = $selectedMode
    times        = $normalizedTimes
    runs_per_day = $normalizedTimes.Count
    timezone     = 'Asia/Tehran'
    run_as       = $runAs
    updated_at   = (Get-Date -Format 'yyyy-MM-dd HH:mm:ss')
}
$jsonOut = $schedulePayload | ConvertTo-Json -Depth 4
[System.IO.File]::WriteAllText($scheduleFilePath, $jsonOut, [System.Text.UTF8Encoding]::new($false))

$taskInfo = Get-ScheduledTaskInfo -TaskName $TaskName -ErrorAction SilentlyContinue

Write-Host ''
Write-Host '============================================================' -ForegroundColor Green
Write-Host "  Scheduled task '$TaskName' configured successfully!" -ForegroundColor Green
Write-Host '============================================================' -ForegroundColor Green
Write-Host "Schedule     : $($normalizedTimes.Count) time(s)/day -> $($normalizedTimes -join ', ')"
Write-Host "Target       : $selectedTarget ($selectedMode)"
Write-Host "Runs as      : $runAs"
Write-Host "Saved config : $scheduleFilePath"
Write-Host "Log file     : $(Join-Path $projectDir 'logs\competitor_cron.log')"
if ($taskInfo -and $taskInfo.NextRunTime) {
    Write-Host "Next run     : $($taskInfo.NextRunTime)"
}
Write-Host ''

if (-not $NonInteractive) {
    $listening = @(Get-NetTCPConnection -State Listen -LocalPort $dbPort -ErrorAction SilentlyContinue).Count -gt 0
    if ($listening -or $dbHost -notin @('127.0.0.1', 'localhost', '::1')) {
        $runNow = (Convert-ToAsciiDigits (Read-Host 'Run a sync right now to test? (y/N)')).Trim()
        if ($runNow -match '^(y|yes)$') {
            Write-Host 'Running cron_sync.php now...' -ForegroundColor Cyan
            $argRun = @($cronScriptPath, "--target=$selectedTarget")
            if ($selectedMode -eq 'quick') { $argRun += '--quick' }
            & $phpPath @argRun
        }
    }
}
