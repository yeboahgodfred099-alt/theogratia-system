#!/usr/bin/env bash
set -euo pipefail

echo "Building app and nginx images..."
docker compose build app nginx

echo "Starting all services..."
docker compose up -d

echo "Waiting for app container..."
docker compose exec -T app php artisan migrate --force
docker compose exec -T app php artisan optimize

echo "Deployment complete. Check status with: docker compose ps"
