@echo off
rem Menyalakan satu layanan. Contoh: scripts\node.bat 2   (pilihan: auth, 1, 2, 3, worker)
setlocal
set "ROOT=%~dp0..\"
for %%r in ("%ROOT%.") do set "ROOT=%%~fr\"
call "%~dp0find-php.bat" || exit /b 1
if /i "%~1"=="auth"   ( start "PCL Auth :8000" /min cmd /k ""%PHP%" "%ROOT%services\auth-service\artisan" serve --host=127.0.0.1 --port=8000 --no-reload" & exit /b 0 )
if /i "%~1"=="worker" ( start "PCL Worker API :8004" /min cmd /k ""%PHP%" "%ROOT%services\worker-service\artisan" serve --host=127.0.0.1 --port=8004 --no-reload" & exit /b 0 )
for %%n in (1 2 3) do if "%~1"=="%%n" ( start "PCL Transaction node-%%n :800%%n" /min cmd /k ""%PHP%" "%ROOT%services\transaction-service\artisan" serve --env=node%%n --host=127.0.0.1 --port=800%%n --no-reload" & exit /b 0 )
echo Pemakaian: scripts\node.bat auth ^| 1 ^| 2 ^| 3 ^| worker
exit /b 1
