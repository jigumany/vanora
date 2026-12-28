param([string] $DockerContext = 'desktop-linux', [Parameter(Mandatory)][string] $ComposeProject)
$ErrorActionPreference = 'Stop'
Set-Location (Join-Path $PSScriptRoot '../../..')

$contextArgs = @('--context', $DockerContext)
function Invoke-Docker {
    param([Parameter(ValueFromRemainingArguments = $true)][string[]] $Arguments)
    & docker @contextArgs @Arguments
    if ($LASTEXITCODE -ne 0) { throw "Docker command failed ($LASTEXITCODE): $($Arguments[0])" }
}
function Invoke-Compose {
    param([Parameter(ValueFromRemainingArguments = $true)][string[]] $Arguments)
    Invoke-Docker compose --project-name $ComposeProject -f compose.yaml -f compose.e2e.yaml -f compose.verify.yaml @Arguments
}

$tempRoot = Join-Path ([IO.Path]::GetTempPath()) ('vanora-restore-'+[guid]::NewGuid().ToString('N'))
$restoreDatabase = 'vanora_restore_'+[guid]::NewGuid().ToString('N').Substring(0, 12)
$encryptionName = 'vanora-encrypt-'+[guid]::NewGuid().ToString('N')
$postgresId = $null
$apiId = $null
$restoreDatabaseCreated = $false
$encryptionCreated = $false
New-Item -ItemType Directory -Path $tempRoot | Out-Null
try {
    $postgresId = (Invoke-Compose ps -q postgres | Select-Object -First 1).Trim()
    $apiId = (Invoke-Compose ps -q api | Select-Object -First 1).Trim()
    if ($postgresId -notmatch '^[a-f0-9]{64}$' -or $apiId -notmatch '^[a-f0-9]{64}$') {
        throw 'The dedicated verification PostgreSQL and API containers must be running.'
    }
    $postgresProject = (Invoke-Docker inspect --format '{{ index .Config.Labels "com.docker.compose.project" }}' $postgresId | Out-String).Trim()
    $postgresVolume = (Invoke-Docker inspect --format '{{range .Mounts}}{{if eq .Destination "/var/lib/postgresql/data"}}{{.Name}}{{end}}{{end}}' $postgresId | Out-String).Trim()
    $apiProject = (Invoke-Docker inspect --format '{{ index .Config.Labels "com.docker.compose.project" }}' $apiId | Out-String).Trim()
    if ($postgresProject -ne $ComposeProject -or $apiProject -ne $ComposeProject -or $postgresVolume -ne ($ComposeProject+'_verification_postgres_data')) {
        throw "Refusing backup exercise: source containers or PostgreSQL volume do not match isolated project '$ComposeProject'."
    }

    Invoke-Docker exec $postgresId sh -ec 'pg_dump --format=custom --no-owner --no-acl --username="$POSTGRES_USER" --dbname=vanora_test --file=/tmp/phase08-acceptance.dump'
    Invoke-Docker cp "${postgresId}:/tmp/phase08-acceptance.dump" (Join-Path $tempRoot 'database.dump')
    Invoke-Docker exec $apiId sh -ec 'mkdir -p storage/app/private/phase08-restore; printf "phase08 isolated restore fixture\n" > storage/app/private/phase08-restore/fixture.txt; tar -C storage/app -czf /tmp/phase08-acceptance-media.tar.gz private'
    Invoke-Docker cp "${apiId}:/tmp/phase08-acceptance-media.tar.gz" (Join-Path $tempRoot 'media.tar.gz')

    Invoke-Docker run --detach --rm --name $encryptionName alpine:3.22 sleep infinity | Out-Null
    $encryptionCreated = $true
    Invoke-Docker cp (Join-Path $tempRoot 'database.dump') "${encryptionName}:/tmp/database.dump"
    Invoke-Docker cp (Join-Path $tempRoot 'media.tar.gz') "${encryptionName}:/tmp/media.tar.gz"
    Invoke-Docker exec $encryptionName sh -ec 'apk add --no-cache age >/dev/null; age-keygen -o /tmp/identity 2>/dev/null; age-keygen -y /tmp/identity > /tmp/recipient; age -r "$(cat /tmp/recipient)" -o /tmp/database.dump.age /tmp/database.dump; age -r "$(cat /tmp/recipient)" -o /tmp/media.tar.gz.age /tmp/media.tar.gz; age --decrypt -i /tmp/identity -o /tmp/restored.dump /tmp/database.dump.age; age --decrypt -i /tmp/identity -o /tmp/restored-media.tar.gz /tmp/media.tar.gz.age; cmp /tmp/database.dump /tmp/restored.dump'
    Invoke-Docker cp "${encryptionName}:/tmp/restored.dump" (Join-Path $tempRoot 'restored.dump')
    Invoke-Docker cp "${encryptionName}:/tmp/restored-media.tar.gz" (Join-Path $tempRoot 'restored-media.tar.gz')

    Invoke-Docker exec --env "RESTORE_DATABASE=$restoreDatabase" $postgresId sh -ec 'createdb --username="$POSTGRES_USER" "$RESTORE_DATABASE"'
    $restoreDatabaseCreated = $true
    Invoke-Docker cp (Join-Path $tempRoot 'restored.dump') "${postgresId}:/tmp/phase08-restored.dump"
    # Use a fresh database on the isolated acceptance PostgreSQL service. This
    # keeps the restore target separate from the source without starting a
    # second memory-heavy PostgreSQL server.
    Invoke-Docker exec --env "RESTORE_DATABASE=$restoreDatabase" $postgresId sh -ec 'psql --username="$POSTGRES_USER" --dbname="$RESTORE_DATABASE" --command "CREATE EXTENSION postgis"; pg_restore --list /tmp/phase08-restored.dump | awk "/ EXTENSION - postgis(_topology)?([[:space:]]|$)/ || / COMMENT - EXTENSION postgis(_topology)?([[:space:]]|$)/ { next } { print }" > /tmp/phase08-restore.list; pg_restore --use-list=/tmp/phase08-restore.list --exit-on-error --no-owner --no-acl --username="$POSTGRES_USER" --dbname="$RESTORE_DATABASE" /tmp/phase08-restored.dump'
    Invoke-Docker cp (Join-Path $tempRoot 'restored-media.tar.gz') "${encryptionName}:/tmp/restore-media.tar.gz"
    Invoke-Docker exec $encryptionName sh -ec 'mkdir -p /tmp/restored-media; tar -xzf /tmp/restore-media.tar.gz -C /tmp/restored-media; test -s /tmp/restored-media/private/phase08-restore/fixture.txt'
    $summary = (Invoke-Docker exec --env "RESTORE_DATABASE=$restoreDatabase" $postgresId psql --username vanora --dbname $restoreDatabase --tuples-only --no-align --field-separator '|' --command 'SELECT (SELECT COUNT(*) FROM migrations), (SELECT COUNT(*) FROM organisations), (SELECT COUNT(*) FROM audit_events), (SELECT COUNT(*) FROM pg_constraint WHERE contype = ''f'')').Trim()
    $parts = $summary.Split('|')
    if ($parts.Count -ne 4 -or [int]$parts[0] -lt 1 -or [int]$parts[1] -lt 100 -or [int]$parts[2] -lt 20000 -or [int]$parts[3] -lt 1) {
        throw "Restored application dataset or relational constraints were not found: $summary"
    }
    Write-Host "Encrypted isolated restore passed: $($parts[0]) migrations, $($parts[1]) synthetic organisations, $($parts[2]) synthetic audit events, $($parts[3]) foreign keys, and private media fixture present."
} finally {
    if ($restoreDatabaseCreated -and $postgresId -match '^[a-f0-9]{64}$') {
        try { Invoke-Docker exec --env "RESTORE_DATABASE=$restoreDatabase" $postgresId sh -ec 'dropdb --if-exists --force --username="$POSTGRES_USER" "$RESTORE_DATABASE"; rm -f /tmp/phase08-restored.dump /tmp/phase08-restore.list' 2>$null | Out-Null } catch { Write-Warning 'Could not remove the isolated restore database and dump from the verification container.' }
    }
    if ($encryptionCreated) { try { Invoke-Docker rm --force $encryptionName 2>$null | Out-Null } catch { Write-Warning 'Could not remove the isolated encryption helper container during cleanup.' } }
    if ($apiId -match '^[a-f0-9]{64}$') {
        try {
            Invoke-Docker exec $apiId rm -f storage/app/private/phase08-restore/fixture.txt 2>$null | Out-Null
            Invoke-Docker exec $apiId rmdir storage/app/private/phase08-restore 2>$null | Out-Null
            Invoke-Docker exec $apiId rm -f /tmp/phase08-acceptance-media.tar.gz 2>$null | Out-Null
        } catch { Write-Warning 'Could not remove the synthetic restore fixture from the verification container.' }
    }
    $resolvedTemp = [IO.Path]::GetFullPath($tempRoot)
    $tempBase = [IO.Path]::GetFullPath([IO.Path]::GetTempPath()).TrimEnd('\', '/') + [IO.Path]::DirectorySeparatorChar
    if ($resolvedTemp.StartsWith($tempBase, [StringComparison]::OrdinalIgnoreCase) -and (Split-Path -Leaf $resolvedTemp).StartsWith('vanora-restore-', [StringComparison]::Ordinal)) {
        Remove-Item -LiteralPath $resolvedTemp -Recurse -Force -ErrorAction SilentlyContinue
    }
}
