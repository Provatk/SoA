<?php

declare(strict_types=1);

namespace MaltaShop\Projection;

use MaltaShop\Action;
use MaltaShop\Desired;
use MaltaShop\Intent;
use MaltaShop\Observed;

/**
 * What the read model does about an order, as a pure function.
 */
final class Rules
{
    public static function next(Desired $desired, Observed $observed): ?Action
    {
        // Only settled orders are projected. A basket half way through
        // checkout is not a fact about a customer yet, and publishing one
        // would teach the model that people buy things they did not buy.
        if ($desired->state === 'PENDING') {
            return null;
        }

        $current = $observed->is(Observed::NOTHING)
            ? false
            : (int) ($observed->detail['version'] ?? 0) >= $desired->version && $observed->state === $desired->state;

        return $current ? null : new Action('PROJECT');
    }
}
