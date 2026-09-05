@echo off
chcp 65001 >nul
echo =======================================================
echo   اجرای فوری همگام‌سازی و استعلام چندشهری رقبا
echo =======================================================
echo.
cd /d "e:\php projects\Price"
php scripts/cron_sync.php --target=all
echo.
echo عملیات به پایان رسید. لاگ کامل در logs\competitor_cron.log ذخیره شد.
pause
