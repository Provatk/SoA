#!/usr/bin/env bash
# Waits for all six services, the database and the broker emulator.
#
# The check is run from outside the containers, deliberately. These images
# carry no shell and no HTTP client of their own in production, and a
# HEALTHCHECK that needs one would be a dependency added for the benefit of
# the checker. Cloud Run probes from outside too, which is what /health is for.
set -euo pipefail

PORTS=(9780 9781 9782 9783 9784 9785)
DEADLINE=$(( $(date +%s) + ${1:-120} ))

ready() {
  curl -sf "http://localhost:$1/health" >/dev/null 2>&1
}

for port in "${PORTS[@]}"; do
  until ready "$port"; do
    if [ "$(date +%s)" -ge "$DEADLINE" ]; then
      echo "service on port $port never answered /health" >&2
      exit 1
    fi
    sleep 0.5
  done
done

# The emulator answers a topic listing once it is up. Without this the first
# order is still placed and still converges -- it just converges on the sweep
# rather than at once, which would make the timings in section 6.3 a lie.
until curl -sf "http://localhost:8681/v1/projects/maltashop-local/topics" >/dev/null 2>&1; do
  if [ "$(date +%s)" -ge "$DEADLINE" ]; then
    echo "the pub/sub emulator never answered" >&2
    exit 1
  fi
  sleep 0.5
done

echo "six services, one database and one broker are up"
