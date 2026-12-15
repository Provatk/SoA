<?php

declare(strict_types=1);

namespace MaltaShop;

/**
 * What one service holds for one order.
 *
 * `state` is that service's own vocabulary -- HELD, AUTHORISED, SENT -- and
 * means nothing to any other service. `detail` carries whatever the service
 * wants a human to see when the order is inspected. Nothing here is shared
 * except by being published as a fact.
 */
final class Observed
{
    public function __construct(
        public readonly string $state,
        public readonly array $detail = [],
        public readonly int $attempts = 0,
    ) {
    }

    /** The state every service reports before it has done anything at all. */
    public const NOTHING = 'NONE';

    public static function nothing(): self
    {
        return new self(self::NOTHING);
    }

    public function is(string ...$states): bool
    {
        return in_array($this->state, $states, true);
    }
}
