<?php

declare(strict_types=1);

namespace MaltaShop\Tests;

use PHPUnit\Framework\TestCase;

/**
 * The architecture, as a test that fails the build.
 *
 * One service in this platform may read another's view of an order. None may
 * tell another to do anything. That rule is what makes every ordering
 * question local -- payment waits because it reads, not because somebody
 * sequenced it -- and a rule of that kind survives a team of fourteen only if
 * breaking it is noisy. Breaking it here turns stage two of the pipeline red.
 */
final class NoCommandsTest extends TestCase
{
    /** @return list<string> */
    private function sources(string ...$except): array
    {
        $root = dirname(__DIR__);
        $files = [];
        foreach (['lib', 'services'] as $directory) {
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("$root/$directory"));
            foreach ($iterator as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }
                $relative = str_replace("$root/", '', $file->getPathname());
                if (!in_array($relative, $except, true)) {
                    $files[] = $relative;
                }
            }
        }
        sort($files);

        return $files;
    }

    public function test_the_http_client_offers_no_way_to_send_a_command(): void
    {
        $source = (string) file_get_contents(dirname(__DIR__) . '/lib/Http.php');

        self::assertStringContainsString('public static function get(', $source);
        foreach (['function post(', 'function put(', 'function patch(', 'function delete('] as $forbidden) {
            self::assertStringNotContainsString($forbidden, $source, "lib/Http.php has grown a $forbidden");
        }
    }

    public function test_no_service_builds_its_own_request_to_another_service(): void
    {
        // curl is reached for in exactly two places: the read client, and the
        // broker client. Anywhere else it would be a way around the rule.
        foreach ($this->sources('lib/Http.php', 'lib/Bus.php') as $file) {
            $source = (string) file_get_contents(dirname(__DIR__) . '/' . $file);
            self::assertStringNotContainsString('curl_', $source, "$file talks to the network directly");
            self::assertStringNotContainsString('file_get_contents(\'http', $source, "$file talks to the network directly");
        }
    }

    public function test_no_service_names_another_service_address(): void
    {
        foreach ($this->sources('lib/Peer.php') as $file) {
            $source = (string) file_get_contents(dirname(__DIR__) . '/' . $file);
            self::assertDoesNotMatchRegularExpression(
                '#https?://[a-z-]+-service#',
                $source,
                "$file hard-codes another service's address",
            );
        }
    }

    public function test_the_only_thing_published_is_an_order_id(): void
    {
        // If a payload ever appears on the broker, a receiver can act on what
        // it was sent rather than on what it reads, and the design is a
        // choreographed saga with extra steps.
        $source = (string) file_get_contents(dirname(__DIR__) . '/lib/Bus.php');

        self::assertStringContainsString("json_encode(['order_id' => \$orderId]", $source);
    }

    public function test_every_controller_decides_in_a_pure_rules_class(): void
    {
        foreach (['order', 'inventory', 'payment', 'loyalty', 'notification', 'projection'] as $service) {
            $rules = dirname(__DIR__) . "/services/$service/src/Rules.php";
            self::assertFileExists($rules);
            $source = (string) file_get_contents($rules);
            foreach (['Db', 'curl_', 'Peer::', 'time()', 'now()'] as $forbidden) {
                self::assertStringNotContainsString($forbidden, $source, "$service's rules are not pure: $forbidden");
            }
        }
    }
}
