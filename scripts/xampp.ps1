# Dot-source from the project root to enable PHP on a different drive.
$php = 'C:\xampp\php'
$env:PHPRC = Join-Path $env:TEMP 'gamezone-php'
New-Item -ItemType Directory -Path $env:PHPRC -Force | Out-Null
$ini = (Get-Content "$php\php.ini" -Raw) -replace '(?<!:)(\\xampp\\)', 'C:$1'
$ini -replace '(?m)^;\s*extension=(gd|zip|intl|pdo_mysql|pdo_sqlite|sqlite3)\s*$','extension=$1' | Set-Content -Encoding ascii "$env:PHPRC\php.ini"
@"

upload_max_filesize=2048M
post_max_size=2064M
max_input_time=1800
"@ | Add-Content -Encoding ascii "$env:PHPRC\php.ini"
$env:Path = "$php;$env:Path"
