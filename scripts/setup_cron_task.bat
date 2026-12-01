@echo off
chcp 65001 >nul
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%~dp0setup_cron.ps1"
if errorlevel 1 (
    echo.
    echo [خطا] پیکربندی زمان‌بندی با خطا مواجه شد.
)
echo.
pause
