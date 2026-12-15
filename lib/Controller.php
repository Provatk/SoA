<?php

declare(strict_types=1);

namespace MaltaShop;

/**
 * The whole architecture, as an interface.
 *
 * A controller is asked three questions about one order, in this order:
 * what does the business want, what do I actually hold, and what is the one
 * action that makes the second more like the first. It is never told what to
 * do, so there is no command to lose, to duplicate, or to deliver out of
 * order. If it answers null to the third question there is nothing left to do
 * and the order has converged, as far as this service is concerned.
 *
 * Every implementation of next() in this platform is a pure function. It reads
 * no clock, no database and no network: it is given two values and returns a
 * third. That is what makes the loop testable without a platform running, and
 * it is the reason the unit tests in tests/ are worth reading.
 */
interface Controller
{
    /**
     * What the business wants for this order, as last heard from the order
     * service. Null when this service has never heard of the order, which is
     * normal and not an error: a message may not have arrived yet.
     */
    public function desired(string $orderId): ?Desired;

    /** What this service actually holds for the order, right now. */
    public function observed(string $orderId): Observed;

    /**
     * The single step that reduces the difference, or null when there is no
     * difference left. One step, never two: a controller that tried to finish
     * the whole job in one pass would have a half-finished state to recover
     * after a crash, which is the thing this design is built to avoid.
     */
    public function next(Desired $desired, Observed $observed): ?Action;

    /**
     * Performs the action, and says whether it changed anything.
     *
     * Must be safe to call twice with the same action: the loop makes no
     * promise that it has not already run. The return value is how the loop
     * knows whether to come straight back -- true means the world moved and
     * the next difference may already be closable, false means the step was a
     * look that found nothing new, and there is no point asking again until
     * something wakes this service.
     */
    public function apply(string $orderId, Action $action): bool;

    /** The name this service reports its facts under, e.g. "inventory". */
    public function name(): string;
}
