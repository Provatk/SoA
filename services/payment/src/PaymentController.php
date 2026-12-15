<?php

declare(strict_types=1);

namespace MaltaShop\Payment;

use MaltaShop\Action;
use MaltaShop\Controller;
use MaltaShop\Db;
use MaltaShop\Desired;
use MaltaShop\Intent;
use MaltaShop\Observed;
use MaltaShop\Peer;

/**
 * Money, as a control loop.
 *
 * This controller is the one that shows why reading state beats receiving
 * instructions. It will not authorise until it can see that inventory is
 * holding the goods -- not because something told it to wait, but because
 * "inventory is holding this order" is part of what it reads before it
 * decides. Nobody sequenced the two services. They are ordered by a condition
 * written in one place, four lines below, and that condition is the only
 * ordering in the whole checkout.
 */
final class PaymentController implements Controller
{
    public function __construct(private readonly Db $db)
    {
    }

    public function name(): string
    {
        return 'payment';
    }

    public function desired(string $orderId): ?Desired
    {
        return Peer::order($orderId);
    }

    public function observed(string $orderId): Observed
    {
        $row = $this->db->one(
            'SELECT state, reference, reason, amount_cents FROM authorisations WHERE order_id = ?',
            [$orderId],
        );
        if ($row === null) {
            return Observed::nothing();
        }

        return new Observed((string) $row['state'], array_filter([
            'reference' => $row['reference'],
            'reason' => $row['reason'],
            'amount_cents' => (int) $row['amount_cents'],
        ], static fn ($value): bool => $value !== null));
    }

    /** Delegates to Payment\Rules, where the decision lives. */
    public function next(Desired $desired, Observed $observed): ?Action
    {
        return Rules::next($desired, $observed);
    }

    public function apply(string $orderId, Action $action): bool
    {
        return match ($action->name) {
            'AUTHORISE' => $this->authorise($orderId, $action->payload),
            'VOID' => $this->void($orderId),
            default => throw new \LogicException('unknown action ' . $action->name),
        };
    }

    /**
     * Asks the acquirer, then writes down the answer.
     *
     * The insert carries ON CONFLICT DO NOTHING, so a second pass that has
     * already been authorised cannot produce a second authorisation. The
     * acquirer call itself is made with the order id as its idempotency key in
     * production, which is the part this prototype stands in for.
     */
    private function authorise(string $orderId, array $payload): bool
    {
        $answer = Acquirer::authorise($orderId, (string) $payload['customer_id'], (int) $payload['amount_cents']);

        return 0 < $this->db->run(
            'INSERT INTO authorisations (order_id, state, amount_cents, reference, reason)
             VALUES (?, ?, ?, ?, ?)
             ON CONFLICT (order_id) DO NOTHING',
            [
                $orderId,
                $answer['outcome'],
                (int) $payload['amount_cents'],
                $answer['reference'],
                $answer['reason'],
            ],
        );
    }

    private function void(string $orderId): bool
    {
        return 0 < $this->db->run(
            "UPDATE authorisations SET state = 'VOIDED', updated_at = now()
              WHERE order_id = ? AND state = 'AUTHORISED'",
            [$orderId],
        );
    }
}
