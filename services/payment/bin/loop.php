<?php

declare(strict_types=1);

/**
 * payment's control loop.
 *
 * This process and the HTTP server next to it run the same code and read the
 * same tables. On Cloud Run this is a job woken every thirty seconds by Cloud
 * Scheduler, next to a push subscription that calls POST /reconcile the
 * moment something changes; in docker-compose.yml it is a second container
 * that pulls and sweeps in one process. Nothing in payment knows which.
 */

require dirname(__DIR__, 3) . '/vendor/autoload.php';

use MaltaShop\Boot;
use MaltaShop\Bus;
use MaltaShop\Log;
use MaltaShop\Loop;
use MaltaShop\Payment\PaymentController;

$db = Boot::service('payment', connectNow: true);
$controller = new PaymentController($db);
$loop = new Loop(
    $controller,
    $db,
    new Bus(),
    Boot::topic(),
    'payment-loop',
    Boot::sweepSeconds(),
    5,
    Boot::stuckAfterSeconds(),
);

Log::info('loop.booting', ['service' => 'payment']);
$loop->run();
