<?php

declare(strict_types=1);

namespace MaltaShop;

/**
 * The six lines every entry point would otherwise repeat.
 *
 * Twelve entry points -- an HTTP server and a control loop for each of six
 * services -- is the one place a platform without a framework starts to
 * duplicate itself. This is the whole of what a framework would have given
 * us, and it is twenty lines.
 */
final class Boot
{
    public static function service(string $name, bool $connectNow = false): Db
    {
        Log::service($name);
        set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
            throw new \ErrorException($message, 0, $severity, $file, $line);
        });

        $db = new Db($name . '_svc');
        if ($connectNow) {
            // A loop starts once and runs for ever, so it waits for the
            // database here. An HTTP entry point starts on every request and
            // does not: it connects when a route actually needs a row, which
            // leaves /health costing nothing.
            $db->waitUntilReady();
        }

        return $db;
    }

    public static function topic(): string
    {
        return getenv('PUBSUB_TOPIC') ?: 'order-changed';
    }

    public static function sweepSeconds(): int
    {
        return (int) (getenv('SWEEP_SECONDS') ?: '5');
    }

    public static function stuckAfterSeconds(): int
    {
        return (int) (getenv('STUCK_AFTER_SECONDS') ?: '120');
    }
}
