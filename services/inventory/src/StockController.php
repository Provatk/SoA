<?php

declare(strict_types=1);

namespace MaltaShop\Inventory;

use MaltaShop\Action;
use MaltaShop\Controller;
use MaltaShop\Db;
use MaltaShop\Desired;
use MaltaShop\Intent;
use MaltaShop\Observed;
use MaltaShop\Peer;

/**
 * Stock, as a control loop.
 *
 * Read next() and the whole of this service's part in a checkout is there:
 * four lines, no sequence, and no knowledge of payment, loyalty, or of what
 * happens after a hold. Releasing stock for a cancelled order is not a
 * compensation that somebody sends; it is the step that closes the difference
 * between an order the business no longer wants and a hold this service is
 * still carrying. The same line would run if a human cancelled the order from
 * the back office, and no new message type would be needed to make it work.
 */
final class StockController implements Controller
{
    public function __construct(private readonly Db $db)
    {
    }

    public function name(): string
    {
        return 'inventory';
    }

    public function desired(string $orderId): ?Desired
    {
        return Peer::order($orderId);
    }

    public function observed(string $orderId): Observed
    {
        $row = $this->db->one('SELECT state, detail FROM holds WHERE order_id = ?', [$orderId]);
        if ($row === null) {
            return Observed::nothing();
        }

        return new Observed((string) $row['state'], (array) json_decode((string) $row['detail'], true));
    }

    /** Delegates to Inventory\Rules, where the decision lives. */
    public function next(Desired $desired, Observed $observed): ?Action
    {
        return Rules::next($desired, $observed);
    }

    public function apply(string $orderId, Action $action): bool
    {
        return match ($action->name) {
            'HOLD' => $this->hold($orderId, $action->payload['lines']),
            'RELEASE' => $this->release($orderId),
            default => throw new \LogicException('unknown action ' . $action->name),
        };
    }

    /**
     * Claims the order, checks every line, then moves the stock.
     *
     * The insert is the claim: if two passes of the loop arrive together,
     * exactly one inserts a row and the other finds the order already claimed
     * and returns, so the counter cannot move twice for one order however
     * often this runs. The check is done for all lines before any line is
     * moved, under a row lock taken in sku order, so a basket that is short on
     * its third line never leaves the first two held, and two baskets holding
     * the same two products cannot deadlock each other.
     *
     * Running out of stock is an answer, not a failure. It is written down as
     * this service's observed state and the method returns normally; the order
     * service reads it, changes what the business wants, and the rest of the
     * platform follows from there without being told.
     *
     * @param list<array{sku: string, quantity: int}> $lines
     */
    private function hold(string $orderId, array $lines): bool
    {
        return $this->db->transaction(function (Db $db) use ($orderId, $lines): bool {
            $claimed = $db->run(
                "INSERT INTO holds (order_id, state, lines) VALUES (?, 'HELD', ?::jsonb)
                 ON CONFLICT (order_id) DO NOTHING",
                [$orderId, json_encode(array_values($lines))],
            );
            if ($claimed === 0) {
                return false;
            }

            $wanted = [];
            foreach ($lines as $line) {
                $wanted[(string) $line['sku']] = ($wanted[(string) $line['sku']] ?? 0) + (int) $line['quantity'];
            }
            ksort($wanted);

            $placeholders = implode(', ', array_fill(0, count($wanted), '?'));
            $rows = $db->all(
                "SELECT sku, on_hand - held AS free FROM stock
                  WHERE sku IN ($placeholders) ORDER BY sku FOR UPDATE",
                array_keys($wanted),
            );
            $free = [];
            foreach ($rows as $row) {
                $free[(string) $row['sku']] = (int) $row['free'];
            }

            foreach ($wanted as $sku => $quantity) {
                if (($free[$sku] ?? -1) >= $quantity) {
                    continue;
                }
                $db->run(
                    "UPDATE holds SET state = 'INSUFFICIENT', detail = ?::jsonb, updated_at = now()
                      WHERE order_id = ?",
                    [json_encode([
                        'sku' => $sku,
                        'wanted' => $quantity,
                        'available' => max(0, $free[$sku] ?? 0),
                    ]), $orderId],
                );

                return true;
            }

            foreach ($wanted as $sku => $quantity) {
                $db->run('UPDATE stock SET held = held + ? WHERE sku = ?', [$quantity, $sku]);
            }
            $db->run(
                'UPDATE holds SET detail = ?::jsonb, updated_at = now() WHERE order_id = ?',
                [json_encode(['skus' => count($wanted), 'units' => array_sum($wanted)]), $orderId],
            );

            return true;
        });
    }

    private function release(string $orderId): bool
    {
        return $this->db->transaction(function (Db $db) use ($orderId): bool {
            // Winning this update is what gives the right to move the stock
            // back. A second pass finds the row already RELEASED, changes no
            // rows, and returns stock to nobody.
            $won = $db->run(
                "UPDATE holds SET state = 'RELEASED', updated_at = now()
                  WHERE order_id = ? AND state = 'HELD'",
                [$orderId],
            );
            if ($won === 0) {
                return false;
            }

            $row = $db->one('SELECT lines FROM holds WHERE order_id = ?', [$orderId]);
            foreach ((array) json_decode((string) $row['lines'], true) as $line) {
                $db->run(
                    'UPDATE stock SET held = held - ? WHERE sku = ? AND held >= ?',
                    [(int) $line['quantity'], (string) $line['sku'], (int) $line['quantity']],
                );
            }

            return true;
        });
    }
}
