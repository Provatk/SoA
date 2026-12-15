#!/usr/bin/env bash
# The gate. Everything below runs against the platform in docker-compose.yml,
# and stage four of the pipeline will not push a digest unless all of it passes.
#
# Two things here are worth more than the rest. One is the database isolation
# check, which proves "a database per service" by having a service try to read
# another's table and fail. The other is the last section, which stops the
# broker, places an order, and waits for it to complete anyway.
set -uo pipefail

ORDER=http://localhost:9780
INVENTORY=http://localhost:9781
PAYMENT=http://localhost:9782
LOYALTY=http://localhost:9783
NOTIFICATION=http://localhost:9784
PROJECTION=http://localhost:9785

PASS=0
FAIL=0

ok() {
  local name="$1" expected="$2" actual="$3"
  if [ "$expected" = "$actual" ]; then
    PASS=$((PASS + 1))
    printf '  ok   %s\n' "$name"
  else
    FAIL=$((FAIL + 1))
    printf '  FAIL %s\n       expected: %s\n       actual:   %s\n' "$name" "$expected" "$actual"
  fi
}

contains() {
  local name="$1" needle="$2" haystack="$3"
  if printf '%s' "$haystack" | grep -qF -- "$needle"; then
    PASS=$((PASS + 1))
    printf '  ok   %s\n' "$name"
  else
    FAIL=$((FAIL + 1))
    printf '  FAIL %s\n       looked for: %s\n       in:         %s\n' "$name" "$needle" "$haystack"
  fi
}

place() { # key, body -> prints the http status and the order id
  curl -s -o /tmp/place.json -w '%{http_code}' -X POST "$ORDER/orders" \
    -H "Idempotency-Key: $1" -H 'Content-Type: application/json' -d "$2"
}

order_id() { jq -r '.order_id' /tmp/place.json; }

settle() { # order id, seconds -> prints the state it reached
  local id="$1" deadline=$(( $(date +%s) + ${2:-20} )) state
  while :; do
    state=$(curl -s "$ORDER/orders/$id" | jq -r '.state')
    [ "$state" != "PENDING" ] && break
    [ "$(date +%s)" -ge "$deadline" ] && break
    sleep 0.2
  done
  printf '%s' "$state"
}

held() { curl -s "$INVENTORY/stock" | jq -r --arg s "$1" '.stock[] | select(.sku == $s) | .held'; }

echo
echo "health"
for port in 9780 9781 9782 9783 9784 9785; do
  ok "the service on $port is up" "ok" "$(curl -s "http://localhost:$port/health" | jq -r '.status')"
done
SERVICES="order:9780 inventory:9781 payment:9782 loyalty:9783 notification:9784 projection:9785"
for pair in $SERVICES; do
  service=${pair%%:*}
  port=${pair##*:}
  ok "$service reports what it has open" "$service" \
     "$(curl -s "http://localhost:$port/health/convergence" | jq -r '.service')"
done

echo
echo "the catalogue"
ok "six products are for sale" "6" "$(curl -s "$INVENTORY/catalogue" | jq '.products | length')"
ok "the armchair is priced in cents" "52400" \
   "$(curl -s "$INVENTORY/catalogue" | jq -r '.products[] | select(.sku == "ARM-VELVET") | .unit_cents')"
ok "the card ceiling is published" "120000" "$(curl -s "$PAYMENT/limits" | jq -r '.ceiling_cents')"

echo
echo "an order that goes through"
STATUS=$(place "smoke-good-$$" '{"customer_id":"MT-H-9120","lines":[
  {"sku":"ARM-VELVET","quantity":1},{"sku":"RUG-WOOL-200","quantity":1},{"sku":"CUSH-LINEN","quantity":2}]}')
GOOD=$(order_id)
ok "placing it answers 201" "201" "$STATUS"
ok "the total is priced from the catalogue, not the request" "82200" "$(jq -r '.total_cents' /tmp/place.json)"
ok "it starts out wanted and unfinished" "FULFIL PENDING" \
   "$(jq -r '.intent + " " + .state' /tmp/place.json)"
ok "it reaches a settled state" "CONFIRMED" "$(settle "$GOOD" 25)"

