<?php

declare(strict_types=1);

namespace MaltaShop;

/** What one pass of the loop did, for the log and for the tests. */
enum Outcome: string
{
    /** Nothing left to do: observed state already matches desired. */
    case Converged = 'CONVERGED';
    /** One step taken, and it changed something. Ask again at once. */
    case Acted = 'ACTED';
    /**
     * A step ran and changed nothing: the controller looked and learned
     * nothing new. There is no point asking again until something wakes it.
     */
    case Waiting = 'WAITING';
    /** Never heard of this order. Normal before the first message arrives. */
    case Unknown = 'UNKNOWN';
    /** The step failed. The loop will be back, and the attempt is counted. */
    case Failed = 'FAILED';
    /** Too many failed attempts: parked for a human, and the loop stops. */
    case Parked = 'PARKED';
}
