<?php

declare(strict_types=1);

namespace MaltaShop\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The claim the whole design rests on, tested.
 *
 * A saga has to be right about order: step three follows step two, and the
 * compensations run backwards. This design makes no promise about order at
 * all, so the thing worth proving is that it does not need one. Each test
 * below runs the five controllers' real decisions in a different sequence,
 * repeats steps that have already been taken, and asserts that every run
 * finishes in the same place and then stops changing anything.
 */
final class ConvergenceTest extends TestCase
{
    /** Runs until nothing changes, and returns how many passes it took. */
    private function settle(World $world, array $services, int $limit = 400): int
    {
        for ($pass = 0; $pass < $limit; $pass++) {
            $changed = false;
            foreach ($services as $service) {
                $changed = $world->step($service) || $changed;
            }
            if (!$changed) {
                return $pass;
            }
        }
        self::fail('the platform never came to rest');
    }

    public function test_a_good_basket_settles_as_confirmed(): void
    {
        $world = World::goodBasket();
        $this->settle($world, ['order', 'inventory', 'payment', 'loyalty', 'notification']);

        self::assertSame('CONFIRMED', $world->state);
        self::assertSame('HELD', $world->held['inventory']->state);
        self::assertSame('AUTHORISED', $world->held['payment']->state);
        self::assertSame(164, $world->held['loyalty']->detail['points']);
        self::assertSame(['CONFIRMATION'], $world->held['notification']->detail['kinds']);
    }

    public function test_a_refused_card_settles_as_cancelled_with_nothing_held(): void
    {
        $world = World::basketOverTheCeiling();
        $this->settle($world, ['order', 'inventory', 'payment', 'loyalty', 'notification']);

        self::assertSame('CANCELLED', $world->state);
        self::assertSame('RELEASED', $world->held['inventory']->state);
        self::assertSame('DECLINED', $world->held['payment']->state);
        self::assertSame('NONE', $world->held['loyalty']->state);
        self::assertSame(['CANCELLATION'], $world->held['notification']->detail['kinds']);
        self::assertStringContainsString('ceiling', (string) $world->reason);
    }

    public function test_an_empty_shelf_settles_as_cancelled_without_touching_the_card(): void
    {
        $world = World::basketBiggerThanTheShelf();
        $this->settle($world, ['order', 'inventory', 'payment', 'loyalty', 'notification']);

        self::assertSame('CANCELLED', $world->state);
        self::assertSame('INSUFFICIENT', $world->held['inventory']->state);
        self::assertSame('NONE', $world->held['payment']->state);
        self::assertSame('we have only 14 of MIR-ARCH-90 left', $world->reason);
    }

    /** @return array<string, array{int}> */
    public static function seeds(): array
    {
        return array_combine(
            array_map(static fn (int $n): string => "interleaving $n", range(1, 24)),
            array_map(static fn (int $n): array => [$n], range(1, 24)),
        );
    }

    /**
     * The property that matters: the order the controllers run in does not
     * change where they end up.
     */
    #[DataProvider('seeds')]
    public function test_any_order_of_work_reaches_the_same_place(int $seed): void
    {
        $expected = World::goodBasket();
        $this->settle($expected, ['order', 'inventory', 'payment', 'loyalty', 'notification']);

        $services = ['order', 'inventory', 'payment', 'loyalty', 'notification'];
        mt_srand($seed);
        shuffle($services);

        $shuffled = World::goodBasket();
        $this->settle($shuffled, $services);

        self::assertSame($expected->snapshot(), $shuffled->snapshot());
    }

    /**
     * The other property that matters: a step taken twice is a step taken
     * once. This is what lets the platform live with a broker that delivers
     * at least once and with a loop that may be woken by a message it has
     * already acted on.
     */
    #[DataProvider('seeds')]
    public function test_repeating_every_step_changes_nothing(int $seed): void
    {
        $once = World::goodBasket();
        $this->settle($once, ['order', 'inventory', 'payment', 'loyalty', 'notification']);

        $services = ['order', 'inventory', 'payment', 'loyalty', 'notification'];
        mt_srand($seed);
        shuffle($services);
        $twice = World::goodBasket();
        $this->settle($twice, [...$services, ...$services, ...$services]);

        self::assertSame($once->snapshot(), $twice->snapshot());
    }

    public function test_an_order_already_confirmed_comes_apart_when_the_business_stops_wanting_it(): void
    {
        $world = World::goodBasket();
        $this->settle($world, ['order', 'inventory', 'payment', 'loyalty', 'notification']);
        self::assertSame('CONFIRMED', $world->state);
        $shelfWhenHeld = $world->snapshot()['shelf'];

        // One column changes. Nothing is sent, and no service is named.
        $world->intent = \MaltaShop\Intent::Cancel;
        $world->reason = 'the customer changed their mind';
        $world->version++;

        $this->settle($world, ['order', 'inventory', 'payment', 'loyalty', 'notification']);

        self::assertSame('CANCELLED', $world->state);
        self::assertSame('RELEASED', $world->held['inventory']->state);
        self::assertSame('VOIDED', $world->held['payment']->state);
        self::assertSame('REVOKED', $world->held['loyalty']->state);
        self::assertSame(['CONFIRMATION', 'CANCELLATION'], $world->held['notification']->detail['kinds']);
        self::assertNotSame($shelfWhenHeld, $world->snapshot()['shelf']);
    }

    public function test_the_whole_checkout_is_nine_steps_or_fewer(): void
    {
        // Not a performance claim. It is a guard on the shape of the design:
        // if a change makes a good basket take noticeably more steps, some
        // controller has started waiting for something it should be reading.
        $world = World::goodBasket();
        $this->settle($world, ['order', 'inventory', 'payment', 'loyalty', 'notification']);

        self::assertLessThanOrEqual(9, count($world->log), implode(', ', $world->log));
    }
}
