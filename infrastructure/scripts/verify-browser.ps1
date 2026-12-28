param(
    [string] $DockerContext = 'desktop-linux',
    [switch] $UseInstalledChrome,
    [ValidateSet('All', 'Environment', 'Provision', 'Backend', 'ApiAnalysis', 'Frontend', 'Build', 'Browser', 'Visual', 'Security', 'ContainerBuild', 'Restore', 'Hygiene', 'Cleanup')]
    [string] $Stage = 'All',
    [string] $ProjectName = 'vanora-crm-acceptance',
    [string] $PlaywrightFile
)
$ErrorActionPreference = 'Stop'
Set-Location (Join-Path $PSScriptRoot '../..')
$script:verificationProject = $ProjectName
$script:verificationVolume = $script:verificationProject + '_verification_postgres_data'
$runLogDirectory = Join-Path $PWD 'verification-artifacts'
New-Item -ItemType Directory -Path $runLogDirectory -Force | Out-Null
$runLogPath = Join-Path $runLogDirectory ('phase08-acceptance-' + (Get-Date -Format 'yyyyMMdd-HHmmss') + '.log')
$stageLogPath = Join-Path $runLogDirectory 'crm-v2-stage-results.jsonl'
Start-Transcript -Path $runLogPath -Force | Out-Null

function Get-SourceFingerprint {
    $revision = (& git rev-parse HEAD 2>$null | Out-String).Trim()
    $status = @(& git status --porcelain=v1 --untracked-files=all -- apps/api apps/web docs infrastructure compose.yaml compose.e2e.yaml compose.verify.yaml)
    $trackedDiff = (& git diff --binary HEAD -- apps/api apps/web docs infrastructure compose.yaml compose.e2e.yaml compose.verify.yaml | Out-String)
    $untrackedHashes = foreach ($line in $status) {
        if ($line.Length -gt 3 -and $line.Substring(0, 2).Contains('?')) {
            $path = $line.Substring(3).Trim('"')
            if (Test-Path -LiteralPath $path -PathType Leaf) {
                "$path=$((& git hash-object -- $path 2>$null | Out-String).Trim())"
            }
        }
    }
    $input = @($revision, ($status -join "`n"), $trackedDiff, ($untrackedHashes -join "`n")) -join "`n"
    $bytes = [Text.Encoding]::UTF8.GetBytes($input)
    $sha = [Security.Cryptography.SHA256]::Create()
    try { $hash = [BitConverter]::ToString($sha.ComputeHash($bytes)).Replace('-', '').ToLowerInvariant() }
    finally { $sha.Dispose() }
    return [pscustomobject]@{ Revision = $revision; Hash = $hash }
}

$script:sourceEvidence = Get-SourceFingerprint

function Assert-StageCheckpoint {
    param([Parameter(Mandatory)][string] $RequiredStage)
    if (-not (Test-Path -LiteralPath $stageLogPath)) { throw "Stage '$RequiredStage' has no checkpoint. Run -Stage Provision first." }
    $matching = Get-Content -LiteralPath $stageLogPath | ForEach-Object { try { $_ | ConvertFrom-Json } catch { $null } } |
        Where-Object { $_.event -eq 'completed' -and $_.stage -eq $RequiredStage -and $_.status -eq 'PASSED' -and $_.source_fingerprint -eq $script:sourceEvidence.Hash } |
        Select-Object -Last 1
    if (-not $matching) { throw "No current passed checkpoint for '$RequiredStage'. Relevant source or configuration changed; rerun the prerequisite stage." }
}

if ($Stage -in @('Backend', 'ApiAnalysis', 'Frontend', 'Build', 'Browser', 'Visual', 'Security', 'ContainerBuild', 'Restore')) {
    Assert-StageCheckpoint -RequiredStage 'STAGE 2 — Isolated database and source provisioning'
}
if ($Stage -eq 'Visual') { Assert-StageCheckpoint -RequiredStage 'STAGE 7 — Isolated Playwright browser workflows' }
if ($Stage -eq 'Browser') { Assert-StageCheckpoint -RequiredStage 'STAGE 6 — Frontend production build' }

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
        branch = $branch; source_revision = $script:sourceEvidence.Revision
        source_fingerprint = $script:sourceEvidence.Hash; compose_project = $script:verificationProject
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

