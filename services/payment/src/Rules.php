<?php

declare(strict_types=1);

namespace MaltaShop\Payment;

use MaltaShop\Action;
use MaltaShop\Desired;
use MaltaShop\Intent;
use MaltaShop\Observed;

/**
 * What payment does about an order, as a pure function.
 *
 * The condition on inventory below is the only ordering in the whole
 * checkout. Nothing sequences these two services: payment simply declines to
 * decide until it can see that the goods are held.
 */
final class Rules
{
    public static function next(Desired $desired, Observed $observed): ?Action
    {
        if ($desired->wants(Intent::Cancel)) {
            return $observed->is('AUTHORISED') ? new Action('VOID') : null;
        }

        if (!$observed->is(Observed::NOTHING)) {
            return null;
        }

        // The whole of the ordering between inventory and payment.
        if ($desired->fact('inventory') !== 'HELD') {
            return null;
        }

        return new Action('AUTHORISE', [
            'amount_cents' => $desired->totalCents,
            'customer_id' => $desired->customerId,
        ]);
    }
}
