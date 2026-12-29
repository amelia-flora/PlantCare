@echo off
rem Opsional: mengunduh Nginx resmi untuk Windows ke tools\nginx. Tidak menyentuh Apache/XAMPP.
setlocal
cd /d "%~dp0"
set "V=1.30.9"
if exist "tools\nginx\nginx.exe" ( echo Nginx sudah terpasang. & pause & exit /b 0 )
if not exist tools mkdir tools
echo Mengunduh nginx %V% dari nginx.org ...
curl.exe -fL -o tools\nginx.zip https://nginx.org/download/nginx-%V%.zip || goto gagal
tar.exe -xf tools\nginx.zip -C tools || goto gagal
move "tools\nginx-%V%" tools\nginx >nul || goto gagal
del tools\nginx.zip
echo Selesai. Jalankan ulang cluster: stop-cluster.bat lalu run-cluster.bat
pause
exit /b 0
:gagal
echo [GAGAL] Nginx tidak terpasang. Cluster tetap bisa jalan dengan gateway PHP.
pause
exit /b 1
