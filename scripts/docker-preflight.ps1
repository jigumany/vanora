param(
    [string] $DockerContext,
    [string[]] $ComposeFiles = @('compose.yaml'),
    [switch] $RequireRunningServices,
    [int] $CommandTimeoutSeconds = 30,
    [int] $DiskUsageTimeoutSeconds = 20
)

$ErrorActionPreference = 'Stop'
$repositoryRoot = Split-Path -Parent $PSScriptRoot
Set-Location $repositoryRoot
$logDirectory = Join-Path $repositoryRoot 'verification-artifacts'
New-Item -ItemType Directory -Path $logDirectory -Force | Out-Null
$logPath = Join-Path $logDirectory ('docker-preflight-' + (Get-Date -Format 'yyyyMMdd-HHmmss') + '.log')
Start-Transcript -Path $logPath -Force | Out-Null
$script:transcriptStarted = $true

function Invoke-Bounded {
    param(
        [Parameter(Mandatory)] [string] $FilePath,
        [Parameter(Mandatory)] [string[]] $Arguments,
        [Parameter(Mandatory)] [string] $Label,
        [int] $TimeoutSeconds = $CommandTimeoutSeconds
    )

    $startInfo = [Diagnostics.ProcessStartInfo]::new($FilePath)
    $startInfo.UseShellExecute = $false
    $startInfo.CreateNoWindow = $true
    $startInfo.RedirectStandardOutput = $true
    $startInfo.RedirectStandardError = $true
    $startInfo.Environment['DOCKER_CLI_HINTS'] = 'false'
    $argumentListProperty = $startInfo.GetType().GetProperty('ArgumentList')
    if ($argumentListProperty) {
        $argumentList = $argumentListProperty.GetValue($startInfo, $null)
        foreach ($argument in $Arguments) { [void] $argumentList.Add($argument) }
    } else {
        # Windows PowerShell 5 runs on .NET Framework, whose
        # ProcessStartInfo has no ArgumentList property. Quote each argument
        # using the Windows command-line parsing rules so paths and Docker
        # templates remain a single argument.
        $quotedArguments = foreach ($argument in $Arguments) {
            if ($argument.Length -gt 0 -and $argument -notmatch '[\s"]') {
                $argument
                continue
            }

            $builder = [Text.StringBuilder]::new()
            [void] $builder.Append('"')
            $backslashes = 0
            foreach ($character in $argument.ToCharArray()) {
                if ($character -eq '\') {
                    $backslashes++
                } elseif ($character -eq '"') {
                    [void] $builder.Append(('\' * (($backslashes * 2) + 1)))
                    [void] $builder.Append('"')
                    $backslashes = 0
                } else {
                    if ($backslashes -gt 0) { [void] $builder.Append(('\' * $backslashes)) }
                    [void] $builder.Append($character)
                    $backslashes = 0
                }
            }
            if ($backslashes -gt 0) { [void] $builder.Append(('\' * ($backslashes * 2))) }
            [void] $builder.Append('"')
            $builder.ToString()
        }
        $startInfo.Arguments = $quotedArguments -join ' '
    }

    $process = [Diagnostics.Process]::new()
    $process.StartInfo = $startInfo
    try {
        [void] $process.Start()
        $outTask = $process.StandardOutput.ReadToEndAsync()
        $errTask = $process.StandardError.ReadToEndAsync()
        if (-not $process.WaitForExit($TimeoutSeconds * 1000)) {
            try { $process.Kill($true) } catch { }
            throw "$Label exceeded its ${TimeoutSeconds}s timeout. Check Docker Desktop or network connectivity before continuing."
        }
        $process.WaitForExit()
        $output = $outTask.GetAwaiter().GetResult()
        $errorOutput = $errTask.GetAwaiter().GetResult()
        if ($output) { Write-Host $output }
        if ($errorOutput) { Write-Host $errorOutput }
        if ($process.ExitCode -ne 0) {
            $detail = ($output + $errorOutput).Trim()
            throw "$Label failed (exit $($process.ExitCode)): $detail"
        }
        return $output.Trim()
    } finally {
        $process.Dispose()
    }
}

function Invoke-DockerBounded {
    param([string[]] $Arguments, [string] $Label, [int] $TimeoutSeconds = $CommandTimeoutSeconds)
    $dockerArgs = @()
    if ($DockerContext) { $dockerArgs += @('--context', $DockerContext) }
    $dockerArgs += $Arguments
    Invoke-Bounded -FilePath 'docker' -Arguments $dockerArgs -Label $Label -TimeoutSeconds $TimeoutSeconds
}

function Invoke-ComposeBounded {
    param([string[]] $Arguments, [string] $Label, [int] $TimeoutSeconds = $CommandTimeoutSeconds)
    $composeArgs = @()
    if ($DockerContext) { $composeArgs += @('--context', $DockerContext) }
    $composeArgs += 'compose'
    foreach ($file in $ComposeFiles) { $composeArgs += @('-f', $file) }
    $composeArgs += $Arguments
    Invoke-Bounded -FilePath 'docker' -Arguments $composeArgs -Label $Label -TimeoutSeconds $TimeoutSeconds
}

function Test-HttpsEndpoint {
    param([string] $Uri, [int] $TimeoutSeconds = 10)
    $request = [Net.HttpWebRequest]::Create($Uri)
    $request.Method = 'HEAD'
    $request.Timeout = $TimeoutSeconds * 1000
    $request.ReadWriteTimeout = $TimeoutSeconds * 1000
    try {
        $response = $request.GetResponse()
        $response.Dispose()
        return $true
    } catch [Net.WebException] {
        if ($_.Exception.Response) {
            $status = [int] $_.Exception.Response.StatusCode
            $_.Exception.Response.Dispose()
            return $status -ge 200 -and $status -lt 500
        }
        return $false
    }
}

try {
Write-Host 'Checking Docker engine and Compose configuration...'
[void] (Invoke-DockerBounded -Arguments @('info', '--format', '{{.ServerVersion}}') -Label 'Docker engine check')
[void] (Invoke-DockerBounded -Arguments @('version', '--format', '{{.Client.Version}}/{{.Server.Version}}') -Label 'Docker client/server version check')
[void] (Invoke-DockerBounded -Arguments @('context', 'show') -Label 'Active Docker context check')
try {
    [void] (Invoke-DockerBounded -Arguments @('desktop', 'status') -Label 'Docker Desktop status check' -TimeoutSeconds 15)
} catch {
    Write-Host 'Docker Desktop status command is unavailable in this CLI version; the bounded engine API check remains authoritative.'
}
try {
    [void] (Invoke-Bounded -FilePath 'wsl.exe' -Arguments @('--list', '--verbose') -Label 'WSL distribution status check' -TimeoutSeconds 20)
} catch {
    Write-Host 'WSL distribution status is unavailable to this execution context; Docker engine checks will continue.'
}
[void] (Invoke-DockerBounded -Arguments @('version', '--format', '{{.Client.Version}}/{{.Server.Version}}') -Label 'Docker client/server version check')
[void] (Invoke-DockerBounded -Arguments @('context', 'show') -Label 'Active Docker context check')
try {
    [void] (Invoke-DockerBounded -Arguments @('desktop', 'status') -Label 'Docker Desktop status check' -TimeoutSeconds 15)
} catch {
    Write-Host 'Docker Desktop status command is unavailable in this CLI version; the bounded engine API check remains authoritative.'
}
try {
    [void] (Invoke-Bounded -FilePath 'wsl.exe' -Arguments @('--list', '--verbose') -Label 'WSL distribution status check' -TimeoutSeconds 20)
} catch {
    Write-Host 'WSL distribution status is unavailable to this execution context; Docker engine checks will continue.'
}
$engineMemoryBytes = Invoke-DockerBounded -Arguments @('info', '--format', '{{.MemTotal}}') -Label 'Docker engine memory check'
if ($engineMemoryBytes -match '^\d+$') {
    Write-Host "Docker engine memory limit: $([math]::Round(([double]$engineMemoryBytes / 1GB), 1)) GB."
}
if ($DockerContext) {
    [void] (Invoke-DockerBounded -Arguments @('context', 'inspect', $DockerContext, '--format', '{{.Name}}') -Label 'Docker context check')
}
foreach ($file in $ComposeFiles) {
    if (-not (Test-Path -LiteralPath $file)) { throw "Compose file is missing: $file" }
}
[void] (Invoke-ComposeBounded -Arguments @('config', '--quiet') -Label 'Compose configuration check')

$drive = [IO.DriveInfo]::new([IO.Path]::GetPathRoot($repositoryRoot))
if ($drive.AvailableFreeSpace -lt 5GB) { throw "Only $([math]::Round($drive.AvailableFreeSpace / 1GB, 1)) GB free on $($drive.Name); at least 5 GB is required for isolated builds." }
Write-Host "Workspace drive $($drive.Name) free space: $([math]::Round($drive.AvailableFreeSpace / 1GB, 1)) GB."
$systemDrive = [IO.DriveInfo]::new([IO.Path]::GetPathRoot($env:SystemRoot))
if ($systemDrive.AvailableFreeSpace -lt 5GB) { throw "Only $([math]::Round($systemDrive.AvailableFreeSpace / 1GB, 1)) GB free on the Windows system drive $($systemDrive.Name); at least 5 GB is required for Docker Desktop builds." }
Write-Host "Windows system drive $($systemDrive.Name) free space: $([math]::Round($systemDrive.AvailableFreeSpace / 1GB, 1)) GB."
$dockerDiskSummary = 'available'
try {
    [void] (Invoke-DockerBounded -Arguments @('system', 'df') -Label 'Docker disk usage check' -TimeoutSeconds $DiskUsageTimeoutSeconds)
} catch {
    if ($_.Exception.Message -notmatch 'exceeded its .* timeout') { throw }
    $dockerDiskSummary = 'unavailable within the bounded diagnostic timeout'
    Write-Host 'Docker system df did not finish within its diagnostic bound. Windows free-space and protected-volume checks remain authoritative; no cache cleanup will be attempted.'
}
try {
    [void] (Invoke-DockerBounded -Arguments @('buildx', 'du') -Label 'Docker build-cache check' -TimeoutSeconds $DiskUsageTimeoutSeconds)
} catch {
    Write-Host 'Docker build-cache inventory is unavailable; image builds remain gated by memory, disk and registry checks.'
}
try {
    $verificationProcesses = @(Get-CimInstance Win32_Process -ErrorAction Stop | Where-Object {
        $_.Name -match '^(docker|com\.docker\.backend|wsl|node|pwsh|powershell)(\.exe)?$' -and
        $_.CommandLine -match '(?i)verify-browser\.ps1|buildx build|vanora.*verification'
    })
    if ($verificationProcesses.Count -eq 0) {
        Write-Host 'No abandoned Phase 08 verification/build process was detected.'
    } else {
        foreach ($process in $verificationProcesses) {
            Write-Host "Related process: $($process.Name), PID $($process.ProcessId), started $($process.CreationDate). Command arguments are omitted."
        }
    }
} catch {
    Write-Host 'Host process inventory is unavailable to this execution context.'
}
try {
    [void] (Invoke-DockerBounded -Arguments @('buildx', 'du', '--verbose') -Label 'Docker build-cache check' -TimeoutSeconds $DiskUsageTimeoutSeconds)
} catch {
    Write-Host 'Docker build-cache inventory is unavailable; image builds remain gated by memory, disk and registry checks.'
}
try {
    $verificationProcesses = @(Get-CimInstance Win32_Process -ErrorAction Stop | Where-Object {
        $_.Name -match '^(docker|com\.docker\.backend|wsl|node|pwsh|powershell)(\.exe)?$' -and
        $_.CommandLine -match '(?i)verify-browser\.ps1|buildx build|vanora.*verification'
    })
    if ($verificationProcesses.Count -eq 0) {
        Write-Host 'No abandoned Phase 08 verification/build process was detected.'
    } else {
        foreach ($process in $verificationProcesses) {
            Write-Host "Related process: $($process.Name), PID $($process.ProcessId), started $($process.CreationDate). Command arguments are omitted."
        }
    }
} catch {
    Write-Host 'Host process inventory is unavailable to this execution context.'
}
try {
    $hostMemory = Get-CimInstance Win32_OperatingSystem
    Write-Host "Windows host memory: $([math]::Round($hostMemory.FreePhysicalMemory / 1024)) MB free of $([math]::Round($hostMemory.TotalVisibleMemorySize / 1024)) MB."
} catch {
    Write-Host 'Windows host memory details are unavailable to this execution context.'
}

$hostProxyNames = @((Get-ChildItem Env: | Where-Object { $_.Name -match '^(HTTP|HTTPS|ALL|NO)_PROXY$' } | ForEach-Object Name))
if ($hostProxyNames.Count -gt 0) {
    Write-Host "Host proxy variables configured: $($hostProxyNames -join ', ') (values hidden)."
} else {
    Write-Host 'Host proxy variables: none configured.'
}

$volume = Invoke-DockerBounded -Arguments @('volume', 'inspect', 'vanora_postgres_data', '--format', '{{.Name}}') -Label 'Development database volume check'
if ($volume -ne 'vanora_postgres_data') { throw 'Expected development database volume vanora_postgres_data is not available.' }

foreach ($registry in @('https://registry.npmjs.org/', 'https://registry-1.docker.io/v2/')) {
    if (-not (Test-HttpsEndpoint -Uri $registry)) {
        throw "Cannot reach $registry from the host within 10 seconds. Restore host DNS/proxy/HTTPS access before image or dependency verification."
    }
}

if ($RequireRunningServices) {
    $raw = Invoke-ComposeBounded -Arguments @('ps', '--all', '--format', 'json') -Label 'Compose service inventory'
    $containers = @($raw -split "`r?`n" | Where-Object { $_.Trim() } | ForEach-Object { $_ | ConvertFrom-Json })
    if ($containers.Count -eq 0) { throw 'No Compose services are available. Start the required services before verification.' }
    $bad = @($containers | Where-Object { $_.State -notin @('running', 'exited') -or $_.Health -eq 'unhealthy' })
    if ($bad.Count -gt 0) {
        $details = ($bad | ForEach-Object { "$($_.Service): state=$($_.State), health=$($_.Health)" }) -join '; '
        throw "Compose contains failed services: $details"
    }
    $missing = @('postgres', 'redis', 'api', 'nginx', 'web', 'horizon', 'scheduler', 'clamav', 'mailpit' | Where-Object { $_ -notin @($containers | ForEach-Object Service) })
    if ($missing.Count -gt 0) { throw "Required Compose services are missing: $($missing -join ', ')" }
    $stopped = @($containers | Where-Object { $_.Service -in @('postgres', 'redis', 'api', 'nginx', 'web', 'horizon', 'scheduler', 'clamav', 'mailpit') -and $_.State -ne 'running' })
    if ($stopped.Count -gt 0) { throw "Required Compose services are not running: $(($stopped.Service) -join ', ')" }
    $networkProbe = "fetch('https://registry.npmjs.org/pnpm/latest',{signal:AbortSignal.timeout(20000)}).then(r=>{if(!r.ok)process.exitCode=1;console.log('npm_registry_status='+r.status)}).catch(e=>{console.error(e.name+': '+e.message);process.exitCode=1})"
    [void] (Invoke-ComposeBounded -Arguments @('exec', '--no-TTY', 'web', 'node', '-e', $networkProbe) -Label 'Docker bridge package-registry check' -TimeoutSeconds 35)
}

Write-Host "Docker preflight passed: engine, Compose, Windows disk space, development volume, registries and required service checks are available. Docker system df status: $dockerDiskSummary."
Write-Host "Preflight log: $logPath"
} finally {
    if ($script:transcriptStarted) { Stop-Transcript | Out-Null; $script:transcriptStarted = $false }
}
