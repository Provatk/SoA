# 4. Operational Excellence and Monitoring

## 4.1 Ten times traffic, without a cluster

The target is 2,400 orders an hour at peak against roughly 240 at an ordinary
Tuesday lunchtime. The platform runs on Cloud Run: each service is a container
that scales on concurrent requests between a floor and a ceiling set per
service, and bills only while it is handling something. Nobody at MaltaShop has
to operate a scheduler, patch a node pool, or learn what a sidecar is, which is
the deciding argument for two operations staff (§5.3).

Table: Where ten times the traffic actually lands, and what absorbs it.

| Service | Min / max instances | What makes it scale | Store |
| --- | --- | --- | --- |
| Order | 2 / 40 | A shopper waits for an order number | Cloud SQL, 4 vCPU, HA |
| Inventory | 2 / 25 | Holds are the contended write | Same cluster, own schema |
| Payment | 2 / 25 | Bounded by the acquirer, not by us | Same cluster, own schema |
| Loyalty, Notification | 1 / 10 | Neither is on the shopper's path | Same cluster, own schemas |
| Projection | 1 / 4 | Reads only; may lag | Same cluster, own schema |
| Catalogue | 2 / 30 | Absorbed by the CDN before it arrives | Postgres + CDN |

Each service also runs a control loop, which on Cloud Run is a Cloud Scheduler
job calling a `/reconcile` endpoint plus a Pub/Sub push subscription on the
same endpoint. This is the one place the design's cost is visible: the loops
read their own open work on a timer whether or not anything is happening. That
idle cost was measured rather than estimated. The first implementation produced
23.7 transactions a second against an empty platform; most of it turned out to
be health checks opening a database connection per request. Connecting lazily
brought it to 8.2 transactions a second, which is noise against a cluster sized
for checkout.

The broker is Pub/Sub, and it is an optimisation rather than a dependency. The
message it carries is an order identifier and nothing else: an event
notification in the sense of Hohpe and Woolf (2003), a hint that something may
have changed. If it is lost, duplicated or delivered out of
order, the sweep still finds the work. That claim is tested in the pipeline by
stopping the broker and requiring an order to complete anyway.

![**Figure 8** The broker switched off. The order completes on the sweep alone, nineteen seconds slower and no less correct.](evidence/screenshots/05_broker_off.png)

The monthly bill is roughly €2,350: Cloud SQL with high availability €910,
Cloud Run €820, load balancer and CDN €180, object storage €150, logging and
monitoring €120, build and registry €90, Pub/Sub €40, secrets and the rest €40.
Against €310 today, that is the price of weekly releases and of a peak absorbed
rather than survived.

## 4.2 What is logged, measured and alerted on

Every service writes one JSON line per event to standard output, which Cloud
Run ships to Cloud Logging without an agent. Each line carries the order
identifier, the service, the event, and for a reconcile pass the desired and
observed states and the action taken. There is no distributed tracing, and for
this design there is very little to trace: almost nothing is a synchronous
call. What replaces it is better suited to the question an incident actually
asks. One row per order per service says what that service is holding and when
it last tried, so "what is happening to this order" is one query against six
rows rather than a trace that has to be reassembled.

![**Figure 9** The two objectives, where each number comes from, and what the on-call engineer does with a page.](diagrams/out/watch.png)

Two service level objectives, with error budgets and burn-rate alerts as Beyer
et al. (2018) set them out, because availability alone cannot see the failure
mode this design has. Availability is 99.9% of checkouts accepted. Convergence is 99.99%
of orders settled within five minutes, and it is the one that matters here: a
platform that accepts every order and then quietly stops closing gaps is
healthy by the first measure and broken by the second. Alerting is on error
budget burn rather than on raw rates — a fast burn of 2% of the month's budget
in an hour pages someone; a slow burn of 5% over six hours raises a ticket.

An order that fails to converge is retried with backoff and, after five
attempts, parked. Parked is a human-visible state rather than a retry loop that
hides a bug for a week: the count is on every service's health endpoint and a
non-zero count is an alert.

## 4.3 Security, and the service mesh deferred

Partner and storefront traffic meets an API gateway that terminates TLS,
validates tokens and applies per-partner rate limits; the thirty retail
partners get scoped tokens that can read the catalogue and place orders and
nothing else. Service-to-service traffic is internal-only on Cloud Run, with
each service's identity enforced by IAM rather than by a shared secret.

No card data touches MaltaShop. Payment holds an acquirer reference; the card
details go from the shopper's browser to the acquirer directly, which keeps PCI
scope at SAQ-A.

A service mesh is deliberately not adopted. It would provide mutual TLS and
traffic shifting that Cloud Run and the gateway already provide here, and it
would add a control plane and a sidecar per container for two people to
operate. The condition for revisiting it is stated so it can be checked: more
than twelve services, or a requirement for per-service mTLS that the platform
cannot provide.
