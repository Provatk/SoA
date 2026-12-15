<?php

declare(strict_types=1);

namespace MaltaShop;

/**
 * Money is an integer number of cents, everywhere, and is formatted once.
 *
 * The monolith stores prices as DECIMAL and the PHP that reads them works in
 * floats, which is survivable in one process and is not survivable across six
 * when half of them round differently. Cents in, cents out, formatted only
 * when a human will read it.
 */
final class Money
{
    public static function euros(int $cents): string
    {
        return sprintf('EUR %s', number_format($cents / 100, 2, '.', ','));
    }
}
