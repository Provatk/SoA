<?php

declare(strict_types=1);

/**
 * The read path, and the only endpoint outside the checkout team's control.
 *
 * GET /events is what the recommendation model calls: give me what happened
 * after sequence n. The cursor belongs to the reader, so a model that has been
 * down for a day asks for a day's worth and nothing has to be replayed into
 * it, and a model that is rewritten starts again from zero without anybody in
 * checkout being told.
 */

require dirname(__DIR__, 3) . '/vendor/autoload.php';

use MaltaShop\Boot;
use MaltaShop\Bus;
use MaltaShop\Http;
use MaltaShop\Loop;
use MaltaShop\Projection\ProjectionController;
use MaltaShop\Router;

$db = Boot::service('projection');
$bus = new Bus();
$controller = new ProjectionController($db);
$loop = new Loop($controller, $db, $bus, Boot::topic(), 'projection-loop', Boot::sweepSeconds(), 5, Boot::stuckAfterSeconds());

(new Router())
    ->get('/health', static fn () => Http::send(200, ['status' => 'ok', 'service' => 'projection']))
    ->get('/health/convergence', static fn () => Http::send(200, [
        'service' => 'projection',
        'counts' => $loop->counts(),
        'stuck' => $loop->stuck(),
    ]))
    ->get('/events', static function () use ($db): void {
        $after = (int) ($_GET['after'] ?? 0);
        $limit = max(1, min(200, (int) ($_GET['limit'] ?? 50)));
        $rows = $db->all(
            'SELECT seq, order_id, customer_id, state, total_cents, points, lines, reason, settled_at
               FROM order_facts WHERE seq > ? ORDER BY seq LIMIT ?::int',
            [$after, $limit],
        );
        foreach ($rows as $index => $row) {
            $rows[$index]['seq'] = (int) $row['seq'];
            $rows[$index]['lines'] = json_decode((string) $row['lines'], true);
        }
        Http::send(200, [
            'after' => $after,
            'count' => count($rows),
            'next' => $rows === [] ? $after : (int) $rows[count($rows) - 1]['seq'],
            'events' => $rows,
        ]);
    })
    ->get('/orders/{id}', static function (string $id) use ($controller): void {
        $observed = $controller->observed($id);
        Http::send(200, ['order_id' => $id, 'state' => $observed->state, 'detail' => $observed->detail]);
    })
    ->post('/reconcile', static function () use ($loop): void {
        $orderId = (string) (Http::body()['order_id'] ?? '');
        if ($orderId === '') {
            Http::fail(400, 'order_id is required');
        }
        Http::send(200, ['order_id' => $orderId, 'outcome' => $loop->reconcile($orderId)->value]);
    })
    ->dispatch();
