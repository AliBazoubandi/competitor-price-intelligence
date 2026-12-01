#!/bin/bash
set -e

# Ensure runtime directories exist with appropriate ownership for web server
mkdir -p /var/www/html/logs /var/www/html/data
chown -R www-data:www-data /var/www/html/logs /var/www/html/data
chmod -R 775 /var/www/html/logs /var/www/html/data

# Setup and run cron daemon if enabled
if [ "${ENABLE_CRON:-true}" = "true" ]; then
    if [ -f /etc/cron.d/price-intelligence ]; then
        chmod 0644 /etc/cron.d/price-intelligence
    fi
    echo "[Docker Entrypoint] Starting cron daemon..."
    service cron start || /etc/init.d/cron start || true
fi

echo "[Docker Entrypoint] Price Intelligence container initialized successfully."
exec "$@"
