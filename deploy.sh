#!/usr/bin/env bash
# Puts a release live, and puts the old one back by itself if a page stops working.
# Run from the site folder over SSH:
#
#   bash deploy.sh ~/release.tgz     a new version (see "Deploying" in README.md)
#   bash deploy.sh                   no new code, only refresh the site after a settings change
#
# PHP=/opt/php83/bin/php bash deploy.sh ...   if the site's PHP is not the system one.
# The old version stays in ~/ub-releases (the last three are kept).
set -Eeuo pipefail

PHP="${PHP:-php}"
RELEASES="${RELEASES:-$HOME/ub-releases}"
PAGES="${PAGES:-/up / /help /login /admin/login /api/v1/listings}"
# Replaced whole, so files deleted from the project disappear here too.
FOLDERS="app config database resources routes tests"

refresh() {
    rm -f bootstrap/cache/*.php
    $PHP artisan package:discover --ansi >/dev/null
    $PHP artisan optimize:clear >/dev/null
    $PHP artisan optimize >/dev/null
    # Workers keep the old code in memory until told to restart.
    $PHP artisan queue:restart >/dev/null
}

pages_ok() {
    local url page code bad=0
    url="$(grep -E '^APP_URL=' .env | cut -d= -f2- | tr -d "\"'")"
    sleep "${SETTLE:-3}"   # PHP notices changed files after about two seconds
    for page in $PAGES; do
        code="$(curl -s -o /dev/null -m 20 -w '%{http_code}' "${url%/}$page" || true)"
        echo "  $page $code"
        [ "$code" = 200 ] || bad=1
    done
    return $bad
}

put_back() {
    trap - ERR INT TERM
    set +e
    echo "FAILED. Putting the old version back..."
    local d
    mkdir -p "$WORK/failed"
    for d in $FOLDERS vendor; do
        [ -e "$WORK/old/$d" ] || continue
        [ -e "$d" ] && mv "$d" "$WORK/failed/$d"
        mv "$WORK/old/$d" "$d"
    done
    cp -a "$WORK/old/overlay/." .
    refresh
    $PHP artisan up
    if pages_ok; then
        echo "The old version is back and working. The failed one is in $WORK/failed."
    else
        echo "THE OLD VERSION IS BACK BUT A PAGE STILL FAILS. Look at storage/logs."
    fi
    echo "Database changes are not undone (that could lose bookings). The backup made just before is in storage/app/backups."
    exit 1
}

main() {
    [ -f artisan ] && [ -f .env ] || { echo "Run this in the site folder, with .env in place."; exit 1; }

    if [ $# -eq 0 ]; then
        $PHP artisan migrate --force
        $PHP artisan db:seed --class=PageSeeder --force >/dev/null   # only adds missing pages
        refresh
        pages_ok
        echo "Done."
        return
    fi

    local release="$1" d f
    WORK="$RELEASES/$(date +%Y%m%d-%H%M%S)"
    umask 022
    mkdir -p "$WORK/new" "$WORK/old/overlay"
    chmod 700 "$RELEASES"

    # Everything that can fail early happens before the site is touched.
    tar -xzf "$release" -C "$WORK/new"
    for f in artisan app/Http public/index.php public/css/site.css composer.lock $FOLDERS; do
        [ -e "$WORK/new/$f" ] || { echo "The release is incomplete ($f is missing). Nothing was changed."; exit 1; }
    done
    echo "Checking the site before the change:"
    pages_ok || { echo "The site already has a failing page. Nothing was changed."; exit 1; }
    if ! cmp -s composer.lock "$WORK/new/composer.lock"; then
        echo "Packages changed, installing them..."
        (cd "$WORK/new" && composer install --no-dev --no-scripts --no-interaction --optimize-autoloader --quiet)
    fi
    $PHP artisan backup:database

    # Copy of what the release will overwrite outside those folders.
    (cd "$WORK/new" && find . -maxdepth 1 -type f -print; cd "$WORK/new" && find public bootstrap -type f -print) |
        while read -r f; do [ -f "$f" ] && cp -a --parents "$f" "$WORK/old/overlay/"; done || true

    trap put_back ERR INT TERM
    $PHP artisan down --retry=15 >/dev/null
    for d in $FOLDERS vendor; do
        [ -e "$WORK/new/$d" ] || continue
        [ -e "$d" ] && mv "$d" "$WORK/old/$d"
        mv "$WORK/new/$d" "$d"
    done
    cp -a "$WORK/new/." .
    refresh
    $PHP artisan filament:assets >/dev/null
    $PHP artisan migrate --force
    $PHP artisan db:seed --class=PageSeeder --force >/dev/null   # only adds missing pages
    $PHP artisan up
    echo "Checking the new version:"
    pages_ok
    trap - ERR INT TERM

    rm -rf "$WORK/new"
    ls -1d "$RELEASES"/*/ | sort | head -n -3 | xargs -r rm -rf
    $PHP artisan health:check || true
    echo "DONE. The old version is in $WORK/old."
}

# Everything is read before anything runs, so replacing this very file is safe.
main "$@"; exit
