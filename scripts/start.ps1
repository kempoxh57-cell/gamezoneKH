# Launch the local development server after following README.md.
param([ValidateRange(1, 65535)][int]$Port = 8000)

$ErrorActionPreference = 'Stop'
Set-Location -LiteralPath (Split-Path -Parent $PSScriptRoot)
. "$PSScriptRoot\xampp.ps1"
if (!(Test-Path .env) -or !(Test-Path vendor/autoload.php)) {
    throw 'Run the first-time installation in README.md.'
}
if (!(Test-Path public/build/manifest.json) -and !(Test-Path public/hot)) {
    npm.cmd run build
    if ($LASTEXITCODE) { throw 'Vite build failed.' }
}
# The Windows PHP development server blocks all requests during a ZIP transfer.
# Use XAMPP's threaded Apache with a project-only configuration on loopback.
$env:GAMEZONE_ROOT = (Get-Location).Path.Replace('\', '/')
$env:GAMEZONE_PORT = "$Port"
$env:GAMEZONE_INI = $env:PHPRC.Replace('\', '/')
$httpd = 'C:\xampp\apache\bin\httpd.exe'
$config = Join-Path $PSScriptRoot 'httpd-local.conf'
& $httpd -t -f $config
if ($LASTEXITCODE) { throw 'Local Apache configuration check failed.' }
Write-Host "Serving GameZone at http://127.0.0.1:$Port (Ctrl+C to stop)"
& $httpd -X -f $config
if ($LASTEXITCODE) { throw 'Local Apache stopped. Check storage/logs/httpd-local.log.' }
