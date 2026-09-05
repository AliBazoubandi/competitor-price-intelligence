@echo off
chcp 65001 >nul
echo =======================================================
echo   ثبت وظیفه زمان‌بندی‌شده ویندوز (Windows Scheduled Task)
echo   جهت استعلام و همگام‌سازی خودکار کاتالوگ و تاریخچه قیمت
echo =======================================================
echo.

set TASK_NAME=PriceCompetitorSyncDaily
set SCRIPT_PATH=e:\php projects\Price\scripts\cron_sync.php
set PHP_BIN=php.exe

:: Check if php is available
where php.exe >nul 2>nul
if %errorlevel% neq 0 (
    echo [خطا] مسیر php.exe در متغیر محیطی PATH پیدا نشد.
    pause
    exit /b 1
)

echo در حال ثبت وظیفه در زمان‌بندی ویندوز...
:: Create daily task running at 10:00 AM every day
schtasks /create /tn "%TASK_NAME%" /tr "\"%PHP_BIN%\" \"%SCRIPT_PATH%\" --target=all" /sc daily /st 10:00 /f /rl HIGHEST

if %errorlevel% equ 0 (
    echo.
    echo [موفقیت] وظیفه '%TASK_NAME%' با موفقیت ثبت گردید.
    echo برنامه روزانه: هر روز راس ساعت 10:00 صبح استعلام خودکار انجام خواهد شد.
    echo لاگ‌های اجرا در مسیر: e:\php projects\Price\logs\competitor_cron.log ذخیره می‌شوند.
) else (
    echo.
    echo [هشدار] در صورتی که نیاز به مجوز Administrator باشد، این فایل را Run as Administrator نمایید.
)

echo.
pause
