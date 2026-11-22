. (Join-Path $PSScriptRoot 'common.ps1')
Push-Location (Split-Path $PSScriptRoot -Parent)
try {
    Assert-Docker
    Invoke-Compose --profile test up -d --wait --wait-timeout 180 db-test
    Invoke-Compose exec -T web sh scripts/with-test-db.sh php spark migrate -g tests
    Invoke-Compose exec -T web sh scripts/with-test-db.sh php spark db:seed DemoSeeder
    Invoke-Compose exec -T web sh scripts/with-test-db.sh php spark demo:stock
} finally {
    Pop-Location
}
