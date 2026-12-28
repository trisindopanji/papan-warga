[CmdletBinding()]
param([switch]$PrepareOnly)
$ErrorActionPreference = 'Stop'
$root = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$variables = @('DB_CONNECTION','DB_DATABASE','DB_URL','APP_ENV','APP_DEBUG','APP_URL','APP_KEY','DUES_RECEIPTS_ROOT','PAPAN_PUSH_ENABLED','PAPAN_PUSH_PUBLIC','PAPAN_PUSH_PRIVATE','PAPAN_PUSH_SUBJECT')
$saved = @{}
foreach ($variable in $variables) { $saved[$variable] = [Environment]::GetEnvironmentVariable($variable,'Process') }
Push-Location $root
try {
    if ((Test-Path -LiteralPath '.env') -or (Test-Path -LiteralPath 'database/database.sqlite')) {
        throw 'Instalasi ini hanya untuk salinan baru kosong. .env atau database sudah ada; tidak ada file yang ditimpa.'
    }
    if (!(Get-Command php -ErrorAction SilentlyContinue) -or !(Get-Command composer -ErrorAction SilentlyContinue)) {
        throw 'PHP dan Composer harus tersedia di PATH.'
    }
    & php -r 'exit(PHP_VERSION_ID >= 80300 && extension_loaded("pdo_sqlite") && extension_loaded("mbstring") && extension_loaded("openssl") && extension_loaded("fileinfo") && extension_loaded("curl") && (extension_loaded("bcmath") || extension_loaded("gmp")) ? 0 : 1);'
    if ($LASTEXITCODE -ne 0) { throw 'PHP minimal 8.3 serta pdo_sqlite, mbstring, openssl, fileinfo, curl, dan BCMath atau GMP wajib tersedia.' }
    if (!(Test-Path -LiteralPath 'composer.lock')) { throw 'composer.lock tidak ditemukan.' }
    # Isolate command environment before Composer invokes artisan package discovery.
    $db = Join-Path $root 'database/database.sqlite'
    $env:DB_CONNECTION='sqlite'
    $env:DB_DATABASE=$db
    $env:DB_URL=''
    $env:APP_ENV='local'
    $env:APP_DEBUG='false'
    $env:PAPAN_PUSH_ENABLED='false'
    Remove-Item Env:PAPAN_PUSH_PUBLIC, Env:PAPAN_PUSH_PRIVATE, Env:PAPAN_PUSH_SUBJECT -ErrorAction SilentlyContinue
    $env:APP_URL='http://127.0.0.1:8000'
    Remove-Item Env:APP_KEY -ErrorAction SilentlyContinue
    Remove-Item Env:DUES_RECEIPTS_ROOT -ErrorAction SilentlyContinue
    foreach ($folder in @('storage/app/private','storage/app/public','storage/framework/cache/data','storage/framework/sessions','storage/framework/views','storage/logs','bootstrap/cache')) {
        New-Item -ItemType Directory -Path $folder -Force | Out-Null
    }
    Write-Host 'Memasang dependensi dari composer.lock. Composer mungkin membutuhkan internet/cache.'
    & composer install --no-interaction --prefer-dist --no-progress
    if ($LASTEXITCODE -ne 0) { throw 'Instalasi Composer gagal. Tidak ada database yang dibuat oleh installer ini.' }
    foreach ($folder in @('storage/app/private','storage/app/public','storage/framework/cache/data','storage/framework/sessions','storage/framework/views','storage/logs','bootstrap/cache')) {
        New-Item -ItemType Directory -Path $folder -Force | Out-Null
    }
    $envText = [IO.File]::ReadAllText((Join-Path $root '.env.example'))
    $envText = [regex]::Replace($envText,'(?m)^APP_NAME=.*$', 'APP_NAME="Papan Warga"')
    $envText = [regex]::Replace($envText,'(?m)^APP_ENV=.*$', 'APP_ENV=local')
    $envText = [regex]::Replace($envText,'(?m)^APP_DEBUG=.*$', 'APP_DEBUG=false')
    $envText = [regex]::Replace($envText,'(?m)^APP_URL=.*$', 'APP_URL=http://127.0.0.1:8000')
    $envText = [regex]::Replace($envText,'(?m)^APP_LOCALE=.*$', 'APP_LOCALE=id')
    $file = [IO.File]::Open((Join-Path $root '.env'),[IO.FileMode]::CreateNew,[IO.FileAccess]::Write)
    try { $writer = [IO.StreamWriter]::new($file,[Text.UTF8Encoding]::new($false)); try { $writer.Write($envText) } finally { $writer.Dispose() } } finally { $file.Dispose() }
    $db = Join-Path $root 'database/database.sqlite'
    $file = [IO.File]::Open($db,[IO.FileMode]::CreateNew,[IO.FileAccess]::Write)
    $file.Dispose()
    # These values are scoped to this PowerShell process. Prevent inherited DB/APP values pointing elsewhere.
    $env:DB_CONNECTION='sqlite'
    $env:DB_DATABASE=$db
    $env:DB_URL=''
    $env:APP_ENV='local'
    $env:APP_DEBUG='false'
    $env:PAPAN_PUSH_ENABLED='false'
    Remove-Item Env:PAPAN_PUSH_PUBLIC, Env:PAPAN_PUSH_PRIVATE, Env:PAPAN_PUSH_SUBJECT -ErrorAction SilentlyContinue
    $env:APP_URL='http://127.0.0.1:8000'
    Remove-Item Env:APP_KEY -ErrorAction SilentlyContinue
    Remove-Item Env:DUES_RECEIPTS_ROOT -ErrorAction SilentlyContinue
    & php artisan key:generate --no-interaction
    if ($LASTEXITCODE -ne 0) { throw 'Pembuatan APP_KEY gagal.' }
    & php artisan migrate --no-interaction
    if ($LASTEXITCODE -ne 0) { throw 'Migrasi gagal. Jangan jalankan ulang installer ke folder ini; periksa panduan.' }
    & php artisan papan:doctor
    if ($LASTEXITCODE -ne 0) { throw 'Pemeriksaan instalasi gagal.' }
    if (!$PrepareOnly) {
        & php artisan papan:install
        if ($LASTEXITCODE -ne 0) { throw 'Pembuatan administrator belum selesai. Jalankan php artisan papan:install secara manual setelah memperbaiki isian.' }
        & php artisan papan:doctor --require-installed
        if ($LASTEXITCODE -ne 0) { throw 'Pemeriksaan instalasi gagal.' }
    }
    Write-Host 'Instalasi lokal siap. Jika belum membuat akun, jalankan php artisan papan:install.'
    Write-Host 'Jalankan php artisan serve --host=127.0.0.1 --port=8000, buka http://127.0.0.1:8000/login.'
    Write-Host 'Jangan membuka server ini ke jaringan atau produksi. GPS fisik, push, dan prosedur darurat perlu uji terpisah.'
} finally {
    foreach ($variable in $variables) { [Environment]::SetEnvironmentVariable($variable, $saved[$variable], 'Process') }
    Pop-Location
}