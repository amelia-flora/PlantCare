@echo off
setlocal
title PlantCare Laravel - Launcher
cd /d "%~dp0"
set "ROOT=%~dp0"
call scripts\find-php.bat || (pause & exit /b 1)
if not exist "logs\setup-selesai.txt" (
  echo [BELUM SIAP] Setup belum selesai.
  echo Jalankan setup.bat dan tunggu sampai muncul tulisan SELESAI, baru jalankan ini lagi.
  pause
  exit /b 1
)

netstat -ano | findstr /r /c:":8080 .*LISTENING" /c:":800[0-4] .*LISTENING" >nul
if not errorlevel 1 (
  echo [GAGAL] Port 8000-8004 atau 8080 sedang dipakai program lain.
  echo Bila cluster ini masih menyala, jalankan stop-cluster.bat.
  echo Bila versi CodeIgniter 4 yang menyala, matikan lewat stop-cluster.bat milik proyek itu.
  pause
  exit /b 1
)

"%PHP%" scripts\cek_database.php || (pause & exit /b 1)
echo Menyalakan PlantCare. Tiap layanan punya jendela sendiri; menutup jendelanya berarti mematikan node itu.
call scripts\node.bat auth
call scripts\node.bat 1
call scripts\node.bat 2
call scripts\node.bat 3
call scripts\node.bat worker
start "PCL Queue Transactions-Callback" /min cmd /k ""%PHP%" "%ROOT%services\transaction-service\artisan" queue:work --queue=transactions-callback --sleep=1"
start "PCL Queue Worker" cmd /k ""%PHP%" "%ROOT%services\worker-service\artisan" queue:work --queue=transactions,notifications --sleep=1"
start "PCL Scheduler" /min cmd /k ""%PHP%" "%ROOT%services\worker-service\artisan" schedule:work"

if exist "tools\nginx\nginx.exe" (
  echo Gateway: Nginx
  start "PCL Gateway Nginx :8080" /min "%ROOT%tools\nginx\nginx.exe" -p "%ROOT:\=/%" -c gateway/nginx.conf
) else (
  echo Gateway: PHP ^(jalankan pasang-nginx.bat bila ingin memakai Nginx^)
  start "PCL Gateway PHP :8080" /min cmd /k ""%PHP%" -S 0.0.0.0:8080 -t "%ROOT%frontend" "%ROOT%gateway\router.php""
)

timeout /t 4 /nobreak >nul
start "" http://localhost:8080
echo.
echo Buka http://localhost:8080   Akun demo: admin / 123456
echo Untuk mematikan semuanya: stop-cluster.bat
pause
