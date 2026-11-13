$ErrorActionPreference = 'Stop'
Set-StrictMode -Version Latest

function Invoke-Compose {
    & docker compose @args
    if ($LASTEXITCODE -ne 0) {
        throw "docker compose failed (exit $LASTEXITCODE)."
    }
}

function Assert-Docker {
    if (-not (Get-Command docker -ErrorAction SilentlyContinue)) {
        throw 'Install Docker Desktop with WSL2, then reopen PowerShell.'
    }
    & docker info --format '{{.OSType}}'
    if ($LASTEXITCODE -ne 0) {
        throw 'Start Docker Desktop (Linux containers) and wait until the engine is ready.'
    }
    & docker compose version
    if ($LASTEXITCODE -ne 0) {
        throw 'Docker Compose v2.20+ is required.'
    }
}
