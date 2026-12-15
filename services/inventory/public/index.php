<?php

declare(strict_types=1);

/**
 * Inventory's HTTP surface: the catalogue, the stock, and this service's own
 * view of one order. Every route is a read except /reconcile, which is the
 * endpoint a Pub/Sub push subscription calls to say an order may have
 * changed. No route here takes an instruction from another service.
 */

require dirname(__DIR__, 3) . '/vendor/autoload.php';

use MaltaShop\Boot;
use MaltaShop\Bus;
use MaltaShop\Http;
use MaltaShop\Inventory\StockController;
use MaltaShop\Loop;
use MaltaShop\Router;

$db = Boot::service('inventory');
$bus = new Bus();
$controller = new StockController($db);
$loop = new Loop($controller, $db, $bus, Boot::topic(), 'inventory-loop', Boot::sweepSeconds(), 5, Boot::stuckAfterSeconds());

(new Router())
    ->get('/health', static fn () => Http::send(200, ['status' => 'ok', 'service' => 'inventory']))
    ->get('/health/convergence', static fn () => Http::send(200, [
        'service' => 'inventory',
        'counts' => $loop->counts(),
        'stuck' => $loop->stuck(),
    ]))
    ->get('/catalogue', static function () use ($db): void {
        Http::send(200, ['products' => $db->all(
            'SELECT sku, description, unit_cents FROM stock ORDER BY sku',
        )]);
    })
    ->get('/stock', static function () use ($db): void {
        Http::send(200, ['stock' => $db->all(
            'SELECT sku, on_hand, held, on_hand - held AS free FROM stock ORDER BY sku',
        )]);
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
