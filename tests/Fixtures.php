<?php

declare(strict_types=1);

namespace MaltaShop\Tests;

use MaltaShop\Desired;
use MaltaShop\Intent;
use MaltaShop\Observed;

/**
 * Two builders, so that a test reads as the case it is about.
 *
 * Every test below is some version of "when the business wants this and the
 * world looks like that, what does the controller do". Building those two
 * values is the only setup any of them need, because nothing in a rules class
 * reads anything else.
 */
final class Fixtures
{
    public const ORDER = '0f2b1a84-6c3d-4e52-9b17-5a0c8d4e7f31';
    public const CUSTOMER = 'MT-H-9120';

    /** @param array<string, string|array{0: string, 1: array}> $facts */
    public static function order(
        Intent $intent = Intent::Fulfil,
        array $facts = [],
        string $state = 'PENDING',
        int $totalCents = 82_200,
        ?string $reason = null,
        int $version = 1,
    ): Desired {
        $shaped = [];
        foreach ($facts as $service => $fact) {
            $shaped[$service] = is_array($fact)
                ? ['state' => $fact[0], 'detail' => $fact[1]]
                : ['state' => $fact, 'detail' => []];
        }

        return new Desired(
            self::ORDER,
            $intent,
            $version,
            self::CUSTOMER,
            [
                ['sku' => 'ARM-VELVET', 'quantity' => 1, 'unit_cents' => 52_400],
                ['sku' => 'RUG-WOOL-200', 'quantity' => 1, 'unit_cents' => 23_900],
                ['sku' => 'CUSH-LINEN', 'quantity' => 2, 'unit_cents' => 2_950],
            ],
            $totalCents,
            $reason,
            $shaped,
            $state,
        );
    }

    public static function holding(string $state = Observed::NOTHING, array $detail = []): Observed
    {
        return new Observed($state, $detail);
    }

    /** The facts of an order that went all the way through. */
    public static function allDone(): array
    {
        return [
            'inventory' => 'HELD',
            'payment' => ['AUTHORISED', ['reference' => 'ACQ-0F2B1A846C']],
            'loyalty' => ['AWARDED', ['points' => 164]],
            'notification' => ['SENT', ['kinds' => ['CONFIRMATION']]],
        ];
    }
}
