<# build-services-from-json.ps1 (PS 5.1)
   Reads services.json and ensures each card has 480/800/1200 JPG + WebP.
   - If <folder>/<name>.jpg exists (master), creates all sizes.
   - If master missing but a JPG size exists, creates missing WebPs from it.
Run it:

cd C:\laragon\www\bsswebsite\assets\img\blog
powershell -ExecutionPolicy Bypass -File .\build-services-from-json.ps1
# or force everything:
powershell -ExecutionPolicy Bypass -File .\build-services-from-json.ps1 -Force

Workflow summary

Edit assets/img/blog/services.json (change title/desc, add/remove cards).

Drop/update master images as <name>.jpg in assets/img/blog/.

Run the PowerShell script to generate 480/800/1200 JPG+WebP.

Reload—section updates automatically.

If you later want a 4th card, just add one more object to the JSON; the grid will wrap naturally. If you want to pin the order, add a "sort": 10 field and I’ll tweak the PHP to sort by it.
#>
param(
  [string] $JsonPath    = ".\services.json",
  [int[]]  $Widths      = @(1200, 800, 480),
  [int]    $JpgQuality  = 82,
  [int]    $WebpQuality = 82,
  [switch] $Force
)

function Make-Webp($jpg, $webp, $q) {
  magick @($jpg, '-define','webp:method=6','-quality',$q, $webp) 2>$null
  if ($LASTEXITCODE -ne 0) { throw "creating $webp failed" }
}

$here = Split-Path -Parent $MyInvocation.MyCommand.Path
Set-Location $here

if (-not (Test-Path $JsonPath)) { Write-Error "JSON not found: $JsonPath"; exit 1 }
$data = Get-Content $JsonPath -Raw | ConvertFrom-Json
if (-not $data) { Write-Error "Invalid JSON."; exit 1 }

foreach ($card in $data) {
  $folder = $card.folder; if (-not $folder) { $folder = '.' }
  $name   = $card.name
  if (-not $name) { Write-Warning "Skipping entry without 'name'."; continue }

  $folderAbs = Resolve-Path $folder -ErrorAction SilentlyContinue
  if (-not $folderAbs) { Write-Warning "Folder missing: $folder"; continue }
  $folderAbs = $folderAbs.Path

  $master = Join-Path $folderAbs ($name + '.jpg')
  Write-Host "`n==> $name" -ForegroundColor Green

  if (Test-Path $master) {
    foreach ($w in $Widths) {
      $jpg  = Join-Path $folderAbs ($name + "-$w.jpg")
      $webp = Join-Path $folderAbs ($name + "-$w.webp")

      if ($Force -or -not (Test-Path $jpg)) {
        Write-Host "  • JPG $w" -ForegroundColor Yellow
        magick @($master, '-auto-orient','-resize',("${w}x"), '-strip','-quality',$JpgQuality, $jpg) 2>$null
        if ($LASTEXITCODE -ne 0) { throw "creating $jpg failed" }
      } else {
        Write-Host "  • JPG $w (exists)" -ForegroundColor DarkGray
      }

      if ($Force -or -not (Test-Path $webp)) {
        Write-Host "  • WebP $w" -ForegroundColor Cyan
        Make-Webp $jpg $webp $WebpQuality
      } else {
        Write-Host "  • WebP $w (exists)" -ForegroundColor DarkGray
      }
    }
  } else {
    Write-Warning "Master missing: $master"
    foreach ($w in $Widths) {
      $jpg  = Join-Path $folderAbs ($name + "-$w.jpg")
      $webp = Join-Path $folderAbs ($name + "-$w.webp")
      if (Test-Path $jpg) {
        if ($Force -or -not (Test-Path $webp)) {
          Write-Host "  • WebP $w (from existing JPG)" -ForegroundColor Cyan
          Make-Webp $jpg $webp $WebpQuality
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
