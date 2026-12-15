<?php

declare(strict_types=1);

namespace MaltaShop;

/**
 * One order as the order service sees it: what the business wants, and what
 * every controller has reported about it so far.
 *
 * The two halves are the spec and the status of a Kubernetes object, and they
 * are kept apart for the same reason. `intent`, `lines` and `total_cents` are
 * written by the customer's request and by the order service alone. `facts`
 * is written by nobody: it is a copy of what the five other services say when
 * they are asked. A controller reads both and writes neither.
 *
 * This is a value, not a message. Two copies with the same version are the
 * same fact, so a service that reads it twice has learned nothing the second
 * time, and a service that sees version 2 before version 1 can ignore the
 * older one. That is why the platform tolerates a broker with at-least-once
 * delivery and no ordering guarantee.
 */
final class Desired
{
    /**
     * @param list<array{sku: string, quantity: int, unit_cents: int}> $lines
     * @param array<string, array{state: string, detail: array}> $facts
     */
    public function __construct(
        public readonly string $orderId,
        public readonly Intent $intent,
        public readonly int $version,
        public readonly string $customerId,
        public readonly array $lines,
        public readonly int $totalCents,
        public readonly ?string $reason = null,
        public readonly array $facts = [],
        public readonly string $state = 'PENDING',
    ) {
    }

    public function newerThan(?Desired $other): bool
    {
        return $other === null || $this->version > $other->version;
    }

    /** What another service last said about this order, or NONE. */
    public function fact(string $service): string
    {
        return (string) ($this->facts[$service]['state'] ?? Observed::NOTHING);
    }

    public function factDetail(string $service): array
    {
        $detail = $this->facts[$service]['detail'] ?? [];

        return is_array($detail) ? $detail : [];
    }

    public function wants(Intent $intent): bool
    {
        return $this->intent === $intent;
    }

    public function withFacts(array $facts, string $state): self
    {
        return new self(
            $this->orderId,
            $this->intent,
            $this->version,
            $this->customerId,
            $this->lines,
            $this->totalCents,
            $this->reason,
            $facts,
            $state,
        );
    }

    public function toArray(): array
    {
        return [
            'order_id' => $this->orderId,
            'intent' => $this->intent->value,
            'version' => $this->version,
            'state' => $this->state,
            'customer_id' => $this->customerId,
            'lines' => $this->lines,
            'total_cents' => $this->totalCents,
            'reason' => $this->reason,
            'facts' => $this->facts,
        ];
    }

    public static function fromArray(array $row): self
    {
        $lines = $row['lines'] ?? [];
        $facts = $row['facts'] ?? [];

        return new self(
            (string) $row['order_id'],
            Intent::from((string) $row['intent']),
            (int) $row['version'],
            (string) $row['customer_id'],
            is_string($lines) ? json_decode($lines, true) : $lines,
            (int) $row['total_cents'],
            isset($row['reason']) && $row['reason'] !== null ? (string) $row['reason'] : null,
            is_string($facts) ? json_decode($facts, true) : $facts,
            (string) ($row['state'] ?? 'PENDING'),
        );
    }
}