function Invoke-SelectedStage {
    param([Parameter(Mandatory)][string] $Key, [Parameter(Mandatory)][string] $Name, [Parameter(Mandatory)][scriptblock] $Action)
    if ($Stage -eq 'All' -or $Stage -eq $Key) { Invoke-VerificationStage -Name $Name -Action $Action }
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
    Invoke-Docker compose --project-name $script:verificationProject -f compose.yaml -f compose.e2e.yaml -f compose.verify.yaml @Arguments
}
function Assert-VerificationPostgres {
    $container = (Invoke-Compose ps --quiet postgres | Out-String).Trim()
    if ($container -notmatch '^[a-f0-9]{64}$') { throw 'The isolated PostgreSQL container is missing or has an invalid identifier.' }
    $project = (Invoke-Docker inspect --format '{{ index .Config.Labels "com.docker.compose.project" }}' $container | Out-String).Trim()
    $volume = (Invoke-Docker inspect --format '{{range .Mounts}}{{if eq .Destination "/var/lib/postgresql/data"}}{{.Name}}{{end}}{{end}}' $container | Out-String).Trim()
    if ($project -ne $script:verificationProject -or $volume -ne $script:verificationVolume) {
        throw "Refusing database work: PostgreSQL identity mismatch (project '$project', data volume '$volume')."
    }
}
function Assert-VerificationDatabase {
    param([Parameter(Mandatory)][ValidateSet('vanora_test', 'vanora_e2e')][string] $Database)
    Assert-VerificationPostgres
    Invoke-Compose run --rm --no-deps --env APP_ENV=testing --env DB_DATABASE=$Database api php tests/Support/assert-database-identity.php $Database
}

