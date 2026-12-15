<?php

declare(strict_types=1);

namespace MaltaShop\Notification;

use MaltaShop\Money;

/**
 * What the customer actually reads.
 *
 * Kept away from the sending so it can be tested as what it is: a function
 * from facts to two strings. The March incident in the case study began in
 * code like this, in the same process as checkout; here it is the one service
 * whose failure is designed to be invisible to a shopper, because the order
 * is already settled by the time a message is composed.
 */
final class Wording
{
    /** @return array{subject: string, body: string} */
    public static function confirmation(string $reference, int $totalCents, int $points): array
    {
        $body = sprintf('Thank you. Your order %s for %s is confirmed.', $reference, Money::euros($totalCents));
        if ($points > 0) {
            $body .= sprintf(' You have earned %d loyalty %s.', $points, $points === 1 ? 'point' : 'points');
        }
        $body .= ' We will e-mail you again when it leaves our warehouse.';

        return ['subject' => sprintf('Your MaltaShop order %s', $reference), 'body' => $body];
    }

    /** @return array{subject: string, body: string} */
    public static function cancellation(string $reference, ?string $reason): array
    {
        $body = $reason === null || trim($reason) === ''
            ? sprintf('We could not complete your order %s.', $reference)
            : sprintf('We could not complete your order %s because %s.', $reference, rtrim(trim($reason), '.'));
        $body .= ' Nothing has been charged, and anything we were holding for you has been released.';

        return ['subject' => sprintf('About your MaltaShop order %s', $reference), 'body' => $body];
    }

    /** The first eight characters of the order id, as the customer sees it. */
    public static function reference(string $orderId): string
    {
        return strtoupper(substr(str_replace('-', '', $orderId), 0, 8));
    }
}