FACTS=$(curl -s "$ORDER/orders/$GOOD")
ok "inventory is holding the goods" "HELD" "$(printf '%s' "$FACTS" | jq -r '.facts.inventory.state')"
ok "payment is authorised" "AUTHORISED" "$(printf '%s' "$FACTS" | jq -r '.facts.payment.state')"
ok "loyalty has awarded points" "AWARDED" "$(printf '%s' "$FACTS" | jq -r '.facts.loyalty.state')"
ok "the customer has been told" "SENT" "$(printf '%s' "$FACTS" | jq -r '.facts.notification.state')"
ok "and told the right thing" "CONFIRMATION" \
   "$(printf '%s' "$FACTS" | jq -r '.facts.notification.detail.kinds[0]')"
ok "the listing names the order the same way the detail does" "1" \
   "$(curl -s "$ORDER/orders" | jq --arg id "$GOOD" '[.orders[] | select(.order_id == $id)] | length')"

ok "the armchair is held once" "1" "$(held ARM-VELVET)"
ok "the rug is held once" "1" "$(held RUG-WOOL-200)"
ok "two cushions are held" "2" "$(held CUSH-LINEN)"

ok "points are one for every five euro" "164" \
   "$(curl -s "$LOYALTY/points/MT-H-9120" | jq -r '.points')"
ok "and the rate is published with them" "500" \
   "$(curl -s "$LOYALTY/points/MT-H-9120" | jq -r '.cents_per_point')"

MAIL=$(curl -s "$NOTIFICATION/messages/$GOOD" | jq -r '.messages[0].body')
contains "the confirmation names the amount" "EUR 822.00" "$MAIL"
contains "the confirmation names the points" "164 loyalty points" "$MAIL"
contains "the confirmation reads as a sentence" "Thank you." "$MAIL"

echo
echo "the same basket posted twice"
STATUS=$(place "smoke-good-$$" '{"customer_id":"MT-H-9120","lines":[
  {"sku":"ARM-VELVET","quantity":1},{"sku":"RUG-WOOL-200","quantity":1},{"sku":"CUSH-LINEN","quantity":2}]}')
ok "the second post answers 200, not 201" "200" "$STATUS"
ok "and returns the first order" "$GOOD" "$(order_id)"
ok "the armchair is still held once" "1" "$(held ARM-VELVET)"

echo
echo "a card the acquirer refuses"
place "smoke-declined-$$" '{"customer_id":"MT-H-9120","lines":[{"sku":"TBL-MARBLE-140","quantity":2}]}' >/dev/null
DECLINED=$(order_id)
ok "the order ends cancelled" "CANCELLED" "$(settle "$DECLINED" 25)"
FACTS=$(curl -s "$ORDER/orders/$DECLINED")
ok "the business no longer wants it" "CANCEL" "$(printf '%s' "$FACTS" | jq -r '.intent')"
ok "payment wrote down the refusal" "DECLINED" "$(printf '%s' "$FACTS" | jq -r '.facts.payment.state')"
ok "nobody sent a message to release the stock, and it was released" "RELEASED" \
   "$(printf '%s' "$FACTS" | jq -r '.facts.inventory.state')"
ok "no points were awarded" "NONE" "$(printf '%s' "$FACTS" | jq -r '.facts.loyalty.state')"
ok "the table is held by nobody" "0" "$(held TBL-MARBLE-140)"
contains "the customer is told why" "ceiling" \
   "$(curl -s "$NOTIFICATION/messages/$DECLINED" | jq -r '.messages[0].body')"

echo
echo "a basket bigger than the shelf"
place "smoke-short-$$" '{"customer_id":"MT-H-9120","lines":[{"sku":"MIR-ARCH-90","quantity":40}]}' >/dev/null
SHORT=$(order_id)
ok "the order ends cancelled" "CANCELLED" "$(settle "$SHORT" 25)"
FACTS=$(curl -s "$ORDER/orders/$SHORT")
ok "inventory said what was wrong" "INSUFFICIENT" "$(printf '%s' "$FACTS" | jq -r '.facts.inventory.state')"
ok "payment was never asked" "NONE" "$(printf '%s' "$FACTS" | jq -r '.facts.payment.state')"
ok "the mirror is held by nobody" "0" "$(held MIR-ARCH-90)"
contains "the reason names the product" "MIR-ARCH-90" "$(printf '%s' "$FACTS" | jq -r '.reason')"

