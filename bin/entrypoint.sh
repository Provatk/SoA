#!/bin/sh
# Picks one of twelve entry points from two environment variables.
#
# ROLE names the service; MODE says whether this container answers requests or
# runs the control loop. On Cloud Run the first is a service and the second is
# a job on a schedule plus a push endpoint; in docker-compose.yml they are two
# containers from one image. Nothing else differs between them.
set -eu

: "${ROLE:?ROLE must be set: order, inventory, payment, loyalty, notification or projection}"
MODE="${MODE:-serve}"
PORT="${PORT:-8080}"

case "$MODE" in
  serve)
    # The built-in server's own accept/close chatter goes to stderr and is
    # dropped; the log that matters is the JSON one this platform writes to
    # stdout, and PHP's own errors are sent there too by maltashop.ini.
    exec php -d variables_order=EGPCS -S "0.0.0.0:${PORT}" -t "/app/services/${ROLE}/public" \
         "/app/services/${ROLE}/public/index.php" 2>/dev/null
    ;;
  loop)
    exec php "/app/services/${ROLE}/bin/loop.php"
    ;;
  migrate)
    exec php /app/bin/migrate.php
    ;;
  *)
    echo "unknown MODE: $MODE" >&2
    exit 64
    ;;
esac
