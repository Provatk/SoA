# ADR 2: One image, six roles

Status: accepted, March 2026.

## Context

Six services, two operations staff, a limited tooling budget, and a release
process that currently takes the shop offline for forty minutes every three
weeks. Six services conventionally means six repositories, six pipelines and
six images.

## Decision

One repository, one pipeline, one image. The image carries all six services;
two environment variables choose which one a container is and whether it
answers HTTP or runs its control loop.

## Consequences

What this buys is the thing a team of this size runs out of first: attention.
One Dockerfile to keep patched, one build to keep fast, one digest to promote
through staging to production, and no possibility of two services drifting on
to different PHP versions without anybody noticing.

What it costs is independent building. A change to loyalty produces a new
digest for all six services. Independent *deployment* survives -- Cloud Run
gets six services, and we deploy the ones whose code changed, leaving the
others on the digest they are already running -- but we cannot say that a
loyalty release is incapable of affecting payment, only that we did not deploy
it to payment.

We revisit this at the point where two services genuinely need different
release cadences, or where the image exceeds about 300 MB. Neither is close:
the image is 148 MB and all six services are released together today.
