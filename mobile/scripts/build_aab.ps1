<#
.SYNOPSIS
  Build Android App Bundle (.aab) release sekaligus mendaftarkan versi terbaru ke
  config/sims.php agar langsung muncul di dropdown menu Versi Aplikasi Filament.

.EXAMPLE
  .\mobile\scripts\build_aab.ps1
  .\mobile\scripts\build_aab.ps1 -Version "1.6.5+2047"
#>
param(
  [string]$Version = ""
)

$ErrorActionPreference = "Stop"
$RepoRoot = Resolve-Path (Join-Path $PSScriptRoot "..\..")
$MobileDir = Join-Path $RepoRoot "mobile"
$PubspecPath = Join-Path $MobileDir "pubspec.yaml"
$SimsConfigPath = Join-Path $RepoRoot "config\sims.php"

$pubContent = Get-Content -Path $PubspecPath -Raw

if ($Version -ne "") {
  if ($Version -notmatch '^\d+\.\d+\.\d+\+\d+$') {
    throw "Format -Version harus X.Y.Z+BUILD (contoh: 1.6.5+2047)"
  }
  $pubContent = [regex]::Replace($pubContent, '(?m)^version:\s*[^\r\n]+', "version: $Version")
  Set-Content -Path $PubspecPath -Value $pubContent -NoNewline
  Write-Host "Updated pubspec.yaml -> version: $Version" -ForegroundColor Cyan
}

if ($pubContent -notmatch '(?m)^version:\s*(\d+\.\d+\.\d+)\+(\d+)') {
  throw "Tidak dapat membaca baris version di $PubspecPath"
}
$verName = $Matches[1]
$buildNum = $Matches[2]
Write-Host "Building AAB untuk v$verName (Build $buildNum)..." -ForegroundColor Green

Push-Location $MobileDir
try {
  flutter build appbundle --release
  if ($LASTEXITCODE -ne 0) { throw "flutter build appbundle gagal (exit $LASTEXITCODE)" }
} finally {
  Pop-Location
}

# Tambahkan otomatis ke known_versions di config/sims.php agar langsung tampil di dropdown Filament
$cfg = Get-Content -Path $SimsConfigPath -Raw
$entryPattern = "'$([regex]::Escape($verName))'\s*=>"
$entryLine = "        '$verName' => 'v$verName (Build $buildNum • AAB)',"
if ($cfg -notmatch $entryPattern) {
  $cfg = $cfg -replace "('known_versions'\s*=>\s*\[)", "`$1`r`n$entryLine"
  Set-Content -Path $SimsConfigPath -Value $cfg -NoNewline
  Write-Host "Versi v$verName (Build $buildNum) ditambahkan ke config/sims.php (dropdown Filament)." -ForegroundColor Green
} else {
  Write-Host "Versi v$verName sudah terdaftar di config/sims.php." -ForegroundColor Yellow
}

$aabOut = Join-Path $MobileDir "build\app\outputs\bundle\release\app-release.aab"
Write-Host "Selesai! File AAB: $aabOut" -ForegroundColor Cyan
