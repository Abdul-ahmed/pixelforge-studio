#!/usr/bin/env bash
# Send the committed version of the app from your computer to the server (Git Bash).
#     bash deploy/release.sh --setup     the first time: also uploads and runs server-setup.sh, which asks for sudo
#     bash deploy/release.sh             every later version
# Reads two environment variables:
#     DEPLOY_SERVER    the SSH login, as user@server
#     DEPLOY_HOST      the site's public host name (only for --setup)
set -euo pipefail
NAME=pixelforge-studio
SERVER=${DEPLOY_SERVER:?set DEPLOY_SERVER to user@server}
if [ "${1:-}" = --setup ]; then
    HOST=${DEPLOY_HOST:?set DEPLOY_HOST to the public host name of the site}
    [[ "$HOST" =~ ^[a-z0-9.-]+$ ]] || { echo "DEPLOY_HOST is not a host name"; exit 1; }
fi
cd "$(dirname "$0")/.."
[ -z "$(git status --porcelain)" ] || { echo "commit your changes first; only committed files are sent"; exit 1; }

PHP=$(command -v php || command -v php.bat)   # Laravel Herd on Windows has only php.bat
npm run build
"$PHP" artisan test

TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT
# Only what the app needs to run. No .env, tests, node_modules or vendor.
git archive --output="$TMP/release.tar" HEAD \
    app artisan bootstrap config database public resources/views routes composer.json composer.lock
tar -rf "$TMP/release.tar" public/build
gzip "$TMP/release.tar"
scp -q "$TMP/release.tar.gz" "$SERVER:$NAME-release.tar.gz"

if [ "${1:-}" = --setup ]; then
    ssh "$SERVER" "mkdir -p $NAME-setup"
    scp -q deploy/server-setup.sh "deploy/$NAME-deploy" "deploy/$NAME-queue.service" \
        "deploy/$NAME-schedule.service" "$SERVER:$NAME-setup/"
    ssh -t "$SERVER" "sudo bash $NAME-setup/server-setup.sh $HOST"
else
    ssh "$SERVER" "sudo -n /usr/local/sbin/$NAME-deploy"
fi
ssh "$SERVER" "rm -f $NAME-release.tar.gz"
