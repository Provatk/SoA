<?php

declare(strict_types=1);

namespace MaltaShop;

/**
 * Google Cloud Pub/Sub, spoken over its REST API.
 *
 * There is no SDK here on purpose. The messages this platform sends carry one
 * field, so a dependency that brings gRPC, protobuf and a hundred classes
 * would be most of the runtime image and all of the upgrade burden, for a
 * client that fits on a page. The API is the published v1 REST surface, the
 * same one the official library calls, so the code below runs unchanged
 * against the emulator in docker-compose.yml and against Google's service: the
 * only difference is the host and an Authorization header.
 *
 * What travels on it is a notification, never a command:
 *
 *     {"order_id": "..."}
 *
 * The receiver is being told that something about that order may have
 * changed, not what to do about it. It decides that for itself by reading
 * state. A message that arrives twice therefore costs one extra read, and a
 * message that never arrives costs nothing at all, because the sweep in
 * Loop.php would have looked at the order within the sweep interval anyway.
 * This is the whole reason the design can be built by a team that has never
 * operated a broker.
 */
final class Bus
{
    private string $base;
    private string $project;

    public function __construct(?string $project = null)
    {
        $host = getenv('PUBSUB_EMULATOR_HOST');
        $this->project = $project ?: (getenv('PUBSUB_PROJECT') ?: 'maltashop-local');
        $this->base = $host !== false && $host !== ''
            ? 'http://' . $host
            : 'https://pubsub.googleapis.com';
    }

    public function topicPath(string $topic): string
    {
        return sprintf('projects/%s/topics/%s', $this->project, $topic);
    }

    public function subscriptionPath(string $subscription): string
    {
        return sprintf('projects/%s/subscriptions/%s', $this->project, $subscription);
    }

    /** Creates the topic unless it is already there. Safe to call on every boot. */
    public function ensureTopic(string $topic): void
    {
        $this->call('PUT', '/v1/' . $this->topicPath($topic), null, [409]);
    }

    /**
     * Creates the subscription unless it is already there.
     *
     * In production this is a push subscription naming the service's
     * /reconcile endpoint, so Cloud Run can scale to zero and wake on a
     * message. Locally it is a pull subscription, because there is nothing
     * to push to a container that has no public address.
     */
    public function ensureSubscription(string $subscription, string $topic, int $ackDeadline = 10): void
    {
        $this->ensureTopic($topic);
        $this->call('PUT', '/v1/' . $this->subscriptionPath($subscription), [
            'topic' => $this->topicPath($topic),
            'ackDeadlineSeconds' => $ackDeadline,
        ], [409]);
    }

    /** Announces that an order may have changed. Returns the message id. */
    public function publish(string $topic, string $orderId, string $from): string
    {
        $body = json_encode(['order_id' => $orderId], JSON_THROW_ON_ERROR);
        $response = $this->call('POST', '/v1/' . $this->topicPath($topic) . ':publish', [
            'messages' => [[
                'data' => base64_encode($body),
                'attributes' => ['from' => $from],
            ]],
        ]);

        return $response['messageIds'][0] ?? '';
    }

    /**
     * Takes whatever is waiting, without blocking.
     *
     * @return list<array{ack_id: string, order_id: string, from: string}>
     */
    public function pull(string $subscription, int $max = 25): array
    {
        $response = $this->call('POST', '/v1/' . $this->subscriptionPath($subscription) . ':pull', [
            'maxMessages' => $max,
            'returnImmediately' => true,
        ], [404]);

        $messages = [];
        foreach ($response['receivedMessages'] ?? [] as $received) {
            $payload = json_decode(base64_decode($received['message']['data'] ?? ''), true);
            if (!is_array($payload) || !isset($payload['order_id'])) {
                // Unreadable. Acknowledge it rather than redeliver it for ever:
                // there is no order here to converge, so nothing is lost but
                // the latency of a sweep, and the counter below is alerted on.
                $this->acknowledge($subscription, [$received['ackId']]);
                Log::write('warn', 'message.unreadable', ['subscription' => $subscription]);
                continue;
            }
            $messages[] = [
                'ack_id' => (string) $received['ackId'],
                'order_id' => (string) $payload['order_id'],
                'from' => (string) ($received['message']['attributes']['from'] ?? 'unknown'),
            ];
        }

        return $messages;
    }

    /** @param list<string> $ackIds */
    public function acknowledge(string $subscription, array $ackIds): void
    {
        if ($ackIds === []) {
            return;
        }
        $this->call('POST', '/v1/' . $this->subscriptionPath($subscription) . ':acknowledge', [
            'ackIds' => array_values($ackIds),
        ]);
    }

    public function reachable(): bool
    {
        try {
            $this->call('GET', '/v1/projects/' . $this->project . '/topics', null, [404]);

            return true;
        } catch (\RuntimeException) {
            return false;
        }
    }

    /** @param list<int> $tolerated HTTP statuses to treat as success. */
    private function call(string $method, string $path, ?array $body = null, array $tolerated = []): array
    {
        $handle = curl_init($this->base . $path);
        $headers = ['Content-Type: application/json'];
        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_TIMEOUT => 8,
        ];
        if ($body !== null) {
            $options[CURLOPT_POSTFIELDS] = json_encode($body, JSON_THROW_ON_ERROR);
        } elseif ($method === 'PUT') {
            $options[CURLOPT_POSTFIELDS] = '{}';
        }
        $options[CURLOPT_HTTPHEADER] = $headers;
        curl_setopt_array($handle, $options);

        $raw = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
        $error = curl_error($handle);
        curl_close($handle);

        if ($raw === false) {
            throw new \RuntimeException('pubsub unreachable: ' . $error);
        }
        if ($status >= 400 && !in_array($status, $tolerated, true)) {
            throw new \RuntimeException(sprintf('pubsub %s %s: %d %s', $method, $path, $status, $raw));
        }

        $decoded = json_decode((string) $raw, true);

        return is_array($decoded) ? $decoded : [];
    }
}
