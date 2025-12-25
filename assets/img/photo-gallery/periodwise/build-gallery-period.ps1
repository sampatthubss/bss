<# build-gallery-period.ps1  (PowerShell 5.1 safe, ASCII only)
   Build square gallery assets for a given period folder: YYYY-MM
   - Creates 572x572 (thumb) and 1200x1200 (lightbox) in JPG + WebP
   - Skips files already created (-572.* or -1200.*)
   - Creates captions.json (sample) if missing
#>

param(
  [string] $RootDir       = ".",
  [string] $Period        = $(Get-Date -Format "yyyy-MM"),
  [ValidateSet('CROP','PAD')] [string] $Mode = 'CROP',
  [int]    $ThumbSize     = 572,
  [int]    $FullSize      = 1200,
  [int]    $JpgQuality    = 82,
  [int]    $WebpQuality   = 82
)

function Make-NiceTitle([string]$name) {
  $t = $name -replace '[_\-]+',' '
  $t = ($t -replace '\s+',' ').Trim()
  if ($t.Length -gt 0) {
    return (Get-Culture).TextInfo.ToTitleCase($t.ToLower())
  }
  return "Gallery Photo"
}

# Resolve target folder: <RootDir>/<Period>
$here = Split-Path -Parent $MyInvocation.MyCommand.Path
Set-Location $here

$root = Resolve-Path $RootDir
$target = Join-Path $root $Period
if (-not (Test-Path $target)) {
  New-Item -ItemType Directory -Path $target | Out-Null
  Write-Host ("Created period folder: " + $target) -ForegroundColor Yellow
}

# Collect source images (exclude any that are already -572.* or -1200.*)
$src = Get-ChildItem -Path (Join-Path $target '*') -File -Include *.jpg,*.jpeg,*.png |
  Where-Object { $_.Name -notmatch "-($ThumbSize|$FullSize)\.(jpg|jpeg|png|webp)$" }

if (-not $src) {
  Write-Host "No new JPG/PNG files to process in $target" -ForegroundColor Yellow
} else {
  foreach ($f in $src) {
    try {
      $baseNoExt = [IO.Path]::GetFileNameWithoutExtension($f.Name)
      $dir       = $f.DirectoryName
      $basePath  = Join-Path $dir $baseNoExt

      # Detect alpha (for PNGs) to decide flatten for JPG
      $id = & magick identify -format "%[channels]" $f.FullName 2>$null
      $hasAlpha = ($f.Extension -match '(?i)\.png') -and ($id -match 'a')

      # Build resize strings
      $coverThumb   = "$ThumbSize" + "x" + "$ThumbSize" + "^"
      $containThumb = "$ThumbSize" + "x" + "$ThumbSize"
      $coverFull    = "$FullSize" + "x" + "$FullSize" + "^"
      $containFull  = "$FullSize" + "x" + "$FullSize"
      $extentThumb  = "$ThumbSize" + "x" + "$ThumbSize"
      $extentFull   = "$FullSize" + "x" + "$FullSize"

      # Targets
      $jpgThumb = "$basePath-$ThumbSize.jpg"
      $webpThumb = "$basePath-$ThumbSize.webp"
      $jpgFull  = "$basePath-$FullSize.jpg"
      $webpFull = "$basePath-$FullSize.webp"

      # THUMB (JPG)
      if (-not (Test-Path $jpgThumb)) {
        $args = @($f.FullName,'-auto-orient')
        if ($Mode -eq 'CROP') { $args += @('-resize',$coverThumb,'-gravity','center') } else { $args += @('-resize',$containThumb,'-gravity','center') }
        if ($hasAlpha) { $args += @('-background','white','-alpha','remove','-alpha','off') }
        $args += @('-extent',$extentThumb,'-strip','-quality',$JpgQuality,$jpgThumb)
        & magick @args; if ($LASTEXITCODE -ne 0) { throw "JPEG thumb failed" }
      }

      # THUMB (WebP)
      if (-not (Test-Path $webpThumb)) {
        & magick @($jpgThumb,'-define','webp:method=6','-quality',$WebpQuality,$webpThumb)
        if ($LASTEXITCODE -ne 0) { throw "WebP thumb failed" }
      }

      # FULL (JPG)
      if (-not (Test-Path $jpgFull)) {
        $args = @($f.FullName,'-auto-orient')
        if ($Mode -eq 'CROP') { $args += @('-resize',$coverFull,'-gravity','center') } else { $args += @('-resize',$containFull,'-gravity','center') }
        if ($hasAlpha) { $args += @('-background','white','-alpha','remove','-alpha','off') }
        $args += @('-extent',$extentFull,'-strip','-quality',$JpgQuality,$jpgFull)
        & magick @args; if ($LASTEXITCODE -ne 0) { throw "JPEG full failed" }
      }

      # FULL (WebP)
      if (-not (Test-Path $webpFull)) {
        & magick @($jpgFull,'-define','webp:method=6','-quality',$WebpQuality,$webpFull)
        if ($LASTEXITCODE -ne 0) { throw "WebP full failed" }
      }

      Write-Host ("OK  -> " + $f.Name) -ForegroundColor Green
    }
    catch {
      Write-Warning ("Failed: " + $f.Name + " - " + $_.Exception.Message)
    }
  }
}

# Create captions.json (sample) if missing
$capFile = Join-Path $target 'captions.json'
if (-not (Test-Path $capFile)) {
  $thumbs = Get-ChildItem -Path (Join-Path $target "*-$ThumbSize.jpg") -File | Sort-Object Name
  $map = @{}
  foreach ($t in $thumbs) {
    $base = [IO.Path]::GetFileNameWithoutExtension($t.Name)   # e.g., "eventA-572"
    $nameOnly = $base -replace "-$ThumbSize$",""              # "eventA"
    $map[$t.Name] = (Make-NiceTitle $nameOnly)
  }
  $json = (ConvertTo-Json $map -Depth 4)
  Set-Content -Path $capFile -Value $json -Encoding UTF8
  Write-Host ("Created sample captions.json in " + $target) -ForegroundColor Yellow
}

Write-Host ""
Write-Host ("Done for period: " + $Period) -ForegroundColor Cyan
