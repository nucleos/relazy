<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Tests\Action;

use Nucleos\Relazy\Action\BaseAction;
use Nucleos\Relazy\Action\Composer\DependencyStabilityCheckAction;
use Nucleos\Relazy\Action\Phar\BuildPackageAction;
use Nucleos\Relazy\Action\QA\PhpCsFixerAction;
use Nucleos\Relazy\Action\Shell\CommandAction;
use Nucleos\Relazy\Action\VersionControl\CurrentVersionAction;
use Nucleos\Relazy\Context;
use Nucleos\Relazy\Output\Console;
use Nucleos\Relazy\Tests\Support\TestConsole;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(BaseAction::class)]
final class BaseActionTest extends TestCase
{
    #[DataProvider('provideTitleCases')]
    #[Test]
    public function title(BaseAction $action, string $expected): void
    {
        self::assertSame($expected, $action->getTitle());
    }

    /**
     * @return iterable<string, array{BaseAction, string}>
     */
    public static function provideTitleCases(): iterable
    {
        yield 'single word'    => [new CommandAction('true'), 'Command'];

        yield 'two words'      => [new CurrentVersionAction(), 'Current Version'];

        yield 'three words'    => [new DependencyStabilityCheckAction(), 'Dependency Stability Check'];

        yield 'abbreviations'  => [new PhpCsFixerAction(), 'Php Cs Fixer'];

        yield 'package'        => [new BuildPackageAction('d', 'n'), 'Build Package'];
    }

    #[Test]
    public function commandHasNoTimeoutByDefault(): void
    {
        self::assertNull($this->runCommand(null)->getTimeout());
    }

    #[Test]
    public function commandTimeout(): void
    {
        self::assertSame(5.0, $this->runCommand(5.0)->getTimeout());
    }

    private function runCommand(?float $timeout): Process
    {
        $action = new class extends BaseAction {
            public function execute(Context $context, Console $console): void {}

            public function run(Console $console, ?float $timeout): Process
            {
                return $this->executeCommand($console, 'true', $timeout);
            }
        };

        return $action->run((new TestConsole())->console, $timeout);
    }
}
