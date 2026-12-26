#!/usr/bin/env bash
# Look at the server before setup. Reads only: no sudo, no changes.
#     ssh "$DEPLOY_SERVER" 'bash -s' < deploy/check.sh
set -uo pipefail
NAME=pixelforge-studio

echo "== PHP (needs 8.3 or later)"
echo "php: $(command -v php || echo missing) $(php -r 'echo PHP_VERSION;' 2>/dev/null)"
echo "installed versions: $(ls /etc/php 2>/dev/null | tr '\n' ' ')"
for v in $(ls /etc/php 2>/dev/null); do
    echo "fpm $v: $(systemctl is-active "php$v-fpm" 2>/dev/null), pools: $(ls "/etc/php/$v/fpm/pool.d" 2>/dev/null | tr '\n' ' ')"
done
LOADED=$(php -m 2>/dev/null | tr '[:upper:]' '[:lower:]')
for e in ctype curl dom fileinfo filter hash mbstring openssl pcntl pcre pdo pdo_sqlite session tokenizer xml; do
    grep -qx "$e" <<< "$LOADED" || echo "missing extension: $e"
done
echo "composer: $(command -v composer || echo missing)"

echo "== Name clashes (all should be free)"
id "$NAME" >/dev/null 2>&1 && echo "user $NAME exists" || echo "user: free"
[ -e "/var/www/$NAME" ] && echo "/var/www/$NAME exists" || echo "folder: free"
ls /etc/systemd/system 2>/dev/null | grep "^$NAME" || echo "services: free"
grep -q "^$NAME\." /etc/caddy/Caddyfile && echo "Caddy site exists" || echo "Caddy site: free"

echo "== Caddy"
caddy version
systemctl is-active caddy
echo "sites using php_fastcgi: $(grep -c php_fastcgi /etc/caddy/Caddyfile)"
echo "trusted_proxies lines: $(grep -c trusted_proxies /etc/caddy/Caddyfile) (0 means Caddy ignores X-Forwarded-For from visitors)"

echo "== Room"
free -h | head -2
df -h / | tail -1
