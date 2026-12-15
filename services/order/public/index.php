<?php

declare(strict_types=1);

/**
 * The order service's HTTP surface.
 *
 * Seven routes. Two are written by people -- placing an order and cancelling
 * one -- and the rest are reads, including the one that every other service
 * in the platform calls: GET /orders/{id}, which hands back what the business
 * wants and what everybody has reported, in one object.
 */

require dirname(__DIR__, 3) . '/vendor/autoload.php';

use MaltaShop\Boot;
use MaltaShop\Bus;
use MaltaShop\Http;
use MaltaShop\Log;
use MaltaShop\Loop;
use MaltaShop\Order\OrderController;
use MaltaShop\Order\Orders;
use MaltaShop\Order\Refused;
use MaltaShop\Order\Unavailable;
use MaltaShop\Router;

$db = Boot::service('order');
$orders = new Orders($db);
$bus = new Bus();
$controller = new OrderController($db, $orders);
$loop = new Loop(
    $controller,
    $db,
    $bus,
    Boot::topic(),
    'order-loop',
    Boot::sweepSeconds(),
    5,
    Boot::stuckAfterSeconds(),
    $orders->unsettled(...),
);

(new Router())
    ->get('/health', static fn () => Http::send(200, ['status' => 'ok', 'service' => 'order']))
    ->get('/health/convergence', static fn () => Http::send(200, [
        'service' => 'order',
        'counts' => $loop->counts(),
        'stuck' => $loop->stuck(),
    ]))
    ->post('/orders', static function () use ($orders, $loop): void {
        $key = $_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? '';
        if (!is_string($key) || trim($key) === '') {
            Http::fail(400, 'an Idempotency-Key header is required');
        }
        $body = Http::body();
        try {
            $result = $orders->place(
                (string) ($body['customer_id'] ?? ''),
                (array) ($body['lines'] ?? []),
                trim($key),
            );
        } catch (Refused $refused) {
            Http::fail(422, $refused->getMessage());
        } catch (Unavailable $unavailable) {
            Http::fail(503, $unavailable->getMessage());
        }

        // Nothing is done here but recording what the customer wants. The
        // controllers take it from there, and the first of them is woken by
        // this announcement a few milliseconds from now.
        // Open it here rather than wait to be told about it. This is what
        // makes the sweep a real backstop: if the announcement below never
        // leaves the building, this service still knows it has an unfinished
        // order, and every other service finds it on the unsettled list.
        $loop->enqueue($result['order']->orderId);

        Http::send($result['created'] ? 201 : 200, $result['order']->toArray());
    })
    ->get('/orders', static fn () => Http::send(200, ['orders' => $orders->recent()]))
    ->get('/orders/unsettled', static fn () => Http::send(200, ['order_ids' => $orders->unsettled()]))
    ->get('/orders/{id}', static function (string $id) use ($orders): void {
        $order = $orders->find($id);
        if ($order === null) {
            Http::fail(404, 'no such order', ['order_id' => $id]);
        }
        Http::send(200, $order->toArray());
    })
    ->post('/orders/{id}/cancel', static function (string $id) use ($orders, $loop): void {
        if ($orders->find($id) === null) {
            Http::fail(404, 'no such order', ['order_id' => $id]);
        }
        $reason = (string) (Http::body()['reason'] ?? 'the order was cancelled by support');
        $orders->cancel($id, $reason);
        $loop->enqueue($id);
        Http::send(202, ['order_id' => $id, 'intent' => 'CANCEL', 'reason' => $reason]);
    })
    ->post('/reconcile', static function () use ($loop): void {
        // What a Pub/Sub push subscription calls in production. It is the same
        // single pass the loop takes, so a message that arrives twice costs
        // one extra read and nothing else.
        $orderId = (string) (Http::body()['order_id'] ?? '');
        if ($orderId === '') {
            Http::fail(400, 'order_id is required');
        }
        Http::send(200, ['order_id' => $orderId, 'outcome' => $loop->reconcile($orderId)->value]);
    })
    ->dispatch();
