$ErrorActionPreference = 'Stop'
Set-Location $PSScriptRoot

function Get-EnvValue([string]$Name, [string]$DefaultValue) {
    if (Test-Path '.env') {
        foreach ($line in Get-Content '.env') {
            $trimmedLine = $line.Trim()
            if (-not $trimmedLine -or $trimmedLine.StartsWith('#')) {
                continue
            }
            if ($trimmedLine -match "^$([regex]::Escape($Name))\s*=\s*(.*)$") {
                $value = $Matches[1].Trim()
                if (-not $value.StartsWith('"') -and -not $value.StartsWith("'")) {
                    $commentIndex = $value.IndexOf('#')
                    if ($commentIndex -ge 0) {
                        $value = $value.Substring(0, $commentIndex).Trim()
                    }
                }
                if (($value.StartsWith('"') -and $value.EndsWith('"')) -or
                    ($value.StartsWith("'") -and $value.EndsWith("'"))) {
                    $value = $value.Substring(1, $value.Length - 2)
                }
                if ($value) {
                    return $value
                }
            }
        }
    }

    return $DefaultValue
}

function Remove-StateFile([string]$Path) {
    if (Test-Path -LiteralPath $Path) {
        Remove-Item -LiteralPath $Path -Force
    }
}

$logsPath = Join-Path $PSScriptRoot 'logs'
$serverStatePath = Join-Path $logsPath 'manual-server.json'
$mysqlStatePath = Join-Path $logsPath 'xampp-mysql.json'

if (Test-Path $serverStatePath) {
    $serverState = Get-Content $serverStatePath -Raw | ConvertFrom-Json
    $serverProcess = Get-CimInstance Win32_Process -Filter "ProcessId = $([int]$serverState.processId)" -ErrorAction SilentlyContinue
    $phpPath = [string]$serverState.executablePath
    if (-not $phpPath) {
        $phpPath = Join-Path $env:SystemDrive 'xampp\php\php.exe'
    }

    $expectedCommand = "*-S 127.0.0.1:$([int]$serverState.port) -t `"$PSScriptRoot`"*"
    if ($serverProcess -and
        $serverProcess.Name -eq 'php.exe' -and
        $serverProcess.ExecutablePath -ieq $phpPath -and
        $serverProcess.CommandLine -like $expectedCommand) {
        Stop-Process -Id ([int]$serverState.processId) -ErrorAction Stop
        for ($attempt = 0; $attempt -lt 15; $attempt++) {
            if (-not (Get-Process -Id ([int]$serverState.processId) -ErrorAction SilentlyContinue)) {
                break
            }
            Start-Sleep -Seconds 1
        }
        if (Get-Process -Id ([int]$serverState.processId) -ErrorAction SilentlyContinue) {
            throw "PHP server PID $($serverState.processId) did not stop."
        }
        Write-Host "Stopped the project PHP server at $($serverState.url)."
    } else {
        Write-Host 'The recorded PHP process is no longer the project server; leaving unrelated processes untouched.'
    }
    Remove-StateFile $serverStatePath
} else {
    Write-Host 'No project PHP server is recorded as running.'
}

if (-not (Test-Path $mysqlStatePath)) {
    Write-Host 'No XAMPP MySQL ownership record exists; any manually started MySQL is left running.'
    exit 0
}

$mysqlState = Get-Content $mysqlStatePath -Raw | ConvertFrom-Json
if (-not $mysqlState.startedByLauncher) {
    Write-Host 'XAMPP MySQL was already running before the launcher; leaving it running.'
    Remove-StateFile $mysqlStatePath
    exit 0
}

$mysqlPath = [string]$mysqlState.executablePath
$mysqlProcess = Get-CimInstance Win32_Process -Filter "ProcessId = $([int]$mysqlState.processId)" -ErrorAction SilentlyContinue
$mysqlListener = @(Get-NetTCPConnection -State Listen -LocalPort ([int]$mysqlState.port) -ErrorAction SilentlyContinue |
    Where-Object { $_.OwningProcess -eq [int]$mysqlState.processId })
if (-not $mysqlProcess -or
    $mysqlProcess.Name -ne 'mysqld.exe' -or
    $mysqlProcess.ExecutablePath -ine $mysqlPath -or
    $mysqlListener.Count -eq 0) {
    Write-Host 'The recorded XAMPP MySQL process is no longer running; leaving unrelated processes untouched.'
    Remove-StateFile $mysqlStatePath
    exit 0
}

$mysqlAdminPath = Join-Path (Split-Path $mysqlPath -Parent) 'mysqladmin.exe'
if (-not (Test-Path $mysqlAdminPath)) {
    throw "XAMPP mysqladmin was not found: $mysqlAdminPath"
}

$databaseHost = Get-EnvValue 'DB_HOST' '127.0.0.1'
$databaseUser = Get-EnvValue 'DB_USER' 'root'
$databasePass = Get-EnvValue 'DB_PASS' ''
if (($databaseHost + $databaseUser + $databasePass) -match '[\r\n]') {
    throw 'DB_HOST, DB_USER, and DB_PASS must not contain newline characters.'
}

$escapeOptionValue = {
    param([string]$Value)
    '"' + $Value.Replace('\', '\\').Replace('"', '\"') + '"'
}
$credentialsPath = Join-Path $env:TEMP ("xampp-mysql-stop-{0}.ini" -f [guid]::NewGuid().ToString('N'))
$outputPath = "$credentialsPath.out"
$errorPath = "$credentialsPath.err"
$mysqlOptions = @(
    '[client]'
    "host=$(& $escapeOptionValue $databaseHost)"
    "port=$([int]$mysqlState.port)"
    "user=$(& $escapeOptionValue $databaseUser)"
    "password=$(& $escapeOptionValue $databasePass)"
)

try {
    $mysqlOptions | Set-Content -LiteralPath $credentialsPath -Encoding ASCII
    $mysqlAdminArguments = '--defaults-extra-file="{0}" shutdown' -f $credentialsPath
    $shutdownProcess = Start-Process -FilePath $mysqlAdminPath -ArgumentList $mysqlAdminArguments `
        -WindowStyle Hidden -Wait -PassThru `
        -RedirectStandardOutput $outputPath -RedirectStandardError $errorPath
    if ($shutdownProcess.ExitCode -ne 0) {
        $shutdownError = if (Test-Path $errorPath) { (Get-Content $errorPath -Raw).Trim() } else { 'mysqladmin returned a non-zero exit code.' }
        throw "Could not shut down XAMPP MySQL cleanly: $shutdownError"
    }
} finally {
    Remove-Item -LiteralPath $credentialsPath, $outputPath, $errorPath -Force -ErrorAction SilentlyContinue
}

$mysqlStopped = $false
for ($attempt = 0; $attempt -lt 30; $attempt++) {
    $remainingProcess = Get-CimInstance Win32_Process -Filter "ProcessId = $([int]$mysqlState.processId)" -ErrorAction SilentlyContinue
    $remainingListeners = @(Get-NetTCPConnection -State Listen -LocalPort ([int]$mysqlState.port) -ErrorAction SilentlyContinue |
        Where-Object { $_.OwningProcess -eq [int]$mysqlState.processId })
    if (-not $remainingProcess -or $remainingListeners.Count -eq 0) {
        $mysqlStopped = $true
        break
    }
    Start-Sleep -Seconds 1
}

if (-not $mysqlStopped) {
    throw "XAMPP MySQL PID $($mysqlState.processId) did not finish shutting down."
}

Remove-StateFile $mysqlStatePath
Write-Host "Stopped the XAMPP MySQL service on port $($mysqlState.port)."
