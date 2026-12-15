<?php

declare(strict_types=1);

namespace MaltaShop;

/**
 * What the business wants for an order.
 *
 * There are two intents and no others. Every outcome a customer can see --
 * confirmed, cancelled, out of stock, card declined -- is one of these two
 * intents plus whatever the services have managed to do about it so far.
 */
enum Intent: string
{
    case Fulfil = 'FULFIL';
    case Cancel = 'CANCEL';
}
