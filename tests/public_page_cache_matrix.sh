#!/usr/bin/env bash
# Run from the repository root. No production endpoints or shared cache files.
set -euo pipefail
dir=$(mktemp -d /tmp/localio-pilot.XXXXXXXX)
trap 'rm -rf -- "$dir"' EXIT
export APP_ENV=local DB_CONNECTION=sqlite DB_DATABASE=:memory: DB_URL= DATABASE_URL=
export CACHE_DRIVER=array SESSION_DRIVER=array LOG_CHANNEL=null APP_DATA_CACHE_STORE=file
export PUBLIC_DISCLOSURE_EDGE=false
export APP_CONFIG_CACHE="$dir/config.php" APP_ROUTES_CACHE="$dir/routes.php"
export APP_SERVICES_CACHE="$dir/services.php" APP_PACKAGES_CACHE="$dir/packages.php"
export VIEW_COMPILED_PATH="$dir"
for mode in disabled probe; do
    export PUBLIC_PAGE_CACHE_PROBE_ENABLED=false PUBLIC_PAGE_CACHE_DIAGNOSTICS=false
    if [[ $mode == probe ]]; then
        export PUBLIC_PAGE_CACHE_PROBE_ENABLED=true PUBLIC_PAGE_CACHE_DIAGNOSTICS=true
    fi
    export PUBLIC_PAGE_CACHE_PROBE_ID=$(php -r 'echo bin2hex(random_bytes(16));')
    export APP_CONFIG_CACHE="$dir/$mode-config.php" APP_ROUTES_CACHE="$dir/$mode-routes.php"
    php tests/public_page_cache_checks.php "$mode"
    php artisan config:cache --quiet
    php artisan route:cache --quiet
    test -s "$APP_CONFIG_CACHE" && test -s "$APP_ROUTES_CACHE"
    php tests/public_page_cache_checks.php "$mode"
done
