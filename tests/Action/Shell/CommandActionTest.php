<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Tests\Action\Shell;

use Nucleos\Relazy\Action\Shell\CommandAction;
use Nucleos\Relazy\Exception\CommandException;
use Nucleos\Relazy\Tests\Support\ContextFactory;
use Nucleos\Relazy\Tests\Support\TestConsole;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Exception\ProcessTimedOutException;

#[CoversClass(CommandAction::class)]
final class CommandActionTest extends TestCase
{
    #[Test]
    public function outputIsForwarded(): void
    {
        $console = new TestConsole();

        (new CommandAction('echo hello'))->execute(ContextFactory::create(), $console->console);

        $output = $console->fetch();
        self::assertStringContainsString('echo hello', $output);
        self::assertStringContainsString('hello', $output);
    }

    #[Test]
    public function stderrIsForwarded(): void
    {
        $console = new TestConsole();

        (new CommandAction('echo oops >&2', stopOnError: false))->execute(ContextFactory::create(), $console->console);

        self::assertStringContainsString('oops', $console->fetch());
    }

    #[Test]
    public function outputCanBeSuppressed(): void
    {
        $console = new TestConsole();

        (new CommandAction('echo hello', suppressOutput: true))->execute(ContextFactory::create(), $console->console);

        $output = $console->fetch();
        self::assertStringContainsString('echo hello', $output);
        self::assertSame(1, substr_count($output, 'hello'));
    }

    #[Test]
    public function failureThrows(): void
    {
        $this->expectException(CommandException::class);
        $this->expectExceptionMessage('Command [exit 3] exit with code 3');

        (new CommandAction('exit 3'))->execute(ContextFactory::create(), (new TestConsole())->console);
    }

    #[Test]
    public function failureCanBeIgnored(): void
    {
        $this->expectNotToPerformAssertions();

        (new CommandAction('exit 3', stopOnError: false))->execute(ContextFactory::create(), (new TestConsole())->console);
    }

    #[Test]
    public function dryRunSkipsExecution(): void
    {
        $context = ContextFactory::create();
        $context->setDryRun(true);
        $console = new TestConsole();

        (new CommandAction('exit 3'))->execute($context, $console->console);

        self::assertStringContainsString('Skipping execution in dry run mode', $console->fetch());
    }

    #[Test]
    public function timeoutIsApplied(): void
    {
        $this->expectException(ProcessTimedOutException::class);

        (new CommandAction('sleep 5', timeout: 1))->execute(ContextFactory::create(), (new TestConsole())->console);
    }
}
