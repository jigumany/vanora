param([string] $DockerContext, [switch] $UseInstalledChrome)
$ErrorActionPreference = 'Stop'
Set-Location (Join-Path $PSScriptRoot '../..')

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
try {
    # Archive locally, then transfer through Docker API: no Windows mounts in acceptance.
    & tar --exclude='.env*' --exclude='*.key' --exclude=auth.json --exclude=vendor --exclude=node_modules --exclude=.next --exclude=.pnpm-store --exclude=.next-production --exclude='apps/api/bootstrap/cache/*.php' --exclude=apps/api/storage/app --exclude=apps/api/storage/framework --exclude=apps/api/storage/logs -cf $archive apps/api apps/web docs infrastructure
    if ($LASTEXITCODE -ne 0) { throw 'Source archive failed' }
    Invoke-Docker compose stop api nginx horizon scheduler web
    Write-Host 'Source archive ready; creating native snapshot.'
    $helper = (Invoke-Compose run --detach --no-deps snapshot | Select-Object -Last 1).Trim()
    if ($helper -notmatch '^[a-f0-9]{64}$') { throw 'Unexpected snapshot container identifier' }
    Invoke-Docker cp $archive "${helper}:/tmp/source.tar"
    Invoke-Docker exec $helper sh -ec 'tar -xf /tmp/source.tar -C /verification; touch /verification/apps/api/.env; mkdir -p /verification/apps/api/storage/app/private /verification/apps/api/storage/framework/cache/data /verification/apps/api/storage/framework/views /verification/apps/api/storage/framework/sessions /verification/apps/api/storage/logs; chmod -R a+rwX /verification/apps/api/storage /verification/apps/api/bootstrap/cache'
    Invoke-Docker rm --force $helper
    $helper = $null

    Write-Host 'Native source ready; starting dependencies.'
    Invoke-Compose up --detach --wait --wait-timeout 180 postgres redis mailpit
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
    Invoke-Compose run --rm --no-deps --env DB_DATABASE=vanora_test api sh -ec 'php artisan migrate:fresh --force --seed && composer validate --strict && php artisan test --compact && vendor/bin/pint --test && vendor/bin/phpstan analyse --memory-limit=1G'
    Invoke-Compose run --rm --no-deps web sh -ec 'corepack enable && pnpm install --frozen-lockfile && pnpm typecheck && pnpm lint && pnpm test && pnpm build'
    # Wait for API and Nginx health before the browser starts. `service_started`
    # dependencies alone allow Playwright to race cold Laravel startup.
    Invoke-Compose up --detach --wait --wait-timeout 240 --force-recreate api nginx horizon scheduler web
    Invoke-Compose exec --no-TTY api php artisan migrate --force --seed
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
} finally {
    if ($helper -and $helper -match '^[a-f0-9]{64}$') { Invoke-Docker rm --force $helper }
    if ($chromeProcess -and -not $chromeProcess.HasExited) { Stop-Process -Id $chromeProcess.Id }
    $env:E2E_BROWSER_IMAGE = $previousImage
    $env:E2E_CDP_URL = $previousCdp
    if (Test-Path -LiteralPath $archive) { Remove-Item -LiteralPath $archive }
    Invoke-Docker compose up --detach --force-recreate api nginx horizon scheduler web
}
