# Run from any directory. Does not import SQL, migrate, seed or remove volumes.
. (Join-Path $PSScriptRoot 'common.ps1')
Push-Location (Split-Path $PSScriptRoot -Parent)
try {
    Assert-Docker
    if (-not (Test-Path '.env')) {
        Copy-Item '.env.example' '.env'
        Write-Host 'Created .env with development placeholders.'
    }
    Invoke-Compose config --quiet
    Invoke-Compose build web
    Invoke-Compose up -d --wait --wait-timeout 180 db
    Invoke-Compose run --rm --no-deps web composer install --no-interaction --prefer-dist
    Invoke-Compose run --rm --no-deps web composer check-platform-reqs
    Invoke-Compose up -d --wait --wait-timeout 120 web
    Invoke-Compose exec -T web php scripts/smoke.php
    Write-Host 'App ready. Local address:'
    Invoke-Compose port web 8080
    Write-Host 'Run ./scripts/test.ps1 to verify the foundation.'
} finally {
    Pop-Location
}
