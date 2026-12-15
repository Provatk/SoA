# 1. Architectural Evolution and Synthesis

## 1.1 Why one process cannot be given ten times anything

MaltaShop's PHP application runs on two virtual machines in front of a single
MySQL instance, and it scales as one unit. On Black Friday traffic reached
eight times normal and the shop was down for two hours; the only lever
available was a larger machine, which gives the catalogue, the e-mail code and
the admin screens exactly as much new capacity as checkout, at the same price,
and still leaves one database that cannot be given ten times anything. In March
a memory leak in the e-mail module took the whole site down for fifty minutes.
Checkout and e-mail share no business logic whatsoever; they share a process,
which was enough.

Two of the board's twelve-month goals are unreachable by tuning. Weekly
releases with no downtime cannot be had from a release that takes the shop
offline for forty minutes every three weeks, and a recommendation model reading
orders in near real time cannot be bolted onto the transactional database
without the data team's queries competing with checkout for the same locks.
Adding the second payment provider took seven weeks, not because the
integration is hard, but because nobody could say where the change stopped.

## 1.2 Three options, and the one that fits two operations staff

**Keeping the monolith and tuning it** is the cheapest answer and the right one
for many retailers this size. It fails on the two goals above, and no amount of
caching changes that, because both are structural rather than performance
problems.

**The vendor's ESB** would solve integration properly and comes with a designer
and a support contract. The objection is not technical. The routing and the
rules would live inside a licensed product, configured through its own tool, by
the two operations staff who would be learning a vendor's console rather than a
transferable skill; and the licence is a recurring cost against a budget that
also has to pay for the platform itself. A central bus also recreates, at the
integration layer, the single thing the monolith is being dismantled for
(Newman, 2021): one
component whose failure is everybody's failure.

**Microservices, built incrementally,** is the recommendation. Fourteen
engineers support five or six service-owning pairs, so the target design stops
at eight services and does not grow to fit a diagram. The route in is a
strangler fig (Fowler, 2004): checkout moves first because it is where both failures and
revenue concentrate, and the storefront stays in PHP for six months behind a
gateway that decides, per path, which system answers.

The arguments against are real and are accepted rather than argued away. Nobody
at MaltaShop has run Kubernetes, so the design must not need a cluster (§4.1).
Two operations staff cannot carry a platform that needs attention every day, so
operational simplicity outranks elegance at every decision in this report. And
the bill rises from €310 a month to roughly €2,350 (§4.1), which is the price
of the two goals and should be stated as such.

## 1.3 What distributed systems take away, and what this design refuses to add

*Partial failure.* Once a checkout spans four services, payment can be
unreachable while everything else is healthy, and an order is then neither
placed nor refused. Every such half-finished state must be written down
somewhere durable rather than held in a call stack that a restart erases.

*An unreliable network.* A request that timed out may have arrived, and may
have arrived twice. Every operation must therefore be idempotent on the order
identifier, enforced by the database rather than by care.

*Eventual consistency.* MaltaShop must now decide which inconsistencies are
tolerable and for how long. Stock held for an order that will never complete is
not tolerable and is closed within seconds; a loyalty balance that trails an
order by a second is invisible to everyone.

The usual answer to the first of these is a saga (Garcia-Molina and Salem,
1987; Richardson, 2018): a sequence of steps, each with a compensating step,
driven by an orchestrator or by a chain of commands.
This report takes the other road. A compensating command is a message that can
be lost, duplicated, reordered, or sent to a service that has already recovered
on its own, and every one of those cases is a new branch somebody has to write
and test. **This design has no compensating commands and no command messages at
all.** What it has instead is a stated intent, a set of observed facts, and six
services that each close the gap between the two. The rest of the report is an
argument that this is the cheaper thing for fourteen people to own, and §6
shows it running.