$archive = Join-Path ([IO.Path]::GetTempPath()) ('vanora-source-'+[guid]::NewGuid().ToString('N')+'.tar')
$helper = $null
$chromeProcess = $null
$previousImage = $env:E2E_BROWSER_IMAGE
$previousCdp = $env:E2E_CDP_URL
$script:restoreFailed = $false
try {
    Invoke-SelectedStage -Key Environment -Name 'STAGE 1 — Docker, application health and build prerequisites' {
        Invoke-Compose config --quiet
        Invoke-Docker compose --env-file infrastructure/env.production.example -f compose.production.yaml config --quiet
        Invoke-Compose ps --all
        Invoke-Docker run --rm --env TLS_ISSUER_EMAIL=verify@example.invalid --volume "${PWD}/infrastructure/docker/caddy:/etc/caddy:ro" caddy:2.11.9-alpine caddy validate --config /etc/caddy/Caddyfile --adapter caddyfile
    }

    Invoke-SelectedStage -Key Provision -Name 'STAGE 2 — Isolated database and source provisioning' {
    # Archive locally, then transfer through Docker API: no Windows mounts in acceptance.
    & tar --exclude='.env*' --exclude='*.key' --exclude=auth.json --exclude=vendor --exclude=node_modules --exclude=.next --exclude=.pnpm-store --exclude=.next-production --exclude='apps/api/bootstrap/cache/*.php' --exclude=apps/api/storage/app --exclude=apps/api/storage/framework --exclude=apps/api/storage/logs -cf $archive apps/api apps/web docs infrastructure
    if ($LASTEXITCODE -ne 0) { throw 'Source archive failed' }
    Write-Host 'Source archive ready; creating native snapshot.'
    $helper = (Invoke-Compose run --detach --no-deps snapshot | Select-Object -Last 1).Trim()
    if ($helper -notmatch '^[a-f0-9]{64}$') { throw 'Unexpected snapshot container identifier' }
    Invoke-Docker cp $archive "${helper}:/tmp/source.tar"
    Invoke-Docker exec $helper sh -ec 'find /verification -mindepth 1 -maxdepth 1 -exec rm -rf -- {} +; tar -xf /tmp/source.tar -C /verification; touch /verification/apps/api/.env; mkdir -p /verification/apps/api/storage/app/private /verification/apps/api/storage/framework/cache/data /verification/apps/api/storage/framework/views /verification/apps/api/storage/framework/sessions /verification/apps/api/storage/logs; chmod -R a+rwX /verification/apps/api/storage /verification/apps/api/bootstrap/cache'
    Invoke-Docker rm --force $helper
    $helper = $null

    Write-Host 'Native source ready; starting dependencies.'
    Invoke-Compose up --detach --wait --wait-timeout 600 postgres redis mailpit clamav
    Assert-VerificationPostgres
    Invoke-Compose run --rm --no-deps api composer install --no-interaction --prefer-dist --no-progress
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
    Assert-VerificationDatabase -Database vanora_test
    Assert-VerificationDatabase -Database vanora_e2e
    # Feature tests create their own fixtures. Seeding demo rows here would pollute
    # the isolated test database and hide fixture-isolation defects.
    Invoke-Compose run --rm --no-deps --env APP_ENV=testing --env DB_DATABASE=vanora_test --env CLAMD_INTEGRATION_TESTS=true api sh -ec 'php tests/Support/assert-database-identity.php vanora_test && php artisan migrate:fresh --force'
    }

    Invoke-SelectedStage -Key Backend -Name 'STAGE 3 — Backend regression tests' {
        Assert-VerificationDatabase -Database vanora_test
        Invoke-Compose run --rm --no-deps --env DB_DATABASE=vanora_test --env CLAMD_INTEGRATION_TESTS=true api php artisan test --compact
    }

    Invoke-SelectedStage -Key ApiAnalysis -Name 'STAGE 4 — Pint, Larastan, Composer and performance checks' {
        Assert-VerificationDatabase -Database vanora_test
        Invoke-Compose run --rm --no-deps api composer validate --strict
        Invoke-Compose run --rm --no-deps api composer audit --locked
        Invoke-Compose run --rm --no-deps api vendor/bin/pint --test
        Invoke-Compose run --rm --no-deps api vendor/bin/phpstan analyse --memory-limit=1G
        Invoke-Compose run --rm --no-deps --env APP_ENV=testing --env DB_DATABASE=vanora_test api php artisan platform:benchmark-isolated
    }

    Invoke-SelectedStage -Key Frontend -Name 'STAGE 5 — Frontend dependency, type, lint and unit checks' {
        Invoke-Compose run --rm --no-deps web sh -ec 'corepack enable && pnpm install --frozen-lockfile && pnpm audit --audit-level high && pnpm typecheck && pnpm lint && pnpm test'
    }

    Invoke-SelectedStage -Key Build -Name 'STAGE 6 — Frontend production build' {
        Invoke-Compose run --rm --no-deps web sh -ec 'corepack enable && pnpm build'
    }

    Invoke-SelectedStage -Key Browser -Name 'STAGE 7 — Isolated Playwright browser workflows' {
    # Wait for API and Nginx health before the browser starts. `service_started`
    # dependencies alone allow Playwright to race cold Laravel startup.
    Invoke-Compose up --detach --wait --wait-timeout 240 --force-recreate api nginx horizon scheduler web
    Assert-VerificationDatabase -Database vanora_e2e
    Invoke-Compose exec --no-TTY api sh -ec 'php tests/Support/assert-database-identity.php vanora_e2e && php artisan migrate --force --seed'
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
    $previousTestFile = $env:E2E_TEST_FILE
    if ($PlaywrightFile) { $env:E2E_TEST_FILE = $PlaywrightFile }
    Invoke-Compose run --rm browser
    $env:E2E_TEST_FILE = $previousTestFile
    $evidenceDirectory = Join-Path $runLogDirectory 'crm-v2'
    New-Item -ItemType Directory -Path $evidenceDirectory -Force | Out-Null
    $artifactExporter = (Invoke-Compose run --detach --no-deps snapshot | Select-Object -Last 1).Trim()
    if ($artifactExporter -notmatch '^[a-f0-9]{64}$') { throw 'Unexpected browser evidence exporter identifier' }
    try {
        Invoke-Docker cp "${artifactExporter}:/verification/apps/web/test-results/." $evidenceDirectory
    } finally {
        Invoke-Docker rm --force $artifactExporter | Out-Null
    }
    if (-not $PlaywrightFile -and -not (Get-ChildItem -LiteralPath $evidenceDirectory -Recurse -File -Filter 'crm-*.png' | Select-Object -First 1)) {
        throw 'Browser acceptance completed without expected CRM screenshot evidence.'
    }
    Write-Host "CRM browser screenshots exported to $evidenceDirectory."
    }

    Invoke-SelectedStage -Key Visual -Name 'STAGE 8 — CRM screenshot evidence' {
        $evidenceDirectory = Join-Path $runLogDirectory 'crm-v2'
        $screenshots = @(Get-ChildItem -LiteralPath $evidenceDirectory -Recurse -File -Filter 'crm-*.png' -ErrorAction SilentlyContinue)
        if ($screenshots.Count -lt 8) { throw "Expected populated CRM desktop/mobile evidence; found $($screenshots.Count) screenshots." }
        foreach ($screenshot in $screenshots) { Write-Host "$($screenshot.Name): $($screenshot.Length) bytes" }
    }

    Invoke-SelectedStage -Key Security -Name 'STAGE 9 — Security, MFA, media and tenant isolation' {
        Assert-VerificationDatabase -Database vanora_test
        Invoke-Compose run --rm --no-deps --env DB_DATABASE=vanora_test --env CLAMD_INTEGRATION_TESTS=true api php artisan test --compact tests/Feature/Auth tests/Feature/Security tests/Feature/Platform tests/Feature/Websites tests/Feature/Intelligence
    }

    Invoke-SelectedStage -Key ContainerBuild -Name 'STAGE 8A — Separate production API and web image builds' {
        Invoke-Compose stop postgres redis mailpit clamav api nginx horizon scheduler web
        Invoke-Docker build --progress=plain --file infrastructure/docker/php/Dockerfile.production --tag vanora-api:phase08-verify .
        Invoke-Docker build --progress=plain --file infrastructure/docker/web/Dockerfile.production --tag vanora-web:phase08-verify .
    }

    Invoke-SelectedStage -Key Restore -Name 'STAGE 10 — Encrypted backup and isolated restore exercise' {
        Invoke-Compose up --detach --wait --wait-timeout 300 postgres redis mailpit clamav api
        Assert-VerificationDatabase -Database vanora_test
        & ./infrastructure/scripts/backup/verify-isolated-restore.ps1 -DockerContext $DockerContext -ComposeProject $script:verificationProject
    }

    Invoke-SelectedStage -Key Hygiene -Name 'STAGE 11 — Source hygiene and final acceptance evidence' {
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
    if ($Stage -eq 'Cleanup') { try {
        Invoke-VerificationStage 'FINAL CLEANUP — Remove isolated acceptance containers' {
            Invoke-Compose down --remove-orphans
        }
    } catch {
        $script:cleanupFailed = $true
        Write-Host "Acceptance container cleanup failed: $($_.Exception.Message)"
    } }
    Write-Host "Acceptance log: $runLogPath"
    Write-Host "Stage ledger: $stageLogPath"
    Stop-Transcript | Out-Null
}
if ($script:cleanupFailed) { throw 'Isolated acceptance container cleanup failed; inspect the acceptance log.' }
