# build-hero-from-json.ps1  — PowerShell 5.1 compatible

param(
  [string] $JsonPath    = ".\hero-slides.json",
  [int[]]  $Widths      = @(1920, 1280, 640),
  [int]    $JpgQuality  = 82,
  [int]    $WebpQuality = 82,
  [switch] $Force
)

# ---- Determine script directory once (works in PS 5.1) ----
$ScriptDir = $null
if ($PSCommandPath) {
  $ScriptDir = Split-Path -Parent $PSCommandPath
} elseif ($MyInvocation -and $MyInvocation.MyCommand -and $MyInvocation.MyCommand.Path) {
  $ScriptDir = Split-Path -Parent $MyInvocation.MyCommand.Path
} else {
  # last resort: current directory
  $ScriptDir = Get-Location | Select-Object -ExpandProperty Path
}

Set-Location -LiteralPath $ScriptDir

# ---------- Helpers ----------
function Resolve-PublicPath([string]$rel) {
  if ([string]::IsNullOrWhiteSpace($rel)) { return $null }

  # Absolute path? use as-is
  if ([System.IO.Path]::IsPathRooted($rel)) { return $rel }

  # Normalise slashes
  $relNorm = $rel -replace '/', '\'

  # If the JSON folder starts with "assets\", treat it as site-root relative.
  # Our script is at ...\assets\img\hero, so site-root is 3 levels up.
  $SiteRoot = Resolve-Path (Join-Path $ScriptDir '..\..\..') -ErrorAction SilentlyContinue
  if ($relNorm -like 'assets\*' -and $SiteRoot) {
    $abs = Join-Path $SiteRoot.Path $relNorm
  }
  else {
    # Otherwise treat as relative to the script folder
    $abs = Join-Path $ScriptDir $relNorm
  }

  $rp = $null
  try { $rp = Resolve-Path -LiteralPath $abs -ErrorAction Stop } catch { }
  if ($rp) { return $rp.Path } else { return $abs }
}

function Make-WebpFromJpg([string]$jpg, [string]$webp, [int]$quality) {
  if (-not (Test-Path -LiteralPath $jpg)) { throw "JPG not found: $jpg" }
  & magick $jpg -define webp:method=6 -quality $quality $webp 2>$null
  if ($LASTEXITCODE -ne 0) { throw "magick failed creating $webp" }
}

# ---------- Start ----------
if (-not (Test-Path -LiteralPath $JsonPath)) {
  Write-Error "JSON not found: $JsonPath"
  exit 1
}
$data = Get-Content -LiteralPath $JsonPath -Raw | ConvertFrom-Json
if (-not $data) {
  Write-Error "Invalid or empty JSON: $JsonPath"
  exit 1
}

foreach ($slide in $data) {
  # folder default (no ?? operator in PS 5.1)
  $folder = if ($slide.PSObject.Properties['folder'] -and -not [string]::IsNullOrWhiteSpace($slide.folder)) {
    [string]$slide.folder
  } else {
    'assets/img/hero'
  }

  $name = [string]$slide.name
  if ([string]::IsNullOrWhiteSpace($name)) {
    Write-Warning "Skipping slide without 'name'."
    continue
  }

  $folderAbs = Resolve-PublicPath $folder
  if (-not (Test-Path -LiteralPath $folderAbs)) {
    Write-Warning "Folder missing: $folderAbs (skipping $name)"
    continue
  }

  Write-Host "`n==> $name  ($folder)" -ForegroundColor Green

  # Master (jpg or jpeg)
  $try1   = Join-Path $folderAbs ($name + ".jpg")
  $try2   = Join-Path $folderAbs ($name + ".jpeg")
  $master = $null
  if (Test-Path -LiteralPath $try1) { $master = $try1 }
  elseif (Test-Path -LiteralPath $try2) { $master = $try2 }

  if ($master) {
    Write-Host "Using master: $master" -ForegroundColor DarkGray
    foreach ($w in $Widths) {
      $jpgOut  = Join-Path $folderAbs ($name + "-$w.jpg")
      $webpOut = Join-Path $folderAbs ($name + "-$w.webp")

      if ($Force -or -not (Test-Path -LiteralPath $jpgOut)) {
        Write-Host "  • JPG $w" -ForegroundColor Yellow
        & magick $master -auto-orient -resize ("{0}x" -f $w) -strip -quality $JpgQuality $jpgOut 2>$null
        if ($LASTEXITCODE -ne 0) { throw "magick failed creating $jpgOut" }
      } else {
        Write-Host "  • JPG $w (exists)" -ForegroundColor DarkGray
      }

      if ($Force -or -not (Test-Path -LiteralPath $webpOut)) {
        Write-Host "  • WebP $w" -ForegroundColor Cyan
        Make-WebpFromJpg -jpg $jpgOut -webp $webpOut -quality $WebpQuality
      } else {
        Write-Host "  • WebP $w (exists)" -ForegroundColor DarkGray
      }
    }
  } else {
    Write-Warning "Master missing for '$name' (expected $try1 or $try2)."
    foreach ($w in $Widths) {
      $jpgOut  = Join-Path $folderAbs ($name + "-$w.jpg")
      $webpOut = Join-Path $folderAbs ($name + "-$w.webp")
      if (Test-Path -LiteralPath $jpgOut) {
        if ($Force -or -not (Test-Path -LiteralPath $webpOut)) {
          Write-Host "  • WebP $w (from existing JPG)" -ForegroundColor Cyan
          Make-WebpFromJpg -jpg $jpgOut -webp $webpOut -quality $WebpQuality
        } else {
          Write-Host "  • WebP $w (exists)" -ForegroundColor DarkGray
        }
      } else {
        Write-Host "  • JPG $w missing and no master to build it." -ForegroundColor DarkYellow
      }
    }
  }
}

Write-Host "`nDone." -ForegroundColor Green
