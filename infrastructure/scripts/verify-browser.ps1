param([string] $DockerContext, [switch] $UseInstalledChrome)
$ErrorActionPreference = 'Stop'
Set-Location (Join-Path $PSScriptRoot '../..')
$runLogDirectory = Join-Path $PWD 'verification-artifacts'
New-Item -ItemType Directory -Path $runLogDirectory -Force | Out-Null
$runLogPath = Join-Path $runLogDirectory ('phase08-acceptance-' + (Get-Date -Format 'yyyyMMdd-HHmmss') + '.log')
$stageLogPath = Join-Path $runLogDirectory ('phase08-stages-' + (Get-Date -Format 'yyyyMMdd-HHmmss') + '.jsonl')
Start-Transcript -Path $runLogPath -Force | Out-Null

function Start-VerificationStage {
    param([Parameter(Mandatory)][string] $Name)
    $script:currentStage = $Name
    $script:stageStartedAt = [DateTimeOffset]::UtcNow
    Write-Host "`n===== $Name ====="
    [ordered]@{ event = 'started'; stage = $Name; timestamp_utc = [DateTimeOffset]::UtcNow.ToString('o') } |
        ConvertTo-Json -Compress | Add-Content -LiteralPath $stageLogPath -Encoding utf8
}

function Complete-VerificationStage {
    param([Parameter(Mandatory)][string] $Name, [Parameter(Mandatory)][string] $Status, [Parameter(Mandatory)][int] $ExitCode)
    $branch = (& git rev-parse --abbrev-ref HEAD 2>$null | Out-String).Trim()
    $changedFiles = @(& git status --short 2>$null).Count
    [ordered]@{
        event = 'completed'; stage = $Name; status = $Status; exit_code = $ExitCode
        timestamp_utc = [DateTimeOffset]::UtcNow.ToString('o')
        duration_seconds = [math]::Round(([DateTimeOffset]::UtcNow - $script:stageStartedAt).TotalSeconds, 1)
        branch = $branch
        changed_files = $changedFiles; acceptance_log = $runLogPath
    } | ConvertTo-Json -Compress | Add-Content -LiteralPath $stageLogPath -Encoding utf8
    Write-Host "$Name $Status (exit $ExitCode)."
    $script:currentStage = $null
}

function Invoke-VerificationStage {
    param([Parameter(Mandatory)][string] $Name, [Parameter(Mandatory)][scriptblock] $Action)
    Start-VerificationStage -Name $Name
    try {
        & $Action
        Complete-VerificationStage -Name $Name -Status 'PASSED' -ExitCode 0
    } catch {
        Complete-VerificationStage -Name $Name -Status 'FAILED' -ExitCode 1
        throw
    }
}

function Invoke-Docker {
    param([Parameter(ValueFromRemainingArguments = $true)][string[]] $Arguments)
    $contextArgs = @()
    if ($DockerContext) { $contextArgs = @('--context', $DockerContext) }
    & docker @contextArgs @Arguments
    if ($LASTEXITCODE -ne 0) { throw "Docker command failed ($LASTEXITCODE): $($Arguments[0])" }
}
function Invoke-Compose {
    param([Parameter(ValueFromRemainingArguments = $true)][string[]] $Arguments)
    Invoke-Docker compose -f compose.yaml -f compose.e2e.yaml -f compose.verify.yaml @Arguments
}

