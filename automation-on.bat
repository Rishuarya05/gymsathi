@echo off
rem Double-click once. Reminders, alerts and the evening summary then run every 15 minutes
rem by themselves, even when nobody has GymSathi open. To stop: automation-on.bat off
cd /d "%~dp0"
set PHP=C:\xampp\php\php-win.exe
if not exist "%PHP%" (
    echo Could not find %PHP%. Is XAMPP installed in C:\xampp?
    pause
    exit /b 1
)
if /i "%~1"=="off" (
    schtasks /Delete /F /TN "GymSathi reminders"
    pause
    exit /b
)
schtasks /Create /F /SC MINUTE /MO 15 /TN "GymSathi reminders" /TR "\"%PHP%\" \"%~dp0cron\run.php\""
if errorlevel 1 (
    echo Windows did not accept the task. Try right-click, Run as administrator.
) else (
    echo.
    echo Done. GymSathi now works in the background while this computer is on.
)
pause
