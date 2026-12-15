# ADR 1: A checkout converges; it is not a sequence

Status: accepted, March 2026. Supersedes nothing; this is the first decision.

## Context

A checkout at MaltaShop touches four services. The monolith does it in one
database transaction, which is why it cannot be split and why a fault in the
e-mail code took the shop down for fifty minutes in March. Splitting it means
choosing how four services agree on one outcome when any of them can be slow,
unreachable, or restarted half way through.

The usual answer is a saga: an ordered sequence of steps, each with a
compensating step, run forwards until something refuses and then backwards.
It is well understood, it is what Richardson (2018) documents, and it was the
first design we costed.

## Decision

Each service runs a control loop. The loop reads what the business wants for an
order and what that service is holding for it, and takes at most one step to
close the difference. No service is sent an instruction by another, ever.

Cancelling an order is one column changing in the order service. Nothing is
sent. The stock comes back because inventory notices it is holding goods for
an order nobody wants; the authorisation is voided because payment notices the
same thing; the points go back for the same reason.

## Why, over a saga

A saga has to be right about order, and the places it can be wrong are the
expensive ones. The compensation for step three must run after the one for
step four, the log of where a saga had got to must survive the crash that
interrupted it, and every new step added to checkout is a change to the thing
that holds the sequence.

A loop has no sequence to be wrong about. The ordering we actually need --
money is not taken for goods we are not holding -- is one line in payment's
rules, and it is a condition rather than a schedule. There is no saga log,
because there is no progress to remember; a controller that is restarted
mid-step reads the world and decides again, and the step it was half way
through either happened or did not.

The second reason is the team. Fourteen people, none of whom has run a
distributed system, can be asked to write a function from two values to one
action. Asking them to reason about the correct reverse order of
compensations under partial failure is asking for the defect we are trying to
leave behind.

## What it costs, and we accept

**Convergence is not immediate.** An order is briefly in a state where the
money is authorised and the points are not. We publish a convergence objective
alongside availability -- 99.99% of orders consistent within five minutes --
rather than pretend the window is not there.

**It costs queries.** Six loops sweeping every five seconds is a fixed cost
that does not fall when the shop is quiet. Measured on the idle platform at
8.2 transactions a second against Postgres, with no orders in flight at all.
That was 23.7 before the connection in each HTTP entry point was made lazy,
which is a finding this design would not have produced if the sweep had not
made idle cost worth measuring in the first place.

**A loop can spin.** A controller that keeps reporting that something changed
would run for ever. Every order carries an attempt count and is parked after
five failures, which is this design's only dead-letter queue.

**Something must hold the desired state.** That is the order service, and
every controller reads it. If it is down, nothing converges -- nothing is lost
either, but nothing progresses. It is the one service that gets two instances
and the tightest alert, and this is a real single point of failure that a
choreographed saga would not have.