$archive = Join-Path ([IO.Path]::GetTempPath()) ('vanora-source-'+[guid]::NewGuid().ToString('N')+'.tar')
$helper = $null
$chromeProcess = $null
$previousImage = $env:E2E_BROWSER_IMAGE
$previousCdp = $env:E2E_CDP_URL
$normalServicesStopped = $false
$script:restoreFailed = $false
$script:localDemoFailed = $false
try {
    Invoke-VerificationStage 'STAGE 1 — Docker, application health and build prerequisites' {
        & ./scripts/docker-preflight.ps1 -DockerContext $DockerContext -ComposeFiles @('compose.yaml', 'compose.e2e.yaml', 'compose.verify.yaml') -RequireRunningServices -CommandTimeoutSeconds 30
        Invoke-Compose config --quiet
        Invoke-Docker compose --env-file infrastructure/env.production.example -f compose.production.yaml config --quiet
        Invoke-Docker compose ps
        Invoke-Docker compose exec --no-TTY api php artisan vanora:check-readiness
        Invoke-Docker compose exec --no-TTY api php artisan migrate --force
        Invoke-Docker compose exec --no-TTY api php artisan migrate:status --no-interaction
        Invoke-Docker compose exec --no-TTY api sh -ec 'test "$APP_ENV" = local; VANORA_SEED_OPERATIONAL_DEMO=true php artisan db:seed --force'
        Invoke-Docker compose exec --no-TTY api php -r 'exit(extension_loaded("gd") ? 0 : 1);'
        Invoke-Docker compose exec --no-TTY api sh -ec 'test -w storage/app/private && test -w storage/app/public && test -w storage/framework && test -w storage/logs'
        Invoke-Docker compose exec --no-TTY redis redis-cli ping
        Invoke-Docker compose exec --no-TTY web node --eval 'require.resolve("next"); require.resolve("@playwright/test")'
        Invoke-Docker volume inspect vanora_postgres_data --format '{{.Name}}'
        Invoke-Docker run --rm --env TLS_ISSUER_EMAIL=verify@example.invalid --volume "${PWD}/infrastructure/docker/caddy:/etc/caddy:ro" caddy:2.11.9-alpine caddy validate --config /etc/caddy/Caddyfile --adapter caddyfile
    }

    Invoke-VerificationStage 'STAGE 2 — Backend regression tests' {
    # Archive locally, then transfer through Docker API: no Windows mounts in acceptance.
    & tar --exclude='.env*' --exclude='*.key' --exclude=auth.json --exclude=vendor --exclude=node_modules --exclude=.next --exclude=.pnpm-store --exclude=.next-production --exclude='apps/api/bootstrap/cache/*.php' --exclude=apps/api/storage/app --exclude=apps/api/storage/framework --exclude=apps/api/storage/logs -cf $archive apps/api apps/web docs infrastructure
    if ($LASTEXITCODE -ne 0) { throw 'Source archive failed' }
    $normalServicesStopped = $true
    Invoke-Docker compose stop postgres redis clamav mailpit api nginx horizon scheduler web
    Write-Host 'Source archive ready; creating native snapshot.'
    $helper = (Invoke-Compose run --detach --no-deps snapshot | Select-Object -Last 1).Trim()
    if ($helper -notmatch '^[a-f0-9]{64}$') { throw 'Unexpected snapshot container identifier' }
    Invoke-Docker cp $archive "${helper}:/tmp/source.tar"
    Invoke-Docker exec $helper sh -ec 'tar -xf /tmp/source.tar -C /verification; touch /verification/apps/api/.env; mkdir -p /verification/apps/api/storage/app/private /verification/apps/api/storage/framework/cache/data /verification/apps/api/storage/framework/views /verification/apps/api/storage/framework/sessions /verification/apps/api/storage/logs; chmod -R a+rwX /verification/apps/api/storage /verification/apps/api/bootstrap/cache'
    Invoke-Docker rm --force $helper
    $helper = $null

    Write-Host 'Native source ready; starting dependencies.'
    Invoke-Compose up --detach --wait --wait-timeout 600 postgres redis mailpit clamav
    # A new verification volume may briefly report healthy during the Postgres
    # entrypoint's temporary initialization server. Wait for stable readiness
    # before connecting to the dedicated test databases.
    Invoke-Compose exec --no-TTY postgres sh -ec 'attempts=0; consecutive=0; while [ "$attempts" -lt 180 ] && [ "$consecutive" -lt 10 ]; do attempts=$((attempts + 1)); if [ "$(psql -U "$POSTGRES_USER" -d postgres -tA -c "SELECT pg_is_in_recovery()" 2>/dev/null)" = f ]; then consecutive=$((consecutive + 1)); else consecutive=0; fi; sleep 1; done; [ "$consecutive" -eq 10 ]'
    foreach ($database in @('vanora_test', 'vanora_e2e')) {
        $query = "SELECT 1 FROM pg_database WHERE datname = '$database';"
        $exists = Invoke-Compose exec --no-TTY postgres sh -c 'exec psql -U "$POSTGRES_USER" -d postgres -tA -c "$1"' sh $query
        if (($exists | Out-String).Trim() -ne '1') {
            Invoke-Compose exec --no-TTY postgres sh -c ('createdb -U "$POSTGRES_USER" '+$database)
        }
    }
    # Feature tests create their own fixtures. Seeding the demo tenant here
    # pollutes the isolated test database and causes uniqueness/assumption failures.
    Invoke-Compose run --rm --no-deps --env DB_DATABASE=vanora_test --env CLAMD_INTEGRATION_TESTS=true api php artisan migrate:fresh --force
    Invoke-Compose run --rm --no-deps --env DB_DATABASE=vanora_test --env CLAMD_INTEGRATION_TESTS=true api php artisan test --compact
    }

    Invoke-VerificationStage 'STAGE 3 — Pint, Larastan, Composer and performance checks' {
        Invoke-Compose run --rm --no-deps api composer validate --strict
        Invoke-Compose run --rm --no-deps api composer audit --locked
        Invoke-Compose run --rm --no-deps api vendor/bin/pint --test
        Invoke-Compose run --rm --no-deps api vendor/bin/phpstan analyse --memory-limit=1G
        Invoke-Compose run --rm --no-deps --env DB_DATABASE=vanora_test api php artisan platform:benchmark-isolated
    }

    Invoke-VerificationStage 'STAGE 4 — Frontend dependency, type, lint and unit checks' {
        Invoke-Compose run --rm --no-deps web sh -ec 'corepack enable && pnpm install --frozen-lockfile && pnpm audit --audit-level high && pnpm typecheck && pnpm lint && pnpm test'
    }

    Invoke-VerificationStage 'STAGE 5 — Frontend production build' {
        Invoke-Compose run --rm --no-deps web sh -ec 'corepack enable && pnpm build'
    }

    Invoke-VerificationStage 'STAGE 6 — Isolated Playwright browser workflows' {
    # Wait for API and Nginx health before the browser starts. `service_started`
    # dependencies alone allow Playwright to race cold Laravel startup.
    Invoke-Compose up --detach --wait --wait-timeout 240 --force-recreate api nginx horizon scheduler web
    Invoke-Compose exec --no-TTY api php artisan migrate --force --seed
    Invoke-Compose exec --no-TTY api php artisan vanora:check-readiness
    Invoke-Compose exec --no-TTY horizon php artisan horizon:status
    Invoke-Compose exec --no-TTY scheduler php artisan schedule:list
    Invoke-Compose exec --no-TTY api php tests/Support/seed-browser.php
    # Clear only the isolated E2E scheduler mutexes left by interrupted prior runs.
    Invoke-Compose exec --no-TTY scheduler php artisan schedule:clear-cache

    if ($UseInstalledChrome) {
        $chrome = Join-Path $env:ProgramFiles 'Google/Chrome/Application/chrome.exe'
        if (-not (Test-Path -LiteralPath $chrome)) { $chrome = Join-Path ${env:ProgramFiles(x86)} 'Google/Chrome/Application/chrome.exe' }
        if (-not (Test-Path -LiteralPath $chrome)) { throw 'Installed Chrome not found; omit -UseInstalledChrome for Docker browsers' }
        $listener = [Net.Sockets.TcpListener]::new([Net.IPAddress]::Loopback, 0)
        $listener.Start(); $port = $listener.LocalEndpoint.Port; $listener.Stop()
        $chromeProfile = Join-Path ([IO.Path]::GetTempPath()) ('vanora-browser-'+[guid]::NewGuid().ToString('N'))
        $chromeProcess = Start-Process -FilePath $chrome -ArgumentList '--headless=new',"--remote-debugging-port=$port",("--user-data-dir=`"$chromeProfile`""),'--disable-background-timer-throttling','--disable-renderer-backgrounding','--disable-backgrounding-occluded-windows','--no-first-run','--no-default-browser-check','about:blank' -WindowStyle Hidden -PassThru
        $version = $null
        $startupWatch = [Diagnostics.Stopwatch]::StartNew()
        while ($startupWatch.Elapsed.TotalSeconds -lt 90) {
            try { $version = Invoke-RestMethod "http://127.0.0.1:$port/json/version" -TimeoutSec 1; break } catch { Start-Sleep -Milliseconds 300 }
        }
        if (-not $version) { throw 'Temporary Chrome did not become ready' }
        $endpoint = [UriBuilder]::new($version.webSocketDebuggerUrl)
        $endpoint.Host = 'host.docker.internal'
        $env:E2E_CDP_URL = $endpoint.Uri.AbsoluteUri
        $env:E2E_BROWSER_IMAGE = 'node:24.11.1-alpine3.22'
    }
    Invoke-Compose run --rm browser
    }

    Invoke-VerificationStage 'STAGE 7 — Security, MFA, media and tenant isolation' {
        Invoke-Compose run --rm --no-deps --env DB_DATABASE=vanora_test --env CLAMD_INTEGRATION_TESTS=true api php artisan test --compact tests/Feature/Auth tests/Feature/Security tests/Feature/Platform tests/Feature/Websites tests/Feature/Intelligence
    }

    Invoke-VerificationStage 'STAGE 8 — Separate production API and web image builds' {
        Invoke-Compose stop postgres redis mailpit clamav api nginx horizon scheduler web
        $freeMemoryMb = [int] ((Get-CimInstance Win32_OperatingSystem).FreePhysicalMemory / 1024)
        Write-Host "Available host RAM before production builds: ${freeMemoryMb}MB."
        if ($freeMemoryMb -lt 512) { throw 'Less than 512 MB of host RAM is free; production builds are paused to avoid another Docker Desktop stall.' }
        Invoke-Docker build --progress=plain --file infrastructure/docker/php/Dockerfile.production --tag vanora-api:phase08-verify .
        Invoke-Docker build --progress=plain --file infrastructure/docker/web/Dockerfile.production --tag vanora-web:phase08-verify .
    }

    Invoke-VerificationStage 'STAGE 9 — Encrypted backup and isolated restore exercise' {
        & ./infrastructure/scripts/backup/verify-isolated-restore.ps1 -DockerContext $DockerContext
    }

    Invoke-VerificationStage 'STAGE 10 — Source hygiene and final acceptance evidence' {
        & git diff --check
        if ($LASTEXITCODE -ne 0) { throw 'git diff --check failed.' }
        $trackedEnvironmentFiles = @(& git ls-files | Where-Object { $_ -match '(^|/)\.env$|(^|/)LOCAL-DEMO-ACCESS\.md$|\.dump(\.age)?$|(^|/)(database|backup)[^/]*\.sql$' })
        if ($trackedEnvironmentFiles.Count -gt 0) { throw "Sensitive local or database artifacts are tracked: $($trackedEnvironmentFiles -join ', ')" }
        Write-Host 'Source hygiene check passed; no local env, demo password guide, SQL dump, or database backup is tracked.'
    }
} finally {
    if ($helper -and $helper -match '^[a-f0-9]{64}$') { Invoke-Docker rm --force $helper }
    if ($chromeProcess -and -not $chromeProcess.HasExited) { Stop-Process -Id $chromeProcess.Id }
    $env:E2E_BROWSER_IMAGE = $previousImage
    $env:E2E_CDP_URL = $previousCdp
    if (Test-Path -LiteralPath $archive) { Remove-Item -LiteralPath $archive }
    if ($normalServicesStopped) {
        try {
            Invoke-VerificationStage 'FINAL RESTORE — Reattach the normal development database and services' {
                Invoke-Docker compose up --detach --wait --wait-timeout 300 --force-recreate postgres redis mailpit clamav api nginx horizon scheduler web
                Invoke-Docker compose exec --no-TTY api php artisan vanora:check-readiness
                Invoke-Docker volume inspect vanora_postgres_data --format '{{.Name}}'
                Invoke-Docker compose ps
            }
            try {
                Invoke-VerificationStage 'STAGE 11 — Restored local demo browser access' {
                    Invoke-Docker compose -f compose.yaml -f compose.local-demo-browser.yaml run --rm local-demo-browser
                }
            } catch {
                $script:localDemoFailed = $true
                Write-Host "Local demo browser verification failed: $($_.Exception.Message)"
            }
        } catch {
            $script:restoreFailed = $true
            Write-Host "Development service restoration failed: $($_.Exception.Message)"
        }
    }
    Write-Host "Acceptance log: $runLogPath"
    Write-Host "Stage ledger: $stageLogPath"
    Stop-Transcript | Out-Null
}
if ($script:restoreFailed) { throw 'The normal development services did not restore successfully; inspect the acceptance log before handoff.' }
if ($script:localDemoFailed) { throw 'The restored local demo account browser check failed; inspect the acceptance log.' }
