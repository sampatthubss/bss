<# build-vision-image.ps1  (PowerShell 5.1 compatible, ASCII only)
   Creates responsive JPG + WebP from a single source image in this folder.
   - Picks the newest JPG/PNG as the source (unless -Source is given)
   - Produces VisionMission-640.(jpg|webp), VisionMission-1280.(jpg|webp)
   - Skips existing outputs unless -Force
cd C:\laragon\www\bsswebsite\assets\img\visionmission
powershell -ExecutionPolicy Bypass -File .\build-vision-image.ps1
# or force regenerate:
powershell -ExecutionPolicy Bypass -File .\build-vision-image.ps1 -Force
Tip: you can also pass a specific source: -Source ".\client-image.png"   
#>

param(
  [string] $Source = "",                # optional: explicit source filename
  [int[]]  $Widths = @(640, 1280),      # change if you want 1920 too
  [int]    $JpgQuality = 82,
  [int]    $WebpQuality = 82,
  [switch] $Force
)

$here = Split-Path -Parent $MyInvocation.MyCommand.Path
Set-Location $here

function Pick-Source {
  param([string]$s)
  if ($s -and (Test-Path $s)) { return (Resolve-Path $s).Path }
  $cands = Get-ChildItem -Path (Join-Path $here '*') -File -Include *.jpg,*.jpeg,*.png |
           Sort-Object LastWriteTime -Descending
  if ($cands.Count -eq 0) { return $null }
  return $cands[0].FullName
}

$src = Pick-Source -s $Source
if (-not $src) { Write-Host "No JPG/PNG source found here." -ForegroundColor Yellow; exit }

Write-Host ("Source: " + $src) -ForegroundColor Green

foreach ($w in $Widths) {
  $jpgOut  = Join-Path $here ("VisionMission-{0}.jpg" -f $w)
  $webpOut = Join-Path $here ("VisionMission-{0}.webp" -f $w)

  if ($Force -or -not (Test-Path $jpgOut)) {
    Write-Host ("  • JPG {0}" -f $w) -ForegroundColor Yellow
    magick @($src, '-auto-orient', '-resize', ("{0}x" -f $w), '-strip', '-quality', $JpgQuality, $jpgOut) 2>$null
    if ($LASTEXITCODE -ne 0) { throw "magick failed creating $jpgOut" }
  } else {
    Write-Host ("  • JPG {0} (exists)" -f $w) -ForegroundColor DarkGray
  }

  if ($Force -or -not (Test-Path $webpOut)) {
    Write-Host ("  • WebP {0}" -f $w) -ForegroundColor Cyan
    magick @($jpgOut, '-define', 'webp:method=6', '-quality', $WebpQuality, $webpOut) 2>$null
    if ($LASTEXITCODE -ne 0) { throw "magick failed creating $webpOut" }
  } else {
    Write-Host ("  • WebP {0} (exists)" -f $w) -ForegroundColor DarkGray
  }
}

Write-Host "`nDone." -ForegroundColor Green
