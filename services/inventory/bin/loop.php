<?php

declare(strict_types=1);

/**
 * inventory's control loop.
 *
 * This process and the HTTP server next to it run the same code and read the
 * same tables. On Cloud Run this is a job woken every thirty seconds by Cloud
 * Scheduler, next to a push subscription that calls POST /reconcile the
 * moment something changes; in docker-compose.yml it is a second container
 * that pulls and sweeps in one process. Nothing in inventory knows which.
 */

require dirname(__DIR__, 3) . '/vendor/autoload.php';

use MaltaShop\Boot;
use MaltaShop\Bus;
use MaltaShop\Log;
use MaltaShop\Loop;
use MaltaShop\Inventory\StockController;

$db = Boot::service('inventory', connectNow: true);
$controller = new StockController($db);
$loop = new Loop(
    $controller,
    $db,
    new Bus(),
    Boot::topic(),
    'inventory-loop',
    Boot::sweepSeconds(),
    5,
    Boot::stuckAfterSeconds(),
);

Log::info('loop.booting', ['service' => 'inventory']);
$loop->run();
