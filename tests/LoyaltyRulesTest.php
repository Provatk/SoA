<?php

declare(strict_types=1);

namespace MaltaShop\Tests;

use MaltaShop\Intent;
use MaltaShop\Loyalty\Rules;
use MaltaShop\Observed;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LoyaltyRulesTest extends TestCase
{
    public static function cases(): array
    {
        return [
            'wanted, payment not in yet' => [Intent::Fulfil, [], Observed::NOTHING, null],
            'wanted, payment authorised' => [Intent::Fulfil, ['payment' => 'AUTHORISED'], Observed::NOTHING, 'AWARD'],
            'wanted, payment refused' => [Intent::Fulfil, ['payment' => 'DECLINED'], Observed::NOTHING, null],
            'wanted, already awarded' => [Intent::Fulfil, ['payment' => 'AUTHORISED'], 'AWARDED', null],
            'cancelled, points were given' => [Intent::Cancel, [], 'AWARDED', 'REVOKE'],
            'cancelled, points already taken back' => [Intent::Cancel, [], 'REVOKED', null],
            'cancelled, never awarded' => [Intent::Cancel, [], Observed::NOTHING, null],
        ];
    }

    #[DataProvider('cases')]
    public function test_what_loyalty_does(Intent $intent, array $facts, string $observed, ?string $expected): void
    {
        $action = Rules::next(Fixtures::order($intent, $facts), Fixtures::holding($observed));

        self::assertSame($expected, $action?->name);
    }

    /** @return array<string, array{int, int}> */
    public static function amounts(): array
    {
        return [
            'the test basket' => [82_200, 164],
            'exactly five euro' => [500, 1],
            'four ninety-nine' => [499, 0],
            'rounding is always down' => [999, 1],
            'a large order' => [120_000, 240],
        ];
    }

    #[DataProvider('amounts')]
    public function test_one_point_for_every_five_euro(int $cents, int $points): void
    {
        self::assertSame($points, Rules::points($cents));
    }
}
