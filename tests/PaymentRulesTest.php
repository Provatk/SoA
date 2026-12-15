<?php

declare(strict_types=1);

namespace MaltaShop\Tests;

use MaltaShop\Intent;
use MaltaShop\Observed;
use MaltaShop\Payment\Acquirer;
use MaltaShop\Payment\Rules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PaymentRulesTest extends TestCase
{
    /** @return array<string, array{Intent, array<string, string>, string, ?string}> */
    public static function cases(): array
    {
        return [
            'wanted, but the goods are not held yet' => [Intent::Fulfil, [], Observed::NOTHING, null],
            'wanted, and the goods are held' => [Intent::Fulfil, ['inventory' => 'HELD'], Observed::NOTHING, 'AUTHORISE'],
            'wanted, and the shelf was short' => [Intent::Fulfil, ['inventory' => 'INSUFFICIENT'], Observed::NOTHING, null],
            'wanted, already authorised' => [Intent::Fulfil, ['inventory' => 'HELD'], 'AUTHORISED', null],
            'wanted, already refused' => [Intent::Fulfil, ['inventory' => 'HELD'], 'DECLINED', null],
            'cancelled, money was taken' => [Intent::Cancel, [], 'AUTHORISED', 'VOID'],
            'cancelled, money was refused' => [Intent::Cancel, [], 'DECLINED', null],
            'cancelled, nothing was ever asked' => [Intent::Cancel, [], Observed::NOTHING, null],
        ];
    }

    #[DataProvider('cases')]
    public function test_what_payment_does(Intent $intent, array $facts, string $observed, ?string $expected): void
    {
        $action = Rules::next(Fixtures::order($intent, $facts), Fixtures::holding($observed));

        self::assertSame($expected, $action?->name);
    }

    public function test_the_only_ordering_in_the_checkout_is_this_one_line(): void
    {
        // Payment waits for inventory. Nothing sequences them: this is the
        // whole of it, and if this assertion is deleted the services become
        // independent rather than broken.
        $notYet = Rules::next(Fixtures::order(Intent::Fulfil, ['inventory' => Observed::NOTHING]), Fixtures::holding());
        $now = Rules::next(Fixtures::order(Intent::Fulfil, ['inventory' => 'HELD']), Fixtures::holding());

        self::assertNull($notYet);
        self::assertSame('AUTHORISE', $now?->name);
    }

    public function test_the_amount_authorised_is_the_order_total(): void
    {
        $action = Rules::next(Fixtures::order(Intent::Fulfil, ['inventory' => 'HELD']), Fixtures::holding());

        self::assertSame(82_200, $action?->payload['amount_cents']);
        self::assertSame(Fixtures::CUSTOMER, $action?->payload['customer_id']);
    }

    public function test_the_acquirer_refuses_above_the_ceiling(): void
    {
        $answer = Acquirer::authorise(Fixtures::ORDER, Fixtures::CUSTOMER, Acquirer::CEILING_CENTS + 1);

        self::assertSame('DECLINED', $answer['outcome']);
        self::assertStringContainsString('EUR 1,200.00', (string) $answer['reason']);
    }

    public function test_the_acquirer_accepts_at_the_ceiling(): void
    {
        $answer = Acquirer::authorise(Fixtures::ORDER, Fixtures::CUSTOMER, Acquirer::CEILING_CENTS);

        self::assertSame('AUTHORISED', $answer['outcome']);
        self::assertNotNull($answer['reference']);
    }
}
