<#
.SYNOPSIS
  Menjalankan seluruh migrasi database, sinkronisasi RBAC/Menu/ColorPalette seeder,
  dan pembersihan cache aplikasi Laravel Arkanin Management System.

.EXAMPLE
  Set-Location d:\Project\Arkanin_v1\apps\api
  .\scripts\run-db-updates.ps1
#>

$ErrorActionPreference = 'Stop'

$apiDir = Split-Path -Parent $PSScriptRoot
Push-Location $apiDir

try {
    Write-Host "=== Memeriksa PHP & ekstensi pdo_pgsql ===" -ForegroundColor Cyan
    $modules = php -m 2>&1
    if ($LASTEXITCODE -ne 0) {
        throw "PHP CLI tidak ditemukan di PATH."
    }

    $hasPgsql = $modules | Select-String -Pattern "pdo_pgsql"
    if (-not $hasPgsql) {
        Write-Host ""
        Write-Warning "Ekstensi 'pdo_pgsql' tidak aktif pada PHP CLI saat ini ($(Get-Command php | Select-Object -ExpandProperty Source))."
        Write-Host "Alternatif eksekusi:"
        Write-Host "  1. Jalankan script ini dari container / environment PHP yang memiliki pdo_pgsql aktif, ATAU"
        Write-Host "  2. Eksekusi langsung file SQL idempoten ke PostgreSQL:"
        Write-Host "     apps/api/database/sql/2026_12_07_ams_sprint_updates.sql"
        exit 1
    }

    Write-Host "=== 1. Menjalankan Laravel Migrations ===" -ForegroundColor Cyan
    php artisan migrate --force

    Write-Host "=== 2. Sinkronisasi Roles, Permissions, Menus & Default Theme ===" -ForegroundColor Cyan
    php artisan db:seed --class=RolesSeeder --force
    php artisan db:seed --class=MenuSeeder --force
    php artisan db:seed --class=ColorPaletteSeeder --force

    Write-Host "=== 3. Membersihkan Cache & Regenerasi Swagger ===" -ForegroundColor Cyan
    php artisan optimize:clear
    php artisan l5-swagger:generate

    Write-Host "=== 4. Status Akhir Migrasi ===" -ForegroundColor Cyan
    php artisan migrate:status | Select-Object -Last 15

    Write-Host "Selesai. Seluruh update database berhasil diterapkan." -ForegroundColor Green
}
finally {
    Pop-Location
}
