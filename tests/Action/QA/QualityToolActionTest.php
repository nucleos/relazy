<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Tests\Action\QA;

use Nucleos\Relazy\Action\QA\AbstractQualityToolAction;
use Nucleos\Relazy\Action\QA\PhpCsFixerAction;
use Nucleos\Relazy\Action\QA\PhpstanAction;
use Nucleos\Relazy\Action\QA\PhpunitAction;
use Nucleos\Relazy\Action\QA\PsalmAction;
use Nucleos\Relazy\Exception\CommandException;
use Nucleos\Relazy\Tests\Support\ContextFactory;
use Nucleos\Relazy\Tests\Support\TestConsole;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Exception\ProcessTimedOutException;

#[CoversClass(AbstractQualityToolAction::class)]
#[CoversClass(PhpCsFixerAction::class)]
#[CoversClass(PhpstanAction::class)]
#[CoversClass(PhpunitAction::class)]
#[CoversClass(PsalmAction::class)]
final class QualityToolActionTest extends TestCase
{
    /**
     * @param class-string<AbstractQualityToolAction> $class
     */
    #[DataProvider('provideFailureMessageCases')]
    #[Test]
    public function failureMessage(string $class, string $message): void
    {
        $action = new $class('false', '', null);

        $this->expectException(CommandException::class);
        $this->expectExceptionMessage($message);

        $action->execute(ContextFactory::create(), (new TestConsole())->console);
    }

    /**
     * @return iterable<string, array{class-string<AbstractQualityToolAction>, string}>
     */
    public static function provideFailureMessageCases(): iterable
    {
        yield 'php-cs-fixer' => [PhpCsFixerAction::class, 'php-cs-fixer failed'];

        yield 'phpstan'      => [PhpstanAction::class, 'phpstan failed'];

        yield 'phpunit'      => [PhpunitAction::class, 'Tests failed'];

        yield 'psalm'        => [PsalmAction::class, 'psalm failed'];
    }

    /**
     * @param class-string<AbstractQualityToolAction> $class
     */
    #[DataProvider('provideSuccessfulRunCases')]
    #[Test]
    public function successfulRun(string $class): void
    {
        $console = new TestConsole();

        (new $class('echo', 'tool-output', null))->execute(ContextFactory::create(), $console->console);

        self::assertStringContainsString('echo tool-output', $console->fetch());
    }

    /**
     * @return iterable<string, array{class-string<AbstractQualityToolAction>}>
     */
    public static function provideSuccessfulRunCases(): iterable
    {
        foreach (self::provideFailureMessageCases() as $name => [$class]) {
            yield $name => [$class];
        }
    }

    #[Test]
    public function customExitCode(): void
    {
        $this->expectNotToPerformAssertions();

        (new PhpunitAction('sh -c "exit 2"', '', 2))->execute(ContextFactory::create(), (new TestConsole())->console);
    }

    #[Test]
    public function unexpectedExitCodeFails(): void
    {
        $this->expectException(CommandException::class);

        (new PhpunitAction('sh -c "exit 2"', '', 0))->execute(ContextFactory::create(), (new TestConsole())->console);
    }

    #[Test]
    public function timeout(): void
    {
        $this->expectException(ProcessTimedOutException::class);

        (new PhpunitAction('sleep', '5', null, 1))->execute(ContextFactory::create(), (new TestConsole())->console);
    }

    #[Test]
    public function phpCsFixerAppendsDryRunFlag(): void
    {
        $context = ContextFactory::create();
        $context->setDryRun(true);
        $console = new TestConsole();

        (new PhpCsFixerAction('echo', 'fix', null))->execute($context, $console->console);

        self::assertStringContainsString('echo fix --dry-run', $console->fetch());
    }
}
