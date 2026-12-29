@echo off
title Uji PlantCare Laravel
cd /d "%~dp0"
call scripts\find-php.bat || (pause & exit /b 1)
"%PHP%" tests\uji_cluster.php %*
pause
