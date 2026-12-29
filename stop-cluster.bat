@echo off
rem Hanya mematikan proses yang dijalankan dari folder ini, bukan PHP/Apache milik proyek lain.
setlocal
set "PCL_ROOT=%~dp0"
powershell -NoProfile -Command "$r=$env:PCL_ROOT.Replace('/','\'); $n=0; Get-CimInstance Win32_Process | Where-Object { $_.CommandLine -and $_.Name -in 'php.exe','cmd.exe','nginx.exe' } | Where-Object { $c=$_.CommandLine.Replace('/','\'); $c.Contains($r+'services\') -or $c.Contains($r+'gateway\') -or $c.Contains($r+'tools\nginx\') } | ForEach-Object { Stop-Process -Id $_.ProcessId -Force -ErrorAction SilentlyContinue; $n++ }; Write-Host ('PlantCare Laravel dimatikan (' + $n + ' proses).')"
timeout /t 3 >nul
