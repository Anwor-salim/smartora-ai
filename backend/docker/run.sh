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

# Start continuous real-time SendPulse DM poller (2s interval, ~2-4s reply latency on $0 Free plan)
(
    while true; do
        php artisan smartora:sendpulse-poll-messages --daemon --interval=2 --max-time=1800 >> storage/logs/sendpulse-poller.log 2>&1 || true
        sleep 2
    done
) &

# Start background Queue Workers when QUEUE_CONNECTION is not sync (for async Meta/WAHA/IG/FB webhooks)
if [ "${QUEUE_CONNECTION:-sync}" != "sync" ]; then
    WORKER_COUNT="${QUEUE_WORKERS:-3}"
    for i in $(seq 1 "$WORKER_COUNT"); do
        (
            while true; do
                php artisan queue:work --sleep=1 --tries=3 --timeout=90 --max-time=3600 >> storage/logs/queue.log 2>&1 || true
                sleep 2
            done
        ) &
    done
fi

# Run multiple PHP CLI workers so concurrent API requests & outbound calls do not block each other
export PHP_CLI_SERVER_WORKERS="${PHP_CLI_SERVER_WORKERS:-16}"
exec php artisan serve --host=0.0.0.0 --port=8000 --no-reload
