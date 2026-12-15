<?php

declare(strict_types=1);

namespace MaltaShop\Loyalty;

use MaltaShop\Action;
use MaltaShop\Controller;
use MaltaShop\Db;
use MaltaShop\Desired;
use MaltaShop\Intent;
use MaltaShop\Observed;
use MaltaShop\Peer;

/**
 * Points, as a control loop.
 *
 * Loyalty is the service a reviewer should look at when asking what this
 * design costs to change. Adding it to checkout meant adding this file and a
 * schema; it meant no change to the order service, which does not name it, and
 * no change to payment, which does not know it exists. What makes that work is
 * that loyalty decides for itself when its turn is: it awards points when it
 * can see an authorised payment, and nobody tells it to.
 */
final class LoyaltyController implements Controller
{
    public function __construct(private readonly Db $db)
    {
    }

    public function name(): string
    {
        return 'loyalty';
    }

    public function desired(string $orderId): ?Desired
    {
        return Peer::order($orderId);
    }

    public function observed(string $orderId): Observed
    {
        $row = $this->db->one('SELECT state, points, customer_id FROM ledger WHERE order_id = ?', [$orderId]);
        if ($row === null) {
            return Observed::nothing();
        }

        return new Observed((string) $row['state'], [
            'points' => (int) $row['points'],
            'customer_id' => (string) $row['customer_id'],
        ]);
    }

    /** Delegates to Loyalty\Rules, where the decision lives. */
    public function next(Desired $desired, Observed $observed): ?Action
    {
        return Rules::next($desired, $observed);
    }

    public function apply(string $orderId, Action $action): bool
    {
        return 0 < match ($action->name) {
            'AWARD' => $this->db->run(
                'INSERT INTO ledger (order_id, customer_id, points, state)
                 VALUES (?, ?, ?, \'AWARDED\') ON CONFLICT (order_id) DO NOTHING',
                [$orderId, (string) $action->payload['customer_id'], (int) $action->payload['points']],
            ),
            'REVOKE' => $this->db->run(
                "UPDATE ledger SET state = 'REVOKED', points = 0, updated_at = now()
                  WHERE order_id = ? AND state = 'AWARDED'",
                [$orderId],
            ),
            default => throw new \LogicException('unknown action ' . $action->name),
        };
    }
}
