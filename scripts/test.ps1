. (Join-Path $PSScriptRoot 'common.ps1')
Push-Location (Split-Path $PSScriptRoot -Parent)
try {
    Assert-Docker
    if (-not (Test-Path '.env')) {
        throw 'Run ./scripts/setup-dev.ps1 first.'
    }
    Invoke-Compose --profile test up -d --wait --wait-timeout 180 db-test
    Invoke-Compose exec -T web composer validate --strict
    Invoke-Compose exec -T web composer check-platform-reqs
    Invoke-Compose exec -T web php scripts/lint.php
    Invoke-Compose exec -T web php vendor/bin/phpunit -c phpunit.xml.dist
    Invoke-Compose exec -T web php scripts/smoke.php
} finally {
    Pop-Location
}
