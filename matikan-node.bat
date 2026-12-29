@echo off
rem Simulasi node mati. Contoh: matikan-node.bat 2     Menyalakannya lagi: nyalakan-node.bat
setlocal
set "N=%~1"
if "%N%"=="" set "N=2"
echo Mematikan node-%N% di port 800%N% ...
powershell -NoProfile -Command "$c=Get-NetTCPConnection -LocalPort 800%N% -State Listen -ErrorAction SilentlyContinue; if($c){ Stop-Process -Id $c.OwningProcess -Force; Write-Host 'Node mati. Muat ulang halaman beberapa kali: label node di topbar tidak lagi menampilkan node-%N%.' } else { Write-Host 'Node itu memang sedang tidak menyala.' }"
echo Untuk menyalakannya lagi: klik dua kali nyalakan-node.bat  (atau ketik  .\nyalakan-node.bat %N%)
pause
