<?php

declare(strict_types=1);

namespace MaltaShop\Order;

use MaltaShop\Db;
use MaltaShop\Desired;
use MaltaShop\Http;
use MaltaShop\Ids;
use MaltaShop\Log;
use MaltaShop\Observed;
use MaltaShop\Peer;

/**
 * The writes the order service is allowed to make, and nothing else.
 *
 * Two of them come from outside -- a shopper places an order, and support
 * cancels one -- and three come from the controller. They are together in one
 * class so that the list of ways the desired state of an order can change is
 * eight lines long and can be read in one go.
 */
final class Orders
{
    public function __construct(private readonly Db $db)
    {
    }

    /**
     * Records what the shopper asked for. This is the only write on the
     * checkout path a customer waits for.
     *
     * Prices are read from the catalogue rather than taken from the request,
     * because a total the client can choose is a total the client will choose.
     * That read is the one synchronous dependency in placing an order, and it
     * is a read: if inventory is unreachable the order is refused outright,
     * which is better than accepting one at a price nobody can confirm.
     *
     * @param list<array{sku: string, quantity: int}> $requested
     * @return array{order: Desired, created: bool}
     */
    public function place(string $customerId, array $requested, string $idempotencyKey): array
    {
        $catalogue = $this->catalogue();
        $lines = [];
        $total = 0;
        foreach ($requested as $line) {
            $sku = (string) ($line['sku'] ?? '');
            $quantity = (int) ($line['quantity'] ?? 0);
            if ($quantity < 1) {
                throw new Refused(sprintf('quantity for %s must be at least one', $sku));
            }
            if (!isset($catalogue[$sku])) {
                throw new Refused(sprintf('%s is not a product we sell', $sku));
            }
            $unit = (int) $catalogue[$sku]['unit_cents'];
            $lines[] = ['sku' => $sku, 'quantity' => $quantity, 'unit_cents' => $unit];
            $total += $unit * $quantity;
        }
        if ($lines === []) {
            throw new Refused('an order needs at least one line');
        }

        $id = Ids::uuid();
        $inserted = $this->db->run(
            'INSERT INTO orders (id, customer_id, lines, total_cents, idempotency_key)
             VALUES (?, ?, ?::jsonb, ?, ?)
             ON CONFLICT (idempotency_key) DO NOTHING',
            [$id, $customerId, json_encode($lines), $total, $idempotencyKey],
        );

        if ($inserted === 0) {
            // Somebody has already placed this basket. Returning their order
            // is the whole of this platform's duplicate handling: there is no
            // deduplication table and no window, because the constraint is
            // the answer and it has no expiry.
            $row = $this->db->one('SELECT id FROM orders WHERE idempotency_key = ?', [$idempotencyKey]);
            $existing = $this->find((string) $row['id']);

            return ['order' => $existing, 'created' => false];
        }

        Log::info('order.placed', [
            'order_id' => $id,
            'total_cents' => $total,
            'lines' => count($lines),
        ]);

        return ['order' => $this->find($id), 'created' => true];
    }

    /** The order as this service sees it: what is wanted, and what is so. */
    public function find(string $orderId): ?Desired
    {
        $row = $this->db->one(
            'SELECT id, customer_id, lines, total_cents, intent, version, state, reason
               FROM orders WHERE id = ?',
            [$orderId],
        );
        if ($row === null) {
            return null;
        }

        $facts = [];
        foreach ($this->db->all('SELECT service, state, detail FROM order_facts WHERE order_id = ?', [$orderId]) as $fact) {
            $facts[(string) $fact['service']] = [
                'state' => (string) $fact['state'],
                'detail' => (array) json_decode((string) $fact['detail'], true),
            ];
        }

        return Desired::fromArray([
            'order_id' => $row['id'],
            'customer_id' => $row['customer_id'],
            'lines' => $row['lines'],
            'total_cents' => $row['total_cents'],
            'intent' => $row['intent'],
            'version' => $row['version'],
            'state' => $row['state'],
            'reason' => $row['reason'],
            'facts' => $facts,
        ]);
    }

