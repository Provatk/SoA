<?php

declare(strict_types=1);

namespace MaltaShop;

/**
 * The HTTP a service needs, in one class, in both directions.
 *
 * Note what is missing. There is a get() and there is no post(), no put() and
 * no delete(). A service in this platform may read another service's view of
 * an order; it may not tell another service to do anything. That rule is the
 * architecture, so it is enforced here, where breaking it means adding a
 * method rather than writing a line, and again in tests/NoCommandsTest.php,
 * which fails the build if any service acquires a way around it.
 */
final class Http
{
    /**
     * Reads another service's view of an order.
     *
     * Returns null for 404 and for anything unreachable, because neither is an
     * error here: a controller that cannot read a fact has simply not learned
     * anything this pass, and the loop will ask again. No retry, no backoff,
     * no circuit breaker -- the sweep is all three.
     */
    public static function get(string $url, float $timeout = 2.0): ?array
    {
        $handle = curl_init($url);
        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT_MS => 1000,
            CURLOPT_TIMEOUT_MS => (int) ($timeout * 1000),
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
        ]);
        $raw = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
        curl_close($handle);

        if ($raw === false || $status !== 200) {
            return null;
        }
        $decoded = json_decode((string) $raw, true);

        return is_array($decoded) ? $decoded : null;
    }

    /** @return array{0: string, 1: array<string, string>}|null */
    public static function match(string $pattern, string $method, string $path, string $want): ?array
    {
        if ($method !== $want) {
            return null;
        }
        $regex = '#^' . preg_replace('#\{(\w+)\}#', '(?P<$1>[^/]+)', $pattern) . '$#';
        if (preg_match($regex, $path, $found) !== 1) {
            return null;
        }

        return [$path, array_filter($found, 'is_string', ARRAY_FILTER_USE_KEY)];
    }

    public static function body(): array
    {
        $raw = file_get_contents('php://input');
        if ($raw === false || $raw === '') {
            return [];
        }
        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : [];
    }

    public static function send(int $status, array $body): never
    {
        http_response_code($status);
        header('Content-Type: application/json');
        echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n";
        exit;
    }

    public static function fail(int $status, string $message, array $extra = []): never
    {
        self::send($status, ['error' => $message] + $extra);
    }
}
