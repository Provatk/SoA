<?php

declare(strict_types=1);

namespace MaltaShop;

/**
 * The control loop every service runs, and the only scheduler in the platform.
 *
 * It has two ways of being woken and they do the same thing:
 *
 *   - a message says an order may have changed, so look at that order now;
 *   - the sweep timer fires, so look at every order still open here.
 *
 * Neither path carries an instruction. Both end in the same call to
 * reconcile(), which reads the two states and takes at most one step. That is
 * why losing a message costs latency and not correctness, and it is why the
 * platform has no dead-letter queue, no compensating transaction and no saga
 * log: there is no sequence to lose your place in.
 *
 * The loop is level-triggered, in the sense Hightower, Burns and Beda (2017)
 * use for Kubernetes controllers: it acts on the state it finds, not on the
 * event that woke it. An edge -- the message -- is only an optimisation.
 */
final class Loop
{
    public function __construct(
        private readonly Controller $controller,
        private readonly Db $db,
        private readonly Bus $bus,
        private readonly string $topic,
        private readonly string $subscription,
        private readonly int $sweepSeconds = 5,
        private readonly int $maxAttempts = 5,
        private readonly int $stuckAfterSeconds = 120,
        /**
         * Where to find work this service has not heard of yet. The order
         * service passes its own table; everybody else asks the order
         * service. Nothing else differs between the six loops.
         *
         * @var null|callable(): list<string>
         */
        private $outstanding = null,
    ) {
        $this->outstanding ??= Peer::unsettled(...);
    }

    /**
     * One pass over one order: read desired, read observed, take at most one
     * step. Everything else in this class is about deciding when to call it.
     */
    public function reconcile(string $orderId): Outcome
    {
        $this->open($orderId);
        $row = $this->db->one('SELECT state, attempts FROM reconcile_state WHERE order_id = ?', [$orderId]);
        if ($row !== null && $row['state'] === 'PARKED') {
            return Outcome::Parked;
        }

        $desired = $this->controller->desired($orderId);
        if ($desired === null) {
            Log::info('reconcile.unknown', ['order_id' => $orderId]);

            return Outcome::Unknown;
        }

        $observed = $this->controller->observed($orderId);
        $action = $this->controller->next($desired, $observed);

        if ($action === null) {
            $this->close($orderId);
            Log::info('reconcile.converged', [
                'order_id' => $orderId,
                'desired' => $desired->intent->value,
                'observed' => $observed->state,
            ]);

            return Outcome::Converged;
        }

        try {
            $changed = $this->controller->apply($orderId, $action);
        } catch (\Throwable $error) {
            return $this->fail($orderId, $action, $error);
        }

        $this->db->run(
            'UPDATE reconcile_state SET attempts = 0, last_error = NULL, updated_at = now() WHERE order_id = ?',
            [$orderId],
        );
        Log::info($changed ? 'reconcile.acted' : 'reconcile.waiting', [
            'order_id' => $orderId,
            'desired' => $desired->intent->value,
            'observed' => $observed->state,
            'action' => $action->name,
        ]);

        if (!$changed) {
            return Outcome::Waiting;
        }

        // Somebody else's view of this order is now out of date. Saying so is
        // the only thing one service ever sends another.
        $this->announce($orderId);

        return Outcome::Acted;
    }

    /**
     * Keeps taking steps while they are getting somewhere.
     *
     * One pass takes one step, which is what makes a crash cheap, but it also
     * means a controller that has just learned the last thing it was waiting
     * for would otherwise sit until the next sweep before acting on it. So a
     * step that changed something is followed immediately by another pass.
     * The bound is here because a controller with a bug that keeps reporting
     * change should waste a few passes and then stop, not a core.
     */
    public function converge(string $orderId, int $maxSteps = 8): Outcome
    {
        $outcome = Outcome::Unknown;
        for ($step = 0; $step < $maxSteps; $step++) {
            $outcome = $this->reconcile($orderId);
            if ($outcome !== Outcome::Acted) {
                return $outcome;
            }
        }
        Log::warn('converge.capped', ['order_id' => $orderId, 'steps' => $maxSteps]);

        return $outcome;
    }

    /** Every order this service still has open, oldest first. */
    public function pending(int $limit = 200): array
    {
        $rows = $this->db->all(
            "SELECT order_id FROM reconcile_state WHERE state = 'OPEN' ORDER BY opened_at LIMIT ?::int",
            [$limit],
        );

        return array_map(static fn (array $row): string => (string) $row['order_id'], $rows);
    }

    /**
     * Looks at everything still open.
     *
     * This is the part that makes the broker optional. It costs one indexed
     * query per service per interval plus one pass per open order, and open
     * orders are the ones that have not finished yet, so on a quiet platform
     * it costs one query that returns nothing.
     *
     * @return array<string, string> order id => outcome
     */
    public function sweep(): array
    {
        $outcomes = [];
        foreach ($this->work() as $orderId) {
            $outcomes[$orderId] = $this->converge($orderId)->value;
        }

        return $outcomes;
    }

    /**
     * Everything worth a look this pass: what this service has open, and what
     * the order service says is unfinished anywhere.
     *
     * @return list<string>
     */
    public function work(): array
    {
        $mine = $this->pending();
        try {
            $theirs = ($this->outstanding)();
        } catch (\Throwable $error) {
            Log::warn('outstanding.unreadable', ['detail' => $error->getMessage()]);
            $theirs = [];
        }

        return array_values(array_unique([...$mine, ...$theirs]));
    }

