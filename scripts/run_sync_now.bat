@echo off
chcp 65001 >nul
echo =======================================================
echo   اجرای فوری همگام‌سازی و استعلام چندشهری رقبا
echo =======================================================
echo.
for %%I in ("%~dp0..") do set "PROJECT_DIR=%%~fI"
for %%I in ("%PROJECT_DIR%\..\..") do set "XAMPP_PHP=%%~fI\php\php.exe"
set "PHP_BIN=php.exe"
where php.exe >nul 2>nul
if %errorlevel% neq 0 (
    if exist "%XAMPP_PHP%" (
        set "PHP_BIN=%XAMPP_PHP%"
    ) else if exist "C:\xampp\php\php.exe" (
        set "PHP_BIN=C:\xampp\php\php.exe"
    )
)
cd /d "%PROJECT_DIR%"
"%PHP_BIN%" scripts\cron_sync.php --target=all
echo.
echo عملیات به پایان رسید. لاگ کامل در logs\competitor_cron.log ذخیره شد.
pause
