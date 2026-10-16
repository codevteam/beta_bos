[CmdletBinding()]
param(
    [string]$GatewayPublicId = $env:STORE1_GATEWAY_PUBLIC_ID,
    [string]$GatewaySecret = $env:STORE1_GATEWAY_SECRET
)

$ErrorActionPreference = 'Stop'

# T-527-B development launcher. It keeps the gateway secret in this process
# environment only. It does not create, read, or write a secret file.
if ([string]::IsNullOrWhiteSpace($env:STORE1_MEDIA_BRIDGE_SECRET)) {
    throw 'Set STORE1_MEDIA_BRIDGE_SECRET in the current shell before starting Store1.'
}

if ([string]::IsNullOrWhiteSpace($GatewayPublicId)) {
    $GatewayPublicId = 'gw_' + [Guid]::NewGuid().ToString('N')
}

if ([string]::IsNullOrWhiteSpace($GatewaySecret)) {
    $rng = [System.Security.Cryptography.RNGCryptoServiceProvider]::new()
    $bytes = [byte[]]::new(32)
    $rng.GetBytes($bytes)
    $GatewaySecret = ($bytes | ForEach-Object { $_.ToString('x2') }) -join ''
}

$root = Split-Path -Parent $PSScriptRoot
$env:STORE1_GATEWAY_PUBLIC_ID = $GatewayPublicId
$env:STORE1_GATEWAY_SECRET = $GatewaySecret
$env:GATEWAY_SECRETS = (@{ $GatewayPublicId = $GatewaySecret } | ConvertTo-Json -Compress)

Push-Location $root
try {
    docker compose -p beta-bos-core -f docker-compose.core.yml up -d --no-build
    docker compose -p beta-bos-core -f docker-compose.core.yml up -d --no-build --force-recreate --no-deps api

    # stdin reaches only this short-lived provisioning process. Do not use
    # `-e KEY=value`: it exposes a raw secret in the command argument list.
    # Every Windows PowerShell 5.1 native-stdin path tested (string pipe,
    # $OutputEncoding override, System.Diagnostics.Process with a BOM-less
    # UTF-8 StreamWriter, raw BaseStream writes) prepends a UTF-8 BOM when the
    # console is CP 65001, and ash then rejects the first variable name, so
    # provisioning silently skipped. Git Bash pipes are byte-exact, so the
    # payload is produced there from process environment variables only: the
    # credential values appear in no command argument list and no file.
    $bash = @(
        'C:\Program Files\Git\bin\bash.exe',
        'C:\Program Files\Git\usr\bin\bash.exe'
    ) | Where-Object { Test-Path $_ } | Select-Object -First 1

    if ([string]::IsNullOrEmpty($bash)) {
        throw 'Git Bash (bash.exe) is required to provision the gateway credential without a stdin BOM. Install Git for Windows and re-run.'
    }

    $env:T527_PROVISION_PUBLIC_ID = $GatewayPublicId
    $env:T527_PROVISION_SECRET = $GatewaySecret
    $provisionScript = 'printf ''GATEWAY_PROVISION_PUBLIC_ID=%s\nGATEWAY_PROVISION_SECRET=%s\n'' "$T527_PROVISION_PUBLIC_ID" "$T527_PROVISION_SECRET" | docker compose -p beta-bos-core -f docker-compose.core.yml exec -T api sh -c ''export $(cat); php artisan gateway:provision store1 --host=store1.test --host=panel.store1.test --name=store1-dev-gateway --ensure-tenant'''

    & $bash -c $provisionScript

    if ($LASTEXITCODE -ne 0) {
        # The provision command never prints the raw secret; its diagnostics
        # contain no credential material.
        throw "Gateway provisioning failed with exit code $LASTEXITCODE. Runtime was not updated; fix the launcher environment and re-run."
    }

    Remove-Item Env:T527_PROVISION_PUBLIC_ID, Env:T527_PROVISION_SECRET -ErrorAction SilentlyContinue

    docker compose -p beta-bos-store1 -f docker-compose.store1.yml up -d --no-build --force-recreate --no-deps gateway-signer
    docker restart beta-bos-store1-gateway-1 | Out-Null

    Write-Output "Store1 gateway runtime ready. public_id=$GatewayPublicId"
    Write-Output 'The gateway secret was not printed or written to disk.'
} finally {
    Pop-Location
}
