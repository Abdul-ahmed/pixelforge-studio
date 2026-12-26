#!/usr/bin/env bash
# Pixelforge Studio: one-time setup on the shared server. Run by release.sh --setup, or on the server:
#     sudo bash ~/pixelforge-studio-setup/server-setup.sh <public host name>
# Safe to run again. Touches only its own things:
#   user pixelforge-studio, /var/www/pixelforge-studio, pixelforge-studio-{queue,schedule}.service,
#   /usr/local/sbin/pixelforge-studio-deploy, /etc/sudoers.d/pixelforge-studio,
#   its own PHP-FPM pool, its own database and database user, /var/log/caddy/pixelforge-studio.log
#   and ONE Caddy site block added at the end of the Caddyfile.
# It installs no system packages. PHP-FPM and Caddy are reloaded, not restarted, after their
# new configuration has been checked.
set -euo pipefail

NAME=pixelforge-studio
DB=pixelforge_studio
HOST=${1:?usage: sudo bash server-setup.sh <public host name>}
OWNER=${SUDO_USER:?run this with sudo from your own account}
APP=/var/www/$NAME
ENV=$APP/shared/.env
SETUP=/home/$OWNER/$NAME-setup
CADDYFILE=/etc/caddy/Caddyfile

[ "$(id -u)" = 0 ] || { echo "run with sudo"; exit 1; }
[[ "$HOST" =~ ^[a-z0-9.-]+$ ]] || { echo "bad host name"; exit 1; }
cd /
step() { printf '\n== %s\n' "$*"; }
stop() { echo "$*; nothing was changed"; exit 1; }

step "1. PHP and database, shared by the whole server"
PHP=$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;') || stop "php not found"
php -r 'exit(PHP_VERSION_ID >= 80300 ? 0 : 1);' || stop "PHP $PHP is too old"
FPM=/usr/sbin/php-fpm$PHP
[ -x "$FPM" ] && systemctl is-active --quiet "php$PHP-fpm" || stop "php$PHP-fpm is not running"
command -v composer >/dev/null || stop "composer not found"
MODULES=$(php -m)
has() { grep -qix "$1" <<< "$MODULES"; }
if has pdo_mysql && { systemctl is-active --quiet mysql || systemctl is-active --quiet mariadb; }; then
    DRIVER=mysql DB_PORT=3306
elif has pdo_pgsql && runuser -u postgres -- psql -qtAc 'select 1' >/dev/null 2>&1; then
    DRIVER=pgsql DB_PORT=$(runuser -u postgres -- psql -qtAc 'show port')
else
    stop "no running MySQL or PostgreSQL that PHP can use"
fi
echo "PHP $PHP, $DRIVER on port $DB_PORT"

if [ -f "$ENV" ]; then
    echo "keeping the settings in $ENV"
    DRIVER=$(sed -n 's/^DB_CONNECTION=//p' "$ENV")
else
    step "2. Pixelforge key for the DEPLOYED app (typing stays hidden)"
    read -rsp "API key: " KEY; echo
    read -rsp "Webhook signing secret (whsec_...): " SECRET; echo
    [[ "$KEY" =~ ^[A-Za-z0-9_|-]{20,}$ ]] || stop "that does not look like an API key"
    [[ "$SECRET" =~ ^whsec_[A-Za-z0-9_-]+$ ]] || stop "that is not a signing secret"
fi

step "3. System user, folders and settings"
id "$NAME" >/dev/null 2>&1 || adduser --system --group --shell /usr/sbin/nologin --home "$APP" --no-create-home "$NAME"
# Caddy must reach public/, so these are open. Settings, images and logs are not.
install -d -o "$NAME" -g "$NAME" -m 755 "$APP" "$APP/releases"
install -d -o "$NAME" -g "$NAME" -m 700 "$APP/composer" "$APP/storage"
for d in app/private logs framework/cache/data framework/sessions framework/views; do
    runuser -u "$NAME" -- mkdir -p "$APP/storage/$d"
done
# Only root can change the settings. The app can read them.
install -d -o root -g "$NAME" -m 750 "$APP/shared"
if [ ! -f "$ENV" ]; then
    (umask 077; cat > "$ENV.new" <<SETTINGS
APP_NAME="Pixelforge Studio"
APP_ENV=production
APP_KEY=base64:$(openssl rand -base64 32)
APP_DEBUG=false
APP_URL=https://$HOST
LOG_CHANNEL=daily
LOG_LEVEL=info
DB_CONNECTION=$DRIVER
DB_HOST=127.0.0.1
DB_PORT=$DB_PORT
DB_DATABASE=$DB
DB_USERNAME=$DB
DB_PASSWORD=$(openssl rand -hex 24)
SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
QUEUE_CONNECTION=database
CACHE_STORE=database
FILESYSTEM_DISK=local
MAIL_MAILER=log
PIXELFORGE_API_KEY=$KEY
PIXELFORGE_WEBHOOK_SECRET=$SECRET
SETTINGS
    )
    chown "root:$NAME" "$ENV.new"
    chmod 640 "$ENV.new"
    mv "$ENV.new" "$ENV"
