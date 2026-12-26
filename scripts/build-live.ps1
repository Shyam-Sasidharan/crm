# Builds the interface for the live site into frontend/dist-live.
# Upload the contents of that folder into backend/public on the server.
param([string]$Url = 'https://crm.axentriqinfosolutions.com')

$ErrorActionPreference = 'Stop'
Push-Location (Join-Path $PSScriptRoot '../frontend')
try {
    $env:VITE_APP_NAME = 'Enterprise CRM'
    $env:VITE_API_BASE_URL = $Url
    $env:VITE_API_PREFIX = '/api/v1'
    npm.cmd run build -- --outDir dist-live --emptyOutDir
    if ($LASTEXITCODE -ne 0) { throw 'The build failed.' }
} finally {
    Remove-Item Env:VITE_APP_NAME, Env:VITE_API_BASE_URL, Env:VITE_API_PREFIX -ErrorAction SilentlyContinue
    Pop-Location
}
