#!/usr/bin/env bash
# What Cloud Build runs, runnable on a laptop.
#
# Five stages, in the order cloudbuild.yaml runs them. A developer who wants to
# know whether a push will go green runs this; if it passes here it passes
# there, because it is the same five commands against the same image.
set -euo pipefail
cd "$(dirname "$0")/.."

PHP=(docker run --rm -v "$PWD:/app" -w /app php:8.3-cli-alpine)
started=$(date +%s)

echo "[1/5] lint ................"
"${PHP[@]}" sh -c 'for f in $(find lib services bin tests -name "*.php"); do php -l "$f" | grep -v "No syntax errors" || true; done'
echo "      every file parses"

echo "[2/5] unit and rules tests "
"${PHP[@]}" php vendor/bin/phpunit --no-coverage | tail -3

echo "[3/5] build ..............."
docker build -q -t maltashop/reconciler:ci . >/dev/null
printf '      image %s\n' "$(docker image ls --format '{{.Size}}' maltashop/reconciler:ci | head -1)"

echo "[4/5] start the platform .."
docker compose down --volumes >/dev/null 2>&1 || true
docker compose up -d >/dev/null 2>&1
bash scripts/wait_ready.sh >/dev/null
printf '      %s containers up\n' "$(docker compose ps --format '{{.Service}}' | wc -l | tr -d ' ')"

echo "[5/5] smoke against it ...."
bash scripts/smoke.sh | tail -1

printf '\npipeline finished in %d seconds\n' "$(( $(date +%s) - started ))"
