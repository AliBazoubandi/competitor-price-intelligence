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
                # Remove matching surrounding quotes from .env values.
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

function Invoke-NativeCommand([string]$FilePath, [string[]]$ArgumentList) {
    $previousErrorAction = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    try {
        $outputLines = & $FilePath @ArgumentList 2>&1
        $exitCode = $LASTEXITCODE
    } finally {
        $ErrorActionPreference = $previousErrorAction
    }

    $textLines = @($outputLines | ForEach-Object { $_.ToString() })
    [pscustomobject]@{
        exitCode = $exitCode
        lines    = $textLines
        output   = ($textLines -join [Environment]::NewLine).Trim()
    }
}

function Test-PortListening([int]$Port, [int]$ProcessId = 0) {
    $listeners = @(Get-NetTCPConnection -State Listen -LocalPort $Port -ErrorAction SilentlyContinue)
    if ($ProcessId -gt 0) {
        return @($listeners | Where-Object { $_.OwningProcess -eq $ProcessId }).Count -gt 0
    }

    return $listeners.Count -gt 0
}

function Get-XamppMysqlPort([string]$IniPath) {
    $insideMysqlSection = $false
    foreach ($line in Get-Content $IniPath) {
        if ($line -match '^\s*\[(.+)\]\s*$') {
            $insideMysqlSection = $Matches[1] -eq 'mysqld'
            continue
        }

        if ($insideMysqlSection -and $line -match '^\s*port\s*=\s*(\d+)\s*$') {
            return [int]$Matches[1]
        }
    }

    return 3306
}

function Test-XamppMysqlListening([int]$Port, [string]$MysqlPath) {
    return (Get-XamppMysqlProcessId $Port $MysqlPath) -gt 0
}

function Get-ProcessExecutablePath([int]$ProcessId) {
    $process = Get-CimInstance Win32_Process -Filter "ProcessId = $ProcessId" -ErrorAction SilentlyContinue
    if ($process.ExecutablePath) {
        return [string]$process.ExecutablePath
    }

    $service = Get-CimInstance Win32_Service -Filter "ProcessId = $ProcessId" -ErrorAction SilentlyContinue
    foreach ($servicePath in @($service | Select-Object -ExpandProperty PathName)) {
        if ($servicePath -match '^\s*"([^"]+\.exe)"') {
            return $Matches[1]
        }
        if ($servicePath -match '^\s*(.+?\.exe)(?:\s|$)') {
            return $Matches[1].Trim()
        }
    }

    return ''
}

