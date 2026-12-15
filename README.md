# MaltaShop: a checkout that converges

Six services, each running a control loop. No service tells another service to
do anything. A checkout finishes because four controllers independently notice
a difference between what the business wants and what they are holding, and
close it.

Cancelling an order is one column changing in the order service. The stock
comes back, the card authorisation is voided and the points are taken back
because three services notice, not because anything was sent.

## Running it

```
docker compose up -d
bash scripts/wait_ready.sh
bash scripts/smoke.sh
```

Fourteen containers: six services, six control loops, one Postgres and Google's
Pub/Sub emulator. The smoke suite makes seventy assertions against them,
including stopping the broker and waiting for an order to complete anyway.

```
php vendor/bin/phpunit      # 112 tests: every decision in the platform
bash scripts/run_pipeline.sh  # the five stages Cloud Build runs
```

## The shape of a service

Every service is the same four files and one interface.

| File | What it is |
| --- | --- |
| `src/Rules.php` | The decision, as a pure function of two values. No clock, no database, no network. |
| `src/<Name>Controller.php` | Reads the two values, performs the one step the rules chose. |
| `public/index.php` | Reads. Plus `POST /reconcile`, which is what a Pub/Sub push subscription calls. |
| `bin/loop.php` | The control loop: pull messages, sweep on a timer, take one step at a time. |

`lib/Controller.php` is the whole architecture in one interface: what does the
business want, what am I holding, and what single step closes the difference.

## Why there is no `Http::post`

A service may read another service's view of an order. None may tell another
to do anything. `lib/Http.php` offers `get()` and nothing else, and
`tests/NoCommandsTest.php` fails the build if any service acquires a way
around it. That rule is what makes every ordering question local: payment
waits for inventory because it reads inventory's state, not because anybody
sequenced them.

## What travels on the broker

```json
{"order_id": "0f2b1a84-6c3d-4e52-9b17-5a0c8d4e7f31"}
```

That is the entire message. The receiver is being told that something about
that order may have changed, not what to do about it. A message delivered
twice costs one extra read; a message never delivered costs nothing at all,
because the sweep looks at every unfinished order anyway. `scripts/smoke.sh`
proves the second half by switching the broker off.

## Ports

| | HTTP | |
| --- | --- | --- |
| order | 9780 | desired state, and everybody's facts about an order |
| inventory | 9781 | the catalogue, stock and holds |
| payment | 9782 | authorisations |
| loyalty | 9783 | points |
| notification | 9784 | what the customer has been told |
| projection | 9785 | the read model and its cursor, for the recommendation team |

Postgres is on 5442 and the Pub/Sub emulator on 8681.

## Decisions

`docs/adr/` has four, each with what it costs:

1. [Convergence rather than a saga](docs/adr/0001-convergence-rather-than-a-saga.md)
2. [One image, six roles](docs/adr/0002-one-image-six-roles.md)
3. [PHP 8.3, and no framework](docs/adr/0003-php-and-no-framework.md)
4. [Cloud Run, and not Kubernetes](docs/adr/0004-cloud-run-not-kubernetes.md)
