#!/bin/sh
set -e

# Fix permissions on mounted volumes
if [ "$(id -u)" = "0" ]; then
    # Ensure vendor directory exists and has correct ownership
    mkdir -p /var/www/vendor
    chown -R www:www /var/www/vendor

    # Ensure node_modules directory exists and has correct ownership
    mkdir -p /var/www/node_modules
    chown -R www:www /var/www/node_modules

    # Fix only the directories Laravel needs to boot, so the main process starts fast
    find /var/www/storage/framework /var/www/storage/logs /var/www/bootstrap/cache \
        ! -user www -exec chown www:www {} + 2>/dev/null || true

    # The rest of storage holds tens of thousands of files on a slow bind mount: fix it in background
    (find /var/www/storage ! -user www -exec chown www:www {} + 2>/dev/null || true) &
fi

# Execute the command (php-fpm needs to run as root, it drops privileges internally)
exec "$@"