function Get-XamppMysqlServerIdentity([string]$MysqlPath, [int]$Port, [string]$User, [string]$Password) {
    $mysqlClientPath = Join-Path (Split-Path $MysqlPath -Parent) 'mysql.exe'
    if (-not (Test-Path $mysqlClientPath)) {
        return [pscustomobject]@{ matchesXampp = $false; details = "XAMPP mysql client was not found at '$mysqlClientPath'." }
    }

    if (($User + $Password) -match '[\r\n]') {
        throw 'DB_USER and DB_PASS must not contain newline characters.'
    }

    $escapeOptionValue = {
        param([string]$Value)
        '"' + $Value.Replace('\', '\\').Replace('"', '\"') + '"'
    }
    $credentialsPath = Join-Path $env:TEMP ("xampp-mysql-check-{0}.ini" -f [guid]::NewGuid().ToString('N'))
    $clientOptions = @(
        '[client]'
        'protocol=tcp'
        'host="127.0.0.1"'
        "port=$Port"
        "user=$(& $escapeOptionValue $User)"
        "password=$(& $escapeOptionValue $Password)"
    )

    try {
        $clientOptions | Set-Content -LiteralPath $credentialsPath -Encoding ASCII
        $mysqlArguments = @(
            "--defaults-extra-file=$credentialsPath"
            '--batch'
            '--skip-column-names'
            '--execute=SELECT @@basedir, @@port'
        )
        $identityResult = Invoke-NativeCommand $mysqlClientPath $mysqlArguments
        $identityOutput = $identityResult.output
        $mysqlExitCode = $identityResult.exitCode
    } finally {
        Remove-Item -LiteralPath $credentialsPath -Force -ErrorAction SilentlyContinue
    }

    if ($mysqlExitCode -ne 0) {
        return [pscustomobject]@{
            matchesXampp = $false
            details      = "Could not query the local MySQL server identity: $identityOutput"
        }
    }

    $identityValues = $identityOutput -split "`t"
    if ($identityValues.Count -ne 2) {
        return [pscustomobject]@{
            matchesXampp = $false
            details      = "Unexpected MySQL identity response: '$identityOutput'"
        }
    }

    $actualBaseDir = [System.IO.Path]::GetFullPath($identityValues[0].Trim()).TrimEnd([char[]]@('\', '/'))
    $expectedBaseDir = [System.IO.Path]::GetFullPath((Split-Path (Split-Path $MysqlPath -Parent) -Parent)).TrimEnd([char[]]@('\', '/'))
    $actualPort = [int]$identityValues[1].Trim()
    $matchesXampp = $actualBaseDir -ieq $expectedBaseDir -and $actualPort -eq $Port

    [pscustomobject]@{
        matchesXampp = $matchesXampp
        details      = "server basedir '$actualBaseDir', port $actualPort"
    }
}

function Get-XamppMysqlProcessId([int]$Port, [string]$MysqlPath) {
    $listeners = @(Get-NetTCPConnection -State Listen -LocalPort $Port -ErrorAction SilentlyContinue)
    foreach ($processId in @($listeners | Select-Object -ExpandProperty OwningProcess -Unique)) {
        $process = Get-CimInstance Win32_Process -Filter "ProcessId = $processId" -ErrorAction SilentlyContinue
        $processPath = Get-ProcessExecutablePath $processId
        if ($process -and $process.Name -ieq 'mysqld.exe' -and $processPath -ieq $MysqlPath) {
            return [int]$processId
        }
    }

    return 0
}

function Test-PortAvailable([int]$Port) {
    if (Test-PortListening $Port) {
        return $false
    }

    $listener = [System.Net.Sockets.TcpListener]::new([System.Net.IPAddress]::Loopback, $Port)
    try {
        $listener.Start()
        return $true
    } catch {
        return $false
    } finally {
        if ($listener) {
            $listener.Stop()
        }
    }
}

function Get-AvailablePort([int]$PreferredPort) {
    for ($port = $PreferredPort; $port -le 65535; $port++) {
        if (Test-PortAvailable $port) {
            return $port
        }
    }

    throw "No available TCP port found starting at $PreferredPort."
}

function Test-HttpEndpoint([string]$Url) {
    try {
        $response = Invoke-WebRequest -UseBasicParsing -Uri $Url -TimeoutSec 3
        return $response.StatusCode -ge 200 -and $response.StatusCode -lt 500
    } catch {
        return $false
    }
}

# Create .env from the example when needed, adjusting Docker defaults for XAMPP.
if (-not (Test-Path '.env') -and (Test-Path '.env.example')) {
    $exampleContent = Get-Content '.env.example' -Raw
    $exampleContent = $exampleContent -replace '(?m)^(\s*DB_HOST\s*=)\s*db\s*$', '${1}127.0.0.1'
    $exampleContent = $exampleContent -replace '(?m)^(\s*DB_PASS\s*=)\s*root\s*$', '${1}'
    [System.IO.File]::WriteAllText((Join-Path $PSScriptRoot '.env'), $exampleContent, [System.Text.UTF8Encoding]::new($false))
    Write-Host 'Created .env from .env.example (configured DB_HOST=127.0.0.1 and empty DB_PASS for XAMPP).'
}

# Locate XAMPP PHP (preferring an enclosing XAMPP installation if deployed inside htdocs).
$phpCommand = Get-Command php -ErrorAction SilentlyContinue
$phpCandidates = @()
$enclosingRoot = Split-Path (Split-Path $PSScriptRoot -Parent) -Parent
if ($enclosingRoot) {
    $phpCandidates += (Join-Path $enclosingRoot 'php\php.exe')
}
if ($phpCommand) {
    $phpCandidates += $phpCommand.Source
}
$phpCandidates += (Join-Path $env:SystemDrive 'xampp\php\php.exe')
$phpCandidates += 'C:\xampp\php\php.exe'

$phpPath = $null
$xamppRoot = $null
foreach ($candidate in ($phpCandidates | Select-Object -Unique)) {
    if (-not (Test-Path $candidate)) {
        continue
    }

    $candidateRoot = Split-Path (Split-Path $candidate -Parent) -Parent
    if (Test-Path (Join-Path $candidateRoot 'mysql\bin\mysqld.exe')) {
        $phpPath = $candidate
        $xamppRoot = $candidateRoot
        break
    }
}

if (-not $phpPath) {
    throw 'XAMPP PHP was not found. Install XAMPP, add its PHP directory to PATH, or install it under C:\xampp.'
}

# Verify the PHP extensions required by this project.
$phpModuleResult = Invoke-NativeCommand $phpPath @('-m')
if ($phpModuleResult.exitCode -ne 0) {
    throw "Could not run PHP at $phpPath. $($phpModuleResult.output)"
}
$phpModules = @($phpModuleResult.lines | ForEach-Object { $_.Trim() } | Where-Object { $_ })
$requiredModules = @('mysqli', 'curl', 'mbstring', 'zip', 'bcmath')
$missingModules = @($requiredModules | Where-Object { $phpModules -notcontains $_ })
if ($missingModules.Count -gt 0) {
    throw "Enable these PHP extensions in XAMPP's php.ini before starting: $($missingModules -join ', ')."
}

$logsPath = Join-Path $PSScriptRoot 'logs'
New-Item -ItemType Directory -Path $logsPath -Force | Out-Null
$serverStatePath = Join-Path $logsPath 'manual-server.json'
$mysqlStatePath = Join-Path $logsPath 'xampp-mysql.json'

$mysqlPath = Join-Path $xamppRoot 'mysql\bin\mysqld.exe'
$mysqlIniPath = Join-Path $xamppRoot 'mysql\bin\my.ini'
if (-not (Test-Path $mysqlPath) -or -not (Test-Path $mysqlIniPath)) {
    throw "XAMPP MySQL was not found under $xamppRoot."
}

$databaseHost = Get-EnvValue 'DB_HOST' '127.0.0.1'
if ($databaseHost -ieq 'db') {
    throw "DB_HOST in .env is set to 'db' (the Docker Compose hostname). Change DB_HOST to 127.0.0.1 in .env for XAMPP."
}
$databasePort = [int](Get-EnvValue 'DB_PORT' ([string](Get-XamppMysqlPort $mysqlIniPath)))
$databaseUser = Get-EnvValue 'DB_USER' 'root'
$databasePass = Get-EnvValue 'DB_PASS' ''
$databaseName = Get-EnvValue 'DB_NAME' 'ghimatha'
$localDatabaseHosts = @('127.0.0.1', 'localhost', '::1')
$mysqlErrorLog = Join-Path $xamppRoot 'mysql\data\mysql_error.log'

$mysqlProcess = $null
if ($databaseHost -in $localDatabaseHosts) {
    if (Test-PortListening $databasePort) {
        $mysqlProcessId = Get-XamppMysqlProcessId $databasePort $mysqlPath
        $identityDetails = ''
        if (-not $mysqlProcessId) {
            $listenerProcessIds = @(Get-NetTCPConnection -State Listen -LocalPort $databasePort -ErrorAction SilentlyContinue |
                Select-Object -ExpandProperty OwningProcess -Unique)
            foreach ($listenerProcessId in $listenerProcessIds) {
                $owner = Get-CimInstance Win32_Process -Filter "ProcessId = $listenerProcessId" -ErrorAction SilentlyContinue
                if ($owner -and $owner.Name -ieq 'mysqld.exe') {
                    $identity = Get-XamppMysqlServerIdentity $mysqlPath $databasePort $databaseUser $databasePass
                    $identityDetails = $identity.details
                    if ($identity.matchesXampp) {
                        $mysqlProcessId = [int]$listenerProcessId
                        break
                    }
                }
            }
        }

        if (-not $mysqlProcessId) {
            $portOwners = @(Get-NetTCPConnection -State Listen -LocalPort $databasePort -ErrorAction SilentlyContinue |
                Select-Object -ExpandProperty OwningProcess -Unique |
                ForEach-Object {
                    $owner = Get-CimInstance Win32_Process -Filter "ProcessId = $_" -ErrorAction SilentlyContinue
                    if ($owner) {
                        $ownerPath = Get-ProcessExecutablePath ([int]$owner.ProcessId)
                        "PID $($owner.ProcessId): $($owner.Name), path '$ownerPath'"
                    } else {
                        "PID $_ (process details unavailable)"
                    }
                })
            $ownerDescription = $portOwners -join '; '
            throw "Port $databasePort is occupied by $ownerDescription, but the process could not be verified as XAMPP MySQL expected at '$mysqlPath'. $identityDetails"
        }

        $mysqlStartedByLauncher = $false
        if (Test-Path $mysqlStatePath) {
            try {
                $previousMysqlState = Get-Content $mysqlStatePath -Raw | ConvertFrom-Json
                $mysqlStartedByLauncher = [bool]$previousMysqlState.startedByLauncher -and
                    [int]$previousMysqlState.processId -eq $mysqlProcessId
            } catch {
                $mysqlStartedByLauncher = $false
            }
        }

        [pscustomobject]@{
            processId         = $mysqlProcessId
            port              = $databasePort
            executablePath    = $mysqlPath
            startedByLauncher = $mysqlStartedByLauncher
        } | ConvertTo-Json | Set-Content -Path $mysqlStatePath -Encoding ASCII
    } else {
        $otherMysqlProcess = Get-Process -Name mysqld -ErrorAction SilentlyContinue |
            Where-Object { $_.Path -and $_.Path -ine $mysqlPath } |
            Select-Object -First 1
        if ($otherMysqlProcess) {
            throw "A non-XAMPP MySQL process is already running (PID $($otherMysqlProcess.Id))."
        }

        Write-Host "Starting XAMPP MySQL using its existing data directory on port $databasePort..."
        $mysqlArguments = '--defaults-file="{0}" --port={1} --standalone' -f $mysqlIniPath, $databasePort
        $mysqlProcess = Start-Process -FilePath $mysqlPath -ArgumentList $mysqlArguments `
            -WorkingDirectory (Join-Path $xamppRoot 'mysql') -WindowStyle Hidden -PassThru `
            -RedirectStandardOutput (Join-Path $logsPath 'xampp-mysql.out.log') `
            -RedirectStandardError (Join-Path $logsPath 'xampp-mysql.err.log')
        [pscustomobject]@{
            processId         = $mysqlProcess.Id
            port              = $databasePort
            executablePath    = $mysqlPath
            startedByLauncher = $true
        } | ConvertTo-Json | Set-Content -Path $mysqlStatePath -Encoding ASCII

        $databaseReady = $false
        for ($attempt = 0; $attempt -lt 60; $attempt++) {
            Start-Sleep -Seconds 1
            $mysqlProcess.Refresh()
            if ($mysqlProcess.HasExited) {
                break
            }
            if (Test-PortListening $databasePort $mysqlProcess.Id) {
                $databaseReady = $true
                break
            }
        }

        if (-not $databaseReady) {
            $mysqlProcess.Refresh()
            if (-not $mysqlProcess.HasExited) {
                Stop-Process -Id $mysqlProcess.Id -ErrorAction SilentlyContinue
            }
            $mysqlLogTail = if (Test-Path $mysqlErrorLog) { (Get-Content $mysqlErrorLog -Tail 15) -join ' ' } else { 'No XAMPP MySQL error log was found.' }
            throw "XAMPP MySQL did not become ready on port $databasePort. Check $mysqlErrorLog. $mysqlLogTail"
        }
    }
}

$env:DB_HOST = $databaseHost
$env:DB_PORT = [string]$databasePort
$env:DB_USER = $databaseUser
$env:DB_PASS = $databasePass
$env:DB_NAME = $databaseName
$env:DB_TIMEOUT = '10'

# Test the actual application database connection before launching the PHP server.
$databaseCheck = 'require ''config/database.php''; $connection = get_db_connection(); if (!$connection) { fwrite(STDERR, ''Could not connect to the database.''); exit(1); } echo ''Database connection successful.''; $connection->close();'
$databaseResult = Invoke-NativeCommand $phpPath @('-d', 'error_log=', '-r', $databaseCheck)
if ($databaseResult.exitCode -ne 0) {
    $mysqlLogTail = if (Test-Path $mysqlErrorLog) { (Get-Content $mysqlErrorLog -Tail 15) -join ' ' } else { '' }
    $repairHint = ''
    if ($mysqlLogTail -match 'marked as crashed|is corrupt|exception 0x') {
        $mysqlCheckExe = Join-Path $xamppRoot 'mysql\bin\mysqlcheck.exe'
        $repairHint = " Hint: XAMPP MySQL reported a crashed or corrupt system table. Check $mysqlErrorLog and repair it (for example: `"$mysqlCheckExe`" -u root --repair --databases mysql)."
    }
    throw "Could not connect to database '$databaseName' at ${databaseHost}:${databasePort}. Check DB_HOST, DB_PORT, DB_USER, DB_PASS and DB_NAME in .env. PHP says: $($databaseResult.output) XAMPP MySQL log: $mysqlLogTail$repairHint"
}
if ($databaseHost -in $localDatabaseHosts) {
    if ($mysqlProcess) {
        Start-Sleep -Seconds 2
        $mysqlProcess.Refresh()
        if ($mysqlProcess.HasExited -or -not (Test-PortListening $databasePort $mysqlProcess.Id)) {
            $mysqlLogTail = if (Test-Path $mysqlErrorLog) { (Get-Content $mysqlErrorLog -Tail 15) -join ' ' } else { '' }
            throw "XAMPP MySQL exited after the initial connection check. Check $mysqlErrorLog. $mysqlLogTail"
        }
    } elseif (-not (Test-PortListening $databasePort)) {
        $mysqlLogTail = if (Test-Path $mysqlErrorLog) { (Get-Content $mysqlErrorLog -Tail 15) -join ' ' } else { '' }
        throw "XAMPP MySQL stopped listening on port $databasePort after the initial connection check. Check $mysqlErrorLog. $mysqlLogTail"
    }
}
Write-Host "Connected to database '$databaseName' on ${databaseHost}:${databasePort}."

# Reuse the PHP development server if the recorded process is still serving HTTP.
$appPort = 0
$serverStarted = $false
if (Test-Path $serverStatePath) {
    try {
        $serverState = Get-Content $serverStatePath -Raw | ConvertFrom-Json
        $serverProcess = Get-Process -Id ([int]$serverState.processId) -ErrorAction Stop
        $existingUrl = [string]$serverState.url
        $sameDatabase = $serverState.databaseHost -eq $databaseHost -and
            [int]$serverState.databasePort -eq $databasePort -and
            $serverState.databaseName -eq $databaseName
        if ($serverProcess.ProcessName -eq 'php' -and $sameDatabase -and (Test-HttpEndpoint $existingUrl)) {
            $appPort = [int]$serverState.port
        } elseif ($serverProcess.ProcessName -eq 'php') {
            $processDetails = Get-CimInstance Win32_Process -Filter "ProcessId = $($serverProcess.Id)" -ErrorAction SilentlyContinue
            if ($processDetails.ExecutablePath -ieq $phpPath -and
                $processDetails.CommandLine -like "*-S 127.0.0.1:$($serverState.port) -t `"$PSScriptRoot`"*") {
                Stop-Process -Id $serverProcess.Id -ErrorAction Stop
            }
        }
    } catch {
        $appPort = 0
    }
}

if (-not $appPort) {
    $configuredAppPort = [int](Get-EnvValue 'APP_PORT' '8000')
    $appPort = Get-AvailablePort $configuredAppPort
    if ($appPort -ne $configuredAppPort) {
        Write-Host "Application port $configuredAppPort is busy; using $appPort."
    }

    $appUrl = "http://127.0.0.1:$appPort"
    $serverStdout = Join-Path $logsPath 'manual-server.out.log'
    $serverStderr = Join-Path $logsPath 'manual-server.err.log'
    $serverArguments = '-S 127.0.0.1:{0} -t "{1}"' -f $appPort, $PSScriptRoot
    $serverProcess = Start-Process -FilePath $phpPath -ArgumentList $serverArguments `
        -WorkingDirectory $PSScriptRoot -WindowStyle Hidden -PassThru `
        -RedirectStandardOutput $serverStdout -RedirectStandardError $serverStderr

    $serverReady = $false
    for ($attempt = 0; $attempt -lt 30; $attempt++) {
        Start-Sleep -Seconds 1
        $serverProcess.Refresh()
        if ($serverProcess.HasExited) {
            throw "PHP's local server stopped during startup. Check $serverStderr."
        }
        if (Test-HttpEndpoint $appUrl) {
            $serverReady = $true
            break
        }
    }
    if (-not $serverReady) {
        Stop-Process -Id $serverProcess.Id -ErrorAction SilentlyContinue
        throw "PHP's local server did not respond at $appUrl. Check $serverStderr."
    }
    $serverStarted = $true

} else {
    $appUrl = [string]$serverState.url
    Write-Host 'The local PHP server is already running.'
}

$healthHealthy = $false
$healthUrl = "$appUrl/api/index.php?route=health"
for ($attempt = 0; $attempt -lt 10; $attempt++) {
    try {
        $healthResponse = Invoke-WebRequest -UseBasicParsing -Uri $healthUrl -TimeoutSec 5
        $health = $healthResponse.Content | ConvertFrom-Json
        if ($health.status -eq 'ok' -and $health.database.connected -and $health.database.name -eq $databaseName) {
            $healthHealthy = $true
            break
        }
    } catch {
        $healthHealthy = $false
    }
    Start-Sleep -Seconds 1
}

if (-not $healthHealthy) {
    if ($serverStarted) {
        Stop-Process -Id $serverProcess.Id -ErrorAction SilentlyContinue
    }
    $mysqlLogTail = if (Test-Path $mysqlErrorLog) { (Get-Content $mysqlErrorLog -Tail 15) -join ' ' } else { '' }
    throw "The app did not report a healthy connection to '$databaseName' at ${databaseHost}:${databasePort}. Check $mysqlErrorLog. $mysqlLogTail"
}

[pscustomobject]@{
    processId      = $serverProcess.Id
    port           = $appPort
    url            = $appUrl
    executablePath = $phpPath
    databaseHost   = $databaseHost
    databasePort   = $databasePort
    databaseName   = $databaseName
} | ConvertTo-Json | Set-Content -Path $serverStatePath -Encoding ASCII

Write-Host "Project is running locally at $appUrl"
try {
    Start-Process $appUrl
} catch {
    Write-Warning "Could not open browser automatically for ${appUrl}: $($_.Exception.Message)"
}
