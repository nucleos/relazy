<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Tests\Action;

use Nucleos\Relazy\Action\CallbackAction;
use Nucleos\Relazy\Context;
use Nucleos\Relazy\Output\Console;
use Nucleos\Relazy\Tests\Support\ContextFactory;
use Nucleos\Relazy\Tests\Support\TestConsole;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(CallbackAction::class)]
final class CallbackActionTest extends TestCase
{
    #[Test]
    public function callbackReceivesContextAndConsole(): void
    {
        $context = ContextFactory::create();
        $context->setNextVersion('1.2.0');

        $console = new TestConsole();
        (new CallbackAction(static function (Context $context, Console $console): void {
            $console->writeLine('Building '.$context->requireNextVersion());
        }))->execute($context, $console->console);

        self::assertStringContainsString('Building 1.2.0', $console->fetch());
    }

    #[TestWith([null, 'Callback'])]
    #[TestWith(['Build assets', 'Build assets'])]
    #[Test]
    public function title(?string $title, string $expected): void
    {
        self::assertSame($expected, (new CallbackAction(static fn (): null => null, $title))->getTitle());
    }

    #[Test]
    public function exceptionsAbortTheRelease(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('assets failed');

        (new CallbackAction(static fn (): never => throw new RuntimeException('assets failed')))
            ->execute(ContextFactory::create(), (new TestConsole())->console)
        ;
    }
}
