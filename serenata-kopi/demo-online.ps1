# ==================================================================
#  Online-kan website dari laptop lewat Cloudflare Tunnel
#  Jalankan dari folder serenata-kopi:
#    powershell -ExecutionPolicy Bypass -File .\demo-online.ps1
#  Syarat: MySQL di XAMPP sudah Start, cloudflared sudah terpasang.
#  Tekan ENTER di jendela ini untuk mematikan dan mengembalikan .env
# ==================================================================

$ErrorActionPreference = 'Stop'
$root = $PSScriptRoot
Set-Location $root
$utf8 = New-Object System.Text.UTF8Encoding($false)

if (-not (Get-Command cloudflared -ErrorAction SilentlyContinue)) {
  Write-Host "cloudflared belum terpasang. Jalankan dulu:" -ForegroundColor Red
  Write-Host "  winget install --id Cloudflare.cloudflared" -ForegroundColor Yellow
  exit 1
}

# File 'hot' membuat Vite mencari dev server; hapus agar pakai hasil npm run build
if (Test-Path "$root\public\hot") { Remove-Item "$root\public\hot" }
if (-not (Test-Path "$root\public\build\manifest.json")) {
  Write-Host "[!] public\build belum ada. Jalankan dulu: npm run build" -ForegroundColor Yellow
}

# ---------- 1. Nyalakan tunnel dan ambil alamatnya
# Matikan sisa tunnel dari sesi sebelumnya supaya tidak ada link lama yang tertinggal
Get-Process cloudflared -ErrorAction SilentlyContinue | Stop-Process -Force -ErrorAction SilentlyContinue
Start-Sleep -Seconds 1

# Catatan: log cloudflared juga menyebut https://api.trycloudflare.com (alamat API-nya),
# jadi alamat 'api.' dilewati dan yang diambil adalah link tunnel yang asli.
# Log baru setiap kali dijalankan, jadi link yang dibaca pasti link sesi ini
$log = Join-Path $env:TEMP ("serenata-tunnel-" + (Get-Date -Format 'yyyyMMdd-HHmmss') + ".log")
$urlFile = Join-Path $env:TEMP 'serenata-url.txt'
Write-Host "Menyalakan Cloudflare Tunnel..." -ForegroundColor Cyan
$tunnel = Start-Process cloudflared -ArgumentList 'tunnel', '--url', 'http://localhost:8000' `
  -RedirectStandardError $log -WindowStyle Hidden -PassThru

$url = $null
for ($i = 0; $i -lt 60 -and -not $url; $i++) {
  Start-Sleep -Milliseconds 500
  if (Test-Path $log) {
    $m = Select-String -Path $log -Pattern 'https://(?!api\.)[a-z0-9-]+\.trycloudflare\.com' -ErrorAction SilentlyContinue | Select-Object -First 1
    if ($m) { $url = $m.Matches[0].Value }
  }
}
if (-not $url) {
  Write-Host "Gagal mendapat alamat tunnel. Cek log: $log" -ForegroundColor Red
  Stop-Process -Id $tunnel.Id -Force -ErrorAction SilentlyContinue
  exit 1
}

# ---------- 2. Sesuaikan .env (nilai lama disimpan untuk dikembalikan)
$envFile = Join-Path $root '.env'
$envAsli = [IO.File]::ReadAllText($envFile)
$envBaru = $envAsli -replace '(?m)^APP_URL=.*$', "APP_URL=$url"
$envBaru = $envBaru -replace '(?m)^APP_DEBUG=.*$', 'APP_DEBUG=false'
[IO.File]::WriteAllText($envFile, $envBaru, $utf8)
php artisan optimize:clear | Out-Null
# Bangun ulang cache provider SEKALI di sini, supaya serve dan schedule:work
# tidak berebut menulis bootstrap\cache\services.php (error "Access is denied")
php artisan --version | Out-Null

# ---------- 3. Jalankan Laravel dan scheduler (email pengingat)
$serve = Start-Process powershell -ArgumentList '-NoExit', '-Command', "Set-Location '$root'; php artisan serve --port=8000" -PassThru
Start-Sleep -Seconds 3
$jadwal = Start-Process powershell -ArgumentList '-NoExit', '-Command', "Set-Location '$root'; php artisan schedule:work" -PassThru

[IO.File]::WriteAllText($urlFile, $url)
try { Set-Clipboard -Value $url } catch {}
Write-Host ""
Write-Host "==============================================================" -ForegroundColor Green
Write-Host " Website ONLINE di: $url" -ForegroundColor Green
Write-Host " (alamat sudah disalin, tinggal paste ke dosen)" -ForegroundColor Green
Write-Host " Lihat lagi kapan saja: Get-Content `$env:TEMP\serenata-url.txt" -ForegroundColor Green
Write-Host " Laptop jangan sleep, XAMPP MySQL tetap nyala." -ForegroundColor Green
Write-Host "==============================================================" -ForegroundColor Green
Write-Host ""
Read-Host "Tekan ENTER untuk mematikan website online"

# ---------- 4. Matikan semuanya dan kembalikan .env
foreach ($p in @($serve, $jadwal, $tunnel)) {
  if ($p -and -not $p.HasExited) { taskkill /PID $p.Id /T /F | Out-Null }
}
Start-Sleep -Seconds 1
Get-Process cloudflared -ErrorAction SilentlyContinue | Stop-Process -Force -ErrorAction SilentlyContinue
if (Test-Path $urlFile) { Remove-Item $urlFile -Force }
[IO.File]::WriteAllText($envFile, $envAsli, $utf8)
php artisan optimize:clear | Out-Null
Write-Host "Website offline lagi, .env sudah dikembalikan seperti semula." -ForegroundColor Cyan
