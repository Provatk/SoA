<?php

declare(strict_types=1);

namespace MaltaShop\Tests;

use MaltaShop\Action;
use MaltaShop\Desired;
use MaltaShop\Intent;
use MaltaShop\Observed;
use MaltaShop\Payment\Acquirer;

/**
 * The platform, in memory, with the real decisions and a model of the writes.
 *
 * Each of the five controllers' rules classes is used exactly as it is in
 * production -- they are pure functions, so there is nothing to stand in for.
 * What this class stands in for is the half that touches a database: holding
 * stock, calling the acquirer, writing a ledger row. That half is covered by
 * scripts/smoke.sh against the real thing, and what is covered here is the
 * part no suite running one service at a time can reach: that the five of
 * them, run in any order and repeated any number of times, arrive at the same
 * place and then stop.
 *
 * It is a model, and it is honest about what it leaves out: observation is
 * instant here, where in production a fact can be a second old. Section 6.3
 * says what that means for what this test proves.
 */
final class World
{
    public string $state = 'PENDING';
    public Intent $intent = Intent::Fulfil;
    public ?string $reason = null;
    public int $version = 1;

    /** @var array<string, Observed> */
    public array $held = [];

    /** @var list<string> */
    public array $log = [];

    /**
     * @param array<string, int> $shelf   sku => how many are free
     * @param list<array{sku: string, quantity: int, unit_cents: int}> $lines
     */
    public function __construct(
        private readonly array $lines,
        private array $shelf,
        private readonly int $totalCents,
        private readonly string $customerId = Fixtures::CUSTOMER,
    ) {
        foreach (['inventory', 'payment', 'loyalty', 'notification'] as $service) {
            $this->held[$service] = Observed::nothing();
        }
    }

    public static function goodBasket(): self
    {
        return new self(
            [
                ['sku' => 'ARM-VELVET', 'quantity' => 1, 'unit_cents' => 52_400],
                ['sku' => 'RUG-WOOL-200', 'quantity' => 1, 'unit_cents' => 23_900],
                ['sku' => 'CUSH-LINEN', 'quantity' => 2, 'unit_cents' => 2_950],
            ],
            ['ARM-VELVET' => 6, 'RUG-WOOL-200' => 23, 'CUSH-LINEN' => 140],
            82_200,
        );
    }

    public static function basketOverTheCeiling(): self
    {
        return new self(
            [['sku' => 'TBL-MARBLE-140', 'quantity' => 2, 'unit_cents' => 68_900]],
            ['TBL-MARBLE-140' => 11],
            137_800,
        );
    }

    public static function basketBiggerThanTheShelf(): self
    {
        return new self(
            [['sku' => 'MIR-ARCH-90', 'quantity' => 40, 'unit_cents' => 17_400]],
            ['MIR-ARCH-90' => 14],
            696_000,
        );
    }

    /** What the order service would hand to any controller that asked. */
    public function desired(): Desired
    {
        $facts = [];
        foreach ($this->held as $service => $observed) {
            $facts[$service] = ['state' => $observed->state, 'detail' => $observed->detail];
        }

        return new Desired(
            Fixtures::ORDER,
            $this->intent,
            $this->version,
            $this->customerId,
            $this->lines,
            $this->totalCents,
            $this->reason,
            $facts,
            $this->state,
        );
    }

    /**
     * One pass of one service. Returns whether anything changed, which is how
     * the test knows the platform has come to rest.
     */
    public function step(string $service): bool
    {
        $observed = $service === 'order' ? new Observed($this->state) : $this->held[$service];
        $action = match ($service) {
            'order' => \MaltaShop\Order\Rules::next($this->desired(), $observed),
            'inventory' => \MaltaShop\Inventory\Rules::next($this->desired(), $observed),
            'payment' => \MaltaShop\Payment\Rules::next($this->desired(), $observed),
            'loyalty' => \MaltaShop\Loyalty\Rules::next($this->desired(), $observed),
            'notification' => \MaltaShop\Notification\Rules::next($this->desired(), $observed),
        };

        if ($action === null) {
            return false;
        }

        $changed = $this->apply($service, $action);
        if ($changed) {
            $this->log[] = $service . ':' . $action->name;
        }

        return $changed;
    }

