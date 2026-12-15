<?php

declare(strict_types=1);

require dirname(__DIR__, 3) . '/vendor/autoload.php';

use MaltaShop\Boot;
use MaltaShop\Bus;
use MaltaShop\Http;
use MaltaShop\Loyalty\LoyaltyController;
use MaltaShop\Loyalty\Rules;
use MaltaShop\Loop;
use MaltaShop\Router;

$db = Boot::service('loyalty');
$bus = new Bus();
$controller = new LoyaltyController($db);
$loop = new Loop($controller, $db, $bus, Boot::topic(), 'loyalty-loop', Boot::sweepSeconds(), 5, Boot::stuckAfterSeconds());

(new Router())
    ->get('/health', static fn () => Http::send(200, ['status' => 'ok', 'service' => 'loyalty']))
    ->get('/health/convergence', static fn () => Http::send(200, [
        'service' => 'loyalty',
        'counts' => $loop->counts(),
        'stuck' => $loop->stuck(),
    ]))
    ->get('/points/{customer}', static function (string $customer) use ($db): void {
        $row = $db->one(
            "SELECT coalesce(sum(points), 0) AS points FROM ledger WHERE customer_id = ? AND state = 'AWARDED'",
            [$customer],
        );
        Http::send(200, [
            'customer_id' => $customer,
            'points' => (int) $row['points'],
            'cents_per_point' => Rules::CENTS_PER_POINT,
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
