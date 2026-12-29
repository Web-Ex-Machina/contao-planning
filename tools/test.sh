#!/usr/bin/env bash
# Run a command in the test container (default: phpunit). Example: tools/test.sh vendor/bin/phpunit tests/Availability
set -euo pipefail
cd "$(dirname "$0")/.."
run() { docker compose -f compose.test.yaml run --rm -T --user "$(id -u):$(id -g)" -e HOME=/tmp -e COMPOSER_CACHE_DIR=/app/.composer-cache php "$@"; }
if [ $# -eq 0 ]; then set -- vendor/bin/phpunit; fi
if [ ! -d vendor ]; then run composer install --no-interaction --no-progress; fi
run "$@"
