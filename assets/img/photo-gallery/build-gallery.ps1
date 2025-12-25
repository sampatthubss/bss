<# build-gallery.ps1  (PowerShell 5.1 safe, ASCII only)
   Batch-create square gallery assets at 572x572 with JPG (fallback) + WebP.
   Mode CROP = cover & center-crop (may crop edges)
   Mode PAD  = contain & pad to square (no crop)
#>

param(
  [ValidateSet('CROP','PAD')]
  [string] $Mode = 'CROP',
  [int]    $Size = 572,
  [int]    $JpgQuality = 82,
  [int]    $WebpQuality = 82,
  [switch] $Recurse
)

# Ensure we're in the script's folder
$here = Split-Path -Parent $MyInvocation.MyCommand.Path
Set-Location $here

# Find JPG/PNG files (NOTE: -Include needs wildcard in -Path or -Recurse)
$files = Get-ChildItem -Path (Join-Path $here '*') -File -Include *.jpg,*.jpeg,*.png -Recurse:$Recurse
if (-not $files) {
  Write-Host "No JPG/PNG files found in $here" -ForegroundColor Yellow
  exit
}

foreach ($f in $files) {
  try {
    $baseNoExt = [System.IO.Path]::GetFileNameWithoutExtension($f.Name)
    $dir       = $f.DirectoryName
    $basePath  = Join-Path $dir $baseNoExt
    $jpgOut    = "$basePath-$Size.jpg"
    $webpOut   = "$basePath-$Size.webp"

    # detect alpha channel (for PNGs)
    $id = & magick identify -format "%[channels]" $f.FullName 2>$null
    $hasAlpha = ($f.Extension -match '(?i)\.png') -and ($id -match 'a')

    # Build common values
    $resizeCover   = "$Size" + "x" + "$Size" + "^"     # cover (may crop)
    $resizeContain = "$Size" + "x" + "$Size"           # contain (no crop)
    $extentArg     = "$Size" + "x" + "$Size"

    # ---- Build JPG command args (array) ----
    $jpgArgs = @($f.FullName, '-auto-orient')

    if ($Mode -eq 'CROP') {
      $jpgArgs += @('-resize', $resizeCover, '-gravity', 'center')
    } else {
      $jpgArgs += @('-resize', $resizeContain, '-gravity', 'center')
    }

    if ($hasAlpha) {
      # flatten to white for JPG (WebP made from JPG for identical look)
      $jpgArgs += @('-background', 'white', '-alpha', 'remove', '-alpha', 'off')
    }

    $jpgArgs += @('-extent', $extentArg, '-strip', '-quality', $JpgQuality, $jpgOut)

    # Run JPG conversion
    & magick @jpgArgs
    if ($LASTEXITCODE -ne 0) { throw "JPEG conversion failed" }

    # ---- WebP from the JPG we just produced ----
    $webpArgs = @($jpgOut, '-define', 'webp:method=6', '-quality', $WebpQuality, $webpOut)
    & magick @webpArgs
    if ($LASTEXITCODE -ne 0) { throw "WebP conversion failed" }

    Write-Host ("OK  -> {0}, {1}" -f (Split-Path $jpgOut -Leaf), (Split-Path $webpOut -Leaf)) -ForegroundColor Green
  }
  catch {
    Write-Warning ("Failed: " + $f.Name + " - " + $_.Exception.Message)
  }
}

Write-Host ""
Write-Host "Done." -ForegroundColor Green
