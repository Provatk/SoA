# What production is, and what the prototype stands in for

Twelve Cloud Run resources from one image: six services and six jobs.

| Prototype | Production |
| --- | --- |
| `php -S` | FrankenPHP in the same image, one `ENTRYPOINT` line, not yet written |
| a `loop` container per service | a Cloud Run Job per service, woken by Cloud Scheduler every 30 s |
| the loop pulling from the emulator | a Pub/Sub push subscription calling `POST /reconcile` |
| Postgres in a container | Cloud SQL for PostgreSQL 17, one instance, six schemas, six roles |
| the Pub/Sub emulator | Pub/Sub, one topic, six subscriptions |
| `service_pw` in `docker-compose.yml` | Secret Manager, mounted as an environment variable |
| no gateway | Cloud Load Balancing with Cloud Armor, and the partner API behind API Gateway |

## The two triggers, and why both

A controller is woken by a message or by the sweep. The message is the fast
path and the sweep is the one that makes the platform correct: an order
reaches a settled state whether or not any message is delivered. In production
the message arrives as a push to `POST /reconcile`, which also means a service
can scale to zero and be woken by a checkout rather than kept warm for one.

The sweep is a Cloud Run Job on a thirty-second schedule rather than a
process, because a container that scales to zero cannot be sweeping. Thirty
seconds rather than the prototype's five: nothing depends on the sweep being
fast, and the convergence objective in section 4.2 has five minutes in it.

## Settings that matter

```
gcloud run deploy order \
  --min-instances 1 \          # checkout never meets a cold start
  --max-instances 40 \         # ten times today's peak, with room
  --concurrency 40 \
  --cpu 1 --memory 512Mi \
  --set-env-vars ROLE=order,MODE=serve,SWEEP_SECONDS=30 \
  --set-secrets DATABASE_URL=order-db-url:latest \
  --no-allow-unauthenticated
```

The other five run `--min-instances 0`. Only the order service is on the
checkout path for a shopper; the rest are reached by their own loops.

## Rolling back

`gcloud run services update-traffic <service> --to-revisions <previous>=100`
moves traffic in about twenty seconds. It is safe because schema changes are
additive only: a column is added and read in one release and written in the
next, never both, so the previous revision still runs against the new schema.

A revision rolled back mid-checkout loses no work. There is no saga log to
replay and no half-finished sequence: the next pass of the loop reads the
world and decides again.
