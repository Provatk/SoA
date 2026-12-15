<?php

declare(strict_types=1);

namespace MaltaShop\Order;

use MaltaShop\Action;
use MaltaShop\Controller;
use MaltaShop\Db;
use MaltaShop\Desired;
use MaltaShop\Intent;
use MaltaShop\Observed;
use MaltaShop\Peer;

/**
 * The order service's own control loop.
 *
 * Four of the five controllers in this platform act on an order. This one
 * decides what the business wants of it, and it is the only one that may
 * change that. It has three steps:
 *
 *   OBSERVE  go and read what the other five say, and write it down
 *   CANCEL   stop wanting this order, because something refused
 *   SETTLE   agree that the order has reached the state it was wanting
 *
 * OBSERVE is also the platform's backstop. It runs whenever the facts in hand
 * do not yet justify a decision, and every action ends in an announcement, so
 * an order that nobody is talking about any more is still being asked about
 * once per sweep by the one service that knows it is unfinished. That is why
 * no message in this design has to arrive.
 */
final class OrderController implements Controller
{
    public function __construct(private readonly Db $db, private readonly Orders $orders)
    {
    }

    public function name(): string
    {
        return 'order';
    }

    public function desired(string $orderId): ?Desired
    {
        return $this->orders->find($orderId);
    }

    public function observed(string $orderId): Observed
    {
        $row = $this->db->one('SELECT state FROM orders WHERE id = ?', [$orderId]);

        return $row === null ? Observed::nothing() : new Observed((string) $row['state']);
    }

    /** Delegates to Order\Rules, where the decision lives. */
    public function next(Desired $desired, Observed $observed): ?Action
    {
        return Rules::next($desired, $observed);
    }


    public function apply(string $orderId, Action $action): bool
    {
        return match ($action->name) {
            'OBSERVE' => $this->orders->refreshFacts($orderId),
            'CANCEL' => $this->orders->cancel($orderId, (string) $action->payload['reason']),
            'SETTLE' => $this->orders->settle($orderId, (string) $action->payload['state']),
            default => throw new \LogicException('unknown action ' . $action->name),
        };
    }
}
