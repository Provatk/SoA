<?php

declare(strict_types=1);

namespace MaltaShop;

/**
 * One step a controller has decided to take.
 *
 * The name is the service's own, and the payload is whatever it needs to
 * carry out the step. An action is never sent anywhere: it is computed and
 * then performed by the same process that computed it, which is why it is a
 * local value and not a message type.
 */
final class Action
{
    public function __construct(
        public readonly string $name,
        public readonly array $payload = [],
    ) {
    }
}
