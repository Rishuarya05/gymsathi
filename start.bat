@echo off
rem Double-click to run GymSathi on this computer: http://localhost:8005
rem (Apache users can instead open http://localhost/gymownership/)
cd /d "%~dp0"
set PHP=C:\xampp\php\php.exe
if not exist "%PHP%" set PHP=php

netstat -ano | findstr /R /C:":8005 .*LISTENING" >nul
if not errorlevel 1 (
    echo Port 8005 is already in use, probably by an earlier server window.
    echo Close that window, or press Ctrl+C in that terminal, then run this again.
    echo Opening http://localhost:8005/ anyway...
    start "" http://localhost:8005/
    pause
    exit /b
)

echo Checking the database...
"%PHP%" database\check.php --quick
if errorlevel 1 if not errorlevel 2 (
    echo Updating the database. Your data is kept.
    "%PHP%" database\migrate.php
    if errorlevel 1 pause
)
"%PHP%" database\check.php --quick >nul
if errorlevel 2 (
    echo.
    echo The database is not set up yet. Run once:
    echo   C:\xampp\php\php.exe database\install.php --admin-email=you@example.com --admin-pass=ChooseAPassword --demo
    echo.
    pause
    exit /b
)

echo.
echo GymSathi is running at http://localhost:8005/   (keep this window open; close it to stop)
start "" http://localhost:8005/
"%PHP%" -S localhost:8005 -t public public\index.php
