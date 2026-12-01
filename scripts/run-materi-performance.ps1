param([int[]]$Vus = @(1,10,25,50), [string]$Duration = '30s')
$ErrorActionPreference = 'Stop'
$db = Join-Path $PSScriptRoot '..\database\learnpoint_performance.sqlite'
New-Item -ItemType File -Force $db | Out-Null
$env:APP_ENV = 'testing'; $env:DB_CONNECTION = 'sqlite'; $env:DB_DATABASE = $db; $env:CACHE_STORE = 'array'; $env:QUEUE_CONNECTION = 'sync'
php artisan migrate:fresh --force
php artisan db:seed --class=MateriPerformanceSeeder --force
$server = Start-Process php -ArgumentList 'artisan','serve','--host=127.0.0.1','--port=8000' -PassThru -WindowStyle Hidden
try {
  Start-Sleep -Seconds 2
  New-Item -ItemType Directory -Force (Join-Path $PSScriptRoot '..\artifacts\performance') | Out-Null
  foreach ($vu in $Vus) {
    k6 run -e VUS=$vu -e DURATION=$Duration --summary-export (Join-Path $PSScriptRoot "..\artifacts\performance\list-filter-$vu-vu.json") (Join-Path $PSScriptRoot '..\tests\performance\materi.js')
    k6 run -e VUS=$vu -e ITERATIONS=$vu --summary-export (Join-Path $PSScriptRoot "..\artifacts\performance\upload-download-$vu-vu.json") (Join-Path $PSScriptRoot '..\tests\performance\materi-upload-download.js')
  }
} finally { if (!$server.HasExited) { Stop-Process -Id $server.Id } }
