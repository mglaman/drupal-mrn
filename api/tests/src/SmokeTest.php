<?php

declare(strict_types=1);

namespace App\Tests;

use App\ClientFactory;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * Runs the Lambda handlers in a real PHP server, as a browser would call them.
 */
#[CoversNothing]
final class SmokeTest extends TestCase
{
    /** @var resource|null */
    private $server = null;

    private string $baseUrl = '';

    private string $marker = '';

    protected function tearDown(): void
    {
        if (is_resource($this->server)) {
            proc_terminate($this->server);
            proc_close($this->server);
        }
        if ($this->marker !== '' && file_exists($this->marker)) {
            unlink($this->marker);
        }
    }

    public function testProjectListsTagsAndBranches(): void
    {
        $this->startApp();
        [$status, $body] = $this->get('/project.php?project=views_remote_data');

        self::assertSame(200, $status, $body);
        $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('1.0.1', $data['tags'][0]['name']);
        self::assertSame('1.0.x', $data['branches'][0]['name']);
    }

    public function testChangelogReturnsReleaseNotes(): void
    {
        $this->startApp();
        // Without "from", the handler also has to detect the previous release.
        [$status, $body] = $this->get('/changelog.php?project=views_remote_data&to=1.0.1&format=markdown');

        self::assertSame(200, $status, $body);
        self::assertStringContainsString('1.0.0', $body);
        self::assertStringContainsString('Drupal 10 readiness for the module', $body);
        self::assertStringContainsString('https://www.drupal.org/i/3294296', $body);
        self::assertStringContainsString('mrinalini9', $body);
    }

    public function testUnknownProjectIsNotFound(): void
    {
        $this->startApp();
        [$status, $body] = $this->get('/project.php?project=missing');

        self::assertSame(404, $status, $body);
        self::assertSame('{"message":"The project cannot be found."}', $body);
    }

    /**
     * The handlers above use a fixture client, so check the real one here.
     */
    public function testClientRetriesOverHttp(): void
    {
        $this->marker = sys_get_temp_dir() . '/drupal-mrn-smoke-' . bin2hex(random_bytes(8));
        $this->startServer([__DIR__ . '/../smoke/flaky.php'], ['SMOKE_MARKER' => $this->marker]);

        $response = ClientFactory::create()->request('GET', $this->baseUrl);

        self::assertSame('recovered', (string) $response->getBody());
    }

    private function startApp(): void
    {
        $this->startServer(
          ['-d', 'auto_prepend_file=' . __DIR__ . '/../smoke/prepend.php', '-t', dirname(__DIR__, 2)],
          // Nothing listens here, so a request that misses the fixtures fails,
          // and a broken handler doesn't report to Sentry.
          ['https_proxy' => 'http://127.0.0.1:9']
        );
    }

    /**
     * @param list<string> $arguments
     * @param array<string, string> $environment
     */
    private function startServer(array $arguments, array $environment): void
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        self::assertIsResource($socket);
        $address = (string) stream_socket_get_name($socket, false);
        fclose($socket);

        $server = proc_open(
          [PHP_BINARY, '-S', $address, ...$arguments],
          [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
          $pipes,
          null,
          $environment + getenv()
        );
        self::assertIsResource($server);
        $this->server = $server;
        $this->baseUrl = 'http://' . $address;

        $deadline = microtime(true) + 10;
        while (microtime(true) < $deadline) {
            $connection = @stream_socket_client('tcp://' . $address, $code, $message, 1);
            if ($connection !== false) {
                fclose($connection);
                return;
            }
            usleep(20_000);
        }
        self::fail('The PHP server did not start on ' . $address);
    }

    /**
     * @return array{int, string}
     */
    private function get(string $path): array
    {
        $context = stream_context_create(['http' => ['ignore_errors' => true, 'timeout' => 10]]);
        $body = file_get_contents($this->baseUrl . $path, false, $context);
        self::assertIsString($body);
        $headers = http_get_last_response_headers() ?? [];
        preg_match('/^HTTP\/\S+ (\d{3})/', $headers[0] ?? '', $matches);
        return [(int) ($matches[1] ?? 0), $body];
    }
}
