@echo off
rem Menyalakan lagi node yang dimatikan. Klik dua kali untuk node 2, atau: .\nyalakan-node.bat 1
setlocal
title Nyalakan node PlantCare
cd /d "%~dp0"
set "N=%~1"
if "%N%"=="" set "N=2"
if not "%N%"=="1" if not "%N%"=="2" if not "%N%"=="3" (
  echo Pilihan node: 1, 2, atau 3
  pause
  exit /b 1
)
call scripts\find-php.bat || (pause & exit /b 1)

netstat -ano | findstr /r /c:"127.0.0.1:800%N% .*LISTENING" >nul
if not errorlevel 1 (
  echo node-%N% sudah menyala.
  pause
  exit /b 0
)

echo Menyalakan node-%N% di port 800%N% ...
call scripts\node.bat %N%
for /l %%i in (1,1,15) do (
  timeout /t 1 /nobreak >nul
  netstat -ano | findstr /r /c:"127.0.0.1:800%N% .*LISTENING" >nul && goto hidup
)

echo.
echo [GAGAL] node-%N% belum menyala setelah 15 detik. Dicoba langsung di jendela ini supaya galatnya terlihat.
echo Bila muncul "Server running", berarti berhasil: biarkan jendela ini terbuka.
echo.
"%PHP%" services\transaction-service\artisan serve --env=node%N% --host=127.0.0.1 --port=800%N% --no-reload
pause
exit /b 1

:hidup
echo.
echo BERHASIL. node-%N% menyala lagi. Tunggu 10 detik, lalu muat ulang halaman beberapa kali:
echo label node-%N% akan muncul lagi di kanan atas.
pause
exit /b 0
