<?php

declare(strict_types=1);

namespace MaltaShop\Inventory;

use MaltaShop\Action;
use MaltaShop\Desired;
use MaltaShop\Intent;
use MaltaShop\Observed;

/**
 * What inventory does about an order, as a pure function.
 *
 * This is the whole of this service's part in a checkout: two questions and
 * at most one answer. It reads no clock, no database and no network, so the
 * tests in tests/InventoryRulesTest.php are a table of inputs and expected
 * answers and need nothing running.
 *
 * Keeping it apart from the controller is not tidiness. It is the claim this
 * design makes -- that the distributed behaviour of the platform is six small
 * pure functions and nothing else -- put where a reviewer can check it.
 */
final class Rules
{
    public static function next(Desired $desired, Observed $observed): ?Action
    {
        if ($desired->wants(Intent::Cancel)) {
            return $observed->is('HELD') ? new Action('RELEASE') : null;
        }

        return $observed->is(Observed::NOTHING)
            ? new Action('HOLD', ['lines' => $desired->lines])
            : null;
    }
}