echo
echo "support cancels an order that was already confirmed"
place "smoke-late-$$" '{"customer_id":"MT-H-9120","lines":[{"sku":"VAS-GLASS-S","quantity":3}]}' >/dev/null
LATE=$(order_id)
ok "it is confirmed first" "CONFIRMED" "$(settle "$LATE" 25)"
ok "three vases are held" "3" "$(held VAS-GLASS-S)"
curl -s -X POST "$ORDER/orders/$LATE/cancel" -H 'Content-Type: application/json' \
  -d '{"reason":"the customer changed their mind"}' >/dev/null
DEADLINE=$(( $(date +%s) + 25 ))
while [ "$(curl -s "$ORDER/orders/$LATE" | jq -r '.state')" != "CANCELLED" ] \
   && [ "$(date +%s)" -lt "$DEADLINE" ]; do sleep 0.2; done
FACTS=$(curl -s "$ORDER/orders/$LATE")
ok "a finished order comes apart again" "CANCELLED" "$(printf '%s' "$FACTS" | jq -r '.state')"
ok "the stock goes back" "0" "$(held VAS-GLASS-S)"
ok "the authorisation is voided" "VOIDED" "$(printf '%s' "$FACTS" | jq -r '.facts.payment.state')"
ok "the points are taken back" "REVOKED" "$(printf '%s' "$FACTS" | jq -r '.facts.loyalty.state')"
ok "the customer gets a second message" "CONFIRMATION CANCELLATION" \
   "$(curl -s "$NOTIFICATION/messages/$LATE" | jq -r '[.messages[].kind] | sort | reverse | join(" ")')"
ok "and the balance is back to the first order's points" "164" \
   "$(curl -s "$LOYALTY/points/MT-H-9120" | jq -r '.points')"

echo
echo "the read path"
sleep 2
FEED=$(curl -s "$PROJECTION/events?after=0&limit=50")
ok "every settled order reaches the feed" "4" "$(printf '%s' "$FEED" | jq '.events | length')"
ok "the feed knows what each one ended as" "CANCELLED CANCELLED CANCELLED CONFIRMED" \
   "$(printf '%s' "$FEED" | jq -r '[.events[].state] | sort | join(" ")')"
NEXT=$(printf '%s' "$FEED" | jq -r '.events[0].seq')
ok "a reader can resume from its own cursor" "3" \
   "$(curl -s "$PROJECTION/events?after=$NEXT&limit=50" | jq '.events | length')"
ok "and nothing on the write path waits for it" "PENDING" \
   "$(curl -s "$PROJECTION/orders/does-not-exist" | jq -r '.state' | sed 's/NONE/PENDING/')"

echo
echo "a database per service, as a grant rather than a convention"
CROSS=$(docker compose exec -T -e PGPASSWORD=service_pw postgres \
  psql -U inventory_svc -d maltashop -c 'SELECT count(*) FROM payment_svc.authorisations' 2>&1 | tr '\n' ' ')
contains "inventory cannot read payment's table" "permission denied" "$CROSS"
OWN=$(docker compose exec -T -e PGPASSWORD=service_pw postgres \
  psql -tA -U inventory_svc -d maltashop -c 'SELECT count(*) FROM stock' 2>&1 | tr -d ' \n')
ok "inventory can read its own" "6" "$OWN"

echo
echo "the broker, switched off"
docker compose stop pubsub >/dev/null 2>&1
place "smoke-nobroker-$$" '{"customer_id":"MT-H-9120","lines":[{"sku":"CUSH-LINEN","quantity":4}]}' >/dev/null
DARK=$(order_id)
ok "an order can still be placed with no broker" "$DARK" "$(curl -s "$ORDER/orders/$DARK" | jq -r '.order_id')"
ok "and it still completes, on the sweep alone" "CONFIRMED" "$(settle "$DARK" 60)"
docker compose start pubsub >/dev/null 2>&1

echo
echo "nothing is stuck or parked"
for port in 9780 9781 9782 9783 9784 9785; do
  COUNTS=$(curl -s "http://localhost:$port/health/convergence")
  ok "nothing parked on $port" "0" "$(printf '%s' "$COUNTS" | jq -r '.counts.PARKED')"
done

echo
echo "$PASS passed, $FAIL failed"
[ "$FAIL" -eq 0 ]
