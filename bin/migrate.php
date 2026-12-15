<?php

declare(strict_types=1);

/**
 * Creates the six schemas, the six roles, and the grants that keep them apart.
 *
 * "A database per service" is a sentence until somebody checks it. Here it is
 * six schemas in one Postgres cluster -- one cluster is a cost decision for a
 * shop this size, argued in ADR 4 -- and six login roles, each granted usage
 * on exactly one schema and nothing on the other five. A service that tries to
 * read another service's table gets a permission error from Postgres, not a
 * comment from a reviewer. scripts/smoke.sh proves it by trying.
 *
 * Run once at start-up in the prototype; in production this is a Cloud Build
 * step against the managed instance, gated on a review of the diff.
 */

require __DIR__ . '/../vendor/autoload.php';

use MaltaShop\Log;

Log::service('migrate');

$services = ['order', 'inventory', 'payment', 'loyalty', 'notification', 'projection'];

$url = getenv('ADMIN_DATABASE_URL') ?: getenv('DATABASE_URL');
if (!is_string($url) || $url === '') {
    fwrite(STDERR, "ADMIN_DATABASE_URL is not set\n");
    exit(1);
}
$parts = parse_url($url);
$dsn = sprintf(
    'pgsql:host=%s;port=%d;dbname=%s',
    $parts['host'] ?? 'localhost',
    $parts['port'] ?? 5432,
    ltrim($parts['path'] ?? '', '/'),
);

$deadline = time() + 60;
while (true) {
    try {
        $pdo = new PDO($dsn, $parts['user'] ?? null, $parts['pass'] ?? null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
        break;
    } catch (PDOException $error) {
        if (time() >= $deadline) {
            throw $error;
        }
        usleep(400_000);
    }
}

$password = getenv('SERVICE_DB_PASSWORD') ?: 'service_pw';

foreach ($services as $service) {
    $schema = $service . '_svc';
    $role = $service . '_svc';

    $pdo->exec(sprintf('CREATE SCHEMA IF NOT EXISTS %s', $schema));
    $exists = $pdo->query(sprintf("SELECT 1 FROM pg_roles WHERE rolname = %s", $pdo->quote($role)))->fetchColumn();
    if ($exists === false) {
        $pdo->exec(sprintf('CREATE ROLE %s LOGIN PASSWORD %s', $role, $pdo->quote($password)));
    }
    // The grant is the isolation. Usage on its own schema, nothing anywhere
    // else, and no default privileges that would quietly widen later.
    $pdo->exec(sprintf('GRANT USAGE, CREATE ON SCHEMA %s TO %s', $schema, $role));
    $pdo->exec(sprintf('REVOKE ALL ON SCHEMA public FROM %s', $role));
    $pdo->exec(sprintf('ALTER ROLE %s SET search_path TO %s', $role, $schema));

    // Every service keeps the same small table of what it has open. The loop
    // owns it, not the service, which is why it is created here and not in
    // the per-service schema file.
    $pdo->exec(sprintf(
        'CREATE TABLE IF NOT EXISTS %s.reconcile_state (
            order_id   text PRIMARY KEY,
            state      text NOT NULL DEFAULT \'OPEN\',
            attempts   int  NOT NULL DEFAULT 0,
            last_error text,
            opened_at  timestamptz NOT NULL DEFAULT now(),
            updated_at timestamptz NOT NULL DEFAULT now(),
            CONSTRAINT reconcile_state_state CHECK (state IN (\'OPEN\', \'CONVERGED\', \'PARKED\'))
        )',
        $schema,
    ));
    $pdo->exec(sprintf(
        'CREATE INDEX IF NOT EXISTS reconcile_state_open ON %s.reconcile_state (opened_at) WHERE state = \'OPEN\'',
        $schema,
    ));

    $file = sprintf('%s/../services/%s/sql/schema.sql', __DIR__, $service);
    if (is_file($file)) {
        $sql = str_replace('{{schema}}', $schema, (string) file_get_contents($file));
        $pdo->exec($sql);
    }

    $pdo->exec(sprintf('GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA %s TO %s', $schema, $role));
    $pdo->exec(sprintf('GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA %s TO %s', $schema, $role));

    Log::info('schema.ready', ['schema' => $schema, 'role' => $role]);
}

Log::info('migrate.done', ['schemas' => count($services)]);
