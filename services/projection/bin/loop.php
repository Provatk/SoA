<?php

declare(strict_types=1);

/**
 * projection's control loop.
 *
 * This process and the HTTP server next to it run the same code and read the
 * same tables. On Cloud Run this is a job woken every thirty seconds by Cloud
 * Scheduler, next to a push subscription that calls POST /reconcile the
 * moment something changes; in docker-compose.yml it is a second container
 * that pulls and sweeps in one process. Nothing in projection knows which.
 */

require dirname(__DIR__, 3) . '/vendor/autoload.php';

use MaltaShop\Boot;
use MaltaShop\Bus;
use MaltaShop\Log;
use MaltaShop\Loop;
use MaltaShop\Projection\ProjectionController;

$db = Boot::service('projection', connectNow: true);
$controller = new ProjectionController($db);
$loop = new Loop(
    $controller,
    $db,
    new Bus(),
    Boot::topic(),
    'projection-loop',
    Boot::sweepSeconds(),
    5,
    Boot::stuckAfterSeconds(),
);

Log::info('loop.booting', ['service' => 'projection']);
$loop->run();
