#!/bin/sh
set -e
cd /app

# Without a key of your own, one is made and kept beside the files.
key=storage/app/app.key
if [ -z "$APP_KEY" ]; then
    if [ "$1" = web ] && [ ! -s "$key" ]; then
        (umask 077 && php artisan key:generate --show --no-ansi > "$key.new" && mv "$key.new" "$key")
    fi
    while [ ! -s "$key" ]; do sleep 1; done
    APP_KEY=$(cat "$key")
    export APP_KEY
fi

case "$1" in
    web)
        php artisan migrate --force
        if [ "$ALMIRAH_DEMO" = true ]; then php artisan db:seed --force; fi
        php artisan optimize
        exec frankenphp php-server --root public/ --listen :8000 ;;
    worker) exec php artisan queue:work --tries=2 --timeout=300 --max-time=3600 ;;
    clock) exec php artisan schedule:work ;;
    *) exec "$@" ;;
esac