    private function apply(string $service, Action $action): bool
    {
        return match ($action->name) {
            // Looking changes nothing here: this model has no stale facts.
            'OBSERVE' => false,

            'HOLD' => $this->hold(),
            'RELEASE' => $this->set('inventory', 'RELEASED', fn () => $this->returnToShelf()),

            'AUTHORISE' => $this->authorise(),
            'VOID' => $this->set('payment', 'VOIDED'),

            'AWARD' => $this->set('loyalty', 'AWARDED', detail: ['points' => $action->payload['points']]),
            'REVOKE' => $this->set('loyalty', 'REVOKED', detail: ['points' => 0]),

            'SEND' => $this->send((string) $action->payload['kind']),

            'CANCEL' => $this->cancel((string) $action->payload['reason']),
            'SETTLE' => $this->settle((string) $action->payload['state']),
        };
    }

    private function hold(): bool
    {
        if ($this->held['inventory']->state !== Observed::NOTHING) {
            return false;
        }
        foreach ($this->lines as $line) {
            if (($this->shelf[$line['sku']] ?? 0) < $line['quantity']) {
                $this->held['inventory'] = new Observed('INSUFFICIENT', [
                    'sku' => $line['sku'],
                    'wanted' => $line['quantity'],
                    'available' => $this->shelf[$line['sku']] ?? 0,
                ]);

                return true;
            }
        }
        foreach ($this->lines as $line) {
            $this->shelf[$line['sku']] -= $line['quantity'];
        }
        $this->held['inventory'] = new Observed('HELD', ['units' => array_sum(array_column($this->lines, 'quantity'))]);

        return true;
    }

    private function returnToShelf(): void
    {
        foreach ($this->lines as $line) {
            $this->shelf[$line['sku']] += $line['quantity'];
        }
    }

    private function authorise(): bool
    {
        if ($this->held['payment']->state !== Observed::NOTHING) {
            return false;
        }
        $answer = Acquirer::authorise(Fixtures::ORDER, $this->customerId, $this->totalCents);
        $this->held['payment'] = new Observed(
            $answer['outcome'],
            array_filter(['reference' => $answer['reference'], 'reason' => $answer['reason']]),
        );

        return true;
    }

    private function send(string $kind): bool
    {
        $kinds = (array) ($this->held['notification']->detail['kinds'] ?? []);
        if (in_array($kind, $kinds, true)) {
            return false;
        }
        $kinds[] = $kind;
        $this->held['notification'] = new Observed('SENT', ['kinds' => $kinds]);

        return true;
    }

    private function set(string $service, string $state, ?callable $also = null, array $detail = []): bool
    {
        if ($this->held[$service]->state === $state) {
            return false;
        }
        $this->held[$service] = new Observed($state, $detail);
        $also?->call($this);

        return true;
    }

    private function cancel(string $reason): bool
    {
        if ($this->intent === Intent::Cancel) {
            return false;
        }
        $this->intent = Intent::Cancel;
        $this->reason = $reason;
        $this->version++;

        return true;
    }

    private function settle(string $state): bool
    {
        if ($this->state === $state) {
            return false;
        }
        $this->state = $state;

        return true;
    }

    /** @return array<string, string> the whole world, for comparing two runs. */
    public function snapshot(): array
    {
        $snapshot = [
            'state' => $this->state,
            'intent' => $this->intent->value,
            'reason' => (string) $this->reason,
            'shelf' => json_encode($this->shelf),
        ];
        foreach ($this->held as $service => $observed) {
            $snapshot[$service] = $observed->state;
            $snapshot[$service . '.detail'] = json_encode($observed->detail);
        }

        return $snapshot;
    }
}
