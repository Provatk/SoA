<?php

declare(strict_types=1);

namespace MaltaShop\Projection;

use MaltaShop\Action;
use MaltaShop\Controller;
use MaltaShop\Db;
use MaltaShop\Desired;
use MaltaShop\Observed;
use MaltaShop\Peer;

/**
 * The read model, as a control loop.
 *
 * The recommendation feature in the case study needs browsing and order events
 * in near real time, and must never slow down or break checkout. Here it
 * cannot: this service reads the order service like any other controller,
 * writes its own table, and is read by the data team over a cursor. Nothing on
 * the write path reads this table, and nothing in checkout waits for it. The
 * model can be down for a day and the only consequence is that this table is
 * a day behind, which the loop then closes without anybody replaying anything.
 */
final class ProjectionController implements Controller
{
    public function __construct(private readonly Db $db)
    {
    }

    public function name(): string
    {
        return 'projection';
    }

    public function desired(string $orderId): ?Desired
    {
        return Peer::order($orderId);
    }

    public function observed(string $orderId): Observed
    {
        $row = $this->db->one('SELECT state, version FROM order_facts WHERE order_id = ?', [$orderId]);
        if ($row === null) {
            return Observed::nothing();
        }

        return new Observed((string) $row['state'], ['version' => (int) $row['version']]);
    }

    /** Delegates to Projection\Rules, where the decision lives. */
    public function next(Desired $desired, Observed $observed): ?Action
    {
        return Rules::next($desired, $observed);
    }

    public function apply(string $orderId, Action $action): bool
    {
        $desired = Peer::order($orderId);
        if ($desired === null) {
            throw new \RuntimeException('order service did not answer');
        }

        return 0 < $this->db->run(
            'INSERT INTO order_facts (order_id, customer_id, state, version, total_cents, points, lines, reason, settled_at)
             VALUES (?, ?, ?, ?, ?, ?, ?::jsonb, ?, now())
             ON CONFLICT (order_id) DO UPDATE SET
                 state = EXCLUDED.state,
                 version = EXCLUDED.version,
                 points = EXCLUDED.points,
                 reason = EXCLUDED.reason,
                 updated_at = now()
               WHERE order_facts.version < EXCLUDED.version OR order_facts.state <> EXCLUDED.state',
            [
                $orderId,
                $desired->customerId,
                $desired->state,
                $desired->version,
                $desired->totalCents,
                (int) ($desired->factDetail('loyalty')['points'] ?? 0),
                json_encode($desired->lines),
                $desired->reason,
            ],
        );
    }
}
