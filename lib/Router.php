<?php

declare(strict_types=1);

namespace MaltaShop;

/**
 * Forty lines of routing, in place of a framework.
 *
 * ADR 3 argues the choice. The short version is that this platform's HTTP
 * surface is twenty-three routes with no sessions, no templates, no forms and
 * no ORM, and that a framework's value is mostly in the parts we would not
 * use. What a framework would also have brought is a team that already knows
 * where everything is, which is why this file is small enough to read rather
 * than clever enough to be worth learning.
 */
final class Router
{
    /** @var list<array{method: string, pattern: string, handler: callable}> */
    private array $routes = [];

    public function get(string $pattern, callable $handler): self
    {
        return $this->add('GET', $pattern, $handler);
    }

    public function post(string $pattern, callable $handler): self
    {
        return $this->add('POST', $pattern, $handler);
    }

    private function add(string $method, string $pattern, callable $handler): self
    {
        $this->routes[] = ['method' => $method, 'pattern' => $pattern, 'handler' => $handler];

        return $this;
    }

    public function dispatch(?string $method = null, ?string $path = null): never
    {
        $method ??= $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $path ??= parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $path = rtrim($path, '/') ?: '/';

        foreach ($this->routes as $route) {
            if ($route['method'] !== $method) {
                continue;
            }
            $regex = '#^' . preg_replace('#\{(\w+)\}#', '(?P<$1>[^/]+)', rtrim($route['pattern'], '/') ?: '/') . '$#';
            if (preg_match($regex, $path, $found) !== 1) {
                continue;
            }
            $arguments = [];
            foreach ($found as $key => $value) {
                if (is_string($key)) {
                    $arguments[] = rawurldecode($value);
                }
            }

            try {
                $route['handler'](...$arguments);
            } catch (\Throwable $error) {
                Log::error('request.failed', [
                    'path' => $path,
                    'detail' => $error->getMessage(),
                    'type' => $error::class,
                ]);
                Http::fail(500, 'the request could not be completed');
            }
        }

        Http::fail(404, 'no such endpoint', ['path' => $path, 'method' => $method]);
    }
}
