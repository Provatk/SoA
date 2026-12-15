# 5. Technical Leadership and Collaboration

## 5.1 Briefing for the board

MaltaShop's website is one program. When it is busy, every part of it must be
made bigger at once, and in November that was not enough: the shop was down for
two hours on the busiest day of the year. In March a fault in the e-mail code
took the whole site down for fifty minutes, because e-mail and checkout are the
same program.

We recommend taking the website apart into eight smaller services, starting
with checkout, and leaving the rest alone for six months. Each service owns its
data and is released on its own, so a release becomes a small event on a
Tuesday afternoon rather than a forty-minute shutdown every three weeks.

One design choice is worth a sentence. Normally services instruct each other:
take this payment, award those points, and if something fails, send a message
undoing the last thing. We are not doing that. Each service is given one
statement of what the customer wants and decides for itself what to do about
it. Cancelling an order is a single change to that statement; stock, payment,
points and the customer's e-mail correct themselves within seconds. There are
no undo messages to go missing.

It costs money and it costs certainty. Hosting rises from €310 to about €2,350
a month. For some seconds after an order is placed, parts of the system have
not yet caught up, so the shop must be comfortable telling a customer their
order is confirmed slightly before the warehouse knows.

The twelve-month plan has three stages: checkout out of the monolith by month
four, the recommendation feature by month seven, the partner API by month
twelve. A working prototype of the checkout design already exists.

## 5.2 How fourteen people work on eight services

Fourteen engineers cannot be fourteen service owners, and the architecture
will come to resemble whatever communication structure is chosen (Conway,
1968; Skelton and Pais, 2019), so services are owned by stable pairs: order and projection; inventory; payment;
loyalty and notification; catalogue and identity. Each pair owns its service's
code, its schema, its alerts and its on-call. Two of the fourteen are the
operations staff, and they own the platform — the pipeline, the gateway, the
database cluster — rather than any service in it.

The uniformity of §2.2 is what makes this affordable. Every service implements
the same four methods, so an engineer moving between pairs is learning a
business rule and not a new architecture. A pair's whole decision surface is
one `Rules` class with no I/O in it, which also makes code review a reading
rather than an archaeology.

Three rules govern how the pairs interact. A service's schema is private and is
enforced as private. A change to the order document is additive, so no two
teams must deploy together. And no service may send another an instruction —
the rule with a test attached, because it is the rule a deadline would break
first.

The practices around this are ordinary and are the point: trunk-based
development with short-lived branches; a pull request reviewed by someone
outside the owning pair; a decision that affects more than one service written
as an ADR before it is built; a weekly thirty-minute architecture review; and a
blameless post-mortem for any customer-visible incident, with its actions
tracked as work rather than as good intentions.

## 5.3 Two architecture decision records

**ADR 1: a checkout converges; it is not a sequence.** *Context:* a checkout
spans four services, and the common answer is a saga — an orchestrator, or a
chain of events, with a compensating command per step. *Decision:* each service
runs a control loop over the gap between a stated intent and its own observed
state, and no service sends another a command. *Consequences, accepted:* the
platform does constant low-level work at rest, measured at 8.2 transactions a
second; a checkout is eventually consistent by seconds rather than immediately
consistent; and there is no one place to read the whole flow, so the flow is
documented in Figure 2 instead. *Consequences, gained:* no orchestrator to
become a single point of logic; no compensating message that can be lost or
replayed; recovery from a crash is the next pass, with no resumption logic; and
every decision in the platform is a pure function, so all of them are unit
tests.

**ADR 4: Cloud Run, and not Kubernetes.** *Context:* the plan asks for ten
times the traffic at 99.9% availability, weekly releases and two operations
staff, none of whom has run a cluster. *Decision:* Cloud Run for every service,
Cloud SQL for the database, Pub/Sub for hints, Cloud Scheduler for the sweep.
*Consequences, accepted:* a managed platform is a lock-in, and some of the
costs are higher per unit than self-managed equivalents; a container is limited
to what Cloud Run allows. *Consequences, gained:* no node pool to patch, no
cluster upgrade at a weekend, scale-to-floor billing between peaks, and traffic
splitting for the payment canary of §3.3 without a mesh. *Revisit when:* the
bill exceeds €5,000 a month, or a requirement appears that Cloud Run cannot
meet.
