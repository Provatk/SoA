<?php

declare(strict_types=1);

namespace MaltaShop;

/**
 * Where the other services are, and the only thing anyone asks them.
 *
 * Five services read the order service and the order service reads five
 * services. Every one of those reads is a GET of /orders/{id}, and none of
 * them is allowed to change anything. The order service is this platform's
 * API server in the sense Hightower, Burns and Beda (2017) mean: the one place
 * a controller goes to find out what is wanted and what is so.
 *
 * The cost of that is stated plainly in section 4.1: if the order service is
 * down, nothing converges. Nothing is lost either -- every controller simply
 * learns nothing this pass and asks again -- but the platform stops making
 * progress, which is a real single point of failure and is why that service
 * gets two machines and the tightest alert.
 */
final class Peer
{
    /**
     * The services whose answers an order is settled from.
     *
     * Projection is not here, and that is the point of it: nothing about
     * whether a checkout is finished depends on whether the recommendation
     * team's table has caught up. It reads the order service like every other
     * controller and reports to nobody.
     */
    public const SERVICES = ['inventory', 'payment', 'loyalty', 'notification'];

    public static function url(string $service): string
    {
        $variable = strtoupper($service) . '_URL';
        $configured = getenv($variable);
        if (is_string($configured) && $configured !== '') {
            return rtrim($configured, '/');
        }

        return sprintf('http://%s-service:8080', $service);
    }

    /**
     * Every order that has not finished yet.
     *
     * This is the list half of a controller: watching for changes is an
     * optimisation, and listing what is outstanding is what makes it one. A
     * service that has never heard of an order -- because the message was
     * lost, or because the broker was down when it was placed -- finds it
     * here on its next sweep, which is why no message in this design has to
     * arrive for an order to complete.
     *
     * @return list<string>
     */
    public static function unsettled(): array
    {
        $body = Http::get(self::url('order') . '/orders/unsettled', 4.0);
        if ($body === null || !is_array($body['order_ids'] ?? null)) {
            return [];
        }

        return array_map(strval(...), $body['order_ids']);
    }

    /** The order as the order service sees it: the spec and the status together. */
    public static function order(string $orderId): ?Desired
    {
        $body = Http::get(self::url('order') . '/orders/' . rawurlencode($orderId));
        if ($body === null || !isset($body['intent'])) {
            return null;
        }

        return Desired::fromArray($body);
    }

    /**
     * One service's own view of an order.
     *
     * @return array{state: string, detail: array}
     */
    public static function fact(string $service, string $orderId): array
    {
        $body = Http::get(self::url($service) . '/orders/' . rawurlencode($orderId));
        if ($body === null || !isset($body['state'])) {
            return ['state' => Observed::NOTHING, 'detail' => []];
        }

        return [
            'state' => (string) $body['state'],
            'detail' => is_array($body['detail'] ?? null) ? $body['detail'] : [],
        ];
    }
}
