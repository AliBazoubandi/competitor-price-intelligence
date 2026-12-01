@echo off
chcp 65001 >nul
echo =======================================================
echo   اجرای همگام‌سازی رقبا در کانتینر داکر (Docker)
echo =======================================================
echo.
docker compose exec app php scripts/cron_sync.php --target=all
echo.
echo عملیات به پایان رسید. لاگ‌ها در logs/competitor_cron.log ذخیره شد.
pause
