#!/bin/bash
set -e

mkdir -p database storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs storage/app/public storage/app/knowledge_documents storage/app/private/knowledge_documents
rm -f bootstrap/cache/*.php

touch database/database.sqlite

if [ -d /usr/local/share/laravel-migrations ]; then
    mkdir -p database/migrations
    cp -a /usr/local/share/laravel-migrations/. database/migrations/
fi

php artisan package:discover --ansi
php artisan migrate --force

USER_COUNT=$(php -r 'try { $p = new PDO("sqlite:database/database.sqlite"); echo (int) $p->query("SELECT COUNT(*) FROM users")->fetchColumn(); } catch (Throwable $e) { echo 0; }')
if [ "$USER_COUNT" = "0" ]; then
    php artisan db:seed --force
fi

# Clear any stale scheduler mutex locks from a previous container lifecycle, then start scheduler
php artisan schedule:clear-cache || true
php artisan schedule:work >> storage/logs/scheduler.log 2>&1 &

# Run multiple PHP CLI workers so outbound Meta API calls (publishing/OAuth) do not deadlock inbound /api/public-media fetches
export PHP_CLI_SERVER_WORKERS="${PHP_CLI_SERVER_WORKERS:-8}"
exec php artisan serve --host=0.0.0.0 --port=8000 --no-reload
