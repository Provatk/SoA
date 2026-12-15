<?php

declare(strict_types=1);

namespace MaltaShop\Tests;

use MaltaShop\Intent;
use MaltaShop\Observed;
use MaltaShop\Order\Rules;
use PHPUnit\Framework\TestCase;

final class OrderRulesTest extends TestCase
{
    public function test_an_order_nobody_has_reported_on_is_looked_at(): void
    {
        $action = Rules::next(Fixtures::order(), Fixtures::holding('PENDING'));

        self::assertSame('OBSERVE', $action?->name);
    }

    public function test_an_order_everybody_has_finished_is_settled(): void
    {
        $action = Rules::next(Fixtures::order(Intent::Fulfil, Fixtures::allDone()), Fixtures::holding('PENDING'));

        self::assertSame('SETTLE', $action?->name);
        self::assertSame('CONFIRMED', $action?->payload['state']);
    }

    public function test_an_order_is_not_settled_before_the_customer_is_told(): void
    {
        $facts = Fixtures::allDone();
        unset($facts['notification']);

        self::assertSame('OBSERVE', Rules::next(Fixtures::order(Intent::Fulfil, $facts), Fixtures::holding('PENDING'))?->name);
    }

    public function test_a_refused_card_stops_the_business_wanting_the_order(): void
    {
        $action = Rules::next(
            Fixtures::order(Intent::Fulfil, [
                'inventory' => 'HELD',
                'payment' => ['DECLINED', ['reason' => 'the card issuer refused this cardholder']],
            ]),
            Fixtures::holding('PENDING'),
        );

        self::assertSame('CANCEL', $action?->name);
        self::assertSame('the card issuer refused this cardholder', $action?->payload['reason']);
    }

    public function test_an_empty_shelf_stops_it_too_and_says_what_is_left(): void
    {
        $action = Rules::next(
            Fixtures::order(Intent::Fulfil, [
                'inventory' => ['INSUFFICIENT', ['sku' => 'MIR-ARCH-90', 'wanted' => 40, 'available' => 14]],
            ]),
            Fixtures::holding('PENDING'),
        );

        self::assertSame('CANCEL', $action?->name);
        self::assertSame('we have only 14 of MIR-ARCH-90 left', $action?->payload['reason']);
    }

    public function test_a_confirmed_order_is_left_alone(): void
    {
        self::assertNull(Rules::next(Fixtures::order(Intent::Fulfil, Fixtures::allDone(), 'CONFIRMED'), Fixtures::holding('CONFIRMED')));
    }

    public function test_a_cancelled_order_is_settled_only_once_everything_is_back(): void
    {
        $partly = Fixtures::order(Intent::Cancel, [
            'inventory' => 'HELD',
            'payment' => 'VOIDED',
            'loyalty' => 'REVOKED',
            'notification' => ['SENT', ['kinds' => ['CANCELLATION']]],
        ]);
        $fully = Fixtures::order(Intent::Cancel, [
            'inventory' => 'RELEASED',
            'payment' => 'VOIDED',
            'loyalty' => 'REVOKED',
            'notification' => ['SENT', ['kinds' => ['CANCELLATION']]],
        ]);

        self::assertSame('OBSERVE', Rules::next($partly, Fixtures::holding('PENDING'))?->name);
        self::assertSame('CANCELLED', Rules::next($fully, Fixtures::holding('PENDING'))?->payload['state']);
    }

    public function test_an_order_that_was_already_confirmed_can_still_be_taken_apart(): void
    {
        $fully = Fixtures::order(Intent::Cancel, [
            'inventory' => 'RELEASED',
            'payment' => 'VOIDED',
            'loyalty' => 'REVOKED',
            'notification' => ['SENT', ['kinds' => ['CONFIRMATION', 'CANCELLATION']]],
        ], 'CONFIRMED');

        self::assertSame('CANCELLED', Rules::next($fully, Fixtures::holding('CONFIRMED'))?->payload['state']);
    }

    public function test_the_order_service_names_no_other_service_in_its_rules(): void
    {
        // It reads facts by key, which is how a service can be added to a
        // checkout without this file changing: a new controller reports a new
        // fact, and the settlement rule for it is the only edit.
        $source = file_get_contents(__DIR__ . '/../services/order/src/Rules.php');

        self::assertStringNotContainsString('http', (string) $source);
        self::assertStringNotContainsString('Peer::', (string) $source);
    }
}
