# Chạy kiểm tra qua Docker để nhóm không cần cài PHP hoặc Node trên máy host.
. (Join-Path $PSScriptRoot 'common.ps1')
Push-Location (Split-Path $PSScriptRoot -Parent)
try {
    Assert-Docker
    if (-not (Test-Path '.env')) {
        throw 'Run ./scripts/setup-dev.ps1 first.'
    }
    $files = @('-f', 'compose.yaml', '-f', 'compose.code07.yaml')
    Invoke-Compose @files up -d --build --wait --wait-timeout 120 mailpit websocket tls

    $phpVersion = Invoke-Compose @files exec -T web php -r 'echo PHP_VERSION;'
    $mysqlVersion = 'SELECT VERSION();' | & docker compose @files exec -T db sh -c 'MYSQL_PWD=$MYSQL_PASSWORD mysql --protocol=TCP -h 127.0.0.1 --user=$MYSQL_USER --batch --skip-column-names'
    if ($LASTEXITCODE -ne 0 -or -not $mysqlVersion) { throw 'Could not query the MySQL server version.' }
    Write-Host "PHP runtime: $phpVersion"
    Write-Host "MySQL server: $mysqlVersion"

    # Lấy mã của lần gửi này và tìm đúng thư trong hộp thư Mailpit.
    $recipient = 'code07@example.test'
    $message = Invoke-Compose @files exec -T web php spark code07:mail $recipient --no-header
    $match = [regex]::Match(($message -join "`n"), 'CODE-07 [0-9a-f]{16}')
    if (-not $match.Success) { throw 'SMTP test message reference was missing.' }
    $subject = $match.Value
    $address = Invoke-Compose @files port mailpit 8025
    $inbox = "http://$address/api/v1"
    $query = [uri]::EscapeDataString(('subject:"{0}"' -f $subject))
    $result = Invoke-RestMethod "$inbox/search?query=$query" -TimeoutSec 10
    $received = @($result.messages | Where-Object { $_.Subject -eq $subject })
    if ($received.Count -ne 1) { throw "Expected exactly one Mailpit message with subject $subject." }
    $mail = Invoke-RestMethod "$inbox/message/$($received[0].ID)" -TimeoutSec 10
    # Duyệt từng người nhận vì mảng trong PowerShell 5.1 có phương thức Address riêng.
    $addresses = $mail.To | ForEach-Object { $_.Address }
    if ($addresses -notcontains $recipient -or -not $mail.Text.Contains($subject)) {
        throw 'SMTP test recipient or body did not match.'
    }
    Write-Host "SMTP received: $subject / $recipient / $($mail.ID)"

    # Chỉ đọc chứng chỉ CA công khai của Caddy và truyền cho tiến trình test qua stdin.
    $ca = Invoke-Compose @files exec -T tls cat /data/caddy/pki/authorities/local/root.crt
    $ca | & docker compose @files exec -T websocket node smoke.mjs
    if ($LASTEXITCODE -ne 0) { throw 'WS/HTTPS/WSS checks failed.' }
} finally {
    Pop-Location
}
