[CmdletBinding()]
param(
    [Parameter(Mandatory = $true)]
    [string]$ArchivePath,

    [Parameter(Mandatory = $true)]
    [ValidatePattern('^[A-Fa-f0-9]{64}$')]
    [string]$Sha256
)

$ErrorActionPreference = 'Stop'
$expectedImage = 'caddy:2.9-alpine'

if (-not (Test-Path -LiteralPath $ArchivePath -PathType Leaf)) {
    throw "Gateway image archive was not found."
}

$actualSha256 = (Get-FileHash -LiteralPath $ArchivePath -Algorithm SHA256).Hash
if (-not $actualSha256.Equals($Sha256, [System.StringComparison]::OrdinalIgnoreCase)) {
    throw "Gateway image archive SHA-256 does not match the approved value."
}

& docker load --input $ArchivePath
if ($LASTEXITCODE -ne 0) {
    throw "Docker could not load the approved gateway image archive."
}

& docker image inspect $expectedImage *> $null
if ($LASTEXITCODE -ne 0) {
    throw "The archive did not provide the required gateway image tag."
}

Write-Output "Gateway image pre-load passed: $expectedImage"
