<?php

declare(strict_types=1);

namespace MaltaShop\Tests;

use MaltaShop\Intent;
use MaltaShop\Notification\Rules;
use MaltaShop\Notification\Wording;
use MaltaShop\Observed;
use PHPUnit\Framework\TestCase;

final class NotificationRulesTest extends TestCase
{
    public function test_nothing_is_sent_until_the_order_is_done(): void
    {
        $action = Rules::next(
            Fixtures::order(Intent::Fulfil, ['inventory' => 'HELD', 'payment' => 'AUTHORISED']),
            Fixtures::holding(),
        );

        self::assertNull($action);
    }

    public function test_a_confirmation_once_everything_is_in(): void
    {
        $action = Rules::next(Fixtures::order(Intent::Fulfil, Fixtures::allDone()), Fixtures::holding());

        self::assertSame('SEND', $action?->name);
        self::assertSame('CONFIRMATION', $action?->payload['kind']);
        self::assertSame(164, $action?->payload['points']);
    }

    public function test_a_confirmation_is_not_sent_twice(): void
    {
        $action = Rules::next(
            Fixtures::order(Intent::Fulfil, Fixtures::allDone()),
            Fixtures::holding('SENT', ['kinds' => ['CONFIRMATION']]),
        );

        self::assertNull($action);
    }

    public function test_a_cancellation_follows_a_confirmation_when_an_order_is_unwound(): void
    {
        // The defect this test exists for: a confirmed order that support
        // later cancelled left the customer with a confirmation and no word
        // of the cancellation, because the controller could see that a
        // message had been sent and so had nothing left to want.
        $action = Rules::next(
            Fixtures::order(Intent::Cancel, Fixtures::allDone(), 'CONFIRMED', reason: 'the customer changed their mind'),
            Fixtures::holding('SENT', ['kinds' => ['CONFIRMATION']]),
        );

        self::assertSame('CANCELLATION', $action?->payload['kind']);
    }

    public function test_a_cancellation_is_not_sent_twice(): void
    {
        $action = Rules::next(
            Fixtures::order(Intent::Cancel),
            Fixtures::holding('SENT', ['kinds' => ['CONFIRMATION', 'CANCELLATION']]),
        );

        self::assertNull($action);
    }

    public function test_the_confirmation_reads_as_sentences(): void
    {
        $message = Wording::confirmation('0F2B1A84', 82_200, 164);

        self::assertSame('Your MaltaShop order 0F2B1A84', $message['subject']);
        self::assertStringStartsWith('Thank you.', $message['body']);
        self::assertStringContainsString('EUR 822.00', $message['body']);
        self::assertStringContainsString('164 loyalty points', $message['body']);
    }

    public function test_one_point_is_not_pluralised(): void
    {
        self::assertStringContainsString('1 loyalty point.', Wording::confirmation('X', 500, 1)['body']);
    }

    public function test_a_cancellation_reads_as_a_sentence_with_or_without_a_reason(): void
    {
        $with = Wording::cancellation('0F2B1A84', 'the amount is above this cardholder\'s ceiling of EUR 1,200.00');
        $without = Wording::cancellation('0F2B1A84', null);

        self::assertStringContainsString(
            'because the amount is above this cardholder\'s ceiling of EUR 1,200.00.',
            $with['body'],
        );
        self::assertStringContainsString('We could not complete your order 0F2B1A84.', $without['body']);
        foreach ([$with, $without] as $message) {
            self::assertSame(ucfirst($message['body']), $message['body']);
            self::assertStringContainsString('0F2B1A84', $message['body']);
        }
    }
}
