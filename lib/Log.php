<?php

declare(strict_types=1);

namespace MaltaShop;

/**
 * One JSON object per line, on stdout, and nowhere else.
 *
 * The case starts with logs on the local disks of two virtual machines, which
 * is why nobody can answer a question that spans a request. Writing to stdout
 * is the whole fix: Cloud Run collects it, and the collector forwards it to
 * ClickHouse. No service opens a log file, so no service can lose one when its
 * container is replaced.
 *
 * Every line carries order_id where there is one. That is the field every
 * question in section 4.2 is asked by, and it is cheaper than a trace for a
 * platform where almost nothing is a synchronous call.
 */
final class Log
{
    private static string $service = 'unknown';

    public static function service(string $name): void
    {
        self::$service = $name;
    }

    public static function write(string $level, string $event, array $fields = []): void
    {
        $line = [
            'time' => (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.vp'),
            'level' => $level,
            'service' => self::$service,
            'event' => $event,
        ];
        foreach (['order_id', 'desired', 'observed', 'action'] as $promoted) {
            if (array_key_exists($promoted, $fields)) {
                $line[$promoted] = $fields[$promoted];
                unset($fields[$promoted]);
            }
        }
        if ($fields !== []) {
            $line['fields'] = $fields;
        }
        // php://stdout rather than the STDOUT constant: the constant exists
        // under the CLI but not under the built-in web server, and this class
        // is used by both halves of every service.
        file_put_contents('php://stdout', json_encode($line, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n");
    }

    public static function info(string $event, array $fields = []): void
    {
        self::write('INFO', $event, $fields);
    }

    public static function warn(string $event, array $fields = []): void
    {
        self::write('WARN', $event, $fields);
    }

    public static function error(string $event, array $fields = []): void
    {
        self::write('ERROR', $event, $fields);
    }
}
