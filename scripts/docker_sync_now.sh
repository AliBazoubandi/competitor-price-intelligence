#!/bin/sh
docker compose exec app php scripts/cron_sync.php --target=all
