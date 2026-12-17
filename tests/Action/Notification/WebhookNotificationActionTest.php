<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Tests\Action\Notification;

use Nucleos\Relazy\Action\Notification\WebhookNotificationAction;
use Nucleos\Relazy\Context;
use Nucleos\Relazy\Exception\ConfigException;
use Nucleos\Relazy\Tests\Support\ContextFactory;
use Nucleos\Relazy\Tests\Support\TempDirectory;
use Nucleos\Relazy\Tests\Support\TestConsole;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Process\Process;

#[CoversClass(WebhookNotificationAction::class)]
final class WebhookNotificationActionTest extends TestCase
{
    use TempDirectory;

    private ?Process $server = null;

    private string $baseUrl = '';

    protected function setUp(): void
    {
        $this->createTempDirectory();
    }

    protected function tearDown(): void
    {
        $this->server?->stop();
        $this->removeTempDirectory();
    }

    #[TestWith(['ftp://example.com/hook'])]
    #[TestWith(['file:///etc/passwd'])]
    #[TestWith(['not a url'])]
    #[Test]
    public function rejectsNonHttpUrls(string $url): void
    {
        $this->expectException(ConfigException::class);

        new WebhookNotificationAction($url);
    }

    #[Test]
    public function postsReleaseMessage(): void
    {
        $this->startServer();

        $console = new TestConsole();
        (new WebhookNotificationAction($this->baseUrl.'/hook'))->execute($this->context(), $console->console);

        self::assertStringContainsString('Notification sent', $console->fetch());
        self::assertSame(['text' => 'Released version 1.1.0'], $this->receivedPayload());
    }

    #[Test]
    public function postsFailureMessage(): void
    {
        $this->startServer();

        $context = $this->context();
        $context->setFailure(new RuntimeException('tests failed'));

        (new WebhookNotificationAction($this->baseUrl.'/hook', failureMessage: '{version}: {error}'))->execute($context, (new TestConsole())->console);

        self::assertSame(['text' => '1.1.0: tests failed'], $this->receivedPayload());
    }

    #[Test]
    public function reportsHttpErrorWithoutFailing(): void
    {
        $this->startServer();

        $console = new TestConsole();
        (new WebhookNotificationAction($this->baseUrl.'/fail?token=secret'))->execute($this->context(), $console->console);

        $output = $console->fetch();
        self::assertStringContainsString('Notification failed (HTTP 500)', $output);
        self::assertStringNotContainsString('secret', $output);
    }

    #[Test]
    public function reportsUnreachableServer(): void
    {
        $console = new TestConsole();
        (new WebhookNotificationAction('http://127.0.0.1:1/hook', timeout: 1.0))->execute($this->context(), $console->console);

        self::assertStringContainsString('Notification failed (no response)', $console->fetch());
    }

    #[Test]
    public function dryRunSkipsRequest(): void
    {
        $context = $this->context();
        $context->setDryRun(true);
        $console = new TestConsole();

        (new WebhookNotificationAction('http://127.0.0.1:1/hook'))->execute($context, $console->console);

        self::assertStringContainsString('Skipping notification: Released version 1.1.0', $console->fetch());
    }

    private function context(): Context
    {
        $context = ContextFactory::create(currentVersion: '1.0.0');
        $context->setNextVersion('1.1.0');

        return $context;
    }

    private function startServer(): void
    {
        file_put_contents($this->tempDir.'/router.php', <<<'PHP'
            <?php
            file_put_contents(__DIR__.'/payload.json', file_get_contents('php://input'));
            http_response_code(str_starts_with($_SERVER['REQUEST_URI'], '/fail') ? 500 : 200);
            PHP);

        $port          = random_int(20000, 60000);
        $this->baseUrl = 'http://127.0.0.1:'.$port;
        $this->server  = new Process([PHP_BINARY, '-S', '127.0.0.1:'.$port, $this->tempDir.'/router.php']);
        $this->server->start();

        for ($attempt = 0; $attempt < 50; ++$attempt) {
            $socket = @fsockopen('127.0.0.1', $port);

            if (false !== $socket) {
                fclose($socket);

                return;
            }

            usleep(100_000);
        }

        self::markTestSkipped('The PHP built-in web server could not be started');
    }

    /**
     * @return array<mixed>
     */
    private function receivedPayload(): array
    {
        $payload = json_decode((string) file_get_contents($this->tempDir.'/payload.json'), true, flags: JSON_THROW_ON_ERROR);
        \assert(\is_array($payload));

        return $payload;
    }
}
