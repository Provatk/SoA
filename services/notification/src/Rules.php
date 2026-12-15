<?php

declare(strict_types=1);

namespace MaltaShop\Notification;

use MaltaShop\Action;
use MaltaShop\Desired;
use MaltaShop\Intent;
use MaltaShop\Observed;

/**
 * What the customer is told, and when, as a pure function.
 */
final class Rules
{
    public static function next(Desired $desired, Observed $observed): ?Action
    {
        $sent = (array) ($observed->detail['kinds'] ?? []);

        if ($desired->wants(Intent::Cancel)) {
            // A cancellation may follow a confirmation. An order that was
            // confirmed on Tuesday and cancelled on Wednesday needs both
            // messages, and the second one is this controller closing the
            // same kind of gap as the first.
            return in_array('CANCELLATION', $sent, true)
                ? null
                : new Action('SEND', ['kind' => 'CANCELLATION', 'reason' => $desired->reason]);
        }

        if (in_array('CONFIRMATION', $sent, true)) {
            return null;
        }

        $done = $desired->fact('inventory') === 'HELD'
            && $desired->fact('payment') === 'AUTHORISED'
            && $desired->fact('loyalty') === 'AWARDED';

        return $done
            ? new Action('SEND', [
                'kind' => 'CONFIRMATION',
                'points' => (int) ($desired->factDetail('loyalty')['points'] ?? 0),
                'total_cents' => $desired->totalCents,
            ])
            : null;
    }
}