fi
ls -ld "$APP" "$APP/storage" "$APP/shared" "$ENV"

step "4. Database $DB, with a user that can only reach that database"
PASSWORD=$(sed -n 's/^DB_PASSWORD=//p' "$ENV")
[[ "$PASSWORD" =~ ^[0-9a-f]{48}$ ]] || { echo "unexpected DB_PASSWORD in $ENV"; exit 1; }
if [ "$DRIVER" = mysql ]; then
    {
        echo "CREATE DATABASE IF NOT EXISTS $DB CHARACTER SET utf8mb4;"
        for from in localhost 127.0.0.1; do
            echo "CREATE USER IF NOT EXISTS '$DB'@'$from' IDENTIFIED BY '$PASSWORD';"
            echo "GRANT ALL PRIVILEGES ON $DB.* TO '$DB'@'$from';"
        done
    } | mysql
else
    pg() { runuser -u postgres -- psql -v ON_ERROR_STOP=1 -qtA "$@"; }
    [ "$(pg -c "select 1 from pg_roles where rolname = '$DB'")" = 1 ] \
        || echo "create role $DB login password '$PASSWORD'" | pg
    [ "$(pg -c "select 1 from pg_database where datname = '$DB'")" = 1 ] \
        || echo "create database $DB owner $DB" | pg
fi
echo "ready"

step "5. PHP-FPM pool"
POOL=/etc/php/$PHP/fpm/pool.d/$NAME.conf
if [ ! -f "$POOL" ]; then
    cat > "$POOL" <<POOL
[$NAME]
user = $NAME
group = $NAME
listen = /run/php/$NAME.sock
listen.owner = caddy
listen.group = caddy
listen.mode = 0660
pm = ondemand
pm.max_children = 6
pm.process_idle_timeout = 30s
pm.max_requests = 500
POOL
    # Checked before the reload, so a mistake here cannot stop the other sites.
    if ! "$FPM" -t; then rm -f "$POOL"; echo "the pool is not valid and was removed"; exit 1; fi
    systemctl reload "php$PHP-fpm"
fi
systemctl is-active "php$PHP-fpm"

step "6. Queue worker, scheduler and installer"
install -o root -g root -m 755 "$SETUP/$NAME-deploy" "/usr/local/sbin/$NAME-deploy"
for unit in queue schedule; do
    install -o root -g root -m 644 "$SETUP/$NAME-$unit.service" "/etc/systemd/system/$NAME-$unit.service"
done
systemctl daemon-reload
systemctl enable "$NAME-queue" "$NAME-schedule"

step "7. Let $OWNER install releases and read this app's logs without a password"
TMP=$(mktemp)
cat > "$TMP" <<SUDO
$OWNER ALL=(root) NOPASSWD: /usr/local/sbin/$NAME-deploy ""
$OWNER ALL=(root) NOPASSWD: /usr/bin/journalctl -u $NAME-queue -u $NAME-schedule -n 200 --no-pager
SUDO
visudo -cf "$TMP"
install -o root -g root -m 440 "$TMP" "/etc/sudoers.d/$NAME"
rm -f "$TMP"

step "8. Caddy site $HOST"
if grep -qF "$HOST {" "$CADDYFILE"; then
    echo "already in the Caddyfile; leaving it"
else
    BACKUP=$CADDYFILE.bak-$(date +%F-%H%M%S)
    cp -p "$CADDYFILE" "$BACKUP"
    echo "backup: $BACKUP"
    if [ ! -e "/var/log/caddy/$NAME.log" ]; then
        install -o caddy -g caddy -m 600 /dev/null "/var/log/caddy/$NAME.log"
    fi
    # The new version is checked as a copy, so the live file is never invalid.
    NEXT=$CADDYFILE.$NAME-next
    trap 'rm -f "$NEXT"' EXIT
    cp -p "$CADDYFILE" "$NEXT"
    cat >> "$NEXT" <<CADDY

$HOST {
    root * $APP/app/public
    encode gzip zstd
    php_fastcgi unix//run/php/$NAME.sock {
        resolve_root_symlink
    }
    file_server
    log {
        output file /var/log/caddy/$NAME.log
        format json
    }
}
CADDY
    if ! runuser -u caddy -- caddy validate --adapter caddyfile --config "$NEXT"; then
        echo "the new Caddyfile is not valid; the live one was not changed"; exit 1
    fi
    cat "$NEXT" > "$CADDYFILE"
    if ! systemctl reload caddy; then
        echo "Caddy refused the reload; putting the backup back"
        cat "$BACKUP" > "$CADDYFILE"
        systemctl reload caddy
        exit 1
    fi
fi
systemctl is-active caddy

step "9. First release (its health check waits for the HTTPS certificate)"
"/usr/local/sbin/$NAME-deploy"
echo "live at https://$HOST"
