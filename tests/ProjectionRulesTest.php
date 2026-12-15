<?php

declare(strict_types=1);

namespace MaltaShop\Tests;

use MaltaShop\Intent;
use MaltaShop\Observed;
use MaltaShop\Projection\Rules;
use PHPUnit\Framework\TestCase;

final class ProjectionRulesTest extends TestCase
{
    public function test_a_basket_half_way_through_checkout_is_not_a_fact_about_a_customer(): void
    {
        self::assertNull(Rules::next(Fixtures::order(state: 'PENDING'), Fixtures::holding()));
    }

    public function test_a_settled_order_is_projected(): void
    {
        $action = Rules::next(Fixtures::order(Intent::Fulfil, Fixtures::allDone(), 'CONFIRMED'), Fixtures::holding());

        self::assertSame('PROJECT', $action?->name);
    }

    public function test_an_order_already_projected_at_this_version_is_left_alone(): void
    {
        $action = Rules::next(
            Fixtures::order(Intent::Fulfil, Fixtures::allDone(), 'CONFIRMED'),
            Fixtures::holding('CONFIRMED', ['version' => 1]),
        );

        self::assertNull($action);
    }

    public function test_an_order_that_changed_after_it_was_projected_is_projected_again(): void
    {
        $action = Rules::next(
            Fixtures::order(Intent::Cancel, Fixtures::allDone(), 'CANCELLED', version: 2),
            Fixtures::holding('CONFIRMED', ['version' => 1]),
        );

        self::assertSame('PROJECT', $action?->name);
    }
}
