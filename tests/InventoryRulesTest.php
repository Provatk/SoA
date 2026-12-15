<?php

declare(strict_types=1);

namespace MaltaShop\Tests;

use MaltaShop\Action;
use MaltaShop\Intent;
use MaltaShop\Inventory\Rules;
use MaltaShop\Observed;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class InventoryRulesTest extends TestCase
{
    /** @return array<string, array{Intent, string, ?string}> */
    public static function cases(): array
    {
        return [
            'wanted, holding nothing yet' => [Intent::Fulfil, Observed::NOTHING, 'HOLD'],
            'wanted, already holding it' => [Intent::Fulfil, 'HELD', null],
            'wanted, but the shelf was short' => [Intent::Fulfil, 'INSUFFICIENT', null],
            'no longer wanted, still holding' => [Intent::Cancel, 'HELD', 'RELEASE'],
            'no longer wanted, already let go' => [Intent::Cancel, 'RELEASED', null],
            'no longer wanted, never held' => [Intent::Cancel, Observed::NOTHING, null],
            'no longer wanted, was short anyway' => [Intent::Cancel, 'INSUFFICIENT', null],
        ];
    }

    #[DataProvider('cases')]
    public function test_what_inventory_does(Intent $intent, string $observed, ?string $expected): void
    {
        $action = Rules::next(Fixtures::order($intent), Fixtures::holding($observed));

        self::assertSame($expected, $action?->name);
    }

    public function test_a_hold_is_asked_for_with_the_lines_to_hold(): void
    {
        $action = Rules::next(Fixtures::order(), Fixtures::holding());

        self::assertInstanceOf(Action::class, $action);
        self::assertCount(3, $action->payload['lines']);
        self::assertSame('ARM-VELVET', $action->payload['lines'][0]['sku']);
    }

    public function test_inventory_never_looks_at_payment(): void
    {
        // Whatever payment is doing, this service's answer is the same. The
        // point is not that the test passes; it is that there is no way to
        // write a version of inventory that depends on payment without
        // changing its rules, where a reviewer would see it.
        $without = Rules::next(Fixtures::order(), Fixtures::holding());
        $with = Rules::next(Fixtures::order(Intent::Fulfil, ['payment' => 'DECLINED']), Fixtures::holding());

        self::assertSame($without?->name, $with?->name);
    }
}
