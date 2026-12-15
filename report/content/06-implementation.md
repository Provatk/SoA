# 6. Implementation and Prototyping

The prototype is six PHP 8.3 services — order, inventory, payment, loyalty,
notification and projection — each owning a PostgreSQL schema and a login role,
each running a control loop, all built from one 149 MB image and started with
one `docker compose up`. There is no framework and no runtime dependency
outside PHP's own extensions; the Pub/Sub client is sixty lines of HTTP.

## 6.1 What one command starts

![**Figure 10** Fourteen containers from one image: six services, six control loops, a database and a broker.](diagrams/out/prototype.png)

One image carries all six services. Two environment variables pick which of
twelve entry points a container runs: `ROLE` names the service and `MODE` says
whether it answers requests or runs the loop. On Cloud Run those are a service
and a scheduled job; in `docker-compose.yml` they are two containers. Nothing
else differs between them, so the thing tested locally and the thing deployed
are the same binary artefact.

![**Figure 11** The platform, started. The six loops are ordinary containers with no port of their own.](evidence/screenshots/01_compose_up.png)

## 6.2 Consistency across Order, Payment and Inventory

An order is placed by writing one row that says what is wanted. At that moment
no service has been asked to do anything, and each of the four says so:

![**Figure 12** An order, a moment old. The intent is recorded; nobody has been instructed.](evidence/screenshots/02_place.png)

What closes that gap is each service's own rule. Inventory's is the whole of
its part in a checkout:

```php
public static function next(Desired $desired, Observed $observed): ?Action
{
    if ($desired->wants(Intent::Cancel)) {
        return $observed->is('HELD') ? new Action('RELEASE') : null;
    }
    return $observed->is(Observed::NOTHING)
        ? new Action('HOLD', ['lines' => $desired->lines])
        : null;
}
```

Payment's rule adds the only ordering constraint in the whole checkout —
`if ($desired->fact('inventory') !== 'HELD') return null;` — and it is a
condition, not a sequence. Payment is not waiting for a message from inventory.
It reads the order, finds no hold, and declines to decide, which is the correct
answer whether inventory is slow, restarting, or has not been deployed yet.

![**Figure 13** A second later. Four controllers have each closed their own gap, in the order they happened to wake up.](evidence/screenshots/03_converged.png)

Three mechanisms make this safe under at-least-once delivery. Each action is
written in one transaction that also records the fact, so a crash between
acting and recording is impossible. Each action is guarded by a unique
constraint or a compare-and-set on the row's current state, so a replayed
message is a no-op rather than a double charge. And each pass takes at most one
step, so there is never partial progress in memory to lose.

## 6.3 Evidence, and an honest reading of it

Idempotency is a business key and a unique constraint rather than a framework
feature: the same basket posted twice with the same key is one order.

![**Figure 14** The same checkout submitted twice. One order.](evidence/screenshots/06_idempotent.png)

![**Figure 15** The read path: an append-only table and a cursor, which is all the recommendation model needs.](evidence/screenshots/07_feed.png)

Everything claimed above is checked by something that fails. Five pipeline
stages run on every merge: `php -l` over every file, 112 unit tests, the image
build, the platform started from that image, and 70 assertions against it,
finishing in thirty-seven seconds locally. Two of those assertions matter more
than the rest — one stops the broker and requires an order to complete anyway,
and one has inventory try to read payment's table and requires PostgreSQL to
refuse. The rules were also checked by breaking them deliberately: deleting
payment's `inventory !== 'HELD'` guard turns four tests red, and making
inventory's release a no-op turns two convergence tests red.

Four limitations are worth stating plainly. The prototype serves HTTP with
PHP's built-in development server, which is not a production server; Cloud Run
would run PHP-FPM behind nginx, and that substitution is untested here. The
projection catches up on a message rather than on the sweep, because the sweep
only covers unfinished orders — an already-settled order that changes again
depends on the broker, which is the one place the hint is not purely an
optimisation. The order service is a genuine single point of progress: nothing
converges if it cannot be read. And the measured figures — 8.2 transactions a
second at rest, about one second to confirm, 233 milliseconds to unwind a
confirmed order — come from one machine running fourteen containers, so they
establish the shape of the behaviour and not the capacity of the design.
