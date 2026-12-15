<?php

declare(strict_types=1);

namespace MaltaShop\Payment;

use MaltaShop\Money;

/**
 * The card acquirer, as this prototype can honestly represent it.
 *
 * Card details never reach MaltaShop: the storefront sends them to the
 * acquirer and MaltaShop receives a token, so the only thing this service
 * holds is a reference to somebody else's decision. That is a requirement
 * rather than a design choice, and it is also why this is the one place in
 * the platform where a synchronous call to an outside party is unavoidable.
 *
 * The rules below stand in for the real thing and are deterministic so that
 * the smoke suite can rely on them: anything over the ceiling is declined,
 * and a cardholder reference beginning MT-Z is refused outright.
 */
final class Acquirer
{
    public const CEILING_CENTS = 120_000;

    /** @return array{outcome: string, reference: ?string, reason: ?string} */
    public static function authorise(string $orderId, string $customerId, int $amountCents): array
    {
        if (str_starts_with($customerId, 'MT-Z-')) {
            return [
                'outcome' => 'DECLINED',
                'reference' => null,
                'reason' => 'the card issuer refused this cardholder',
            ];
        }
        if ($amountCents > self::CEILING_CENTS) {
            return [
                'outcome' => 'DECLINED',
                'reference' => null,
                'reason' => sprintf(
                    'the amount is above this cardholder\'s ceiling of %s',
                    Money::euros(self::CEILING_CENTS),
                ),
            ];
        }

        return [
            'outcome' => 'AUTHORISED',
            'reference' => 'ACQ-' . strtoupper(substr(str_replace('-', '', $orderId), 0, 10)),
            'reason' => null,
        ];
    }
}