    /**
     * Opens an order for this service and says so.
     *
     * Called when the order service accepts an order, so that its own sweep
     * knows about it even if the announcement below never leaves the building.
     */
    public function enqueue(string $orderId): void
    {
        $this->open($orderId);
        $this->announce($orderId);
    }

    /** Orders that have been open longer than they should be. This is the SLI. */
    public function stuck(): array
    {
        return $this->db->all(
            "SELECT order_id, attempts, last_error, opened_at
               FROM reconcile_state
              WHERE state <> 'CONVERGED'
                AND opened_at < now() - make_interval(secs => ?::double precision)
              ORDER BY opened_at",
            [$this->stuckAfterSeconds],
        );
    }

    public function counts(): array
    {
        $rows = $this->db->all('SELECT state, count(*) AS n FROM reconcile_state GROUP BY state');
        $counts = ['OPEN' => 0, 'CONVERGED' => 0, 'PARKED' => 0];
        foreach ($rows as $row) {
            $counts[(string) $row['state']] = (int) $row['n'];
        }
        $counts['STUCK'] = count($this->stuck());

        return $counts;
    }

    /** Runs until the container is stopped. */
    public function run(): void
    {
        $this->bus->ensureSubscription($this->subscription, $this->topic);
        Log::info('loop.started', [
            'subscription' => $this->subscription,
            'sweep_seconds' => $this->sweepSeconds,
        ]);

        $nextSweep = 0.0;
        while (true) {
            $woken = $this->drain();

            if (microtime(true) >= $nextSweep) {
                $outcomes = $this->sweep();
                if ($outcomes !== []) {
                    Log::info('sweep.done', ['looked_at' => count($outcomes)]);
                }
                $nextSweep = microtime(true) + $this->sweepSeconds;
            }

            if ($woken === 0) {
                usleep(200_000);
            }
        }
    }

    /** Takes whatever messages are waiting and reconciles those orders. */
    public function drain(): int
    {
        try {
            $messages = $this->bus->pull($this->subscription);
        } catch (\RuntimeException $error) {
            // The broker is unreachable. This is survivable by design, so it
            // is logged at warning and the sweep carries the platform until
            // it comes back. Section 6.3 shows an order completing like this.
            Log::warn('bus.unreachable', ['detail' => $error->getMessage()]);

            return 0;
        }

        $ackIds = [];
        foreach ($messages as $message) {
            $ackIds[] = $message['ack_id'];
            if ($message['from'] === $this->controller->name()) {
                // My own announcement, come back to me. Acting on it would be
                // a loop that never ends, because acting is what caused it.
                continue;
            }
            $this->converge($message['order_id']);
        }
        $this->bus->acknowledge($this->subscription, $ackIds);

        return count($messages);
    }

    public function announce(string $orderId): void
    {
        try {
            $this->bus->publish($this->topic, $orderId, $this->controller->name());
        } catch (\RuntimeException $error) {
            Log::warn('announce.failed', ['order_id' => $orderId, 'detail' => $error->getMessage()]);
        }
    }

    private function open(string $orderId): void
    {
        $this->db->run(
            "INSERT INTO reconcile_state (order_id, state) VALUES (?, 'OPEN')
             ON CONFLICT (order_id) DO UPDATE SET state = CASE
                 WHEN reconcile_state.state = 'CONVERGED' THEN 'OPEN'
                 ELSE reconcile_state.state END,
                 updated_at = now()",
            [$orderId],
        );
    }

    private function close(string $orderId): void
    {
        $this->db->run(
            "UPDATE reconcile_state SET state = 'CONVERGED', attempts = 0, last_error = NULL, updated_at = now()
              WHERE order_id = ? AND state <> 'CONVERGED'",
            [$orderId],
        );
    }

    /**
     * An action threw. Count it, and park the order once it has thrown enough
     * times that something is clearly wrong with the order rather than with
     * the platform. A parked order stops costing database queries for ever and
     * starts appearing on a dashboard instead, which is the control-loop
     * equivalent of a dead-letter queue and the only one this design has.
     */
    private function fail(string $orderId, Action $action, \Throwable $error): Outcome
    {
        $row = $this->db->one(
            'UPDATE reconcile_state SET attempts = attempts + 1, last_error = ?, updated_at = now()
              WHERE order_id = ? RETURNING attempts',
            [substr($error->getMessage(), 0, 500), $orderId],
        );
        $attempts = (int) ($row['attempts'] ?? 1);

        if ($attempts >= $this->maxAttempts) {
            $this->db->run("UPDATE reconcile_state SET state = 'PARKED' WHERE order_id = ?", [$orderId]);
            Log::error('reconcile.parked', [
                'order_id' => $orderId,
                'action' => $action->name,
                'attempts' => $attempts,
                'detail' => $error->getMessage(),
            ]);

            return Outcome::Parked;
        }

        Log::warn('reconcile.failed', [
            'order_id' => $orderId,
            'action' => $action->name,
            'attempts' => $attempts,
            'detail' => $error->getMessage(),
        ]);

        return Outcome::Failed;
    }
}
