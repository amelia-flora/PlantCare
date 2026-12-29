@echo off
title Setup PlantCare Laravel
cd /d "%~dp0"
call scripts\find-php.bat || (pause & exit /b 1)
echo Memakai %PHP%
echo.
echo JANGAN tutup jendela ini sebelum muncul tulisan SELESAI.
echo Tahap "Generating optimized autoload files" bisa diam sekitar 3 menit. Itu normal.
echo.
"%PHP%" scripts\setup.php %*
pause
