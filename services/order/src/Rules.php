<?php

declare(strict_types=1);

namespace MaltaShop\Order;

use MaltaShop\Action;
use MaltaShop\Desired;
use MaltaShop\Intent;
use MaltaShop\Observed;

/**
 * The settlement rules, as a pure function.
 *
 * Read downwards and this is the entire checkout: what makes an order
 * confirmed, what makes it cancelled, and that in every other case the right
 * thing to do is look again. There is no step counter, no next-step field and
 * nothing that has to happen in an order, so there is no state for a crash to
 * leave half finished.
 */
final class Rules
{
    public static function next(Desired $desired, Observed $observed): ?Action
    {
        if ($desired->wants(Intent::Fulfil)) {
            if ($observed->is('CONFIRMED')) {
                return null;
            }
            if ($desired->fact('inventory') === 'INSUFFICIENT') {
                $detail = $desired->factDetail('inventory');
                return new Action('CANCEL', ['reason' => sprintf(
                    'we have only %d of %s left',
                    (int) ($detail['available'] ?? 0),
                    (string) ($detail['sku'] ?? 'an item in your basket'),
                )]);
            }
            if ($desired->fact('payment') === 'DECLINED') {
                return new Action('CANCEL', [
                    'reason' => (string) ($desired->factDetail('payment')['reason'] ?? 'the payment was declined'),
                ]);
            }
            if (
                $desired->fact('inventory') === 'HELD'
                && $desired->fact('payment') === 'AUTHORISED'
                && $desired->fact('loyalty') === 'AWARDED'
                && self::told($desired, 'CONFIRMATION')
            ) {
                return new Action('SETTLE', ['state' => 'CONFIRMED']);
            }

            return new Action('OBSERVE');
        }

        if ($observed->is('CANCELLED')) {
            return null;
        }

        $unwound = in_array($desired->fact('inventory'), ['RELEASED', 'INSUFFICIENT', Observed::NOTHING], true)
            && in_array($desired->fact('payment'), ['VOIDED', 'DECLINED', Observed::NOTHING], true)
            && in_array($desired->fact('loyalty'), ['REVOKED', Observed::NOTHING], true)
            && self::told($desired, 'CANCELLATION');

        return $unwound ? new Action('SETTLE', ['state' => 'CANCELLED']) : new Action('OBSERVE');
    }

    /** Whether the customer has been sent this kind of message yet. */
    private static function told(Desired $desired, string $kind): bool
    {
        return in_array($kind, (array) ($desired->factDetail('notification')['kinds'] ?? []), true);
    }
}
