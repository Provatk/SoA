<?php

declare(strict_types=1);

require dirname(__DIR__, 3) . '/vendor/autoload.php';

use MaltaShop\Boot;
use MaltaShop\Bus;
use MaltaShop\Http;
use MaltaShop\Loop;
use MaltaShop\Notification\NotificationController;
use MaltaShop\Router;

$db = Boot::service('notification');
$bus = new Bus();
$controller = new NotificationController($db);
$loop = new Loop($controller, $db, $bus, Boot::topic(), 'notification-loop', Boot::sweepSeconds(), 5, Boot::stuckAfterSeconds());

(new Router())
    ->get('/health', static fn () => Http::send(200, ['status' => 'ok', 'service' => 'notification']))
    ->get('/health/convergence', static fn () => Http::send(200, [
        'service' => 'notification',
        'counts' => $loop->counts(),
        'stuck' => $loop->stuck(),
    ]))
    ->get('/messages/{id}', static function (string $id) use ($db): void {
        $rows = $db->all(
            'SELECT order_id, kind, channel, subject, body, sent_at FROM messages WHERE order_id = ? ORDER BY sent_at',
            [$id],
        );
        if ($rows === []) {
            Http::fail(404, 'nothing has been sent for this order', ['order_id' => $id]);
        }
        Http::send(200, ['order_id' => $id, 'messages' => $rows]);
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
