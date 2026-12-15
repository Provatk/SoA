# 2. Scalable System Design

## 2.1 Eight services, and the six a checkout concerns

Services are drawn around things the business owns, not around nouns in the
code: bounded contexts rather than layers (Evans, 2003; Newman, 2021). Each owns its data outright: one PostgreSQL cluster, one schema per
service, one login role per service, and a grant that makes reading another
service's tables fail rather than merely discouraged (§3.2).

Table: The eight services, the capability each owns, and where its data lives.

| Service | Responsibility | Data owned | Store |
| --- | --- | --- | --- |
| Catalogue | Products, prices, media | Product records | Postgres `catalogue`, CDN for media |
| Order | What the customer wants, and what everyone reports | Orders, intents, facts | Postgres `order_svc` |
| Inventory | Stock levels and holds | Stock, holds | Postgres `inventory_svc` |
| Payment | Authorisations and voids | Authorisations, acquirer references | Postgres `payment_svc` |
| Loyalty | Points | Ledger | Postgres `loyalty_svc` |
| Notification | What the customer has been told | Messages sent | Postgres `notification_svc` |
| Projection | The read path out of checkout | Append-only order facts | Postgres `projection_svc` |
| Identity | Customers, consent, partner tokens | Customers, scopes | Postgres `identity` |

![**Figure 1** Target architecture. Every line between services is a read. The one broadcast carries an order identifier and nothing else.](diagrams/out/platform.png)

The AI recommendation feature sits off the read path and touches checkout
nowhere. Projection keeps an append-only table of settled orders, and the data
team's model pulls `GET /events?after=<seq>` on its own schedule, with its own
cursor. A slow model cannot slow a checkout, because nothing on the write path
waits for the model or for projection.

## 2.2 The pattern this version turns on: desired state, observed state, one step

The pattern is the control loop, borrowed from Kubernetes controllers and
stated by Burns (2018) as reconciliation towards a declared state. Every one
of the six services implements the same interface, and nothing else:

```php
interface Controller {
    public function desired(string $orderId): ?Desired;   // what is wanted
    public function observed(string $orderId): Observed;  // what I hold
    public function next(Desired $d, Observed $o): ?Action;  // the single step
    public function apply(string $orderId, Action $a): bool; // take it
}
```

![**Figure 2** The loop every service runs, and the whole of what each one decides.](diagrams/out/loop.png)

`next()` is a pure function. It reads no clock, no database and no network, so
all eleven rules in the platform are ordinary unit tests. A pass takes at most
one step and stops. A crash between two passes costs nothing, because no
progress is held in memory: what exists is a difference between two rows, and
the difference is still there when the service comes back.

Four further patterns earn their place. **A database per service**, enforced by
grant. **An API gateway**, because thirty retail partners and two storefront
clients should meet one TLS endpoint and one token format. **The strangler
fig**, because the storefront stays in PHP while checkout moves. And
**idempotency through unique constraints** (Kleppmann, 2017): a repeated checkout is one order
because `(customer_id, idempotency_key)` is unique, not because a framework
deduplicates.

## 2.3 Nothing is compensated, because nothing was commanded

The ordering a checkout needs still exists, but it is expressed as a condition
rather than as a sequence. Payment's entire rule for waiting is that it does
not act while `inventory` is not `HELD`. It is not waiting for a message from
inventory; it is reading a fact and finding it absent, which is the same answer
whether inventory is slow, restarting, or has not started yet.

![**Figure 3** Two orders on one clock: the one that completes, and the one cancelled after it had already completed.](diagrams/out/twoorders.png)

Cancellation is where this differs most from a saga. Support sets `intent` to
`CANCEL` on one row. No service is told anything. On their next pass inventory
sees a cancelled order against stock it is still holding and releases it;
payment sees an authorisation against a cancelled order and voids it; loyalty
revokes; notification notices it has sent a confirmation but no cancellation
and sends one. Each of those is the *same rule* that fulfils the order, read in
the other direction — not a second code path written to undo the first.

![**Figure 4** The cancellation above, taken from a running platform. The four controllers act within three milliseconds of each other because none is waiting for the others.](evidence/screenshots/04_cancel_late.png)

What MaltaShop gives up is the illusion that a checkout is one transaction,
which it stopped being the moment it spanned four services (Helland, 2007).
The remaining cost is honest and is stated here rather than buried. The platform is
busier at rest: six loops read their own open work on a timer, which is
measured in §4.2. An order is converged rather than completed, so there is a
window — about a second in the prototype — in which the shopper has an order
number and inventory has not yet moved. And "what is happening to this order"
is answered by reading six rows rather than one. In exchange, there is no
orchestrator to be a single point of logic, no compensating message to be lost,
and no state machine that has to enumerate the order in which things failed.
