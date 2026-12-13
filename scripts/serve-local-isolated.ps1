$ErrorActionPreference = 'Stop'

$projectRoot = Split-Path -Parent $PSScriptRoot
Set-Location $projectRoot

$privateRoot = Join-Path $projectRoot 'storage/app/private'
$uploadTemp = Join-Path $privateRoot 'php-upload-tmp'
New-Item -ItemType Directory -Force -Path $uploadTemp | Out-Null

$probe = Join-Path $uploadTemp 'write-probe.tmp'
[IO.File]::WriteAllText($probe, 'ok')
Remove-Item -LiteralPath $probe -Force

$env:DB_CONNECTION = 'mysql'
$env:DB_HOST = '127.0.0.1'
$env:DB_PORT = '3310'
$env:DB_DATABASE = 'legalconecta_stage51_repro_20261211'
$env:DB_USERNAME = 'root'
$env:DB_PASSWORD = ''
$env:DB_URL = ''
$env:MYSQL_ATTR_SSL_CA = 'disabled'

& php -d "upload_tmp_dir=$uploadTemp" -d "sys_temp_dir=$uploadTemp" -S 127.0.0.1:8010 -t public scripts/laravel-router.php
