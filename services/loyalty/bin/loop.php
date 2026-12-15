<?php

declare(strict_types=1);

/**
 * loyalty's control loop.
 *
 * This process and the HTTP server next to it run the same code and read the
 * same tables. On Cloud Run this is a job woken every thirty seconds by Cloud
 * Scheduler, next to a push subscription that calls POST /reconcile the
 * moment something changes; in docker-compose.yml it is a second container
 * that pulls and sweeps in one process. Nothing in loyalty knows which.
 */

require dirname(__DIR__, 3) . '/vendor/autoload.php';

use MaltaShop\Boot;
use MaltaShop\Bus;
use MaltaShop\Log;
use MaltaShop\Loop;
use MaltaShop\Loyalty\LoyaltyController;

$db = Boot::service('loyalty', connectNow: true);
$controller = new LoyaltyController($db);
$loop = new Loop(
    $controller,
    $db,
    new Bus(),
    Boot::topic(),
    'loyalty-loop',
    Boot::sweepSeconds(),
    5,
    Boot::stuckAfterSeconds(),
);

Log::info('loop.booting', ['service' => 'loyalty']);
$loop->run();