    /**
     * Asks all five services what they hold, and writes down the answers.
     *
     * A service that does not answer leaves its last answer in place rather
     * than being recorded as having nothing, because "I could not reach you"
     * and "you have nothing" are different facts and only one of them is true.
     *
     * Returns whether any answer was different from the one already held.
     * That is what tells the loop whether to come straight back and decide
     * something, or to stop and wait to be woken: looking is only worth
     * repeating when looking changed something.
     */
    public function refreshFacts(string $orderId): bool
    {
        $changed = false;
        foreach (Peer::SERVICES as $service) {
            $fact = Peer::fact($service, $orderId);
            if ($fact['state'] === Observed::NOTHING && $fact['detail'] === []) {
                $known = $this->db->one(
                    'SELECT state FROM order_facts WHERE order_id = ? AND service = ?',
                    [$orderId, $service],
                );
                if ($known !== null && $known['state'] !== Observed::NOTHING) {
                    continue;
                }
            }
            $changed = 0 < $this->db->run(
                'INSERT INTO order_facts (order_id, service, state, detail) VALUES (?, ?, ?, ?::jsonb)
                 ON CONFLICT (order_id, service) DO UPDATE
                    SET state = EXCLUDED.state, detail = EXCLUDED.detail, seen_at = now()
                  WHERE order_facts.state IS DISTINCT FROM EXCLUDED.state
                     OR order_facts.detail IS DISTINCT FROM EXCLUDED.detail',
                [$orderId, $service, $fact['state'], json_encode($fact['detail'])],
            ) || $changed;
        }

        return $changed;
    }

    /**
     * Stops wanting the order.
     *
     * This is the only write that turns a checkout around, and it changes one
     * column. No compensation is sent and no service is named: the other five
     * controllers find out by reading, and each decides for itself what
     * cancelling means for the state it holds.
     */
    public function cancel(string $orderId, string $reason): bool
    {
        $changed = $this->db->run(
            "UPDATE orders SET intent = 'CANCEL', version = version + 1, reason = ?, updated_at = now()
              WHERE id = ? AND intent = 'FULFIL'",
            [$reason, $orderId],
        );
        if ($changed === 1) {
            Log::info('order.cancelled', ['order_id' => $orderId, 'reason' => $reason]);
        }

        return $changed === 1;
    }

    public function settle(string $orderId, string $state): bool
    {
        // Not "where state is PENDING". An order confirmed on Tuesday and
        // cancelled on Wednesday has to be able to leave a settled state, and
        // the only guard that belongs here is against writing a state it is
        // already in, which would announce a change that did not happen.
        $changed = $this->db->run(
            'UPDATE orders SET state = ?, updated_at = now() WHERE id = ? AND state IS DISTINCT FROM ?',
            [$state, $orderId, $state],
        );
        if ($changed === 1) {
            Log::info('order.settled', ['order_id' => $orderId, 'state' => $state]);
        }

        return $changed === 1;
    }

    /**
     * Every order that is not where the business wants it yet.
     *
     * @return list<string>
     */
    public function unsettled(int $limit = 500): array
    {
        $rows = $this->db->all(
            "SELECT id FROM orders
              WHERE (intent = 'FULFIL' AND state <> 'CONFIRMED')
                 OR (intent = 'CANCEL' AND state <> 'CANCELLED')
              ORDER BY created_at LIMIT ?::int",
            [$limit],
        );

        return array_map(static fn (array $row): string => (string) $row['id'], $rows);
    }

    /** @return array<string, array{sku: string, description: string, unit_cents: int}> */
    public function catalogue(): array
    {
        $body = Http::get(Peer::url('inventory') . '/catalogue');
        if ($body === null || !isset($body['products'])) {
            throw new Unavailable('the catalogue is not answering');
        }
        $catalogue = [];
        foreach ($body['products'] as $product) {
            $catalogue[(string) $product['sku']] = $product;
        }

        return $catalogue;
    }

    public function recent(int $limit = 20): array
    {
        return $this->db->all(
            // Aliased, because the detail endpoint calls this column order_id
            // and a resource that names its own key two ways is a resource
            // every caller has to special-case.
            'SELECT id AS order_id, customer_id, state, intent, total_cents, created_at
               FROM orders ORDER BY created_at DESC LIMIT ?::int',
            [$limit],
        );
    }
}

/** The request was wrong. 422, and the shopper is told what to change. */
final class Refused extends \RuntimeException
{
}

/** Something this service depends on is not answering. 503, and try again. */
final class Unavailable extends \RuntimeException
{
}
