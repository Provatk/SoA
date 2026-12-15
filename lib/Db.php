<?php

declare(strict_types=1);

namespace MaltaShop;

use PDO;
use PDOException;

/**
 * A thin wrapper over PDO, scoped to one service's own schema.
 *
 * Every service connects as its own role, and that role is granted usage on
 * exactly one schema. The search path is set on connect and never changed, so
 * a query that names another service's table does not fail a review: it fails
 * at runtime, on the first test that runs it. Six schemas in one Postgres
 * cluster is a cost decision for a shop this size, stated in ADR 4; the
 * isolation that matters is the grant, not the cluster.
 */
final class Db
{
    private ?PDO $pdo = null;
    private readonly string $dsn;
    private readonly ?string $user;
    private readonly ?string $password;

    public function __construct(private string $schema, ?string $dsnEnv = null)
    {
        $url = getenv($dsnEnv ?? 'DATABASE_URL');
        if ($url === false || $url === '') {
            throw new \RuntimeException('DATABASE_URL is not set');
        }
        $parts = parse_url($url);
        $this->dsn = sprintf(
            'pgsql:host=%s;port=%d;dbname=%s',
            $parts['host'] ?? 'localhost',
            $parts['port'] ?? 5432,
            ltrim($parts['path'] ?? '', '/'),
        );
        $this->user = $parts['user'] ?? null;
        $this->password = $parts['pass'] ?? null;
    }

    /**
     * Connects on first use, not on construction.
     *
     * PHP shares nothing between requests, so a connection opened in the
     * entry point is opened again on every request, and the handshake, the
     * search path and the readiness ping cost more than most of the queries
     * do. Measured on the idle platform, answering the six health checks
     * alone was eleven transactions a second against Postgres, for endpoints
     * that read nothing. Connecting lazily takes that to nothing at all.
     *
     * In production Cloud SQL sits behind a connection pooler for the same
     * reason at the other end of the load curve.
     */
    private function pdo(): PDO
    {
        if ($this->pdo === null) {
            $this->pdo = new PDO($this->dsn, $this->user, $this->password, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
            $this->pdo->exec(sprintf('SET search_path TO %s', $this->schema));
        }

        return $this->pdo;
    }

    public function schema(): string
    {
        return $this->schema;
    }

    public function all(string $sql, array $args = []): array
    {
        $statement = $this->pdo()->prepare($sql);
        $statement->execute($args);

        return $statement->fetchAll();
    }

    public function one(string $sql, array $args = []): ?array
    {
        $rows = $this->all($sql, $args);

        return $rows[0] ?? null;
    }

    public function run(string $sql, array $args = []): int
    {
        $statement = $this->pdo()->prepare($sql);
        $statement->execute($args);

        return $statement->rowCount();
    }

    /**
     * Runs a unit of work in a transaction.
     *
     * Controllers use this for the one write that makes an action real. The
     * transaction covers the service's own tables and nothing else: there is
     * no second resource to coordinate with, because no action in this design
     * spans two services.
     */
    public function transaction(callable $work): mixed
    {
        $pdo = $this->pdo();
        $pdo->beginTransaction();
        try {
            $result = $work($this);
            $pdo->commit();

            return $result;
        } catch (\Throwable $error) {
            $pdo->rollBack();
            throw $error;
        }
    }

    /** True when the message is Postgres saying a unique constraint stopped a duplicate. */
    public static function isDuplicate(PDOException $error): bool
    {
        return $error->getCode() === '23505';
    }

    public function waitUntilReady(int $seconds = 30): void
    {
        $deadline = time() + $seconds;
        while (true) {
            try {
                $this->pdo()->query('SELECT 1');

                return;
            } catch (PDOException $error) {
                $this->pdo = null;
                if (time() >= $deadline) {
                    throw $error;
                }
                usleep(300_000);
            }
        }
    }
}
