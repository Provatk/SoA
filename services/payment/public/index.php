<?php

declare(strict_types=1);

require dirname(__DIR__, 3) . '/vendor/autoload.php';

use MaltaShop\Boot;
use MaltaShop\Bus;
use MaltaShop\Http;
use MaltaShop\Loop;
use MaltaShop\Payment\Acquirer;
use MaltaShop\Payment\PaymentController;
use MaltaShop\Router;

$db = Boot::service('payment');
$bus = new Bus();
$controller = new PaymentController($db);
$loop = new Loop($controller, $db, $bus, Boot::topic(), 'payment-loop', Boot::sweepSeconds(), 5, Boot::stuckAfterSeconds());

(new Router())
    ->get('/health', static fn () => Http::send(200, ['status' => 'ok', 'service' => 'payment']))
    ->get('/health/convergence', static fn () => Http::send(200, [
        'service' => 'payment',
        'counts' => $loop->counts(),
        'stuck' => $loop->stuck(),
    ]))
    ->get('/limits', static fn () => Http::send(200, ['ceiling_cents' => Acquirer::CEILING_CENTS]))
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
