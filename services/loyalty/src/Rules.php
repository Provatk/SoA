<?php

declare(strict_types=1);

namespace MaltaShop\Loyalty;

use MaltaShop\Action;
use MaltaShop\Desired;
use MaltaShop\Intent;
use MaltaShop\Observed;

/**
 * What loyalty does about an order, as a pure function.
 *
 * Note that revoking points is the same shape of decision as awarding them.
 * There is no compensating action in this design because there is no action
 * that needs compensating: there is a difference, and a step that closes it.
 */
final class Rules
{
    /** One point for every five euro spent, rounded down. */
    public const CENTS_PER_POINT = 500;

    public static function points(int $totalCents): int
    {
        return intdiv($totalCents, self::CENTS_PER_POINT);
    }

    public static function next(Desired $desired, Observed $observed): ?Action
    {
        if ($desired->wants(Intent::Cancel)) {
            // Taking points back is the same kind of step as giving them: the
            // difference between what the business wants and what the ledger
            // says. It is not an undo, and nothing sends it.
            return $observed->is('AWARDED') ? new Action('REVOKE') : null;
        }

        if (!$observed->is(Observed::NOTHING)) {
            return null;
        }
        if ($desired->fact('payment') !== 'AUTHORISED') {
            return null;
        }

        return new Action('AWARD', [
            'points' => self::points($desired->totalCents),
            'customer_id' => $desired->customerId,
        ]);
    }
}
