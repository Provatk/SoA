# 3. Lifecycle and Delivery Management

## 3.1 Testing the Order service, and the two checks that fail a bad merge

The testing strategy follows the pyramid (Cohn, 2009), and the shape of §2.2
makes the base of it unusually cheap. Because `next()` is a pure function of two values, every
decision in the platform can be tested without a database, a broker, a
container or a clock.

Table: The order service's tests, and what each is for.

| Level | What it covers | Count | Runs in |
| --- | --- | --- | --- |
| Rules | Every decision, as pure functions | 54 | 0.06 s, no I/O |
| Convergence | The same rules in 24 different sequences | 53 | in memory |
| Architecture | The rules of §2.3, as assertions | 5 | no I/O |
| Smoke | The whole platform in Docker | 70 | ~12 s |

The convergence tests deserve a line of their own. A saga has to be right about
order, so its tests must enumerate the sequences it expects. This design makes
no promise about order, so what needs proving is that it does not need one.
Each test runs the five controllers' real rules in a different sequence,
repeats steps already taken, and asserts two things: that every run ends in the
same state, and that once there, a further pass changes nothing. That second
property — convergence is stable, not oscillating — is the one that would catch
a rule written to toggle.

Two checks are allowed to fail a merge on architecture rather than on
behaviour. The first is a SQL grant: a service that reaches into another's
schema is refused by PostgreSQL. The second is a test that reads the source and
fails if any service acquires a way to send another an instruction, which is
the rule the whole design rests on and the exact rule a hurried afternoon would
break.

![**Figure 5** Both boundaries, each enforced by something that fails rather than by a convention nobody checks.](evidence/screenshots/08_isolation.png)

Contract testing covers the one shape that crosses a boundary: the order
document that every controller reads. Each consumer publishes the fields it
depends on, and the order service's build fails if it stops providing one.

## 3.2 From git push to production, for the Order service

![**Figure 6** The delivery pipeline. Five automated stages, then the only human gate.](diagrams/out/pipeline.png)

A push to a branch runs lint, unit tests and a container build. A merge to
`main` runs the full pipeline in Cloud Build: lint, the 112 unit tests, the
image build, the platform started from that image under `docker compose`, and
the 70 smoke assertions run against it — including one that stops the broker
and requires an order to complete anyway. Only then is a digest pushed, and the
digest, not a tag, is what is deployed.

This is a deployment pipeline in the sense Humble and Farley (2010) intend:
one artefact, promoted rather than rebuilt. Staging deploys automatically.
Production is one approval, by a person, on a Cloud Deploy release; the automated stages exist so that the approval is a
judgement about timing rather than a hope about quality.

![**Figure 7** The same pipeline run locally, which is where the thirty-seven seconds is measured.](evidence/screenshots/09_pipeline.png)

Versioning is semantic for the order document and additive-only: a new field
may be added, an existing one may not change meaning. Consumers ignore fields
they do not know, so an order service can ship a field on Monday and the
service that reads it on Thursday.

## 3.3 Deployment strategy for the Payment service

Payment is the service where a bad deployment costs money, so it gets the
strictest of the three strategies in use.

**Canary, by revision.** Cloud Run splits traffic by percentage between
revisions, so a new payment revision takes 5% of checkouts for fifteen minutes,
then 25%, then all of it, with an automatic rollback if the authorisation
failure rate on the canary exceeds the baseline by more than half a percentage
point. Rolling back is re-pointing traffic at the previous revision, which is
seconds and needs no rebuild.

Two properties of this design make the canary safer than it would otherwise be.
A payment controller that is killed mid-deployment loses nothing, because a
pass holds no progress; and because every pass begins by reading what it
already holds, a revision that starts up behind the others does not need to be
caught up — it reads the facts and acts on the difference.

**Blue–green** is used for the database-changing releases, where two revisions
run against the same schema and the switch is instant. **Rolling** is used for
the storefront and catalogue, where a brief mixture of versions is harmless.
All three are reversible without a rebuild, which is the property that actually
matters at two in the morning, and which Forsgren, Humble and Kim (2018) find
separates high performers from the rest more reliably than release frequency
does.
