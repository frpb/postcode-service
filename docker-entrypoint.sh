#!/bin/sh
set -e

# Without ADMIN_PASSWORD a random password is created once and kept in the data volume
if [ -z "$ADMIN_PASSWORD" ]; then
    file=/app/var/data/admin_password
    if [ ! -s "$file" ]; then
        (umask 077 && php -r 'echo bin2hex(random_bytes(12));' > "$file")
    fi
    ADMIN_PASSWORD=$(cat "$file")
    export ADMIN_PASSWORD
    echo "Admin-Login fuer /admin: Benutzer admin, Passwort $ADMIN_PASSWORD"
fi

exec docker-php-entrypoint "$@"
