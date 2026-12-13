#!/bin/sh
set -eu
cd "$(dirname "$0")/.."
php -r 'if (!extension_loaded("mbstring")) { fwrite(STDERR, "mbstring required for full CS smoke suite\n"); exit(1); }'
# No credentials, database or network required for these pure-policy tests.
find business laravel/app/Support/Business laravel/app/Http laravel/bootstrap laravel/config laravel/routes -name '*.php' -print0 | xargs -0 -n 1 php -l
for f in business/*-smoke.php; do php "$f"; done
printf '%s\n' 'All pure-policy smoke suites passed; no integration tests.'
