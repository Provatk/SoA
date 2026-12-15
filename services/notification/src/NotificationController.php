<?php

declare(strict_types=1);

namespace MaltaShop\Notification;

use MaltaShop\Action;
use MaltaShop\Controller;
use MaltaShop\Db;
use MaltaShop\Desired;
use MaltaShop\Intent;
use MaltaShop\Observed;
use MaltaShop\Peer;

/**
 * Telling the customer, as a control loop.
 *
 * This controller reads four facts and sends at most one message. It is the
 * only place in the platform that knows both outcomes exist, and it is the
 * answer to the defect that this design's first version shipped with: a
 * declined order was cancelled correctly everywhere and the customer was
 * never told, because every controller correctly had nothing left to do.
 * Convergence is only as complete as the states you remember to want.
 */
final class NotificationController implements Controller
{
    public function __construct(private readonly Db $db)
    {
    }

    public function name(): string
    {
        return 'notification';
    }

    public function desired(string $orderId): ?Desired
    {
        return Peer::order($orderId);
    }

    public function observed(string $orderId): Observed
    {
        $rows = $this->db->all(
            'SELECT kind, subject FROM messages WHERE order_id = ? ORDER BY sent_at',
            [$orderId],
        );
        if ($rows === []) {
            return Observed::nothing();
        }

        return new Observed('SENT', [
            'kinds' => array_map(static fn (array $row): string => (string) $row['kind'], $rows),
            'subject' => (string) $rows[count($rows) - 1]['subject'],
        ]);
    }

    /** Delegates to Notification\Rules, where the decision lives. */
    public function next(Desired $desired, Observed $observed): ?Action
    {
        return Rules::next($desired, $observed);
    }

    public function apply(string $orderId, Action $action): bool
    {
        $reference = Wording::reference($orderId);
        $message = $action->payload['kind'] === 'CONFIRMATION'
            ? Wording::confirmation($reference, (int) $action->payload['total_cents'], (int) $action->payload['points'])
            : Wording::cancellation($reference, $action->payload['reason'] ?? null);

        // One row per order, so the customer is told once however many times
        // this runs. The provider call in production goes behind the same
        // insert, with the order id as its idempotency key.
        return 0 < $this->db->run(
            'INSERT INTO messages (order_id, kind, subject, body) VALUES (?, ?, ?, ?)
             ON CONFLICT (order_id, kind) DO NOTHING',
            [$orderId, (string) $action->payload['kind'], $message['subject'], $message['body']],
        );
    }
}
