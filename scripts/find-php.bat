@echo off
rem Mengisi variabel PHP. Bila PHP-mu ada di tempat lain, tulis path-nya di baris berikut:
rem set "PHP=D:\folder\php\php.exe"
if defined PHP if exist "%PHP%" exit /b 0
set "PHP="
for %%p in ("D:\xampp\php\php.exe" "C:\xampp\php\php.exe") do if not defined PHP if exist "%%~p" set "PHP=%%~p"
if not defined PHP for /f "delims=" %%p in ('where php 2^>nul') do if not defined PHP set "PHP=%%p"
if defined PHP exit /b 0
echo [GAGAL] php.exe tidak ditemukan. Buka scripts\find-php.bat dan tulis lokasinya.
exit /b 1
