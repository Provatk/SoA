# ADR 4: Cloud Run, and not Kubernetes

Status: accepted, March 2026.

## Context

The twelve-month plan asks for ten times today's traffic at 99.9% checkout
availability, weekly releases with no downtime, and two operations staff. The
board has asked specifically whether we need Kubernetes, because an integration
vendor has quoted for a platform that includes it.

Nobody at MaltaShop has run Kubernetes in production.

## Decision

Google Cloud Run for all six services, Cloud SQL for Postgres, Pub/Sub for the
broker, Cloud Build for the pipeline, and Cloud Scheduler to wake the control
loops. No cluster.

## Why

Kubernetes answers a peak with a Deployment, a readiness probe, resource
limits and a horizontal pod autoscaler. Cloud Run answers it with
`--min-instances`, `--max-instances`, a startup probe and a concurrency
setting, and the team learns four settings instead of a control plane, etcd,
an ingress and a service mesh they would be told they need by March.

The control loops are the one part that does not fit the usual Cloud Run
shape, because a container that scales to zero cannot be sweeping. They run as
Cloud Run Jobs woken by Cloud Scheduler every thirty seconds, with a Pub/Sub
push subscription calling `POST /reconcile` on the service for the fast path.
That is the same two triggers the prototype's loop containers have, and the
code does not know which one woke it.

## What it costs, and we accept

- **Six schemas in one Cloud SQL instance, not six instances.** The isolation
  that matters is the grant, and `bin/migrate.php` creates six roles that can
  each reach exactly one schema; `scripts/smoke.sh` proves it by trying to
  cross. What we do not get is independent failure: one instance going down
  takes all six. At €310 a month today and six instances costing more than the
  whole platform, this is the trade we make, and it is revisited at ten times
  the current order volume.
- **Cold starts.** The order service runs with one minimum instance so that
  checkout never meets one; the other five scale to zero overnight.
- **Lock-in.** Pub/Sub, Cloud Run and Cloud Build are Google's. The platform
  behind them is six PHP processes, one Postgres and one HTTP client, and the
  broker is reached through forty lines in `lib/Bus.php`. Moving is a week of
  work, not a rewrite, which is the most we are willing to pay for the option.
